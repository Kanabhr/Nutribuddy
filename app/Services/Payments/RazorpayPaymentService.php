<?php

namespace App\Services\Payments;

use App\Events\OrderPaid;
use App\Models\CheckoutIntent;
use App\Models\Order;
use App\Models\Payment;
use App\Models\User;
use App\Services\Checkout\OrderPlacementService;
use App\Services\Notifications\AiSensyService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use RuntimeException;

class RazorpayPaymentService
{
    public function __construct(private readonly AiSensyService $aiSensy) {}

    public function createOrderForIntent(CheckoutIntent $intent, User $user): array
    {
        if ($intent->razorpay_order_id && $intent->status === 'initiated') {
            return [
                'id' => $intent->razorpay_order_id,
                'amount' => round((float) $intent->amount * 100),
                'currency' => 'INR',
                'receipt' => $intent->gateway_order_ref,
            ];
        }

        $payload = [
            'amount' => round((float) $intent->amount * 100),
            'currency' => 'INR',
            'receipt' => $intent->gateway_order_ref,
            'notes' => [
                'intent_uuid' => (string) $intent->uuid,
                'user_id' => (string) $user->id,
            ],
        ];

        $response = Http::withBasicAuth($this->keyId(), $this->keySecret())
            ->post('https://api.razorpay.com/v1/orders', $payload);

        if (! $response->successful()) {
            Log::error('Razorpay order creation failed for checkout intent.', [
                'intent_id' => $intent->id,
                'status' => $response->status(),
                'body' => $response->json() ?: $response->body(),
            ]);

            throw new RuntimeException('Unable to start Razorpay payment. Please try again.');
        }

        $razorpayOrder = $response->json();
        if (! is_array($razorpayOrder) || empty($razorpayOrder['id'])) {
            throw new RuntimeException('Razorpay did not return a usable order. Please try again.');
        }

        $intent->forceFill([
            'razorpay_order_id' => $razorpayOrder['id'],
        ])->save();

        return $razorpayOrder;
    }

    public function isCapturedPaymentForAmount(float $expectedRupees, string $expectedGatewayOrderId, array $data): bool
    {
        $paymentId = (string) ($data['razorpay_payment_id'] ?? '');
        if ($paymentId === '') {
            return false;
        }

        $response = Http::withBasicAuth($this->keyId(), $this->keySecret())
            ->timeout(20)
            ->get('https://api.razorpay.com/v1/payments/'.rawurlencode($paymentId));

        if (! $response->successful()) {
            throw new RuntimeException('Unable to verify Razorpay payment status.');
        }

        $payment = $response->json();

        return is_array($payment)
            && ($payment['id'] ?? null) === $paymentId
            && ($payment['order_id'] ?? null) === $expectedGatewayOrderId
            && ($payment['status'] ?? null) === 'captured'
            && strtoupper((string) ($payment['currency'] ?? '')) === 'INR'
            && (int) ($payment['amount'] ?? -1) === (int) round($expectedRupees * 100);
    }

    /** @return array{status: 'completed'|'stock_conflict', order?: Order, intent: CheckoutIntent, already_completed?: bool, message?: string} */
    public function confirmVerifiedIntent(CheckoutIntent $intent, array $data, OrderPlacementService $placement): array
    {
        return $placement->finalizePaidIntent($intent, 'razorpay', [
            'gateway_order_id' => $intent->razorpay_order_id ?: ($data['razorpay_order_id'] ?? null),
            'gateway_payment_id' => $data['razorpay_payment_id'] ?? null,
            'gateway_payload' => ['verification_response' => $data],
            'notes' => 'Razorpay payment successful',
        ]);
    }

    public function createOrder(Order $order): array
    {
        $existingPayment = $order->payments()
            ->where('provider', 'razorpay')
            ->where('transaction_type', 'capture')
            ->latest()
            ->first();

        if ($existingPayment?->gateway_order_id
            && ($existingPayment->gateway_payload['id'] ?? null) === $existingPayment->gateway_order_id) {
            return $existingPayment->gateway_payload;
        }

        $payload = [
            'amount' => round((float) $order->grand_total * 100), // Razorpay expects amount in paise (1 INR = 100 paise)
            'currency' => 'INR',
            'receipt' => $order->order_number,
            'notes' => [
                'local_order_id' => (string) $order->id,
                'checkout_token' => (string) $order->checkout_token,
            ],
        ];

        $response = Http::withBasicAuth($this->keyId(), $this->keySecret())
            ->post('https://api.razorpay.com/v1/orders', $payload);

        if (!$response->successful()) {
            Log::error('Razorpay order creation failed.', [
                'order_id' => $order->id,
                'status' => $response->status(),
                'body' => $response->json() ?: $response->body(),
            ]);

            throw new RuntimeException('Unable to start Razorpay payment. Please try again.');
        }

        $razorpayOrder = $response->json();
        if (! is_array($razorpayOrder) || empty($razorpayOrder['id'])) {
            throw new RuntimeException('Razorpay did not return a usable order. Please try again.');
        }

        $order->payments()->updateOrCreate(
            ['provider' => 'razorpay', 'transaction_type' => 'capture'],
            [
                'status' => 'initiated',
                'currency' => 'INR',
                'amount' => $order->grand_total,
                'gateway_order_id' => $razorpayOrder['id'],
                'gateway_payload' => $razorpayOrder,
                'notes' => 'Razorpay payment initiated',
            ]
        );

        return $razorpayOrder;
    }

    /** Confirm the gateway reports the signed payment as captured for this exact order and amount. */
    public function isCapturedPaymentForOrder(Order $order, array $data): bool
    {
        $paymentId = (string) ($data['razorpay_payment_id'] ?? '');
        if ($paymentId === '') {
            return false;
        }

        $response = Http::withBasicAuth($this->keyId(), $this->keySecret())
            ->timeout(20)
            ->get('https://api.razorpay.com/v1/payments/' . rawurlencode($paymentId));

        if (! $response->successful()) {
            throw new RuntimeException('Unable to verify Razorpay payment status.');
        }

        $payment = $response->json();

        return is_array($payment)
            && ($payment['id'] ?? null) === $paymentId
            && ($payment['order_id'] ?? null) === ($data['razorpay_order_id'] ?? null)
            && ($payment['status'] ?? null) === 'captured'
            && strtoupper((string) ($payment['currency'] ?? '')) === 'INR'
            && (int) ($payment['amount'] ?? -1) === (int) round((float) $order->grand_total * 100);
    }

    public function verifySignature(array $data): bool
    {
        $razorpayOrderId = $data['razorpay_order_id'] ?? '';
        $razorpayPaymentId = $data['razorpay_payment_id'] ?? '';
        $razorpaySignature = $data['razorpay_signature'] ?? '';

        if (!$razorpayOrderId || !$razorpayPaymentId || !$razorpaySignature) {
            return false;
        }

        $expected = hash_hmac('sha256', $razorpayOrderId . '|' . $razorpayPaymentId, $this->keySecret());

        return hash_equals($expected, $razorpaySignature);
    }

    public function belongsToOrder(int $orderId, string $razorpayOrderId): bool
    {
        return Payment::query()
            ->where('order_id', $orderId)
            ->where('provider', 'razorpay')
            ->where('gateway_order_id', $razorpayOrderId)
            ->exists();
    }

    /** Confirm a payment only after its gateway order has been matched to this local order. */
    public function confirmVerifiedPayment(Order $order, array $data): void
    {
        $payment = Payment::query()
            ->where('order_id', $order->id)
            ->where('provider', 'razorpay')
            ->where('gateway_order_id', $data['razorpay_order_id'])
            ->latest()
            ->firstOrFail();

        $result = $this->persistConfirmation(
            $order,
            $payment,
            $data['razorpay_payment_id'],
            'Razorpay payment successful',
            ['verification_response' => $data],
            false,
        );

        $this->dispatchPaidEvent($result);
    }

    /** Apply a signed webhook payment event once per local order. */
    public function confirmWebhookPayment(Payment $payment, ?string $razorpayPaymentId): void
    {
        $result = $this->persistConfirmation(
            $payment->order,
            $payment,
            $razorpayPaymentId,
            'Razorpay webhook confirmation',
            [],
            true,
        );

        $this->dispatchPaidEvent($result);
    }

    /** @return array{order: Order, payment: Payment, wasUnpaid: bool, notificationAlreadySent: bool} */
    private function persistConfirmation(
        Order $order,
        Payment $payment,
        ?string $gatewayPaymentId,
        string $notes,
        array $payloadAdditions,
        bool $skipIfAlreadyPaid,
    ): array {
        return DB::transaction(function () use ($order, $payment, $gatewayPaymentId, $notes, $payloadAdditions, $skipIfAlreadyPaid): array {
            $lockedOrder = Order::query()->whereKey($order->id)->lockForUpdate()->firstOrFail();
            $lockedPayment = Payment::query()
                ->whereKey($payment->id)
                ->where('order_id', $lockedOrder->id)
                ->where('provider', 'razorpay')
                ->lockForUpdate()
                ->firstOrFail();

            $previousStatus = $lockedOrder->status;
            $previousFulfillmentStatus = $lockedOrder->fulfillment_status;
            $wasUnpaid = $lockedOrder->payment_status !== 'paid';
            $paymentPayload = $lockedPayment->gateway_payload ?? [];

            if ($skipIfAlreadyPaid && ! $wasUnpaid) {
                return [
                    'order' => $lockedOrder,
                    'payment' => $lockedPayment,
                    'wasUnpaid' => false,
                    'notificationAlreadySent' => ! empty($paymentPayload['aisensy_order_paid_sent_at']),
                ];
            }

            $lockedOrder->forceFill([
                'status' => $lockedOrder->status === 'pending' ? 'confirmed' : $lockedOrder->status,
                'payment_status' => 'paid',
                'payment_method' => 'razorpay',
            ])->save();

            $lockedPayment->forceFill([
                'status' => 'success',
                'gateway_payment_id' => $gatewayPaymentId ?: $lockedPayment->gateway_payment_id,
                'gateway_payload' => array_merge($paymentPayload, $payloadAdditions),
                'paid_at' => now(),
                'notes' => $notes,
            ])->save();

            if ($previousStatus !== $lockedOrder->status) {
                $lockedOrder->statusHistories()->create([
                    'from_status' => $previousStatus,
                    'to_status' => $lockedOrder->status,
                    'from_fulfillment_status' => $previousFulfillmentStatus,
                    'to_fulfillment_status' => $lockedOrder->fulfillment_status,
                    'updated_by' => $lockedOrder->user_id,
                    'note' => $skipIfAlreadyPaid
                        ? 'Razorpay payment confirmed via webhook.'
                        : 'Razorpay payment confirmed.',
                ]);
            }

            return [
                'order' => $lockedOrder->fresh(),
                'payment' => $lockedPayment->fresh(),
                'wasUnpaid' => $wasUnpaid,
                'notificationAlreadySent' => ! empty($paymentPayload['aisensy_order_paid_sent_at']),
            ];
        });
    }

    /** @param array{order: Order, payment: Payment, wasUnpaid: bool, notificationAlreadySent: bool} $result */
    private function dispatchPaidEvent(array $result): void
    {
        if ($result['wasUnpaid']) {
            Event::dispatch(new OrderPaid($result['order']));
        }
    }

    /**
     * Resolves a captured Razorpay payment_id (`pay_...`) from a gateway order_id (`order_...`) if missing locally.
     */
    public function resolveCapturedPaymentId(string $razorpayOrderId): ?string
    {
        if ($razorpayOrderId === '') {
            return null;
        }

        try {
            $response = Http::withBasicAuth($this->keyId(), $this->keySecret())
                ->timeout(20)
                ->get('https://api.razorpay.com/v1/orders/' . rawurlencode($razorpayOrderId) . '/payments');

            if (! $response->successful()) {
                return null;
            }

            $items = data_get($response->json(), 'items', []);
            if (! is_array($items)) {
                return null;
            }

            foreach ($items as $item) {
                if (is_array($item) && ($item['status'] ?? null) === 'captured' && ! empty($item['id'])) {
                    return (string) $item['id'];
                }
            }
        } catch (\Throwable) {
            return null;
        }

        return null;
    }

    /**
     * Initiates a Razorpay refund via POST /v1/payments/{id}/refund.
     *
     * @param  array<string, string>  $notes
     * @return array{ok: bool, retryable: bool, http_status: ?int, http_method: string, endpoint: string, request_payload: array<string, mixed>, response_payload: array<string, mixed>, gateway_refund_id: ?string, merchant_refund_id: string, gateway_status: string, refund_arn: ?string, error_code: ?string, error_message: ?string, duration_ms: int}
     */
    public function createRefund(string $razorpayPaymentId, float $amountRupees, string $merchantRefundId, array $notes = []): array
    {
        $receipt = substr($merchantRefundId, 0, 40);
        $endpoint = 'https://api.razorpay.com/v1/payments/' . rawurlencode($razorpayPaymentId) . '/refund';
        $payload = [
            'amount' => (int) round($amountRupees * 100),
            'speed' => 'normal',
            'receipt' => $receipt,
            'notes' => array_slice(array_map(fn ($v) => (string) $v, $notes), 0, 15, true),
        ];

        $startedAt = microtime(true);
        try {
            $response = Http::withBasicAuth($this->keyId(), $this->keySecret())
                ->timeout(25)
                ->post($endpoint, $payload);
        } catch (\Throwable $e) {
            return [
                'ok' => false,
                'retryable' => true,
                'http_status' => null,
                'http_method' => 'POST',
                'endpoint' => $endpoint,
                'request_payload' => $payload,
                'response_payload' => ['exception' => $e->getMessage()],
                'gateway_refund_id' => null,
                'merchant_refund_id' => $receipt,
                'gateway_status' => 'error',
                'refund_arn' => null,
                'error_code' => 'CONNECTION_ERROR',
                'error_message' => $e->getMessage(),
                'duration_ms' => (int) round((microtime(true) - $startedAt) * 1000),
            ];
        }

        $durationMs = (int) round((microtime(true) - $startedAt) * 1000);
        $decoded = $response->json();
        $body = is_array($decoded) ? $decoded : ['raw' => (string) $response->body()];
        $status = $response->status();

        if (! $response->successful()) {
            $errorBlock = is_array($body['error'] ?? null) ? $body['error'] : [];

            return [
                'ok' => false,
                'retryable' => $status >= 500 || $status === 429,
                'http_status' => $status,
                'http_method' => 'POST',
                'endpoint' => $endpoint,
                'request_payload' => $payload,
                'response_payload' => $body,
                'gateway_refund_id' => null,
                'merchant_refund_id' => $receipt,
                'gateway_status' => 'failed',
                'refund_arn' => null,
                'error_code' => (string) ($errorBlock['code'] ?? 'HTTP_' . $status),
                'error_message' => (string) ($errorBlock['description'] ?? $errorBlock['reason'] ?? ('Razorpay refund API returned HTTP ' . $status)),
                'duration_ms' => $durationMs,
            ];
        }

        $acquirer = is_array($body['acquirer_data'] ?? null) ? $body['acquirer_data'] : [];
        $arn = $acquirer['arn'] ?? $acquirer['rrn'] ?? $acquirer['utr'] ?? null;

        return [
            'ok' => true,
            'retryable' => false,
            'http_status' => $status,
            'http_method' => 'POST',
            'endpoint' => $endpoint,
            'request_payload' => $payload,
            'response_payload' => $body,
            'gateway_refund_id' => isset($body['id']) ? (string) $body['id'] : null,
            'merchant_refund_id' => (string) ($body['receipt'] ?? $receipt),
            'gateway_status' => strtolower((string) ($body['status'] ?? 'pending')),
            'refund_arn' => $arn ? (string) $arn : null,
            'error_code' => null,
            'error_message' => null,
            'duration_ms' => $durationMs,
        ];
    }

    /**
     * Fetches a Razorpay refund via GET /v1/refunds/{id}.
     *
     * @return array{ok: bool, http_status: ?int, http_method: string, endpoint: string, response_payload: array<string, mixed>, gateway_refund_id: ?string, merchant_refund_id: ?string, gateway_status: string, refund_arn: ?string, error_code: ?string, error_message: ?string, duration_ms: int}
     */
    public function fetchRefund(string $razorpayRefundId): array
    {
        $endpoint = 'https://api.razorpay.com/v1/refunds/' . rawurlencode($razorpayRefundId);
        $startedAt = microtime(true);

        try {
            $response = Http::withBasicAuth($this->keyId(), $this->keySecret())
                ->timeout(20)
                ->get($endpoint);
        } catch (\Throwable $e) {
            return [
                'ok' => false,
                'http_status' => null,
                'http_method' => 'GET',
                'endpoint' => $endpoint,
                'response_payload' => ['exception' => $e->getMessage()],
                'gateway_refund_id' => $razorpayRefundId,
                'merchant_refund_id' => null,
                'gateway_status' => 'error',
                'refund_arn' => null,
                'error_code' => 'CONNECTION_ERROR',
                'error_message' => $e->getMessage(),
                'duration_ms' => (int) round((microtime(true) - $startedAt) * 1000),
            ];
        }

        $durationMs = (int) round((microtime(true) - $startedAt) * 1000);
        $decoded = $response->json();
        $body = is_array($decoded) ? $decoded : ['raw' => (string) $response->body()];
        $status = $response->status();

        if (! $response->successful()) {
            $errorBlock = is_array($body['error'] ?? null) ? $body['error'] : [];

            return [
                'ok' => false,
                'http_status' => $status,
                'http_method' => 'GET',
                'endpoint' => $endpoint,
                'response_payload' => $body,
                'gateway_refund_id' => $razorpayRefundId,
                'merchant_refund_id' => null,
                'gateway_status' => 'error',
                'refund_arn' => null,
                'error_code' => (string) ($errorBlock['code'] ?? 'HTTP_' . $status),
                'error_message' => (string) ($errorBlock['description'] ?? ('Unable to fetch Razorpay refund (HTTP ' . $status . ')')),
                'duration_ms' => $durationMs,
            ];
        }

        $acquirer = is_array($body['acquirer_data'] ?? null) ? $body['acquirer_data'] : [];
        $arn = $acquirer['arn'] ?? $acquirer['rrn'] ?? $acquirer['utr'] ?? null;

        return [
            'ok' => true,
            'http_status' => $status,
            'http_method' => 'GET',
            'endpoint' => $endpoint,
            'response_payload' => $body,
            'gateway_refund_id' => (string) ($body['id'] ?? $razorpayRefundId),
            'merchant_refund_id' => isset($body['receipt']) ? (string) $body['receipt'] : null,
            'gateway_status' => strtolower((string) ($body['status'] ?? 'pending')),
            'refund_arn' => $arn ? (string) $arn : null,
            'error_code' => null,
            'error_message' => null,
            'duration_ms' => $durationMs,
        ];
    }

    /**
     * Fetches payment attempts for a Razorpay Order (`GET /v1/orders/{id}/payments`).
     *
     * @return list<array<string, mixed>>
     */
    public function fetchOrderPayments(string $razorpayOrderId): array
    {
        $response = Http::withBasicAuth($this->keyId(), $this->keySecret())
            ->timeout(20)
            ->get('https://api.razorpay.com/v1/orders/'.rawurlencode($razorpayOrderId).'/payments');

        if (! $response->successful()) {
            Log::warning('Unable to fetch Razorpay order payments list.', [
                'razorpay_order_id' => $razorpayOrderId,
                'status' => $response->status(),
            ]);

            return [];
        }

        $items = $response->json('items');

        return is_array($items) ? $items : [];
    }

    /**
     * Reconciles a stuck or unverified Razorpay CheckoutIntent directly against Razorpay Orders/Payments API.
     *
     * @return array{status: string, order?: Order, intent: CheckoutIntent, message?: string}
     */
    public function syncIntentStatus(CheckoutIntent $intent, OrderPlacementService $placement): array
    {
        if (! $intent->razorpay_order_id) {
            return ['status' => $intent->status, 'intent' => $intent];
        }

        $attempts = $this->fetchOrderPayments($intent->razorpay_order_id);
        $expectedAmount = (int) round((float) $intent->amount * 100);
        $currency = strtoupper((string) ($intent->currency ?: 'INR'));

        $captured = collect($attempts)->first(function ($p) use ($expectedAmount, $currency, $intent) {
            return is_array($p)
                && ($p['order_id'] ?? null) === $intent->razorpay_order_id
                && (($p['status'] ?? null) === 'captured' || ($p['captured'] ?? false) === true)
                && strtoupper((string) ($p['currency'] ?? '')) === $currency
                && (int) ($p['amount'] ?? -1) === $expectedAmount;
        });

        if (is_array($captured) && ! empty($captured['id'])) {
            return $this->confirmVerifiedIntent($intent, [
                'razorpay_order_id' => $intent->razorpay_order_id,
                'razorpay_payment_id' => (string) $captured['id'],
            ], $placement);
        }

        $authorized = collect($attempts)->first(fn ($p) => is_array($p) && ($p['status'] ?? null) === 'authorized');
        if (is_array($authorized)) {
            if (! in_array($intent->status, ['completed', 'stock_conflict'], true)) {
                $intent->forceFill([
                    'status' => 'processing',
                    'failure_reason' => 'Razorpay payment authorized and awaiting settlement confirmation.',
                ])->save();
            }

            return [
                'status' => 'processing',
                'intent' => $intent->fresh(),
                'message' => 'Payment is authorized and being confirmed by the bank.',
            ];
        }

        $failed = collect($attempts)->sortByDesc('created_at')->first(fn ($p) => is_array($p) && ($p['status'] ?? null) === 'failed');
        if (is_array($failed)) {
            $reason = (string) ($failed['error_description'] ?? $failed['error_reason'] ?? 'Razorpay payment failed.');
            if (! in_array($intent->status, ['completed', 'stock_conflict'], true)) {
                $intent->forceFill([
                    'status' => 'failed',
                    'failure_reason' => mb_substr($reason, 0, 500),
                ])->save();
            }

            return ['status' => 'failed', 'intent' => $intent->fresh(), 'message' => $reason];
        }

        return ['status' => $intent->status, 'intent' => $intent];
    }

    /**
     * Reconciles a legacy Razorpay Order against GET /v1/orders/{id}/payments.
     */
    public function syncOrderStatus(Order $order): Order
    {
        $payment = $order->payments()->where('provider', 'razorpay')->latest()->first();
        if (! $payment || ! $payment->gateway_order_id) {
            return $order->refresh();
        }

        $attempts = $this->fetchOrderPayments($payment->gateway_order_id);
        $expectedAmount = (int) round((float) $order->grand_total * 100);

        $captured = collect($attempts)->first(function ($p) use ($expectedAmount, $payment) {
            return is_array($p)
                && ($p['order_id'] ?? null) === $payment->gateway_order_id
                && (($p['status'] ?? null) === 'captured' || ($p['captured'] ?? false) === true)
                && strtoupper((string) ($p['currency'] ?? '')) === 'INR'
                && (int) ($p['amount'] ?? -1) === $expectedAmount;
        });

        if (is_array($captured) && ! empty($captured['id'])) {
            $this->confirmWebhookPayment($payment, (string) $captured['id']);
        }

        return $order->refresh();
    }

    private function keyId(): string
    {
        $keyId = (string) config('services.razorpay.key_id');
        if ($keyId === '') {
            throw new RuntimeException('Razorpay Key ID is not configured.');
        }

        return $keyId;
    }

    private function keySecret(): string
    {
        $keySecret = (string) config('services.razorpay.key_secret');
        if ($keySecret === '') {
            throw new RuntimeException('Razorpay Key Secret is not configured.');
        }

        return $keySecret;
    }
}
