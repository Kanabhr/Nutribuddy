<?php

namespace App\Services\Payments;

use App\Models\CheckoutIntent;
use App\Models\Order;
use App\Models\User;
use App\Services\Checkout\OrderPlacementService;
use App\Services\Notifications\AiSensyService;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use RuntimeException;

class CashfreePaymentService
{
    public function __construct(private readonly AiSensyService $aiSensy)
    {
    }

    public function createOrderForIntent(CheckoutIntent $intent, User $user): array
    {
        $amount = round((float) $intent->amount, 2);
        if ($amount <= 0) {
            throw new \InvalidArgumentException('Order amount must be greater than zero.');
        }

        $this->validateConfiguration();

        if ($intent->gateway_session_id && $intent->status === 'initiated') {
            return [
                'payment_session_id' => $intent->gateway_session_id,
                'cashfree_order' => ['order_id' => $intent->gateway_order_ref, 'payment_session_id' => $intent->gateway_session_id],
                'mode' => $this->environment(),
            ];
        }

        $snapshot = $intent->payload_snapshot ?? [];
        $billing = is_array($snapshot['billing_snapshot'] ?? null) ? $snapshot['billing_snapshot'] : [];
        $shipping = is_array($snapshot['shipping_snapshot'] ?? null) ? $snapshot['shipping_snapshot'] : [];

        $payload = [
            'order_id' => $intent->gateway_order_ref,
            'order_amount' => $amount,
            'order_currency' => $intent->currency ?: 'INR',
            'customer_details' => array_filter([
                'customer_id' => 'user_' . $user->id,
                'customer_name' => $billing['full_name'] ?? ($shipping['full_name'] ?? ($user->name ?: 'Customer')),
                'customer_email' => ($snapshot['customer_email'] ?? $user->email) ?: null,
                'customer_phone' => preg_replace('/\D+/', '', (string) ($billing['phone'] ?? ($shipping['phone'] ?? $user->phone))) ?: '9999999999',
            ], fn($value) => $value !== null && $value !== ''),
            'order_meta' => [
                'return_url' => route('cashfree.return') . '?order_id={order_id}',
                'notify_url' => route('cashfree.webhook'),
            ],
            'order_note' => 'NutriBuddy checkout ' . $intent->gateway_order_ref,
            'order_tags' => [
                'intent_uuid' => (string) $intent->uuid,
                'user_id' => (string) $user->id,
            ],
        ];

        $cashfreeOrder = $this->postCashfreeOrder($payload, 'cashfree-intent:' . $intent->gateway_order_ref, $intent->id);

        $intent->forceFill([
            'gateway_session_id' => $cashfreeOrder['payment_session_id'],
        ])->save();

        return [
            'payment_session_id' => $cashfreeOrder['payment_session_id'],
            'cashfree_order' => $cashfreeOrder,
            'mode' => $this->environment(),
        ];
    }

    /** @return array<string, mixed> */
    private function postCashfreeOrder(array $payload, string $idempotencySeed, int $localRefId): array
    {
        $response = $this->client()
            ->withHeaders(['x-idempotency-key' => hash('sha256', $idempotencySeed)])
            ->post($this->baseUrl() . '/orders', $payload);

        if (!$response->successful()) {
            $body = $response->json() ?: $response->body();
            Log::error('Cashfree order creation failed.', [
                'ref_id' => $localRefId,
                'status' => $response->status(),
                'body' => is_array($body) ? $body : ['raw' => (string) $body],
            ]);

            $gatewayMessage = is_array($body) && !empty($body['message'])
                ? $body['message']
                : 'Unable to start Cashfree payment. Please try again.';

            throw new RuntimeException($gatewayMessage);
        }

        $cashfreeOrder = $response->json();
        if (
            !is_array($cashfreeOrder)
            || empty($cashfreeOrder['order_id'])
            || empty($cashfreeOrder['payment_session_id'])
        ) {
            throw new RuntimeException('Cashfree did not return a usable payment session. Please try again.');
        }

        return $cashfreeOrder;
    }

    /**
     * Fetches individual payment attempts for a Cashfree PG order (`GET /pg/orders/{order_id}/payments`).
     *
     * @return list<array<string, mixed>>
     */
    public function fetchOrderPayments(string $cashfreeOrderId): array
    {
        $this->validateConfiguration();
        $response = $this->client()->get($this->baseUrl().'/orders/'.rawurlencode($cashfreeOrderId).'/payments');

        if (! $response->successful()) {
            Log::warning('Unable to fetch Cashfree order payments list.', [
                'order_id' => $cashfreeOrderId,
                'status' => $response->status(),
            ]);

            return [];
        }

        $decoded = $response->json();
        if (is_array($decoded) && array_is_list($decoded)) {
            return $decoded;
        }

        return is_array($decoded['payments'] ?? null) ? $decoded['payments'] : [];
    }

    public function syncIntentStatus(CheckoutIntent $intent, OrderPlacementService $placement, ?array $cashfreeOrder = null): array
    {
        $cashfreeOrder ??= $this->fetchOrder($intent->gateway_order_ref);
        $status = strtoupper((string) ($cashfreeOrder['order_status'] ?? ''));

        if ($status === 'PAID') {
            $gatewayAmount = (int) round((float) ($cashfreeOrder['order_amount'] ?? -1) * 100);
            $localAmount = (int) round((float) $intent->amount * 100);
            $gatewayCurrency = strtoupper((string) ($cashfreeOrder['order_currency'] ?? ''));
            $localCurrency = strtoupper((string) ($intent->currency ?: 'INR'));

            if (
                ($cashfreeOrder['order_id'] ?? null) !== $intent->gateway_order_ref
                || $gatewayAmount !== $localAmount
                || $gatewayCurrency !== $localCurrency
            ) {
                Log::warning('Cashfree payment does not match checkout intent.', [
                    'intent_id' => $intent->id,
                    'cashfree_order_id' => $cashfreeOrder['order_id'] ?? null,
                    'cashfree_currency' => $gatewayCurrency,
                ]);

                return [
                    'status' => 'failed',
                    'intent' => $intent->fresh(),
                    'message' => 'Payment amount or order reference mismatch.',
                ];
            }

            $attempts = $this->fetchOrderPayments($intent->gateway_order_ref);
            $successAttempt = collect($attempts)->first(fn ($p) => is_array($p) && strtoupper((string) ($p['payment_status'] ?? '')) === 'SUCCESS');
            $gatewayPaymentId = is_array($successAttempt) && ! empty($successAttempt['cf_payment_id'])
                ? (string) $successAttempt['cf_payment_id']
                : (isset($cashfreeOrder['cf_order_id']) ? (string) $cashfreeOrder['cf_order_id'] : null);

            $result = $placement->finalizePaidIntent($intent, 'cashfree', [
                'gateway_order_id' => $cashfreeOrder['order_id'] ?? $intent->gateway_order_ref,
                'gateway_payment_id' => $gatewayPaymentId,
                'gateway_payload' => ['verified_order' => $cashfreeOrder, 'payments' => $attempts],
                'notes' => 'Cashfree payment successful',
            ]);

            return $result;
        }

        if (in_array($status, ['EXPIRED', 'TERMINATED', 'TERMINATION_REQUESTED'], true)) {
            $reason = 'Cashfree payment '.strtolower($status).'.';
            if (! in_array($intent->status, ['completed', 'stock_conflict'], true)) {
                $intent->forceFill([
                    'status' => $status === 'EXPIRED' ? 'expired' : 'failed',
                    'failure_reason' => $reason,
                ])->save();
            }

            return [
                'status' => $status === 'EXPIRED' ? 'expired' : 'failed',
                'intent' => $intent->fresh(),
                'message' => $reason,
            ];
        }

        // Order status is ACTIVE: distinguish genuine in-flight PENDING bank/UPI confirmation vs USER_DROPPED / FAILED.
        $attempts = $this->fetchOrderPayments($intent->gateway_order_ref);
        $latestAttempt = collect($attempts)->sortByDesc(fn ($p) => (string) ($p['payment_time'] ?? $p['cf_payment_id'] ?? ''))->first();
        $attemptStatus = is_array($latestAttempt) ? strtoupper((string) ($latestAttempt['payment_status'] ?? '')) : '';

        if ($attemptStatus === 'SUCCESS') {
            $cfPaymentId = ! empty($latestAttempt['cf_payment_id']) ? (string) $latestAttempt['cf_payment_id'] : null;

            return $placement->finalizePaidIntent($intent, 'cashfree', [
                'gateway_order_id' => $cashfreeOrder['order_id'] ?? $intent->gateway_order_ref,
                'gateway_payment_id' => $cfPaymentId,
                'gateway_payload' => ['verified_order' => $cashfreeOrder, 'payments' => $attempts],
                'notes' => 'Cashfree payment successful (recovered via attempt check)',
            ]);
        }

        if (in_array($attemptStatus, ['PENDING', 'FLAGGED'], true)) {
            if (! in_array($intent->status, ['completed', 'stock_conflict'], true)) {
                $intent->forceFill([
                    'status' => 'processing',
                    'failure_reason' => 'Awaiting payment confirmation from bank / UPI provider.',
                ])->save();
            }

            return [
                'status' => 'processing',
                'intent' => $intent->fresh(),
                'message' => 'Your payment is being confirmed by the bank. We will automatically create your order once confirmed.',
            ];
        }

        $reason = is_array($latestAttempt) && ! empty($latestAttempt['error_details']['error_description'] ?? $latestAttempt['payment_message'] ?? null)
            ? (string) ($latestAttempt['error_details']['error_description'] ?? $latestAttempt['payment_message'])
            : 'Payment was cancelled or not completed ('.($attemptStatus ?: ($status ?: 'pending')).').';

        if (! in_array($intent->status, ['completed', 'stock_conflict'], true)) {
            $intent->forceFill([
                'status' => 'failed',
                'failure_reason' => mb_substr($reason, 0, 500),
            ])->save();
        }

        return [
            'status' => 'failed',
            'intent' => $intent->fresh(),
            'message' => $reason,
        ];
    }

    public function createOrder(Order $order): array
    {
        $amount = round((float) $order->grand_total, 2);
        if ($amount <= 0) {
            throw new \InvalidArgumentException('Order amount must be greater than zero.');
        }

        $this->validateConfiguration();

        $payment = $order->payments()->where('provider', 'cashfree')->latest()->first();
        $existingSessionId = $payment?->gateway_payload['payment_session_id'] ?? null;

        if ($existingSessionId) {
            return [
                'payment_session_id' => $existingSessionId,
                'cashfree_order' => $payment->gateway_payload,
                'mode' => $this->environment(),
            ];
        }

        $payload = [
            'order_id' => $order->order_number,
            'order_amount' => $amount,
            'order_currency' => $order->currency ?: 'INR',
            'customer_details' => array_filter([
                'customer_id' => 'user_' . $order->user_id,
                'customer_name' => $order->customer_name ?: 'Customer',
                'customer_email' => $order->customer_email ?: null,
                'customer_phone' => preg_replace('/\D+/', '', (string) $order->customer_phone) ?: '9999999999',
            ], fn($value) => $value !== null && $value !== ''),
            'order_meta' => [
                'return_url' => route('cashfree.return') . '?order_id={order_id}',
                'notify_url' => route('cashfree.webhook'),
            ],
            'order_note' => 'NutriBuddy order ' . $order->order_number,
            'order_tags' => [
                'local_order_id' => (string) $order->id,
                'checkout_token' => (string) $order->checkout_token,
            ],
        ];

        $response = $this->client()
            ->withHeaders(['x-idempotency-key' => hash('sha256', 'cashfree-order:' . $order->order_number)])
            ->post($this->baseUrl() . '/orders', $payload);

        if (!$response->successful()) {
            $body = $response->json() ?: $response->body();
            Log::error('Cashfree order creation failed.', [
                'order_id' => $order->id,
                'status' => $response->status(),
                'body' => is_array($body) ? $body : ['raw' => (string) $body],
            ]);

            $gatewayMessage = is_array($body) && !empty($body['message'])
                ? $body['message']
                : 'Unable to start Cashfree payment. Please try again.';

            throw new RuntimeException($gatewayMessage);
        }

        $cashfreeOrder = $response->json();
        if (
            !is_array($cashfreeOrder)
            || empty($cashfreeOrder['order_id'])
            || empty($cashfreeOrder['payment_session_id'])
        ) {
            throw new RuntimeException('Cashfree did not return a usable payment session. Please try again.');
        }

        $order->payments()->updateOrCreate(
            ['provider' => 'cashfree', 'transaction_type' => 'capture'],
            [
                'status' => 'initiated',
                'currency' => $order->currency ?: 'INR',
                'amount' => $order->grand_total,
                'gateway_order_id' => $cashfreeOrder['order_id'] ?? $order->order_number,
                'gateway_payment_id' => isset($cashfreeOrder['cf_order_id']) ? (string) $cashfreeOrder['cf_order_id'] : null,
                'gateway_payload' => $cashfreeOrder,
                'notes' => 'Cashfree payment initiated',
            ]
        );

        return [
            'payment_session_id' => $cashfreeOrder['payment_session_id'] ?? null,
            'cashfree_order' => $cashfreeOrder,
            'mode' => $this->environment(),
        ];
    }

    public function fetchOrder(string $cashfreeOrderId): array
    {
        $response = $this->client()->get($this->baseUrl() . '/orders/' . urlencode($cashfreeOrderId));

        if (!$response->successful()) {
            throw new RuntimeException('Unable to verify Cashfree order.');
        }

        return $response->json();
    }

    /**
     * Initiates a Cashfree PG refund via POST /pg/orders/{order_id}/refunds (2026-01-01).
     *
     * @return array{ok: bool, retryable: bool, http_status: ?int, http_method: string, endpoint: string, request_payload: array<string, mixed>, response_payload: array<string, mixed>, gateway_refund_id: ?string, merchant_refund_id: string, gateway_status: string, refund_arn: ?string, error_code: ?string, error_message: ?string, duration_ms: int}
     */
    public function createRefund(string $cashfreeOrderId, float $amount, string $merchantRefundId, string $note = ''): array
    {
        $this->validateConfiguration();

        $sanitizedRefundId = substr(preg_replace('/[^A-Za-z0-9]/', '', $merchantRefundId) ?: ('RF' . time()), 0, 40);
        if (strlen($sanitizedRefundId) < 3) {
            $sanitizedRefundId = str_pad($sanitizedRefundId, 3, '0');
        }

        $cleanNote = trim((string) preg_replace('/\s+/', ' ', $note));
        if (strlen($cleanNote) < 3) {
            $cleanNote = 'Customer refund request';
        }
        $cleanNote = substr($cleanNote, 0, 100);
        if (in_array(strtoupper($cleanNote), ['SUCCESS', 'FAILED', 'PENDING', 'ACTIVE'], true)) {
            $cleanNote = 'Order refund: ' . strtolower($cleanNote);
        }

        $endpoint = $this->baseUrl() . '/orders/' . rawurlencode($cashfreeOrderId) . '/refunds';
        $payload = [
            'refund_amount' => round($amount, 2),
            'refund_id' => $sanitizedRefundId,
            'refund_note' => $cleanNote,
            'refund_speed' => 'STANDARD',
        ];

        $startedAt = microtime(true);
        try {
            $response = $this->client()
                ->withHeaders(['x-idempotency-key' => hash('sha256', 'cashfree-refund:' . $sanitizedRefundId)])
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
                'merchant_refund_id' => $sanitizedRefundId,
                'gateway_status' => 'ERROR',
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

        if (!$response->successful()) {
            return [
                'ok' => false,
                'retryable' => $status >= 500 || $status === 429,
                'http_status' => $status,
                'http_method' => 'POST',
                'endpoint' => $endpoint,
                'request_payload' => $payload,
                'response_payload' => $body,
                'gateway_refund_id' => isset($body['cf_refund_id']) ? (string) $body['cf_refund_id'] : null,
                'merchant_refund_id' => (string) ($body['refund_id'] ?? $sanitizedRefundId),
                'gateway_status' => 'FAILED',
                'refund_arn' => $body['refund_arn'] ?? null,
                'error_code' => (string) ($body['code'] ?? $body['type'] ?? 'HTTP_' . $status),
                'error_message' => (string) ($body['message'] ?? $body['status_description'] ?? ('Cashfree refund API returned HTTP ' . $status)),
                'duration_ms' => $durationMs,
            ];
        }

        return [
            'ok' => true,
            'retryable' => false,
            'http_status' => $status,
            'http_method' => 'POST',
            'endpoint' => $endpoint,
            'request_payload' => $payload,
            'response_payload' => $body,
            'gateway_refund_id' => isset($body['cf_refund_id']) ? (string) $body['cf_refund_id'] : null,
            'merchant_refund_id' => (string) ($body['refund_id'] ?? $sanitizedRefundId),
            'gateway_status' => strtoupper((string) ($body['refund_status'] ?? 'PENDING')),
            'refund_arn' => $body['refund_arn'] ?? null,
            'error_code' => null,
            'error_message' => null,
            'duration_ms' => $durationMs,
        ];
    }

    /**
     * Fetches current status of a Cashfree refund via GET /pg/orders/{order_id}/refunds/{refund_id}.
     *
     * @return array{ok: bool, http_status: ?int, http_method: string, endpoint: string, response_payload: array<string, mixed>, gateway_refund_id: ?string, merchant_refund_id: string, gateway_status: string, refund_arn: ?string, status_description: ?string, error_code: ?string, error_message: ?string, duration_ms: int}
     */
    public function fetchRefund(string $cashfreeOrderId, string $merchantRefundId): array
    {
        $this->validateConfiguration();
        $endpoint = $this->baseUrl() . '/orders/' . rawurlencode($cashfreeOrderId) . '/refunds/' . rawurlencode($merchantRefundId);
        $startedAt = microtime(true);

        try {
            $response = $this->client()->get($endpoint);
        } catch (\Throwable $e) {
            return [
                'ok' => false,
                'http_status' => null,
                'http_method' => 'GET',
                'endpoint' => $endpoint,
                'response_payload' => ['exception' => $e->getMessage()],
                'gateway_refund_id' => null,
                'merchant_refund_id' => $merchantRefundId,
                'gateway_status' => 'ERROR',
                'refund_arn' => null,
                'status_description' => null,
                'error_code' => 'CONNECTION_ERROR',
                'error_message' => $e->getMessage(),
                'duration_ms' => (int) round((microtime(true) - $startedAt) * 1000),
            ];
        }

        $durationMs = (int) round((microtime(true) - $startedAt) * 1000);
        $decoded = $response->json();
        $body = is_array($decoded) ? $decoded : ['raw' => (string) $response->body()];
        $status = $response->status();

        if (!$response->successful()) {
            return [
                'ok' => false,
                'http_status' => $status,
                'http_method' => 'GET',
                'endpoint' => $endpoint,
                'response_payload' => $body,
                'gateway_refund_id' => null,
                'merchant_refund_id' => $merchantRefundId,
                'gateway_status' => 'ERROR',
                'refund_arn' => null,
                'status_description' => null,
                'error_code' => (string) ($body['code'] ?? $body['type'] ?? 'HTTP_' . $status),
                'error_message' => (string) ($body['message'] ?? ('Unable to fetch Cashfree refund status (HTTP ' . $status . ')')),
                'duration_ms' => $durationMs,
            ];
        }

        return [
            'ok' => true,
            'http_status' => $status,
            'http_method' => 'GET',
            'endpoint' => $endpoint,
            'response_payload' => $body,
            'gateway_refund_id' => isset($body['cf_refund_id']) ? (string) $body['cf_refund_id'] : null,
            'merchant_refund_id' => (string) ($body['refund_id'] ?? $merchantRefundId),
            'gateway_status' => strtoupper((string) ($body['refund_status'] ?? 'PENDING')),
            'refund_arn' => $body['refund_arn'] ?? null,
            'status_description' => $body['status_description'] ?? null,
            'error_code' => null,
            'error_message' => null,
            'duration_ms' => $durationMs,
        ];
    }

    public function syncOrderStatus(Order $order, ?array $cashfreeOrder = null): Order
    {
        $cashfreeOrder ??= $this->fetchOrder($order->order_number);

        if ($order->payment_status === 'paid') {
            return $order->refresh();
        }

        $status = strtoupper((string) ($cashfreeOrder['order_status'] ?? ''));

        $payment = $order->payments()->where('provider', 'cashfree')->latest()->first();

        if ($status === 'PAID') {
            $gatewayAmount = (int) round((float) ($cashfreeOrder['order_amount'] ?? -1) * 100);
            $localAmount = (int) round((float) $order->grand_total * 100);
            $gatewayCurrency = strtoupper((string) ($cashfreeOrder['order_currency'] ?? ''));
            $localCurrency = strtoupper((string) ($order->currency ?: 'INR'));

            if (
                ($cashfreeOrder['order_id'] ?? null) !== $order->order_number
                || $gatewayAmount !== $localAmount
                || $gatewayCurrency !== $localCurrency
            ) {
                Log::warning('Cashfree payment does not match the local order.', [
                    'order_id' => $order->id,
                    'cashfree_order_id' => $cashfreeOrder['order_id'] ?? null,
                    'cashfree_currency' => $gatewayCurrency,
                ]);

                return $order->refresh();
            }

            $syncOutcome = DB::transaction(function () use ($order, $cashfreeOrder): array {
                $lockedOrder = Order::query()->whereKey($order->id)->lockForUpdate()->firstOrFail();
                $lockedPayment = $lockedOrder->payments()->where('provider', 'cashfree')->latest()->first();

                $previousStatus = $lockedOrder->status;
                $previousFulfillmentStatus = $lockedOrder->fulfillment_status;
                $previousPaymentStatus = $lockedOrder->payment_status;
                $paymentPayload = $lockedPayment?->gateway_payload ?? [];
                $aiSensyAlreadySent = ! empty($paymentPayload['aisensy_order_paid_sent_at']);

                if ($previousPaymentStatus === 'paid' && ! in_array($previousStatus, ['pending'], true)) {
                    return [
                        'order' => $lockedOrder,
                        'payment' => $lockedPayment,
                        'wasUnpaid' => false,
                        'aiSensyAlreadySent' => $aiSensyAlreadySent,
                    ];
                }

                $lockedOrder->forceFill([
                    'status' => in_array($previousStatus, ['pending'], true) ? 'confirmed' : $previousStatus,
                    'payment_status' => 'paid',
                    'payment_method' => 'cashfree',
                ])->save();

                if ($lockedPayment) {
                    $lockedPayment->forceFill([
                        'status' => 'success',
                        'gateway_payload' => array_merge($paymentPayload, ['verified_order' => $cashfreeOrder]),
                        'paid_at' => $lockedPayment->paid_at ?: now(),
                        'notes' => 'Cashfree payment successful',
                    ])->save();
                }

                if ($previousStatus !== $lockedOrder->status) {
                    $lockedOrder->statusHistories()->create([
                        'from_status' => $previousStatus,
                        'to_status' => $lockedOrder->status,
                        'from_fulfillment_status' => $previousFulfillmentStatus,
                        'to_fulfillment_status' => $lockedOrder->fulfillment_status,
                        'updated_by' => $lockedOrder->user_id,
                        'note' => 'Cashfree payment confirmed.',
                    ]);
                }

                return [
                    'order' => $lockedOrder->fresh(),
                    'payment' => $lockedPayment?->fresh(),
                    'wasUnpaid' => $previousPaymentStatus !== 'paid',
                    'aiSensyAlreadySent' => $aiSensyAlreadySent,
                ];
            });

            if ($syncOutcome['wasUnpaid']) {
                event(new \App\Events\OrderPaid($syncOutcome['order']));
            }

            return $syncOutcome['order']->refresh();
        }

        if (in_array($status, ['EXPIRED', 'TERMINATED', 'TERMINATION_REQUESTED'], true)) {
            DB::transaction(function () use ($order, $cashfreeOrder, $status): void {
                $lockedOrder = Order::query()->whereKey($order->id)->lockForUpdate()->firstOrFail();
                if ($lockedOrder->payment_status === 'paid') {
                    return;
                }

                $previousStatus = $lockedOrder->status;
                $previousFulfillmentStatus = $lockedOrder->fulfillment_status;
                $nextStatus = $previousStatus === 'pending' ? 'cancelled' : $previousStatus;

                $lockedOrder->forceFill([
                    'status' => $nextStatus,
                    'payment_status' => 'failed',
                ])->save();

                $lockedPayment = $lockedOrder->payments()->where('provider', 'cashfree')->latest()->first();
                if ($lockedPayment) {
                    $lockedPayment->forceFill([
                        'status' => 'failed',
                        'gateway_payload' => array_merge($lockedPayment->gateway_payload ?? [], ['verified_order' => $cashfreeOrder]),
                        'notes' => 'Cashfree payment ' . strtolower($status),
                    ])->save();
                }

                if ($previousStatus !== $lockedOrder->status) {
                    $lockedOrder->statusHistories()->create([
                        'from_status' => $previousStatus,
                        'to_status' => $lockedOrder->status,
                        'from_fulfillment_status' => $previousFulfillmentStatus,
                        'to_fulfillment_status' => $lockedOrder->fulfillment_status,
                        'updated_by' => $lockedOrder->user_id,
                        'note' => 'Order automatically cancelled because Cashfree payment ' . strtolower($status) . '.',
                    ]);
                }
            });
        }

        return $order->refresh();
    }

    public function webhookTimestampIsValid(?string $timestamp, int $toleranceSeconds = 300): bool
    {
        if (!$timestamp || !is_numeric($timestamp)) {
            return false;
        }

        $numeric = (float) $timestamp;
        // Cashfree sends milliseconds (13 digits) on newer API versions and seconds (10 digits) on older ones.
        $epochSeconds = $numeric > 9999999999 ? (int) floor($numeric / 1000) : (int) $numeric;

        if ($epochSeconds <= 0) {
            return false;
        }

        return abs(time() - $epochSeconds) <= $toleranceSeconds;
    }

    public function webhookSignatureIsValid(string $rawBody, ?string $signature, ?string $timestamp): bool
    {
        if (!$signature || !$timestamp) {
            return false;
        }

        $expected = base64_encode(hash_hmac('sha256', $timestamp . $rawBody, $this->secretKey(), true));

        return hash_equals($expected, $signature);
    }

    private function client(): PendingRequest
    {
        return Http::acceptJson()
            ->asJson()
            ->withOptions(['proxy' => '', 'verify' => !app()->environment(['local', 'testing']),])
            ->withHeaders([
                'x-client-id' => $this->appId(),
                'x-client-secret' => $this->secretKey(),
                'x-api-version' => (string) config('services.cashfree.api_version', '2026-01-01'),
            ])
            ->timeout(20);
    }

    public static function resolveEnvironment(): string
    {
        $configEnv = (string) config('services.cashfree.env', '');
        if (in_array(strtolower(trim($configEnv)), ['production', 'sandbox'], true)) {
            return strtolower(trim($configEnv));
        }

        try {
            $dbEnv = \App\Models\Setting::get('cashfree_env');
            if (is_string($dbEnv) && in_array(strtolower(trim($dbEnv)), ['production', 'sandbox'], true)) {
                return strtolower(trim($dbEnv));
            }
        } catch (\Throwable) {
            // DB not ready or during early boot
        }

        $appId = (string) config('services.cashfree.app_id', '');
        if ($appId !== '') {
            if (stripos($appId, 'TEST') === 0) {
                return 'sandbox';
            }
            if (stripos($appId, 'CF') === 0) {
                return 'production';
            }
        }

        return 'sandbox';
    }

    public function environment(): string
    {
        return self::resolveEnvironment();
    }

    public static function resolveBaseUrl(): string
    {
        return self::resolveEnvironment() === 'production'
            ? 'https://api.cashfree.com/pg'
            : 'https://sandbox.cashfree.com/pg';
    }

    private function baseUrl(): string
    {
        return self::resolveBaseUrl();
    }

    private function appId(): string
    {
        $appId = (string) config('services.cashfree.app_id');
        if ($appId === '') {
            throw new RuntimeException('Cashfree app id is not configured.');
        }

        return $appId;
    }

    public static function bootCheck(): void
    {
        $appId = (string) config('services.cashfree.app_id');
        $secretKey = (string) config('services.cashfree.secret_key');
        $env = self::resolveEnvironment();
        $baseUrl = self::resolveBaseUrl();

        if (empty($appId)) {
            throw new RuntimeException('Cashfree configuration error: CASHFREE_APP_ID is missing.');
        }

        if (empty($secretKey)) {
            throw new RuntimeException('Cashfree configuration error: CASHFREE_SECRET_KEY is missing.');
        }

        if (str_starts_with($secretKey, 'cfsk_ma_test_') && $env === 'production') {
            throw new RuntimeException('Cashfree configuration mismatch: Sandbox test secret key (cfsk_ma_test_...) cannot be used with production base URL (' . $baseUrl . ').');
        }

        if (str_starts_with($secretKey, 'cfsk_ma_prod_') && $env === 'sandbox') {
            throw new RuntimeException('Cashfree configuration mismatch: Production secret key (cfsk_ma_prod_...) cannot be used with sandbox base URL (' . $baseUrl . ').');
        }

    }

    public function hasCredentials(): bool
    {
        return filled(config('services.cashfree.app_id'))
            && filled(config('services.cashfree.secret_key'));
    }

    public function validateConfiguration(): void
    {
        self::bootCheck();
    }

    private function secretKey(): string
    {
        $secretKey = (string) config('services.cashfree.secret_key');
        if ($secretKey === '') {
            throw new RuntimeException('Cashfree secret key is not configured.');
        }

        return $secretKey;
    }
}
