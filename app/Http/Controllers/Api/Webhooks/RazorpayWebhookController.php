<?php

namespace App\Http\Controllers\Api\Webhooks;

use App\Http\Controllers\Controller;
use App\Models\CheckoutIntent;
use App\Models\Payment;
use App\Models\WebhookEvent;
use App\Services\Checkout\OrderPlacementService;
use App\Services\Payments\RazorpayPaymentService;
use App\Services\Payments\RefundProcessingService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

class RazorpayWebhookController extends Controller
{
    public function handle(Request $request, RazorpayPaymentService $razorpay, OrderPlacementService $placement): JsonResponse
    {
        $rawBody = $request->getContent();
        $signature = $request->header('x-razorpay-signature');
        $webhookSecret = config('services.razorpay.webhook_secret');

        if (! $signature || ! $webhookSecret) {
            return response()->json(['ok' => false, 'message' => 'Missing signature or webhook secret'], 401);
        }

        $expected = hash_hmac('sha256', $rawBody, $webhookSecret);
        if (! hash_equals($expected, $signature)) {
            return response()->json(['ok' => false, 'message' => 'Invalid signature'], 401);
        }

        $payload = $request->json()->all();
        $event = $payload['event'] ?? '';
        $eventId = $request->header('x-razorpay-event-id')
            ?: (string) (data_get($payload, 'payload.payment.entity.id')
                ?? data_get($payload, 'payload.refund.entity.id')
                ?? data_get($payload, 'payload.order.entity.id')
                ?? '');
        $eventKey = 'rzp:'.hash('sha256', "{$event}:{$eventId}:".hash('sha256', $rawBody));

        $existingWebhook = WebhookEvent::where('event_key', $eventKey)->first();
        if ($existingWebhook && $existingWebhook->processed) {
            return response()->json(['ok' => true]);
        }

        $webhookEvent = WebhookEvent::updateOrCreate(
            ['event_key' => $eventKey],
            [
                'event_type' => $event ?: 'UNKNOWN',
                'payload' => ['event' => $event, 'entity_id' => $eventId ?: null],
                'processed' => false,
                'received_at' => now(),
            ]
        );

        if (in_array($event, ['refund.created', 'refund.processed', 'refund.failed'], true)) {
            try {
                app(RefundProcessingService::class)->handleRazorpayRefundWebhook($event, $payload);
                $webhookEvent->update(['processed' => true]);
            } catch (\Throwable $exception) {
                Log::error('Razorpay refund webhook handling failed.', [
                    'event' => $event,
                    'message' => $exception->getMessage(),
                ]);

                return response()->json(['ok' => false], 500);
            }

            return response()->json(['ok' => true]);
        }

        if (in_array($event, ['order.paid', 'payment.captured'], true)) {
            $razorpayOrderId = data_get($payload, 'payload.payment.entity.order_id')
                ?: data_get($payload, 'payload.order.entity.id');
            $paymentEntity = data_get($payload, 'payload.payment.entity');
            $orderEntity = data_get($payload, 'payload.order.entity');
            $razorpayPaymentId = data_get($paymentEntity, 'id');

            if ($razorpayOrderId && ($intent = CheckoutIntent::where('razorpay_order_id', $razorpayOrderId)->first())) {
                $expectedAmount = (int) round((float) $intent->amount * 100);
                $paymentMatches = $event === 'payment.captured'
                    && is_array($paymentEntity)
                    && ($paymentEntity['order_id'] ?? null) === $intent->razorpay_order_id
                    && ($paymentEntity['status'] ?? null) === 'captured'
                    && ($paymentEntity['captured'] ?? false) === true
                    && strtoupper((string) ($paymentEntity['currency'] ?? '')) === 'INR'
                    && (int) ($paymentEntity['amount'] ?? -1) === $expectedAmount;
                $orderMatches = $event === 'order.paid'
                    && is_array($orderEntity)
                    && ($orderEntity['id'] ?? null) === $intent->razorpay_order_id
                    && ($orderEntity['status'] ?? null) === 'paid'
                    && strtoupper((string) ($orderEntity['currency'] ?? '')) === 'INR'
                    && (int) ($orderEntity['amount_paid'] ?? -1) === $expectedAmount;

                if ($paymentMatches || $orderMatches) {
                    $razorpay->confirmVerifiedIntent($intent, [
                        'razorpay_order_id' => $razorpayOrderId,
                        'razorpay_payment_id' => $razorpayPaymentId,
                    ], $placement);
                }

                $webhookEvent->update(['processed' => true]);

                return response()->json(['ok' => true]);
            }

            $payment = $razorpayOrderId
                ? Payment::where('provider', 'razorpay')->where('gateway_order_id', $razorpayOrderId)->first()
                : null;
            $order = $payment?->order;

            if ($payment && $order) {
                $expectedAmount = (int) round((float) $order->grand_total * 100);
                $paymentMatches = $event === 'payment.captured'
                    && is_array($paymentEntity)
                    && ($paymentEntity['order_id'] ?? null) === $payment->gateway_order_id
                    && ($paymentEntity['status'] ?? null) === 'captured'
                    && ($paymentEntity['captured'] ?? false) === true
                    && strtoupper((string) ($paymentEntity['currency'] ?? '')) === 'INR'
                    && (int) ($paymentEntity['amount'] ?? -1) === $expectedAmount;
                $orderMatches = $event === 'order.paid'
                    && is_array($orderEntity)
                    && ($orderEntity['id'] ?? null) === $payment->gateway_order_id
                    && ($orderEntity['status'] ?? null) === 'paid'
                    && strtoupper((string) ($orderEntity['currency'] ?? '')) === 'INR'
                    && (int) ($orderEntity['amount_paid'] ?? -1) === $expectedAmount;

                if ($paymentMatches || $orderMatches) {
                    $razorpay->confirmWebhookPayment($payment, $razorpayPaymentId);
                } else {
                    Log::warning('Razorpay webhook payment does not match the local order.', [
                        'order_id' => $order->id,
                        'razorpay_order_id' => $razorpayOrderId,
                    ]);
                }
            }
        } elseif ($event === 'payment.authorized') {
            $razorpayOrderId = data_get($payload, 'payload.payment.entity.order_id');
            if ($razorpayOrderId && ($intent = CheckoutIntent::where('razorpay_order_id', $razorpayOrderId)->first())) {
                if (! in_array($intent->status, ['completed', 'stock_conflict'], true)) {
                    $intent->forceFill([
                        'status' => 'processing',
                        'failure_reason' => 'Payment authorized and awaiting capture.',
                    ])->save();
                }
            }
        } elseif ($event === 'payment.failed') {
            $paymentEntity = data_get($payload, 'payload.payment.entity');
            $razorpayOrderId = data_get($paymentEntity, 'order_id');
            $reason = (string) (data_get($paymentEntity, 'error_description') ?: data_get($paymentEntity, 'error_reason') ?: 'Payment failed at Razorpay.');

            if ($razorpayOrderId && ($intent = CheckoutIntent::where('razorpay_order_id', $razorpayOrderId)->first())) {
                if (! in_array($intent->status, ['completed', 'stock_conflict'], true)) {
                    $intent->forceFill([
                        'status' => 'failed',
                        'failure_reason' => mb_substr($reason, 0, 500),
                    ])->save();
                }
            } elseif ($razorpayOrderId && ($payment = Payment::where('provider', 'razorpay')->where('gateway_order_id', $razorpayOrderId)->first())) {
                if ($payment->status !== 'success') {
                    $payment->forceFill([
                        'status' => 'failed',
                        'failure_reason' => mb_substr($reason, 0, 500),
                        'gateway_payload' => array_merge($payment->gateway_payload ?? [], ['last_failed_webhook' => $paymentEntity]),
                    ])->save();
                }
                if ($payment->order && $payment->order->payment_status !== 'paid') {
                    $payment->order->forceFill(['payment_status' => 'failed'])->save();
                }
            }
        }

        $webhookEvent->update(['processed' => true]);

        return response()->json(['ok' => true]);
    }
}
