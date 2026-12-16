<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Jobs\SendLifecycleWhatsAppJob;
use App\Mail\DietSubscriptionCancelledCustomerMail;
use App\Mail\DietSubscriptionPaymentFailedMail;
use App\Mail\DietSubscriptionRenewalSuccessMail;
use App\Models\DietSubscription;
use App\Models\Payment;
use App\Models\Subscription;
use App\Models\SubscriptionPlan;
use App\Models\User;
use App\Models\WebhookEvent;
use App\Services\Nutrition\PostPaymentChartService;
use App\Services\Payments\CashfreeSubscriptionService;
use App\Support\PlanAccess;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Throwable;

class SubscriptionApiController extends Controller
{
    public function __construct(
        protected CashfreeSubscriptionService $cashfree,
        protected PostPaymentChartService $chartService,
    ) {}

    /**
     * 1. Checkout: Create Subscription Mandate
     * POST /api/subscriptions/checkout
     */
    public function checkout(Request $request): JsonResponse
    {
        $user = $request->user();
        if (! $user) {
            return response()->json(['success' => false, 'message' => 'Unauthenticated.'], 401);
        }

        $validated = $request->validate([
            'plan_slug' => ['required', 'string', 'exists:subscription_plans,slug'],
            'cycle' => ['required', 'string', 'in:monthly,quarterly,annually'],
            'child_id' => ['nullable', 'integer', 'exists:children,id'],
        ]);

        $plan = SubscriptionPlan::where('slug', $validated['plan_slug'])
            ->where('is_active', true)
            ->firstOrFail();

        $childId = $validated['child_id'] ?? null;
        if ($childId !== null && ! $user->children()->whereKey((int) $childId)->exists()) {
            return response()->json([
                'success' => false,
                'message' => 'Forbidden.',
            ], 403);
        }

        // Free Basic Plan
        if ($plan->slug === 'basic') {
            $dietSub = DietSubscription::create([
                'user_id' => $user->id,
                'child_id' => $childId,
                'subscription_plan_id' => $plan->id,
                'model' => $plan->name,
                'status' => 'active',
                'payment_status' => 'free',
                'amount_paid' => 0,
                'starts_at' => now(),
                'expires_at' => null,
            ]);

            $this->chartService->generateIfReady($dietSub);

            return response()->json([
                'success' => true,
                'gateway' => 'free',
                'subscription_id' => $dietSub->id,
                'message' => 'Free plan activated successfully.',
            ]);
        }

        [$priceField, $days, $cycleSuffix] = match ($validated['cycle']) {
            'monthly' => ['monthly_price', 30, 'monthly'],
            'quarterly' => ['quarterly_price', 90, 'quarterly'],
            'annually' => ['annual_price', 365, 'annually'],
        };

        $price = (float) $plan->{$priceField};
        if ($price <= 0) {
            return response()->json([
                'success' => false,
                'message' => 'Selected billing cycle is not available for this plan.',
            ], 422);
        }

        $cashfreePlanId = $this->cashfree->dietCashfreePlanId($plan, $validated['cycle'], $price);
        $cashfreeSubId = 'sub_usr_' . $user->id . '_' . $plan->slug . '_' . time();

        try {
            $cashfreePlanId = $this->cashfree->ensureDietCyclePlan($plan, $validated['cycle'], $price);
        } catch (\Throwable $planErr) {
            Log::warning('Cashfree plan creation error: ' . $planErr->getMessage());
        }

        $customerPhone = substr(preg_replace('/\D+/', '', (string) ($user->phone ?: '9999999999')), -10);
        if (strlen($customerPhone) < 10) {
            $customerPhone = '9999999999';
        }

        $firstChargeTime = match ($validated['cycle']) {
            'annually' => now('Asia/Kolkata')->addYear(),
            'quarterly' => now('Asia/Kolkata')->addMonths(3),
            default => now('Asia/Kolkata')->addMonth(),
        };

        $payload = [
            'subscription_id' => $cashfreeSubId,
            'plan_details' => [
                'plan_id' => $cashfreePlanId,
            ],
            'authorization_details' => [
                'authorization_amount' => round($price, 2),
                'authorization_amount_refund' => false,
            ],
            'subscription_first_charge_time' => $firstChargeTime->format('Y-m-d\TH:i:sP'),
            'customer_details' => [
                'customer_id' => 'user_' . $user->id,
                'customer_email' => $user->email ?: 'user_' . $user->id . '@nutribuddy.in',
                'customer_phone' => $customerPhone,
                'customer_name' => $user->name ?: 'NutriBuddy Parent',
            ],
            'subscription_meta' => [
                'return_url' => route('subscription.verify') . '?subscription_id={subscription_id}',
                'notification_details' => [
                    'notification_modes' => ['EMAIL', 'SMS'],
                ],
            ],
            'subscription_note' => "NutriBuddy {$plan->name} ({$cycleSuffix})",
            'subscription_tags' => [
                'user_id' => (string) $user->id,
                'child_id' => (string) ($childId ?? ''),
                'plan_slug' => (string) $plan->slug,
            ],
        ];

        try {
            $cfResponse = $this->cashfree->createSubscription($payload);
        } catch (Throwable $e) {
            Log::error('Cashfree subscription creation error', [
                'user_id' => $user->id,
                'plan_slug' => $plan->slug,
                'exception' => $e->getMessage(),
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Unable to initialize subscription right now. Please try again.',
            ], 500);
        }

        $subscriptionSessionId = $cfResponse['subscription_session_id'] ?? null;
        $cfSubscriptionId = $cfResponse['cf_subscription_id'] ?? null;

        // Create subscription in local database
        $subscription = Subscription::create([
            'user_id' => $user->id,
            'plan_id' => $plan->id,
            'child_id' => $childId,
            'cashfree_subscription_id' => $cashfreeSubId,
            'cf_subscription_id' => $cfSubscriptionId,
            'status' => 'INITIALIZED',
            'current_period_start' => now(),
            'current_period_end' => now()->addDays($days),
        ]);

        $dietSubscription = DietSubscription::create([
            'user_id' => $user->id,
            'child_id' => $childId,
            'subscription_plan_id' => $plan->id,
            'model' => $plan->name . ' (' . ucfirst($validated['cycle']) . ')',
            'status' => 'pending',
            'payment_status' => 'pending',
            'razorpay_order_id' => $cashfreeSubId, // Gateway reference
            'amount_paid' => round($price, 2),
            'starts_at' => now(),
            'expires_at' => now()->addDays($days),
        ]);

        return response()->json([
            'success' => true,
            'gateway' => 'cashfree',
            'subscription_id' => $dietSubscription->id,
            'local_subscription_id' => $subscription->id,
            'cashfree_subscription_id' => $cashfreeSubId,
            'subscription_session_id' => $subscriptionSessionId,
            'cf_subscription_id' => $cfSubscriptionId,
            'mode' => config('services.cashfree.env', 'sandbox'),
        ]);
    }

    /**
     * 2. Verify Subscription Status
     * GET/POST /api/subscriptions/verify
     */
    public function verify(Request $request)
    {
        // Convert cross-site Cashfree POST redirects into 303 GET so SameSite=Lax auth cookies survive.
        if ($request->isMethod('post') && ! $request->expectsJson()) {
            $subParam = (string) ($request->input('subscription_id') ?: $request->query('subscription_id') ?: '');

            return redirect()->route('subscription.verify', $subParam !== '' ? ['subscription_id' => $subParam] : [], 303);
        }

        $user = $request->user();
        if (! $user) {
            if ($request->expectsJson()) {
                return response()->json(['success' => false, 'message' => 'Unauthenticated.'], 401);
            }

            return redirect()->guest(route('frontend.login'));
        }

        $cashfreeSubId = $request->input('subscription_id') ?: $request->query('subscription_id');

        if (! $cashfreeSubId) {
            if ($request->expectsJson()) {
                return response()->json(['success' => false, 'message' => 'Missing subscription_id.'], 400);
            }
            return redirect()->route('diet_chart')->with('error', 'Missing subscription identifier.');
        }

        $subscription = Subscription::where('cashfree_subscription_id', $cashfreeSubId)->first();
        $dietSub = DietSubscription::where('razorpay_order_id', $cashfreeSubId)->latest()->first();
        $ownerId = $subscription?->user_id ?? $dietSub?->user_id;

        if (! $subscription && ! $dietSub) {
            if ($request->expectsJson()) {
                return response()->json(['success' => false, 'message' => 'Subscription not found.'], 404);
            }

            return redirect()->route('diet_chart')->with('error', 'Subscription not found.');
        }

        if ((int) $ownerId !== (int) $user->id) {
            if ($request->expectsJson()) {
                return response()->json(['success' => false, 'message' => 'Forbidden.'], 403);
            }

            abort(403, 'Unauthorized access to subscription.');
        }

        try {
            $cfData = $this->cashfree->getSubscription($cashfreeSubId);
            $cfStatus = strtoupper($cfData['subscription_status'] ?? '');

            // Never mark paid or activate paid diet entitlements during BANK_APPROVAL_PENDING or INITIALIZED.
            $isSuccessful = $cfStatus === 'ACTIVE';

            if ($subscription) {
                $subscription->update([
                    'status' => $cfStatus,
                    'cf_subscription_id' => $cfData['cf_subscription_id'] ?? $subscription->cf_subscription_id,
                ]);
            }

            $needsQuestionnaire = false;
            $childId = $dietSub?->child_id;
            $planSlug = $dietSub?->subscriptionPlan?->slug;

            if ($isSuccessful && $dietSub) {
                if ($dietSub->payment_status !== 'paid') {
                    $dietSub->update([
                        'status' => 'active',
                        'payment_status' => 'paid',
                        'razorpay_payment_id' => $cfData['cf_subscription_id'] ?? 'cf_sub_' . time(),
                    ]);

                    // Generate chart (review_status stays pending_review, never auto-approved)
                    $ready = $this->chartService->generateIfReady($dietSub);
                    $needsQuestionnaire = ! $ready;
                }
            }

            if ($request->expectsJson()) {
                return response()->json([
                    'success' => $isSuccessful,
                    'status' => $cfStatus,
                    'child_id' => $childId,
                    'plan_slug' => $planSlug,
                    'needs_questionnaire' => $needsQuestionnaire,
                    'message' => $isSuccessful
                        ? 'Subscription activated successfully! Diet chart is pending nutritionist review.'
                        : 'Subscription status: ' . $cfStatus,
                ]);
            }

            // Redirect back to child profile or questionnaire
            if ($needsQuestionnaire && $childId && $planSlug) {
                return redirect()->route('frontend.nutrition.questionnaire.child', $childId)
                    ->with('success', 'Subscription activated! Please complete the additional questions.')
                    ->with('plan', $planSlug);
            }

            return redirect()->route('child.profile')
                ->with('success', 'Subscription activated successfully! Your diet chart has been submitted to our nutritionist for review.');

        } catch (Throwable $e) {
            Log::error('Subscription verification failed', [
                'subscription_id' => $cashfreeSubId,
                'error' => $e->getMessage(),
            ]);

            if ($request->expectsJson()) {
                return response()->json(['success' => false, 'message' => 'Unable to verify subscription right now. Please try again.'], 500);
            }

            return redirect()->route('diet_chart')->with('error', 'Error verifying subscription.');
        }
    }

    /**
     * 3. Webhook: Idempotent Cashfree Subscription Webhook Receiver
     * POST /api/webhooks/cashfree
     */
    public function webhook(Request $request): JsonResponse
    {
        $signature = $request->header('x-webhook-signature');
        $timestamp = $request->header('x-webhook-timestamp');
        $rawPayload = (string) $request->getContent();

        if (! $this->cashfree->verifyWebhookSignature($rawPayload, $signature, $timestamp)) {
            Log::warning('Cashfree subscription webhook signature verification failed.');
            return response()->json(['message' => 'Invalid webhook signature.'], 400);
        }

        // Replay attack prevention: timestamp within 300 seconds
        if ($timestamp && abs(time() - (int) ($timestamp / 1000 > 1000000000 ? $timestamp / 1000 : $timestamp)) > 300) {
            Log::warning('Cashfree webhook timestamp expired', ['timestamp' => $timestamp]);
            return response()->json(['message' => 'Webhook timestamp expired.'], 400);
        }

        $payload = $request->all();
        $eventType = strtoupper((string) ($payload['type'] ?? $payload['event'] ?? 'UNKNOWN'));
        $cfSubKey = (string) ($payload['data']['subscription_details']['subscription_id'] ?? '');
        $cfPayKey = (string) ($payload['data']['payment_details']['cf_payment_id'] ?? $payload['data']['payment']['cf_payment_id'] ?? '');
        $eventKey = hash('sha256', "{$cfSubKey}:{$eventType}:{$cfPayKey}:{$timestamp}");

        // Idempotency check
        $existingEvent = WebhookEvent::where('event_key', $eventKey)->first();
        if ($existingEvent && $existingEvent->processed) {
            return response()->json(['status' => 'already_processed']);
        }

        $webhookEvent = WebhookEvent::updateOrCreate(
            ['event_key' => $eventKey],
            [
                'event_type' => $eventType,
                'payload' => $payload,
                'processed' => false,
                'received_at' => now(),
            ]
        );

        DB::transaction(function () use ($payload, $eventType, $webhookEvent) {
            $data = $payload['data'] ?? [];
            $subDetails = $data['subscription_details'] ?? [];
            $cashfreeSubId = $subDetails['subscription_id'] ?? null;

            if (! $cashfreeSubId) {
                $webhookEvent->update(['processed' => true]);
                return;
            }

            $subscription = Subscription::where('cashfree_subscription_id', $cashfreeSubId)->first();
            $dietSub = DietSubscription::where('razorpay_order_id', $cashfreeSubId)->latest()->first();

            switch ($eventType) {
                case 'SUBSCRIPTION_STATUS_CHANGE':
                case 'SUBSCRIPTION_STATUS_CHANGED':
                    $newStatus = strtoupper(str_replace(' ', '_', $subDetails['subscription_status'] ?? ''));
                    if ($subscription) {
                        $subscription->update(['status' => $newStatus]);
                    }

                    if ($newStatus === 'ACTIVE') {
                        $updateData = ['status' => 'active'];
                        if (DietSubscription::supportsPausedByColumn()) {
                            $updateData['paused_by'] = null;
                        }
                        if ($dietSub && $dietSub->payment_status !== 'paid') {
                            $updateData['payment_status'] = 'paid';
                            $updateData['razorpay_payment_id'] = $subDetails['cf_subscription_id'] ?? null;
                        }
                        if ($dietSub) {
                            $dietSub->update($updateData);
                            $this->chartService->generateIfReady($dietSub);
                        }
                    } elseif (in_array($newStatus, ['PAUSED', 'CUSTOMER_PAUSED'], true)) {
                        if ($dietSub) {
                            $updateData = ['status' => 'paused'];
                            if (DietSubscription::supportsPausedByColumn() && $newStatus === 'CUSTOMER_PAUSED') {
                                $updateData['paused_by'] = 'user';
                            }
                            $dietSub->update($updateData);
                        }
                    } elseif (in_array($newStatus, ['CANCELLED', 'CUSTOMER_CANCELLED', 'EXPIRED', 'COMPLETED'], true)) {
                        if ($dietSub) {
                            $wasActive = $dietSub->status !== 'cancelled';
                            $updateData = ['status' => 'cancelled', 'cancelled_at' => now()];
                            if (DietSubscription::supportsPausedByColumn()) {
                                $updateData['paused_by'] = null;
                            }
                            $dietSub->update($updateData);

                            if ($wasActive && in_array($newStatus, ['CANCELLED', 'CUSTOMER_CANCELLED'], true) && $dietSub->user?->email) {
                                Mail::to($dietSub->user->email)->queue(new DietSubscriptionCancelledCustomerMail($dietSub));
                            }
                        }
                    }
                    break;

                case 'SUBSCRIPTION_PAYMENT_SUCCESS':
                    $paymentData = $data['payment_details'] ?? ($data['payment'] ?? []);
                    $cfPaymentId = (string) ($paymentData['cf_payment_id'] ?? '');
                    $amount = (float) ($paymentData['payment_amount'] ?? $paymentData['amount'] ?? 0);
                    $paymentType = strtoupper(trim((string) ($paymentData['payment_type'] ?? '')));
                    $authAmountRefund = data_get(
                        $paymentData,
                        'authorization_details.authorization_amount_refund',
                        data_get($data, 'authorization_details.authorization_amount_refund')
                    );
                    $expectedPlanPrice = (float) ($dietSub?->amount_paid ?? $subscription?->plan?->monthly_price ?? 0);
                    $isTokenAuthOnly = $authAmountRefund === true
                        || $authAmountRefund === 1
                        || $authAmountRefund === 'true'
                        || $authAmountRefund === '1'
                        || $paymentType === 'AUTH'
                        || ($expectedPlanPrice >= 20.0 && $amount > 0 && $amount < round($expectedPlanPrice * 0.5, 2) && ($dietSub?->payment_status !== 'paid'));

                    if ($isTokenAuthOnly) {
                        Log::warning('Ignored Cashfree Rs 1/AUTH token authorization payment on Diet subscription webhook.', [
                            'cashfree_subscription_id' => $cashfreeSubId,
                            'cf_payment_id' => $cfPaymentId,
                            'payment_type' => $paymentType,
                            'amount' => $amount,
                        ]);
                        break;
                    }

                    $cycleDays = $this->resolveBillingCycleDays($dietSub, $subscription);

                    if ($dietSub) {
                        if ($dietSub->payment_status !== 'paid') {
                            $startsAt = $dietSub->starts_at ?? now();
                            $expiresAt = $dietSub->expires_at ?? $startsAt->copy()->addDays($cycleDays);

                            $dietSub->update([
                                'status' => 'active',
                                'payment_status' => 'paid',
                                'razorpay_payment_id' => $cfPaymentId,
                                'starts_at' => $startsAt,
                                'expires_at' => $expiresAt,
                            ]);
                            app(\App\Services\Nutrition\DietPaymentService::class)->supersedeLowerPlans($dietSub->fresh());
                            $this->chartService->generateIfReady($dietSub);
                            $periodEnd = $expiresAt;
                        } else {
                            $baseExpiry = ($dietSub->expires_at && $dietSub->expires_at->isFuture())
                                ? $dietSub->expires_at
                                : now();
                            $newExpiry = $baseExpiry->copy()->addDays($cycleDays);

                            $dietSub->update([
                                'status' => 'active',
                                'expires_at' => $newExpiry,
                                'razorpay_payment_id' => $cfPaymentId !== '' ? $cfPaymentId : $dietSub->razorpay_payment_id,
                            ]);

                            $this->chartService->generateNextMonthlyChartIfDue($dietSub->fresh());
                            $periodEnd = $newExpiry;

                            if ($dietSub->user?->email) {
                                Mail::to($dietSub->user->email)->queue(new DietSubscriptionRenewalSuccessMail($dietSub, $amount));
                            }
                        }
                    } else {
                        $periodEnd = now()->addDays($cycleDays);
                    }

                    if ($subscription) {
                        $subscription->update([
                            'status' => 'ACTIVE',
                            'current_period_start' => now(),
                            'current_period_end' => $periodEnd,
                        ]);

                        Payment::create([
                            'subscription_id' => $subscription->id,
                            'order_id' => null,
                            'provider' => 'cashfree',
                            'transaction_type' => 'capture',
                            'payment_type' => 'CHARGE',
                            'status' => 'SUCCESS',
                            'currency' => 'INR',
                            'amount' => $amount,
                            'gateway_order_id' => $cashfreeSubId,
                            'gateway_payment_id' => $cfPaymentId,
                            'invoice_number' => 'INV-' . strtoupper(substr(uniqid(), -11)),
                            'gateway_payload' => $payload,
                            'paid_at' => now(),
                        ]);
                    }
                    break;

                case 'SUBSCRIPTION_PAYMENT_FAILED':
                case 'SUBSCRIPTION_PAYMENT_DECLINED':
                    $paymentData = $data['payment_details'] ?? [];
                    if ($subscription) {
                        $subscription->update(['status' => 'PAST_DUE']);

                        Payment::create([
                            'subscription_id' => $subscription->id,
                            'order_id' => null,
                            'provider' => 'cashfree',
                            'transaction_type' => 'charge',
                            'payment_type' => 'CHARGE',
                            'status' => 'FAILED',
                            'currency' => 'INR',
                            'amount' => (float) ($paymentData['payment_amount'] ?? 0),
                            'gateway_order_id' => $cashfreeSubId,
                            'gateway_payment_id' => (string) ($paymentData['cf_payment_id'] ?? ''),
                            'failure_reason' => $paymentData['failure_reason'] ?? 'Payment failed',
                            'gateway_payload' => $payload,
                        ]);

                        if ($dietSub?->user?->email) {
                            Mail::to($dietSub->user->email)->queue(new DietSubscriptionPaymentFailedMail($dietSub, $paymentData['failure_reason'] ?? 'Payment failed'));
                        }
                        if ($dietSub?->user?->phone) {
                            $dietSub->loadMissing('subscriptionPlan');
                            SendLifecycleWhatsAppJob::dispatch(
                                event: 'diet_sub_payment_failed',
                                entityType: 'diet_subscription',
                                entityId: $dietSub->id,
                                phone: $dietSub->user->phone,
                                customerName: $dietSub->user->name,
                                values: [
                                    'customer_name' => $dietSub->user->name ?: 'Customer',
                                    'plan_name' => $dietSub->subscriptionPlan?->name ?? $dietSub->model ?? 'Diet Plan',
                                    'portal_link' => route('user.nutrition.index'),
                                ],
                                dedupeKey: (string) ($paymentData['cf_payment_id'] ?? now()->format('Y-m-d-H')),
                            );
                        }
                    }
                    break;
            }

            $webhookEvent->update(['processed' => true]);
        });

        return response()->json(['status' => 'ok']);
    }

    /**
     * 4. Cancel Subscription
     * POST /api/subscriptions/cancel
     */
    public function cancel(Request $request): JsonResponse
    {
        return $this->handleLifecycleAction($request, 'cancel');
    }

    /**
     * Pause Subscription
     * POST /api/subscriptions/pause
     */
    public function pause(Request $request): JsonResponse
    {
        return $this->handleLifecycleAction($request, 'pause');
    }

    /**
     * Resume Subscription
     * POST /api/subscriptions/resume
     */
    public function resume(Request $request): JsonResponse
    {
        return $this->handleLifecycleAction($request, 'resume');
    }

    private function handleLifecycleAction(Request $request, string $action): JsonResponse
    {
        $user = $request->user();
        if (! $user) {
            return response()->json(['success' => false, 'message' => 'Unauthenticated.'], 401);
        }

        [$dietStatuses, $gwStatuses, $notFoundMessage, $successMessage] = match ($action) {
            'pause'  => [['active'], ['ACTIVE', 'INITIALIZED'], 'No active subscription found to pause.', 'Subscription paused successfully.'],
            'resume' => [['paused'], ['PAUSED', 'CUSTOMER_PAUSED'], 'No paused subscription found to resume.', 'Subscription resumed successfully.'],
            'cancel' => [['active', 'paused'], ['ACTIVE', 'INITIALIZED', 'PAUSED', 'CUSTOMER_PAUSED'], 'No active or paused subscription found to cancel.', 'Subscription cancelled successfully.'],
        };

        [$subscription, $dietSub] = $this->resolveUserSubscriptionPair(
            (int) $user->id,
            $request->input('subscription_id'),
            $dietStatuses,
            $gwStatuses
        );

        if (! $subscription && ! $dietSub) {
            return response()->json(['success' => false, 'message' => $notFoundMessage], 404);
        }

        if ($action === 'pause' && $dietSub && ! $subscription) {
            $slug = strtolower((string) ($dietSub->subscriptionPlan?->slug ?? $dietSub->model ?? ''));
            $isFreeBasic = $slug === 'basic'
                && (float) $dietSub->amount_paid <= 0
                && ! str_starts_with((string) $dietSub->razorpay_order_id, 'sub_');
            if ($isFreeBasic) {
                return response()->json(['success' => false, 'message' => 'Free Basic plans cannot be paused.'], 422);
            }
        }

        try {
            $this->cashfree->transitionDietSubscription($subscription, $dietSub, $action, 'user');

            if ($action === 'resume' && $dietSub) {
                $this->chartService->generateNextMonthlyChartIfDue($dietSub->fresh());
            }

            if ($action === 'cancel' && $dietSub && $user->email) {
                Mail::to($user->email)->queue(new DietSubscriptionCancelledCustomerMail($dietSub));
            }

            return response()->json([
                'success' => true,
                'message' => $successMessage,
            ]);
        } catch (\Throwable $e) {
            Log::error("User {$action} subscription failed", [
                'user_id'         => $user->id,
                'subscription_id' => $subscription?->cashfree_subscription_id ?? $dietSub?->razorpay_order_id ?? $dietSub?->id,
                'error'           => $e->getMessage(),
            ]);

            return response()->json([
                'success' => false,
                'message' => "Unable to {$action} subscription right now. Please try again.",
            ], 422);
        }
    }

    /**
     * Resolve paired DietSubscription and Subscription rows without letting ID
     * mismatches across the two tables drop synchronization.
     *
     * @return array{0: ?Subscription, 1: ?DietSubscription}
     */
    private function resolveUserSubscriptionPair(
        int $userId,
        mixed $subParam,
        array $dietStatuses,
        array $gwStatuses
    ): array {
        $dietSub = DietSubscription::where('user_id', $userId)
            ->when($subParam, fn ($q) => $q->where(fn ($sq) => $sq->where('id', $subParam)->orWhere('razorpay_order_id', $subParam)))
            ->whereIn('status', $dietStatuses)
            ->latest()
            ->first();

        $subscription = null;
        if ($dietSub?->razorpay_order_id) {
            $subscription = Subscription::where('user_id', $userId)
                ->where('cashfree_subscription_id', $dietSub->razorpay_order_id)
                ->first();
        }

        if (! $subscription && ! $dietSub) {
            $subscription = Subscription::where('user_id', $userId)
                ->when($subParam, fn ($q) => $q->where(fn ($sq) => $sq->where('id', $subParam)->orWhere('cashfree_subscription_id', $subParam)))
                ->whereIn('status', $gwStatuses)
                ->latest()
                ->first();

            if ($subscription?->cashfree_subscription_id) {
                $dietSub = DietSubscription::where('user_id', $userId)
                    ->where('razorpay_order_id', $subscription->cashfree_subscription_id)
                    ->whereIn('status', $dietStatuses)
                    ->latest()
                    ->first();
            }
        }

        return [$subscription, $dietSub];
    }

    /**
     * 5. Current Subscription Status & Usage
     * GET /api/subscriptions/current
     */
    public function current(Request $request): JsonResponse
    {
        $user = $request->user();
        if (! $user) {
            return response()->json(['success' => false, 'message' => 'Unauthenticated.'], 401);
        }

        $subscription = Subscription::with('plan')
            ->where('user_id', $user->id)
            ->whereIn('status', ['ACTIVE', 'INITIALIZED', 'PAST_DUE'])
            ->latest()
            ->first();

        $dietSub = DietSubscription::with('subscriptionPlan')
            ->where('user_id', $user->id)
            ->usable()
            ->latest()
            ->first();

        return response()->json([
            'success' => true,
            'subscription' => $subscription,
            'diet_subscription' => $dietSub,
            'is_active' => $subscription?->isActive() ?? ($dietSub !== null),
        ]);
    }

    private function resolveBillingCycleDays(?DietSubscription $dietSub, ?Subscription $subscription): int
    {
        $model = strtolower((string) ($dietSub?->model ?? ''));
        if (str_contains($model, 'annual') || str_contains($model, 'year')) {
            return 365;
        }
        if (str_contains($model, 'quarter')) {
            return 90;
        }

        $plan = $dietSub?->subscriptionPlan ?? $subscription?->plan;
        if ($plan) {
            $intervalType = strtoupper((string) ($plan->interval_type ?? 'MONTH'));
            $intervals = max(1, (int) ($plan->intervals ?? 1));
            if ($intervalType === 'YEAR') {
                return 365 * $intervals;
            }
            if ($intervals === 3) {
                return 90;
            }
        }

        return 30;
    }
}
