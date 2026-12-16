<?php

namespace App\Http\Controllers\Api\Webhooks;

use App\Http\Controllers\Controller;
use App\Models\CheckoutIntent;
use App\Models\Order;
use App\Models\WebhookEvent;
use App\Services\Checkout\OrderPlacementService;
use App\Services\Payments\CashfreePaymentService;
use App\Services\Payments\RefundProcessingService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

class CashfreePaymentController extends Controller
{
    public function return(Request $request, CashfreePaymentService $cashfree, OrderPlacementService $placement): RedirectResponse
    {
        $cashfreeOrderId = (string) $request->query('order_id', '');

        if ($intent = CheckoutIntent::where('gateway_order_ref', $cashfreeOrderId)->first()) {
            try {
                $cashfreeOrder = $cashfree->fetchOrder($intent->gateway_order_ref);
                $result = $cashfree->syncIntentStatus($intent, $placement, $cashfreeOrder);
            } catch (\Throwable $exception) {
                Log::error('Cashfree intent return verification failed.', [
                    'gateway_order_ref' => $cashfreeOrderId,
                    'message' => $exception->getMessage(),
                ]);

                if (! in_array($intent->status, ['completed', 'stock_conflict'], true)) {
                    $intent->forceFill([
                        'status' => 'processing',
                        'failure_reason' => 'Awaiting payment verification due to temporary gateway communication delay.',
                    ])->save();
                }

                if ($request->user() && (int) $intent->user_id === (int) $request->user()->id) {
                    return redirect()
                        ->route('user.checkout.processing', ['uuid' => $intent->uuid]);
                }

                return redirect()
                    ->route('checkout.index', ['payment_failed' => 1, 'intent' => $intent->uuid])
                    ->with('warning', 'Payment confirmation is still being verified. Check My Orders in a moment before retrying.');
            }

            if ($result['status'] === 'completed' && ! empty($result['order'])) {
                return redirect()
                    ->route('user.orders.detail-page', $result['order'])
                    ->with('success', 'Payment successful. Your order is confirmed.');
            }

            if ($result['status'] === 'processing') {
                if ($request->user() && (int) $intent->user_id === (int) $request->user()->id) {
                    return redirect()
                        ->route('user.checkout.processing', ['uuid' => $intent->uuid]);
                }

                return redirect()
                    ->route('order')
                    ->with('info', $result['message'] ?? 'Your payment is being confirmed by your bank. Your order will appear shortly.');
            }

            if ($result['status'] === 'stock_conflict') {
                return redirect()
                    ->route('checkout.index', ['payment_conflict' => 1, 'intent' => $intent->uuid])
                    ->with('error', $result['message'] ?? 'Item went out of stock during payment. An automatic refund has been queued.');
            }

            return redirect()
                ->route('checkout.index', ['payment_failed' => 1, 'intent' => $intent->uuid])
                ->with('error', ($result['message'] ?? 'Payment was not completed.') . ' Your cart is saved — please retry.');
        }

        $order = Order::where('order_number', $cashfreeOrderId)->first();

        if (! $order) {
            return redirect()
                ->route('checkout.index', ['payment_failed' => 1])
                ->with('error', 'Unable to verify payment order. Your cart items are preserved for retry.');
        }

        try {
            $cashfreeOrder = $cashfree->fetchOrder($order->order_number);
            $order = $cashfree->syncOrderStatus($order, $cashfreeOrder);
        } catch (\Throwable $exception) {
            Log::error('Cashfree return verification failed.', [
                'order_number' => $cashfreeOrderId,
                'message' => $exception->getMessage(),
            ]);

            return redirect()
                ->route('user.orders.detail-page', $order)
                ->with('warning', 'Payment verification is pending. We will update your order shortly.');
        }

        if ($order->payment_status === 'paid') {
            return redirect()
                ->route('user.orders.detail-page', $order)
                ->with('success', 'Payment successful. Your order is confirmed.');
        }

        return redirect()
            ->route('user.orders.detail-page', $order)
            ->with('warning', 'Payment was not completed. Please contact support if money was deducted.');
    }

    public function webhook(Request $request, CashfreePaymentService $cashfree, OrderPlacementService $placement): JsonResponse
    {
        $rawBody = $request->getContent();
        $signature = $request->header('x-webhook-signature');
        $timestamp = $request->header('x-webhook-timestamp');

        if (! $signature || ! $timestamp) {
            abort(401, 'Missing webhook signature or timestamp');
        }

        if (! $cashfree->webhookTimestampIsValid($timestamp)) {
            Log::warning('Cashfree webhook timestamp expired or invalid.', ['timestamp' => $timestamp]);
            abort(401, 'Invalid or expired webhook timestamp');
        }

        abort_unless($cashfree->webhookSignatureIsValid($rawBody, $signature, $timestamp), 401);

        $payload = $request->json()->all();
        $eventType = strtoupper((string) ($payload['type'] ?? ''));
        $cfPaymentId = (string) (data_get($payload, 'data.payment.cf_payment_id') ?? '');
        $cfOrderId = (string) (data_get($payload, 'data.order.order_id') ?? data_get($payload, 'data.order_id') ?? data_get($payload, 'data.refund.cf_refund_id') ?? '');
        $eventKey = 'cfpg:'.hash('sha256', "{$eventType}:{$cfOrderId}:{$cfPaymentId}:{$timestamp}");

        $existingWebhook = WebhookEvent::where('event_key', $eventKey)->first();
        if ($existingWebhook && $existingWebhook->processed) {
            return response()->json(['ok' => true]);
        }

        $webhookEvent = WebhookEvent::updateOrCreate(
            ['event_key' => $eventKey],
            [
                'event_type' => $eventType ?: 'UNKNOWN',
                'payload' => ['type' => $eventType, 'order_id' => $cfOrderId ?: null, 'cf_payment_id' => $cfPaymentId ?: null],
                'processed' => false,
                'received_at' => now(),
            ]
        );

        if ($eventType === 'REFUND_STATUS_WEBHOOK' || is_array(data_get($payload, 'data.refund'))) {
            try {
                app(RefundProcessingService::class)->handleCashfreeRefundWebhook($payload);
                $webhookEvent->update(['processed' => true]);
            } catch (\Throwable $exception) {
                Log::error('Cashfree refund webhook handling failed.', [
                    'message' => $exception->getMessage(),
                ]);

                return response()->json(['ok' => false], 500);
            }

            return response()->json(['ok' => true]);
        }

        $cashfreeOrderId = data_get($payload, 'data.order.order_id')
            ?: data_get($payload, 'data.order_id')
            ?: data_get($payload, 'order_id');

        if (! $cashfreeOrderId) {
            $webhookEvent->update(['processed' => true]);

            return response()->json(['ok' => true]);
        }

        if ($intent = CheckoutIntent::where('gateway_order_ref', $cashfreeOrderId)->first()) {
            try {
                $cashfreeOrder = $cashfree->fetchOrder($intent->gateway_order_ref);
                $cashfree->syncIntentStatus($intent, $placement, $cashfreeOrder);
                $webhookEvent->update(['processed' => true]);
            } catch (\Throwable $exception) {
                Log::error('Cashfree webhook intent sync failed.', [
                    'intent_id' => $intent->id,
                    'message' => $exception->getMessage(),
                ]);

                return response()->json(['ok' => false], 500);
            }

            return response()->json(['ok' => true]);
        }

        $order = Order::where('order_number', $cashfreeOrderId)->first();
        if (! $order) {
            Log::warning('Cashfree webhook received for unknown order.', ['order_id' => $cashfreeOrderId]);
            $webhookEvent->update(['processed' => true]);

            return response()->json(['ok' => true]);
        }

        try {
            $cashfreeOrder = $cashfree->fetchOrder($order->order_number);
            $cashfree->syncOrderStatus($order, $cashfreeOrder);
            $webhookEvent->update(['processed' => true]);
        } catch (\Throwable $exception) {
            Log::error('Cashfree webhook sync failed.', [
                'order_id' => $order->id,
                'message' => $exception->getMessage(),
            ]);

            return response()->json(['ok' => false], 500);
        }

        return response()->json(['ok' => true]);
    }
}
