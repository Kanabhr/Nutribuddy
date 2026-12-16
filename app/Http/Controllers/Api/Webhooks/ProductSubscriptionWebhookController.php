<?php

namespace App\Http\Controllers\Api\Webhooks;

use App\Http\Controllers\Controller;
use App\Jobs\SendLifecycleWhatsAppJob;
use App\Mail\ProductSubscriptionPaymentFailedMail;
use App\Mail\ProductSubscriptionStatusMail;
use App\Models\ProductSubscription;
use App\Models\ProductSubscriptionIntent;
use App\Models\WebhookEvent;
use App\Services\Payments\CashfreeSubscriptionService;
use App\Services\ProductSubscriptionFulfillmentService;
use App\Services\Subscriptions\ProductSubscriptionService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

class ProductSubscriptionWebhookController extends Controller
{
    public function __construct(
        protected CashfreeSubscriptionService $cashfreeService,
        protected ProductSubscriptionFulfillmentService $fulfillmentService,
        protected ProductSubscriptionService $subscriptionService,
    ) {}

    /**
     * Handle Cashfree Product Subscription AutoPay Webhook.
     * POST /webhooks/cashfree/product-subscription
     */
    public function handle(Request $request): JsonResponse
    {
        $rawPayload = (string) $request->getContent();
        $signature = $request->header('x-webhook-signature') ?: $request->header('x-cashfree-signature');
        $timestamp = $request->header('x-webhook-timestamp') ?: $request->header('x-cashfree-timestamp');

        // Enforce strict signature & replay timestamp validation across local, staging, and production (skipped only in automated unit tests).
        if (! (app()->environment('testing') && app()->runningUnitTests())) {
            if (! $this->cashfreeService->verifyWebhookSignature($rawPayload, $signature, $timestamp)) {
                Log::warning('Cashfree product subscription webhook signature verification failed.');

                return response()->json(['error' => 'Invalid signature'], 400);
            }

            if (! $this->cashfreeService->webhookTimestampIsValid($timestamp, 300)) {
                Log::warning('Cashfree product subscription webhook timestamp expired.');

                return response()->json(['error' => 'Expired webhook timestamp'], 400);
            }
        }

        $payload = json_decode($rawPayload, true) ?: $request->all();
        $eventType = strtoupper((string) ($payload['type'] ?? $payload['event'] ?? 'UNKNOWN'));

        $subId = $payload['data']['subscription_details']['subscription_id']
            ?? $payload['data']['subscription']['subscription_id']
            ?? $payload['data']['subscription_id']
            ?? null;

        if (! $subId) {
            return response()->json(['status' => 'ignored_no_subscription_id']);
        }

        $paymentData = $payload['data']['payment'] ?? $payload['data'] ?? [];
        $cfPaymentId = (string) ($paymentData['cf_payment_id'] ?? $paymentData['payment_id'] ?? '');
        $eventKey = 'psub:' . hash('sha256', "{$subId}:{$eventType}:{$cfPaymentId}:{$timestamp}");

        $existingEvent = WebhookEvent::where('event_key', $eventKey)->first();
        if ($existingEvent && $existingEvent->processed) {
            return response()->json(['status' => 'already_processed']);
        }

        $subscription = ProductSubscription::with(['plan', 'variant.product.taxRate'])
            ->where('cashfree_subscription_id', $subId)
            ->orWhere('cf_sub_reference', $subId)
            ->first();

        $intent = ! $subscription
            ? ProductSubscriptionIntent::with(['plan', 'variant.product.taxRate'])
                ->where('cashfree_subscription_id', $subId)
                ->orWhere('cf_sub_reference', $subId)
                ->first()
            : null;

        if (! $subscription && ! $intent) {
            Log::warning('Product subscription and intent not found for Cashfree ID', ['sub_id' => $subId, 'type' => $eventType]);

            return response()->json(['status' => 'subscription_not_found'], 404);
        }

        $webhookEvent = WebhookEvent::updateOrCreate(
            ['event_key' => $eventKey],
            [
                'event_type' => $eventType,
                'payload' => [
                    'type' => $eventType,
                    'subscription_id' => $subId,
                    'cf_payment_id' => $cfPaymentId ?: null,
                ],
                'processed' => false,
                'received_at' => now(),
            ]
        );

        // Handle AutoPay Cycle Payment Success
        if (in_array($eventType, ['SUBSCRIPTION_PAYMENT_SUCCESS', 'PAYMENT_SUCCESS_WEBHOOK', 'PAYMENT_SUCCESS', 'SUBSCRIPTION_CHARGE_SUCCESS'], true)) {
            $paymentIdToSave = $cfPaymentId !== '' ? $cfPaymentId : ('PAY_' . time());
            $defaultAmount = $subscription
                ? ($subscription->cycles_completed === 0 ? $subscription->month_1_price : $subscription->recurring_price)
                : $intent->month_1_price;
            $amount = (float) ($paymentData['payment_amount'] ?? $paymentData['amount'] ?? $defaultAmount);
            $paymentType = isset($paymentData['payment_type']) ? (string) $paymentData['payment_type'] : null;
            $authAmountRefund = data_get(
                $paymentData,
                'authorization_details.authorization_amount_refund',
                data_get($payload, 'data.authorization_details.authorization_amount_refund')
            );

            $isAuthToken = $subscription
                ? $this->subscriptionService->isTokenAuthorizationOnlyPayment($subscription, $amount, $paymentType, $authAmountRefund)
                : $this->subscriptionService->isTokenAuthorizationOnlyAmount((float) $intent->month_1_price, 0, $amount, $paymentType, $authAmountRefund);

            if ($isAuthToken) {
                Log::warning('Ignored Cashfree token authorization webhook payment for product subscription.', [
                    'subscription_id' => $subscription?->id,
                    'intent_uuid' => $intent?->uuid,
                    'cf_sub_reference' => $subscription?->cf_sub_reference ?? $intent?->cf_sub_reference,
                    'cf_payment_id' => $paymentIdToSave,
                    'payment_type' => $paymentType,
                    'amount' => $amount,
                ]);
                $webhookEvent->update(['processed' => true]);

                return response()->json(['status' => 'ignored_token_auth_payment']);
            }

            if (! $subscription && $intent) {
                $subscription = $this->subscriptionService->finalizeAuthorizedIntent($intent, 'ACTIVE', [
                    'subscription_id' => (string) ($payload['data']['subscription_details']['subscription_id'] ?? $subId),
                    'next_schedule_date' => $payload['data']['subscription_details']['next_schedule_date'] ?? null,
                ]);
            }

            $cycle = max(1, (int) ($payload['data']['subscription_details']['current_cycle'] ?? ($subscription->cycles_completed + 1)));

            $order = $this->fulfillmentService->fulfillCycle($subscription, $cycle, $amount, $paymentIdToSave);
            $webhookEvent->update(['processed' => true]);

            return response()->json([
                'status' => 'success',
                'order_id' => $order?->id,
                'cycle' => $cycle,
            ]);
        }

        // Handle AutoPay Cycle / Mandate Debit Failure (do NOT create a ProductSubscription on failure)
        if (in_array($eventType, ['SUBSCRIPTION_PAYMENT_FAILED', 'SUBSCRIPTION_PAYMENT_DECLINED', 'PAYMENT_FAILED_WEBHOOK', 'SUBSCRIPTION_CHARGE_FAILED'], true)) {
            $reason = (string) ($paymentData['failure_reason'] ?? $paymentData['payment_message'] ?? 'AutoPay debit failed');
            if ($subscription) {
                DB::transaction(function () use ($subscription, $cfPaymentId, $reason, $webhookEvent): void {
                    $locked = ProductSubscription::whereKey($subscription->id)->lockForUpdate()->firstOrFail();
                    $locked->update([
                        'last_payment_status' => 'FAILED',
                        'last_payment_id' => $cfPaymentId !== '' ? $cfPaymentId : $locked->last_payment_id,
                        'last_payment_failure_reason' => mb_substr($reason, 0, 500),
                    ]);
                    $webhookEvent->update(['processed' => true]);
                });

                $freshSub = $subscription->fresh(['user', 'product']);
                if ($freshSub) {
                    if ($freshSub->user?->email) {
                        Mail::to($freshSub->user->email)->queue(new ProductSubscriptionPaymentFailedMail($freshSub, $reason));
                    }
                    if ($freshSub->user?->phone) {
                        SendLifecycleWhatsAppJob::dispatch(
                            event: 'product_sub_payment_failed',
                            entityType: 'product_subscription',
                            entityId: $freshSub->id,
                            phone: $freshSub->user->phone,
                            customerName: $freshSub->user->name,
                            values: [
                                'customer_name' => $freshSub->user->name ?: 'Customer',
                                'product_name' => $freshSub->product?->name ?? 'NutriBuddy Product',
                                'failure_reason' => mb_substr($reason, 0, 120),
                                'portal_link' => route('user.product-subscriptions.show', $freshSub),
                            ],
                            dedupeKey: $cfPaymentId !== '' ? $cfPaymentId : now()->format('Y-m-d-H'),
                        );
                    }
                }
            } else {
                DB::transaction(function () use ($intent, $reason, $webhookEvent): void {
                    $locked = ProductSubscriptionIntent::whereKey($intent->id)->lockForUpdate()->firstOrFail();
                    if (! $locked->product_subscription_id) {
                        $locked->update([
                            'status' => 'failed',
                            'gateway_status' => 'FAILED',
                            'failure_reason' => mb_substr($reason, 0, 500),
                        ]);
                    }
                    $webhookEvent->update(['processed' => true]);
                });
            }

            return response()->json(['status' => 'payment_failed_recorded']);
        }

        // Handle Mandate Status Changes (Pause, Resume, Cancel, Expire, Complete, Hold, Bank Pending, Activated)
        $mappedStatus = null;
        if (in_array($eventType, ['SUBSCRIPTION_STATUS_CHANGE', 'SUBSCRIPTION_STATUS_CHANGED'], true)) {
            $rawStatus = (string) ($payload['data']['subscription_details']['subscription_status'] ?? $payload['data']['status'] ?? '');
            $mappedStatus = $this->subscriptionService->mapGatewayStatus($rawStatus);
        } elseif (in_array($eventType, ['SUBSCRIPTION_CANCELLED', 'SUBSCRIPTION_TERMINATED'], true)) {
            $mappedStatus = 'CANCELLED';
        } elseif ($eventType === 'SUBSCRIPTION_PAUSED') {
            $mappedStatus = 'PAUSED';
        } elseif ($eventType === 'SUBSCRIPTION_ACTIVATED') {
            $mappedStatus = 'ACTIVE';
        }

        if ($mappedStatus) {
            if (! $subscription && $intent) {
                if (in_array($mappedStatus, ['ACTIVE', 'COMPLETED'], true)) {
                    $subscription = $this->subscriptionService->finalizeAuthorizedIntent($intent, $mappedStatus, [
                        'subscription_id' => (string) ($payload['data']['subscription_details']['subscription_id'] ?? $subId),
                        'next_schedule_date' => $payload['data']['subscription_details']['next_schedule_date'] ?? null,
                    ]);
                    $this->subscriptionService->syncSubscriptionPaymentsFromGateway(
                        $subscription,
                        (string) ($subscription->cashfree_subscription_id ?: $subscription->cf_sub_reference)
                    );
                    $webhookEvent->update(['processed' => true]);

                    return response()->json(['status' => strtolower($mappedStatus)]);
                }

                // Strictly keep BANK_APPROVAL_PENDING / INITIALIZED / CANCELLED / FAILED / EXPIRED inside intents only.
                DB::transaction(function () use ($intent, $mappedStatus, $webhookEvent): void {
                    $locked = ProductSubscriptionIntent::whereKey($intent->id)->lockForUpdate()->firstOrFail();
                    if (! $locked->product_subscription_id) {
                        $intentState = match ($mappedStatus) {
                            'BANK_APPROVAL_PENDING' => 'bank_approval_pending',
                            'CANCELLED' => 'cancelled',
                            'EXPIRED' => 'expired',
                            'FAILED', 'ON_HOLD' => 'failed',
                            default => $locked->status,
                        };
                        $locked->update([
                            'status' => $intentState,
                            'gateway_status' => $mappedStatus,
                        ]);
                    }
                    $webhookEvent->update(['processed' => true]);
                });

                return response()->json(['status' => strtolower($mappedStatus)]);
            }

            $previousStatus = strtoupper((string) $subscription->status);
            DB::transaction(function () use ($subscription, $mappedStatus, $payload, $webhookEvent): void {
                $locked = ProductSubscription::whereKey($subscription->id)->lockForUpdate()->firstOrFail();
                $updates = ['status' => $mappedStatus];

                if ($mappedStatus === 'PAUSED') {
                    $updates['paused_at'] = $locked->paused_at ?: now();
                } elseif ($mappedStatus === 'ACTIVE') {
                    $updates['resumed_at'] = now();
                    if (! empty($payload['data']['subscription_details']['next_schedule_date'])) {
                        $updates['next_billing_at'] = $payload['data']['subscription_details']['next_schedule_date'];
                    }
                } elseif (in_array($mappedStatus, ['CANCELLED', 'EXPIRED', 'COMPLETED'], true)) {
                    $updates['next_billing_at'] = null;
                    if ($mappedStatus === 'CANCELLED') {
                        $updates['cancelled_at'] = $locked->cancelled_at ?: now();
                    }
                }

                $locked->update($updates);
                $webhookEvent->update(['processed' => true]);
            });

            if ($previousStatus !== $mappedStatus && in_array($mappedStatus, ['PAUSED', 'ACTIVE', 'CANCELLED', 'COMPLETED'], true)) {
                $freshSub = $subscription->fresh(['user', 'product']);
                if ($freshSub) {
                    if ($freshSub->user?->email) {
                        Mail::to($freshSub->user->email)->queue(new ProductSubscriptionStatusMail($freshSub, $mappedStatus));
                    }
                    if ($freshSub->user?->phone) {
                        SendLifecycleWhatsAppJob::dispatch(
                            event: 'product_sub_status_changed',
                            entityType: 'product_subscription',
                            entityId: $freshSub->id,
                            phone: $freshSub->user->phone,
                            customerName: $freshSub->user->name,
                            values: [
                                'customer_name' => $freshSub->user->name ?: 'Customer',
                                'product_name' => $freshSub->product?->name ?? 'NutriBuddy Product',
                                'new_status' => ucfirst(strtolower($mappedStatus)),
                            ],
                            dedupeKey: strtolower($mappedStatus).':'.now()->format('Y-m-d'),
                        );
                    }
                }
            }

            return response()->json(['status' => strtolower($mappedStatus)]);
        }

        $webhookEvent->update(['processed' => true]);

        return response()->json(['status' => 'event_acknowledged']);
    }
}
