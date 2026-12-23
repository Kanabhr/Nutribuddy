<?php

namespace App\Services\Payments;

use App\Jobs\ProcessGatewayRefundJob;
use App\Jobs\SendLifecycleWhatsAppJob;
use App\Mail\OrderStockConflictRefundMail;
use App\Mail\ReturnStatusUpdatedMail;
use App\Models\CheckoutIntent;
use App\Models\Order;
use App\Models\OrderReturn;
use App\Models\OrderReturnHistory;
use App\Models\Payment;
use App\Models\RefundApiLog;
use App\Models\User;
use App\Services\Ecommerce\OrderReturnService;
use App\Services\Loyalty\CoinLedgerService;
use App\Support\OrderFlow;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use RuntimeException;

/**
 * Coordinates asynchronous Cashfree & Razorpay refund execution, webhooks, reconciliation, and API logging.
 */
class RefundProcessingService
{
    public function __construct(
        private readonly CashfreePaymentService $cashfree,
        private readonly RazorpayPaymentService $razorpay,
    ) {}

    public function generateMerchantRefundId(int $orderId, ?int $returnId = null): string
    {
        $prefix = 'RF'.$orderId.($returnId ? 'R'.$returnId : 'O');
        $suffix = strtoupper(Str::random(6));

        return substr(preg_replace('/[^A-Za-z0-9]/', '', $prefix.$suffix) ?: ('RF'.time()), 0, 40);
    }

    /**
     * Queues gateway refund (or sets manual COD tracking) when an OrderReturn enters `refund_processed`.
     *
     * @return array{queued: bool, mode: string, payment?: Payment}
     */
    public function initiateForReturn(OrderReturn $orderReturn, int $adminId, ?string $note = null): array
    {
        $paymentToDispatch = null;
        $mode = 'cod';

        DB::transaction(function () use ($orderReturn, $adminId, $note, &$paymentToDispatch, &$mode): void {
            $lockedReturn = OrderReturn::query()->whereKey($orderReturn->id)->lockForUpdate()->firstOrFail();
            $order = Order::query()->whereKey($lockedReturn->order_id)->with('payments')->lockForUpdate()->firstOrFail();

            $provider = strtolower((string) $order->payment_method);
            $actorName = User::query()->whereKey($adminId)->value('name') ?: "Admin #{$adminId}";

            if (! in_array($provider, ['cashfree', 'razorpay'], true)) {
                $mode = $provider ?: 'cod';
                $lockedReturn->forceFill([
                    'gateway_refund_status' => $mode === 'cod' ? 'manual_cod' : 'manual',
                    'refund_initiated_at' => $lockedReturn->refund_initiated_at ?? now(),
                    'refund_initiated_by' => $lockedReturn->refund_initiated_by ?? $adminId,
                    'refund_failure_reason' => null,
                ])->save();

                // Nothing is queued for a manual refund: with a reference on file the money has already been sent.
                $reference = trim((string) $lockedReturn->refund_arn);
                $summary = $reference !== ''
                    ? 'Refund transferred manually. Payment reference: '.$reference.'.'
                    : 'COD / manual refund marked as Refund Processed. Transfer to customer payout details and mark Refund Completed.';

                OrderReturnHistory::create([
                    'order_return_id' => $lockedReturn->id,
                    'from_status' => $lockedReturn->status,
                    'to_status' => $lockedReturn->status,
                    'event_type' => $reference !== '' ? 'refund_transferred' : 'refund_queued',
                    'actor_type' => 'admin',
                    'actor_id' => $adminId,
                    'actor_name' => $actorName,
                    'remark' => $reference !== '' ? trim(($note ? $note."\n" : '').$summary) : ($note ?: $summary),
                    'metadata' => ['provider' => $mode, 'refund_amount' => (float) $lockedReturn->refund_amount, 'refund_reference' => $reference ?: null],
                ]);

                return;
            }

            $mode = $provider;
            $existingActive = Payment::query()
                ->where('order_return_id', $lockedReturn->id)
                ->where('transaction_type', 'refund')
                ->whereIn('status', ['initiated', 'processing', 'refunded'])
                ->lockForUpdate()
                ->first();

            if ($existingActive) {
                if ($existingActive->status === 'initiated') {
                    $paymentToDispatch = $existingActive;
                }

                return;
            }

            $refundAmount = round((float) $lockedReturn->refund_amount, 2);
            if ($refundAmount <= 0) {
                throw ValidationException::withMessages([
                    'refund_amount' => ['Refund amount must be greater than zero to process a gateway refund.'],
                ]);
            }

            $returnedItemsCap = OrderReturnService::returnedItemsCapForReturn($lockedReturn);
            if ($refundAmount > ($returnedItemsCap + 0.01) && ! OrderReturnService::hasApprovedRefundOverride($lockedReturn)) {
                throw ValidationException::withMessages([
                    'refund_amount' => ['Refund amount (INR '.number_format($refundAmount, 2).') exceeds returned items value (INR '.number_format($returnedItemsCap, 2).') without second-admin override approval.'],
                ]);
            }

            $receivedAmount = OrderReturnService::receivedAmountForOrder($order);
            $otherRefunds = (float) Payment::query()
                ->where('order_id', $order->id)
                ->where('transaction_type', 'refund')
                ->where(function ($q) use ($lockedReturn): void {
                    $q->whereNull('order_return_id')->orWhere('order_return_id', '!=', $lockedReturn->id);
                })
                ->whereIn('status', ['initiated', 'processing', 'refunded', 'success', 'paid'])
                ->sum('amount');

            if ($refundAmount > ($receivedAmount - $otherRefunds + 0.01)) {
                throw ValidationException::withMessages([
                    'refund_amount' => ['Refund amount (INR '.number_format($refundAmount, 2).') exceeds remaining refundable order total (INR '.number_format(max(0, $receivedAmount - $otherRefunds), 2).').'],
                ]);
            }

            $merchantRefundId = $this->generateMerchantRefundId($order->id, $lockedReturn->id);
            $capturePayment = $this->resolveCapturePayment($order, $provider);

            $payment = Payment::create([
                'order_id' => $order->id,
                'order_return_id' => $lockedReturn->id,
                'provider' => $provider,
                'transaction_type' => 'refund',
                'status' => 'initiated',
                'currency' => $order->currency ?: 'INR',
                'amount' => $refundAmount,
                'gateway_order_id' => $capturePayment?->gateway_order_id ?: $order->order_number,
                'gateway_payment_id' => $capturePayment?->gateway_payment_id,
                'merchant_refund_id' => $merchantRefundId,
                'initiated_by' => $adminId,
                'notes' => 'Async refund queued for return #'.$lockedReturn->return_number,
            ]);

            $lockedReturn->forceFill([
                'gateway_refund_status' => 'queued',
                'merchant_refund_id' => $merchantRefundId,
                'refund_initiated_at' => $lockedReturn->refund_initiated_at ?? now(),
                'refund_initiated_by' => $lockedReturn->refund_initiated_by ?? $adminId,
                'refund_failure_reason' => null,
            ])->save();

            OrderReturnHistory::create([
                'order_return_id' => $lockedReturn->id,
                'from_status' => $lockedReturn->status,
                'to_status' => $lockedReturn->status,
                'event_type' => 'refund_queued',
                'actor_type' => 'admin',
                'actor_id' => $adminId,
                'actor_name' => $actorName,
                'remark' => $note ?: ('Queued async '.ucfirst($provider).' refund for INR '.number_format($refundAmount, 2).'.'),
                'metadata' => [
                    'provider' => $provider,
                    'refund_amount' => $refundAmount,
                    'merchant_refund_id' => $merchantRefundId,
                    'payment_id' => $payment->id,
                ],
            ]);

            RefundApiLog::create([
                'order_id' => $order->id,
                'order_return_id' => $lockedReturn->id,
                'payment_id' => $payment->id,
                'provider' => $provider,
                'direction' => 'outbound_api',
                'action' => 'create_refund',
                'gateway_order_id' => $payment->gateway_order_id,
                'gateway_payment_id' => $payment->gateway_payment_id,
                'merchant_refund_id' => $merchantRefundId,
                'amount' => $refundAmount,
                'currency' => $order->currency ?: 'INR',
                'status' => 'queued',
                'request_payload' => [
                    'order_number' => $order->order_number,
                    'return_number' => $lockedReturn->return_number,
                    'refund_amount' => $refundAmount,
                    'merchant_refund_id' => $merchantRefundId,
                ],
                'initiated_by' => $adminId,
            ]);

            $paymentToDispatch = $payment;
        });

        if ($paymentToDispatch) {
            ProcessGatewayRefundJob::dispatch($paymentToDispatch->id, $adminId);

            return ['queued' => true, 'mode' => $mode, 'payment' => $paymentToDispatch];
        }

        return ['queued' => false, 'mode' => $mode];
    }

    /**
     * Automatically queues a full Cashfree/Razorpay refund when an online payment was captured
     * for a CheckoutIntent whose stock depleted concurrently (`stock_conflict`).
     *
     * @param  array<string, mixed>  $gatewayData
     * @return array{queued: bool, payment?: Payment}
     */
    public function initiateForStockConflictIntent(CheckoutIntent $intent, string $provider, array $gatewayData = []): array
    {
        $provider = strtolower(trim($provider));
        if (! in_array($provider, ['cashfree', 'razorpay'], true)) {
            return ['queued' => false];
        }

        $paymentToDispatch = null;

        DB::transaction(function () use ($intent, $provider, $gatewayData, &$paymentToDispatch): void {
            $lockedIntent = CheckoutIntent::query()->whereKey($intent->id)->lockForUpdate()->first();
            if (! $lockedIntent || $lockedIntent->status !== 'stock_conflict') {
                return;
            }

            $existing = Payment::query()
                ->where('checkout_intent_id', $lockedIntent->id)
                ->where('transaction_type', 'refund')
                ->whereIn('status', ['initiated', 'processing', 'refunded'])
                ->lockForUpdate()
                ->first();

            if ($existing) {
                if ($existing->status === 'initiated') {
                    $paymentToDispatch = $existing;
                }

                return;
            }

            $merchantRefundId = substr('RFCI'.$lockedIntent->id.strtoupper(Str::random(6)), 0, 40);
            $gatewayOrderId = (string) ($gatewayData['gateway_order_id']
                ?: ($provider === 'razorpay' ? $lockedIntent->razorpay_order_id : $lockedIntent->gateway_order_ref));
            $gatewayPaymentId = ! empty($gatewayData['gateway_payment_id']) ? (string) $gatewayData['gateway_payment_id'] : null;

            $payment = Payment::create([
                'order_id' => null,
                'order_return_id' => null,
                'checkout_intent_id' => $lockedIntent->id,
                'provider' => $provider,
                'transaction_type' => 'refund',
                'status' => 'initiated',
                'currency' => $lockedIntent->currency ?: 'INR',
                'amount' => round((float) $lockedIntent->amount, 2),
                'gateway_order_id' => $gatewayOrderId ?: $lockedIntent->gateway_order_ref,
                'gateway_payment_id' => $gatewayPaymentId,
                'merchant_refund_id' => $merchantRefundId,
                'initiated_by' => $lockedIntent->user_id,
                'notes' => 'Auto-refund queued due to stock_conflict during online capture.',
            ]);

            RefundApiLog::create([
                'order_id' => null,
                'order_return_id' => null,
                'payment_id' => $payment->id,
                'provider' => $provider,
                'direction' => 'outbound_api',
                'action' => 'create_refund',
                'gateway_order_id' => $payment->gateway_order_id,
                'gateway_payment_id' => $gatewayPaymentId,
                'merchant_refund_id' => $merchantRefundId,
                'amount' => $payment->amount,
                'currency' => $payment->currency,
                'status' => 'queued',
                'request_payload' => [
                    'checkout_intent_uuid' => $lockedIntent->uuid,
                    'gateway_order_ref' => $lockedIntent->gateway_order_ref,
                    'refund_amount' => (float) $payment->amount,
                    'merchant_refund_id' => $merchantRefundId,
                    'reason' => 'stock_conflict_auto_refund',
                ],
                'initiated_by' => $lockedIntent->user_id,
            ]);

            $paymentToDispatch = $payment;
        });

        if ($paymentToDispatch) {
            ProcessGatewayRefundJob::dispatch($paymentToDispatch->id, $intent->user_id);

            $intent->loadMissing('user');
            if ($intent->user?->email) {
                Mail::to($intent->user->email)->queue(new OrderStockConflictRefundMail($intent, $paymentToDispatch));
            }
            if ($intent->user?->phone) {
                SendLifecycleWhatsAppJob::dispatch(
                    event: 'order_stock_conflict_refund',
                    entityType: 'checkout_intent',
                    entityId: $intent->id,
                    phone: $intent->user->phone,
                    customerName: $intent->user->name,
                    values: [
                        'customer_name' => $intent->user->name ?: 'Customer',
                        'reference_number' => (string) ($intent->gateway_order_ref ?: $intent->uuid),
                        'refund_amount' => 'Rs. '.number_format((float) $paymentToDispatch->amount, 2),
                    ],
                );
            }

            return ['queued' => true, 'payment' => $paymentToDispatch];
        }

        return ['queued' => false];
    }

    /**
     * Initiates a full (or remaining) async refund directly on a paid cancelled/returned online order.
     *
     * @return array{queued: bool, mode: string, payment?: Payment, message: string}
     */
    public function initiateForOrder(Order $order, int $adminId, ?string $note = null, ?float $amount = null): array
    {
        $paymentToDispatch = null;
        $mode = strtolower((string) $order->payment_method);

        $message = DB::transaction(function () use ($order, $adminId, $note, $amount, &$paymentToDispatch, &$mode): string {
            $lockedOrder = Order::query()->whereKey($order->id)->with('payments')->lockForUpdate()->firstOrFail();
            $provider = strtolower((string) $lockedOrder->payment_method);
            $mode = $provider;

            if (! in_array($lockedOrder->payment_status, ['paid', 'partially_refunded'], true)) {
                throw ValidationException::withMessages([
                    'refund' => ['Only paid orders can be refunded.'],
                ]);
            }

            if (! in_array($provider, ['cashfree', 'razorpay'], true)) {
                throw ValidationException::withMessages([
                    'refund' => ['Direct gateway refund is available only for Cashfree and Razorpay orders.'],
                ]);
            }

            if ($blockReason = OrderReturnService::directRefundBlockReason($lockedOrder)) {
                throw ValidationException::withMessages(['refund' => [$blockReason]]);
            }

            $existingInFlight = Payment::query()
                ->where('order_id', $lockedOrder->id)
                ->where('transaction_type', 'refund')
                ->whereNull('order_return_id')
                ->whereIn('status', ['initiated', 'processing'])
                ->lockForUpdate()
                ->first();

            if ($existingInFlight) {
                throw ValidationException::withMessages([
                    'refund' => ['An asynchronous refund is already in progress for this order ('.$existingInFlight->merchant_refund_id.').'],
                ]);
            }

            $receivedAmount = OrderReturnService::receivedAmountForOrder($lockedOrder);
            $alreadyAllocated = OrderReturnService::allocatedRefundAmountForOrder($lockedOrder);
            $remaining = round(max(0.0, $receivedAmount - $alreadyAllocated), 2);

            $refundAmount = $amount !== null ? round($amount, 2) : $remaining;
            if ($refundAmount <= 0 || $refundAmount > ($remaining + 0.01)) {
                throw ValidationException::withMessages([
                    'refund' => ['Refundable balance remaining on this order is INR '.number_format($remaining, 2).'.'],
                ]);
            }

            // Ensure earned/redeemed coins & coupon usage are reversed before firing refund API.
            $ratio = $receivedAmount > 0 ? min(1.0, $refundAmount / $receivedAmount) : 1.0;
            $reversal = app(CoinLedgerService::class)->reverseBenefitsForOrder(
                $lockedOrder,
                $ratio,
                true,
                true,
                'order refund processed'
            );

            $merchantRefundId = $this->generateMerchantRefundId($lockedOrder->id, null);
            $capturePayment = $this->resolveCapturePayment($lockedOrder, $provider);

            $payment = Payment::create([
                'order_id' => $lockedOrder->id,
                'order_return_id' => null,
                'provider' => $provider,
                'transaction_type' => 'refund',
                'status' => 'initiated',
                'currency' => $lockedOrder->currency ?: 'INR',
                'amount' => $refundAmount,
                'gateway_order_id' => $capturePayment?->gateway_order_id ?: $lockedOrder->order_number,
                'gateway_payment_id' => $capturePayment?->gateway_payment_id,
                'merchant_refund_id' => $merchantRefundId,
                'initiated_by' => $adminId,
                'notes' => 'Async order refund queued by admin',
            ]);

            $reversalParts = [];
            if ($reversal['cancelled_pending'] > 0) {
                $reversalParts[] = "cancelled {$reversal['cancelled_pending']} pending coins";
            }
            if ($reversal['clawed_back_available'] > 0) {
                $reversalParts[] = "clawed back {$reversal['clawed_back_available']} unlocked coins";
            }
            if ($reversal['refunded_redeemed'] > 0) {
                $reversalParts[] = "refunded {$reversal['refunded_redeemed']} redeemed coins";
            }
            if ($reversal['coupons_released'] > 0) {
                $reversalParts[] = 'released coupon usage';
            }

            $historyNote = 'Marked Refund Processed for INR '.number_format($refundAmount, 2).' via '.ucfirst($provider).' (async).';
            if ($reversalParts !== []) {
                $historyNote .= ' Benefits reversed: '.implode(', ', $reversalParts).'.';
            }
            if ($note) {
                $historyNote .= ' Remark: '.trim($note);
            }

            $lockedOrder->statusHistories()->create([
                'from_status' => $lockedOrder->status,
                'to_status' => $lockedOrder->status,
                'from_fulfillment_status' => $lockedOrder->fulfillment_status,
                'to_fulfillment_status' => $lockedOrder->fulfillment_status,
                'updated_by' => $adminId,
                'note' => $historyNote,
            ]);

            RefundApiLog::create([
                'order_id' => $lockedOrder->id,
                'order_return_id' => null,
                'payment_id' => $payment->id,
                'provider' => $provider,
                'direction' => 'outbound_api',
                'action' => 'create_refund',
                'gateway_order_id' => $payment->gateway_order_id,
                'gateway_payment_id' => $payment->gateway_payment_id,
                'merchant_refund_id' => $merchantRefundId,
                'amount' => $refundAmount,
                'currency' => $lockedOrder->currency ?: 'INR',
                'status' => 'queued',
                'request_payload' => [
                    'order_number' => $lockedOrder->order_number,
                    'refund_amount' => $refundAmount,
                    'merchant_refund_id' => $merchantRefundId,
                ],
                'initiated_by' => $adminId,
            ]);

            $paymentToDispatch = $payment;

            return 'Refund Processed: '.ucfirst($provider).' refund of INR '.number_format($refundAmount, 2).' queued asynchronously.';
        });

        if ($paymentToDispatch) {
            ProcessGatewayRefundJob::dispatch($paymentToDispatch->id, $adminId);
        }

        return [
            'queued' => $paymentToDispatch !== null,
            'mode' => $mode,
            'payment' => $paymentToDispatch,
            'message' => $message,
        ];
    }

    /**
     * Retries a failed refund payment by creating a fresh attempt or re-dispatching the queued job.
     */
    public function retryRefundPayment(Payment $refundPayment, int $adminId): Payment
    {
        $paymentToDispatch = DB::transaction(function () use ($refundPayment, $adminId): Payment {
            $locked = Payment::query()->whereKey($refundPayment->id)->lockForUpdate()->firstOrFail();
            if ($locked->transaction_type !== 'refund' || ! in_array($locked->provider, ['cashfree', 'razorpay'], true)) {
                throw ValidationException::withMessages(['refund' => ['This payment record cannot be retried as a gateway refund.']]);
            }

            if ($locked->status === 'refunded' || $locked->status === 'processing') {
                throw ValidationException::withMessages(['refund' => ['Refund is already '.$locked->status.'. Use Sync Status instead.']]);
            }

            // A refund that failed before the cap existed must not be re-sent above it.
            if ($locked->orderReturn) {
                $cap = OrderReturnService::returnedItemsCapForReturn($locked->orderReturn);
                $approved = OrderReturnService::hasApprovedRefundOverride($locked->orderReturn)
                    && (float) $locked->amount <= (float) $locked->orderReturn->refund_override_amount + 0.01;
                if ((float) $locked->amount > $cap + 0.01 && ! $approved) {
                    throw ValidationException::withMessages(['refund' => ['This refund (INR '.number_format((float) $locked->amount, 2).') is above the returned items value (INR '.number_format($cap, 2).'). Save the correct amount on the return to send a new refund.']]);
                }
            }

            $newMerchantRefundId = $this->generateMerchantRefundId((int) $locked->order_id, $locked->order_return_id);
            $actorName = User::query()->whereKey($adminId)->value('name') ?: "Admin #{$adminId}";

            $locked->forceFill([
                'status' => 'initiated',
                'merchant_refund_id' => $newMerchantRefundId,
                'gateway_refund_id' => null,
                'failure_reason' => null,
                'initiated_by' => $adminId,
                'notes' => 'Refund retried by '.$actorName,
            ])->save();

            if ($locked->orderReturn) {
                $locked->orderReturn->forceFill([
                    'gateway_refund_status' => 'queued',
                    'merchant_refund_id' => $newMerchantRefundId,
                    'gateway_refund_id' => null,
                    'refund_failure_reason' => null,
                ])->save();

                OrderReturnHistory::create([
                    'order_return_id' => $locked->order_return_id,
                    'from_status' => $locked->orderReturn->status,
                    'to_status' => $locked->orderReturn->status,
                    'event_type' => 'manual_retry',
                    'actor_type' => 'admin',
                    'actor_id' => $adminId,
                    'actor_name' => $actorName,
                    'remark' => 'Admin manually retried gateway refund API.',
                    'metadata' => ['merchant_refund_id' => $newMerchantRefundId, 'payment_id' => $locked->id],
                ]);
            }

            return $locked->fresh();
        });

        ProcessGatewayRefundJob::dispatch($paymentToDispatch->id, $adminId);

        return $paymentToDispatch;
    }

    /**
     * Executes the outbound HTTP refund API call inside the queue job.
     */
    public function executeGatewayRefund(int $refundPaymentId, ?int $actorId = null): void
    {
        $refundPayment = Payment::query()->with(['order.payments', 'orderReturn'])->find($refundPaymentId);
        if (! $refundPayment || $refundPayment->transaction_type !== 'refund') {
            return;
        }

        if (in_array($refundPayment->status, ['processing', 'refunded'], true)) {
            return;
        }

        $order = $refundPayment->order;
        $orderReturn = $refundPayment->orderReturn;
        $checkoutIntent = $refundPayment->checkoutIntent;
        if (! $order && ! $checkoutIntent) {
            return;
        }

        $provider = strtolower((string) $refundPayment->provider);
        $capturePayment = $order ? $this->resolveCapturePayment($order, $provider) : null;
        $gatewayOrderId = $refundPayment->gateway_order_id
            ?: $capturePayment?->gateway_order_id
            ?: $order?->order_number
            ?: ($provider === 'razorpay' ? $checkoutIntent?->razorpay_order_id : $checkoutIntent?->gateway_order_ref);
        $gatewayPaymentId = $refundPayment->gateway_payment_id ?: $capturePayment?->gateway_payment_id;
        $merchantRefundId = $refundPayment->merchant_refund_id
            ?: ($order ? $this->generateMerchantRefundId($order->id, $orderReturn?->id) : substr('RFCI'.($checkoutIntent?->id ?? $refundPayment->id).strtoupper(Str::random(6)), 0, 40));

        if ($provider === 'razorpay' && empty($gatewayPaymentId)) {
            $resolvedId = $gatewayOrderId ? $this->razorpay->resolveCapturedPaymentId($gatewayOrderId) : null;
            if ($resolvedId) {
                $gatewayPaymentId = $resolvedId;
                $refundPayment->forceFill(['gateway_payment_id' => $resolvedId])->save();
            } else {
                $msg = 'Missing Razorpay payment ID (`pay_...`) on capture record. Cannot invoke Razorpay refund API.';
                RefundApiLog::create([
                    'order_id' => $order?->id,
                    'order_return_id' => $orderReturn?->id,
                    'payment_id' => $refundPayment->id,
                    'provider' => 'razorpay',
                    'direction' => 'outbound_api',
                    'action' => 'create_refund',
                    'gateway_order_id' => $gatewayOrderId,
                    'merchant_refund_id' => $merchantRefundId,
                    'amount' => $refundPayment->amount,
                    'currency' => $refundPayment->currency ?: 'INR',
                    'status' => 'failed',
                    'error_code' => 'MISSING_GATEWAY_PAYMENT_ID',
                    'error_message' => $msg,
                    'initiated_by' => $actorId ?? $refundPayment->initiated_by,
                ]);
                $this->markRefundFailed($refundPayment, $msg, 'system', 'Queue Worker');

                return;
            }
        }

        try {
            if ($provider === 'cashfree') {
                $note = $orderReturn
                    ? "Refund for return #{$orderReturn->return_number}"
                    : ($order ? "Refund for order #{$order->order_number}" : "Stock-conflict refund for checkout #{$checkoutIntent?->gateway_order_ref}");
                $res = $this->cashfree->createRefund(
                    (string) $gatewayOrderId,
                    (float) $refundPayment->amount,
                    $merchantRefundId,
                    $note
                );
            } else {
                $res = $this->razorpay->createRefund(
                    (string) $gatewayPaymentId,
                    (float) $refundPayment->amount,
                    $merchantRefundId,
                    array_filter([
                        'order_number' => $order ? (string) $order->order_number : (string) ($checkoutIntent?->gateway_order_ref ?? ''),
                        'return_number' => $orderReturn ? (string) $orderReturn->return_number : '',
                        'reason' => $orderReturn ? substr((string) $orderReturn->reason, 0, 120) : ($checkoutIntent ? 'Stock conflict auto-refund' : 'Order refund'),
                    ])
                );
            }
        } catch (\Throwable $e) {
            // Configuration error (missing keys etc.) — log explicitly so Admin sees it and do not spin endlessly.
            RefundApiLog::create([
                'order_id' => $order?->id,
                'order_return_id' => $orderReturn?->id,
                'payment_id' => $refundPayment->id,
                'provider' => $provider,
                'direction' => 'outbound_api',
                'action' => 'create_refund',
                'gateway_order_id' => $gatewayOrderId,
                'gateway_payment_id' => $gatewayPaymentId,
                'merchant_refund_id' => $merchantRefundId,
                'amount' => $refundPayment->amount,
                'currency' => $refundPayment->currency ?: 'INR',
                'status' => 'failed',
                'error_code' => 'CONFIGURATION_OR_RUNTIME_ERROR',
                'error_message' => $e->getMessage(),
                'initiated_by' => $actorId ?? $refundPayment->initiated_by,
            ]);
            $this->markRefundFailed($refundPayment, $e->getMessage(), 'system', 'Queue Worker');

            return;
        }

        $isImmediatelySettled = $res['ok'] && (
            ($provider === 'cashfree' && $res['gateway_status'] === 'SUCCESS')
            || ($provider === 'razorpay' && $res['gateway_status'] === 'processed')
        );
        $isGatewayRejected = $res['ok'] && (
            ($provider === 'cashfree' && in_array($res['gateway_status'], ['FAILED', 'CANCELLED'], true))
            || ($provider === 'razorpay' && $res['gateway_status'] === 'failed')
        );

        $logStatus = ! $res['ok']
            ? ($res['retryable'] ? 'error' : 'failed')
            : ($isImmediatelySettled ? 'success' : ($isGatewayRejected ? 'failed' : 'pending'));

        RefundApiLog::create([
            'order_id' => $order?->id,
            'order_return_id' => $orderReturn?->id,
            'payment_id' => $refundPayment->id,
            'provider' => $provider,
            'direction' => 'outbound_api',
            'action' => 'create_refund',
            'gateway_order_id' => $gatewayOrderId,
            'gateway_payment_id' => $gatewayPaymentId,
            'gateway_refund_id' => $res['gateway_refund_id'],
            'merchant_refund_id' => $res['merchant_refund_id'],
            'amount' => $refundPayment->amount,
            'currency' => $refundPayment->currency ?: 'INR',
            'http_method' => $res['http_method'],
            'endpoint' => $res['endpoint'],
            'http_status' => $res['http_status'],
            'status' => $logStatus,
            'error_code' => $res['error_code'],
            'error_message' => $res['error_message'],
            'request_payload' => $res['request_payload'],
            'response_payload' => $res['response_payload'],
            'duration_ms' => $res['duration_ms'],
            'initiated_by' => $actorId ?? $refundPayment->initiated_by,
            'resolved_at' => $isImmediatelySettled ? now() : null,
        ]);

        if (! $res['ok']) {
            if ($res['retryable']) {
                throw new RuntimeException((string) ($res['error_message'] ?: 'Gateway temporary refund error'));
            }

            $this->markRefundFailed(
                $refundPayment,
                (string) ($res['error_message'] ?: 'Gateway rejected refund request'),
                'system',
                ucfirst($provider).' API',
                $res['response_payload']
            );

            return;
        }

        if ($isGatewayRejected) {
            $reason = (string) (data_get($res['response_payload'], 'status_description')
                ?: data_get($res['response_payload'], 'error.description')
                ?: 'Gateway reported refund failed');
            $this->markRefundFailed($refundPayment, $reason, 'system', ucfirst($provider).' API', $res['response_payload']);

            return;
        }

        if ($isImmediatelySettled) {
            $this->markRefundCompleted(
                $refundPayment,
                'system',
                ucfirst($provider).' API',
                [
                    'gateway_refund_id' => $res['gateway_refund_id'],
                    'merchant_refund_id' => $res['merchant_refund_id'],
                    'refund_arn' => $res['refund_arn'],
                    'raw' => $res['response_payload'],
                ]
            );

            return;
        }

        // Gateway accepted refund asynchronously (PENDING / ONHOLD / pending). Await webhook or reconciliation poll.
        DB::transaction(function () use ($refundPayment, $res, $provider): void {
            $lockedPayment = Payment::query()->whereKey($refundPayment->id)->lockForUpdate()->first();
            if (! $lockedPayment || $lockedPayment->status === 'refunded') {
                return;
            }

            $lockedPayment->forceFill([
                'status' => 'processing',
                'gateway_refund_id' => $res['gateway_refund_id'] ?: $lockedPayment->gateway_refund_id,
                'merchant_refund_id' => $res['merchant_refund_id'] ?: $lockedPayment->merchant_refund_id,
                'gateway_payload' => array_merge($lockedPayment->gateway_payload ?? [], ['create_refund_response' => $res['response_payload']]),
                'notes' => ucfirst($provider).' refund accepted by gateway; awaiting settlement confirmation.',
            ])->save();

            if ($lockedPayment->order_return_id) {
                $lockedReturn = OrderReturn::query()->whereKey($lockedPayment->order_return_id)->lockForUpdate()->first();
                if ($lockedReturn && $lockedReturn->status !== 'completed') {
                    $lockedReturn->forceFill([
                        'gateway_refund_status' => 'processing',
                        'gateway_refund_id' => $res['gateway_refund_id'] ?: $lockedReturn->gateway_refund_id,
                        'merchant_refund_id' => $res['merchant_refund_id'] ?: $lockedReturn->merchant_refund_id,
                        'refund_arn' => $res['refund_arn'] ?: $lockedReturn->refund_arn,
                    ])->save();

                    OrderReturnHistory::create([
                        'order_return_id' => $lockedReturn->id,
                        'from_status' => $lockedReturn->status,
                        'to_status' => $lockedReturn->status,
                        'event_type' => 'refund_api_sent',
                        'actor_type' => 'system',
                        'actor_id' => null,
                        'actor_name' => ucfirst($provider).' API',
                        'remark' => ucfirst($provider).' accepted refund (ID: '.($res['gateway_refund_id'] ?: $res['merchant_refund_id']).'). Waiting for completion webhook.',
                        'metadata' => [
                            'provider' => $provider,
                            'gateway_refund_id' => $res['gateway_refund_id'],
                            'merchant_refund_id' => $res['merchant_refund_id'],
                            'gateway_status' => $res['gateway_status'],
                        ],
                    ]);
                }
            }
        });
    }

    public function handleJobFinalFailure(int $refundPaymentId, string $errorMessage, ?int $actorId = null): void
    {
        $refundPayment = Payment::query()->find($refundPaymentId);
        if (! $refundPayment || $refundPayment->status === 'refunded') {
            return;
        }

        $this->markRefundFailed($refundPayment, $errorMessage, 'system', 'Queue Worker');
    }

    /**
     * Ensures a Cashfree/Razorpay return refund in `refund_processed` has an active attempt,
     * executes queued/failed attempts if needed, and polls the gateway refund status.
     *
     * @return array{status: string, message: string}
     */
    public function syncOrProcessReturnRefund(OrderReturn $orderReturn, int $adminId): array
    {
        $orderReturn->loadMissing('order');

        if ($orderReturn->status === 'completed') {
            return ['status' => 'completed', 'message' => 'Return refund is already completed.'];
        }

        if ($orderReturn->status !== 'refund_processed') {
            return ['status' => 'error', 'message' => 'Gateway sync is only available while the return is in Refund Processed status.'];
        }

        $provider = strtolower((string) ($orderReturn->order?->payment_method ?? ''));
        if (! in_array($provider, ['cashfree', 'razorpay'], true)) {
            return ['status' => 'ignored', 'message' => 'Manual / COD returns do not support Cashfree or Razorpay gateway sync.'];
        }

        $refundPayment = Payment::query()
            ->where('order_return_id', $orderReturn->id)
            ->where('transaction_type', 'refund')
            ->latest('id')
            ->first();

        if (! $refundPayment) {
            $init = $this->initiateForReturn($orderReturn, $adminId, 'Gateway refund initiated during admin status sync.');
            $refundPayment = $init['payment'] ?? Payment::query()
                ->where('order_return_id', $orderReturn->id)
                ->where('transaction_type', 'refund')
                ->latest('id')
                ->first();
        }

        if (! $refundPayment) {
            return ['status' => 'error', 'message' => 'Unable to locate or initialize a gateway refund payment record for this return.'];
        }

        if ($refundPayment->status === 'failed') {
            $refundPayment = $this->retryRefundPayment($refundPayment, $adminId);
        }

        return $this->syncRefundStatus($refundPayment, $adminId);
    }

    /**
     * Polls gateway API on demand or from scheduled reconciliation command.
     *
     * @return array{status: string, message: string}
     */
    public function syncRefundStatus(Payment $refundPayment, ?int $adminId = null): array
    {
        $refundPayment->loadMissing(['order', 'orderReturn']);
        $provider = strtolower((string) $refundPayment->provider);
        $order = $refundPayment->order;
        $orderReturn = $refundPayment->orderReturn;

        if (! $order || ! in_array($provider, ['cashfree', 'razorpay'], true)) {
            return ['status' => 'ignored', 'message' => 'Only Cashfree and Razorpay refund payments can be synced.'];
        }

        if ($refundPayment->status === 'refunded') {
            return ['status' => 'completed', 'message' => 'Refund is already completed.'];
        }

        // If the queued job has not run yet (no worker or delayed queue), execute the outbound API call now.
        if ($refundPayment->status === 'initiated' && empty($refundPayment->gateway_refund_id)) {
            $this->executeGatewayRefund($refundPayment->id, $adminId);
            $refundPayment->refresh()->loadMissing(['order', 'orderReturn']);
            $orderReturn = $refundPayment->orderReturn;

            if ($refundPayment->status === 'refunded') {
                return ['status' => 'completed', 'message' => 'Gateway confirmed refund completed. Return/Order updated automatically.'];
            }

            if ($refundPayment->status === 'failed') {
                return ['status' => 'failed', 'message' => (string) ($refundPayment->failure_reason ?: 'Gateway refund request failed. Check Refund API Logs for details.')];
            }

            if ($refundPayment->status === 'processing') {
                return ['status' => 'processing', 'message' => 'Queued refund submitted to '.ucfirst($provider).' and is now processing.'];
            }
        }

        $gatewayOrderId = $refundPayment->gateway_order_id ?: $order->order_number;
        $merchantRefundId = $refundPayment->merchant_refund_id ?: $orderReturn?->merchant_refund_id;
        $gatewayRefundId = $refundPayment->gateway_refund_id ?: $orderReturn?->gateway_refund_id;

        if ($provider === 'cashfree') {
            if (! $merchantRefundId) {
                return ['status' => 'error', 'message' => 'Missing Cashfree merchant refund ID to poll status.'];
            }
            $res = $this->cashfree->fetchRefund($gatewayOrderId, $merchantRefundId);
        } else {
            if (! $gatewayRefundId) {
                return ['status' => 'error', 'message' => 'Missing Razorpay refund ID (`rfnd_...`) to poll status.'];
            }
            $res = $this->razorpay->fetchRefund($gatewayRefundId);
        }

        $isCompleted = $res['ok'] && (
            ($provider === 'cashfree' && $res['gateway_status'] === 'SUCCESS')
            || ($provider === 'razorpay' && $res['gateway_status'] === 'processed')
        );
        $isFailed = $res['ok'] && (
            ($provider === 'cashfree' && in_array($res['gateway_status'], ['FAILED', 'CANCELLED'], true))
            || ($provider === 'razorpay' && $res['gateway_status'] === 'failed')
        );

        RefundApiLog::create([
            'order_id' => $order->id,
            'order_return_id' => $orderReturn?->id,
            'payment_id' => $refundPayment->id,
            'provider' => $provider,
            'direction' => 'status_sync',
            'action' => 'fetch_refund',
            'gateway_order_id' => $gatewayOrderId,
            'gateway_payment_id' => $refundPayment->gateway_payment_id,
            'gateway_refund_id' => $res['gateway_refund_id'] ?: $gatewayRefundId,
            'merchant_refund_id' => $res['merchant_refund_id'] ?: $merchantRefundId,
            'amount' => $refundPayment->amount,
            'currency' => $refundPayment->currency ?: 'INR',
            'http_method' => $res['http_method'],
            'endpoint' => $res['endpoint'],
            'http_status' => $res['http_status'],
            'status' => ! $res['ok'] ? 'error' : ($isCompleted ? 'success' : ($isFailed ? 'failed' : 'pending')),
            'error_code' => $res['error_code'],
            'error_message' => $res['error_message'],
            'response_payload' => $res['response_payload'],
            'duration_ms' => $res['duration_ms'],
            'initiated_by' => $adminId,
            'resolved_at' => $isCompleted ? now() : null,
        ]);

        $actorType = $adminId ? 'admin' : 'system';
        $actorName = $adminId ? (User::query()->whereKey($adminId)->value('name') ?: "Admin #{$adminId}") : ucfirst($provider).' Sync';

        if (! $res['ok']) {
            return ['status' => 'error', 'message' => (string) ($res['error_message'] ?: 'Unable to sync refund status.')];
        }

        if ($isCompleted) {
            $this->markRefundCompleted($refundPayment, $actorType, $actorName, [
                'gateway_refund_id' => $res['gateway_refund_id'] ?: $gatewayRefundId,
                'merchant_refund_id' => $res['merchant_refund_id'] ?: $merchantRefundId,
                'refund_arn' => $res['refund_arn'],
                'raw' => $res['response_payload'],
            ]);

            return ['status' => 'completed', 'message' => 'Gateway confirmed refund completed. Return/Order updated automatically.'];
        }

        if ($isFailed) {
            $reason = (string) ($res['status_description'] ?? data_get($res['response_payload'], 'status_description') ?? 'Gateway marked refund failed');
            $this->markRefundFailed($refundPayment, $reason, $actorType, $actorName, $res['response_payload']);

            return ['status' => 'failed', 'message' => 'Gateway reported refund failed: '.$reason];
        }

        return ['status' => 'processing', 'message' => 'Gateway refund status is still '.$res['gateway_status'].'.'];
    }

    /**
     * Handles Cashfree `REFUND_STATUS_WEBHOOK` callback after signature verification.
     *
     * @param  array<string, mixed>  $payload
     */
    public function handleCashfreeRefundWebhook(array $payload): void
    {
        $refund = is_array(data_get($payload, 'data.refund')) ? data_get($payload, 'data.refund') : [];
        $cfRefundId = isset($refund['cf_refund_id']) ? (string) $refund['cf_refund_id'] : null;
        $merchantRefundId = isset($refund['refund_id']) ? (string) $refund['refund_id'] : null;
        $gatewayOrderId = isset($refund['order_id']) ? (string) $refund['order_id'] : null;
        $refundStatus = strtoupper((string) ($refund['refund_status'] ?? ''));
        $arn = isset($refund['refund_arn']) ? (string) $refund['refund_arn'] : null;
        $statusDescription = isset($refund['status_description']) ? (string) $refund['status_description'] : null;

        $payment = $this->findRefundPayment('cashfree', $cfRefundId, $merchantRefundId, $gatewayOrderId);

        RefundApiLog::create([
            'order_id' => $payment?->order_id,
            'order_return_id' => $payment?->order_return_id,
            'payment_id' => $payment?->id,
            'provider' => 'cashfree',
            'direction' => 'webhook_inbound',
            'action' => 'webhook_refund_status',
            'gateway_order_id' => $gatewayOrderId,
            'gateway_payment_id' => isset($refund['cf_payment_id']) ? (string) $refund['cf_payment_id'] : null,
            'gateway_refund_id' => $cfRefundId,
            'merchant_refund_id' => $merchantRefundId,
            'amount' => isset($refund['refund_amount']) ? (float) $refund['refund_amount'] : $payment?->amount,
            'currency' => strtoupper((string) ($refund['refund_currency'] ?? 'INR')),
            'http_status' => 200,
            'status' => $refundStatus === 'SUCCESS' ? 'success' : (in_array($refundStatus, ['FAILED', 'CANCELLED'], true) ? 'failed' : 'pending'),
            'error_code' => in_array($refundStatus, ['FAILED', 'CANCELLED'], true) ? $refundStatus : null,
            'error_message' => in_array($refundStatus, ['FAILED', 'CANCELLED'], true) ? $statusDescription : null,
            'response_payload' => $payload,
            'resolved_at' => $refundStatus === 'SUCCESS' ? now() : null,
        ]);

        if (! $payment) {
            Log::warning('Cashfree refund webhook matched no local refund payment.', [
                'cf_refund_id' => $cfRefundId,
                'merchant_refund_id' => $merchantRefundId,
                'order_id' => $gatewayOrderId,
            ]);

            return;
        }

        if ($refundStatus === 'SUCCESS') {
            $this->markRefundCompleted($payment, 'webhook', 'Cashfree Webhook', [
                'gateway_refund_id' => $cfRefundId,
                'merchant_refund_id' => $merchantRefundId,
                'refund_arn' => $arn,
                'raw' => $payload,
            ]);
        } elseif (in_array($refundStatus, ['FAILED', 'CANCELLED'], true)) {
            $this->markRefundFailed(
                $payment,
                $statusDescription ?: 'Cashfree webhook reported '.$refundStatus,
                'webhook',
                'Cashfree Webhook',
                $payload
            );
        }
    }

    /**
     * Handles Razorpay `refund.created`, `refund.processed`, and `refund.failed` webhooks after signature verification.
     *
     * @param  array<string, mixed>  $payload
     */
    public function handleRazorpayRefundWebhook(string $event, array $payload): void
    {
        $refundEntity = is_array(data_get($payload, 'payload.refund.entity'))
            ? data_get($payload, 'payload.refund.entity')
            : [];

        $gatewayRefundId = isset($refundEntity['id']) ? (string) $refundEntity['id'] : null;
        $gatewayPaymentId = isset($refundEntity['payment_id']) ? (string) $refundEntity['payment_id'] : null;
        $receipt = isset($refundEntity['receipt']) ? (string) $refundEntity['receipt'] : null;
        $refundStatus = strtolower((string) ($refundEntity['status'] ?? ''));
        $acquirer = is_array($refundEntity['acquirer_data'] ?? null) ? $refundEntity['acquirer_data'] : [];
        $arn = $acquirer['arn'] ?? $acquirer['rrn'] ?? $acquirer['utr'] ?? null;
        $amountPaise = (int) ($refundEntity['amount'] ?? 0);

        $payment = $this->findRefundPayment('razorpay', $gatewayRefundId, $receipt, null, $gatewayPaymentId);

        $isProcessed = $event === 'refund.processed' || $refundStatus === 'processed';
        $isFailed = $event === 'refund.failed' || $refundStatus === 'failed';

        RefundApiLog::create([
            'order_id' => $payment?->order_id,
            'order_return_id' => $payment?->order_return_id,
            'payment_id' => $payment?->id,
            'provider' => 'razorpay',
            'direction' => 'webhook_inbound',
            'action' => 'webhook_'.str_replace('.', '_', $event),
            'gateway_order_id' => $payment?->gateway_order_id,
            'gateway_payment_id' => $gatewayPaymentId,
            'gateway_refund_id' => $gatewayRefundId,
            'merchant_refund_id' => $receipt,
            'amount' => $amountPaise > 0 ? round($amountPaise / 100, 2) : $payment?->amount,
            'currency' => strtoupper((string) ($refundEntity['currency'] ?? 'INR')),
            'http_status' => 200,
            'status' => $isProcessed ? 'success' : ($isFailed ? 'failed' : 'pending'),
            'error_code' => $isFailed ? 'REFUND_FAILED' : null,
            'error_message' => $isFailed ? ($refundEntity['error_description'] ?? 'Razorpay webhook reported refund failed') : null,
            'response_payload' => $payload,
            'resolved_at' => $isProcessed ? now() : null,
        ]);

        if (! $payment) {
            Log::warning('Razorpay refund webhook matched no local refund payment.', [
                'event' => $event,
                'gateway_refund_id' => $gatewayRefundId,
                'receipt' => $receipt,
                'gateway_payment_id' => $gatewayPaymentId,
            ]);

            return;
        }

        if ($isProcessed) {
            $this->markRefundCompleted($payment, 'webhook', 'Razorpay Webhook', [
                'gateway_refund_id' => $gatewayRefundId,
                'merchant_refund_id' => $receipt,
                'refund_arn' => $arn ? (string) $arn : null,
                'raw' => $payload,
            ]);
        } elseif ($isFailed) {
            $this->markRefundFailed(
                $payment,
                (string) ($refundEntity['error_description'] ?? 'Razorpay webhook reported refund failed'),
                'webhook',
                'Razorpay Webhook',
                $payload
            );
        }
    }

    /**
     * Marks a refund settled idempotently, transitions OrderReturn -> `completed`, updates Order payment_status,
     * resolves prior error logs, writes Return Timeline, and notifies customer.
     *
     * @param  array{gateway_refund_id?: ?string, merchant_refund_id?: ?string, refund_arn?: ?string, raw?: array<string, mixed>}  $gatewayData
     */
    public function markRefundCompleted(Payment $refundPayment, string $actorType, string $actorName, array $gatewayData = []): void
    {
        $mailReturnId = null;

        DB::transaction(function () use ($refundPayment, $actorType, $actorName, $gatewayData, &$mailReturnId): void {
            $lockedPayment = Payment::query()->whereKey($refundPayment->id)->lockForUpdate()->first();
            if (! $lockedPayment || $lockedPayment->status === 'refunded') {
                return;
            }

            $lockedOrder = $lockedPayment->order_id
                ? Order::query()->whereKey($lockedPayment->order_id)->lockForUpdate()->first()
                : null;
            if (! $lockedOrder && ! $lockedPayment->checkout_intent_id) {
                return;
            }

            $gatewayRefundId = $gatewayData['gateway_refund_id'] ?? $lockedPayment->gateway_refund_id;
            $merchantRefundId = $gatewayData['merchant_refund_id'] ?? $lockedPayment->merchant_refund_id;
            $arn = $gatewayData['refund_arn'] ?? null;

            $lockedPayment->forceFill([
                'status' => 'refunded',
                'gateway_refund_id' => $gatewayRefundId,
                'merchant_refund_id' => $merchantRefundId,
                'gateway_payload' => array_merge($lockedPayment->gateway_payload ?? [], ['settlement' => $gatewayData['raw'] ?? $gatewayData]),
                'failure_reason' => null,
                'paid_at' => now(),
                'notes' => trim(($lockedPayment->notes ?? '').' | Refund settled'.($arn ? " (ARN: {$arn})" : '')),
            ])->save();

            // Mark unresolved logs for this refund as resolved automatically.
            RefundApiLog::query()
                ->where('payment_id', $lockedPayment->id)
                ->whereNull('resolved_at')
                ->update(['resolved_at' => now()]);

            if ($lockedPayment->checkout_intent_id) {
                $lockedIntent = CheckoutIntent::query()->whereKey($lockedPayment->checkout_intent_id)->lockForUpdate()->first();
                if ($lockedIntent) {
                    $snapshot = is_array($lockedIntent->payload_snapshot) ? $lockedIntent->payload_snapshot : [];
                    $lockedIntent->forceFill([
                        'payload_snapshot' => array_merge($snapshot, [
                            'conflict_refund_settled_at' => now()->toIso8601String(),
                            'conflict_refund_arn' => $arn,
                        ]),
                    ])->save();
                }
            }

            if (! $lockedOrder) {
                return;
            }

            $receivedAmount = OrderReturnService::receivedAmountForOrder($lockedOrder);
            $settledSum = (float) Payment::query()
                ->where('order_id', $lockedOrder->id)
                ->where('transaction_type', 'refund')
                ->whereIn('status', ['refunded', 'success', 'paid'])
                ->sum('amount');

            $prevPaymentStatus = $lockedOrder->payment_status;
            $newPaymentStatus = $settledSum >= ($receivedAmount - 0.01) ? 'refunded' : 'partially_refunded';

            if ($prevPaymentStatus !== $newPaymentStatus) {
                $lockedOrder->forceFill(['payment_status' => $newPaymentStatus])->save();
            }

            $lockedOrder->statusHistories()->create([
                'from_status' => $lockedOrder->status,
                'to_status' => $lockedOrder->status,
                'from_fulfillment_status' => $lockedOrder->fulfillment_status,
                'to_fulfillment_status' => $lockedOrder->fulfillment_status,
                'updated_by' => $lockedPayment->initiated_by,
                'note' => 'Refund of INR '.number_format((float) $lockedPayment->amount, 2)." completed via {$actorName}".($arn ? " (ARN: {$arn})." : '.'),
            ]);

            if ($lockedPayment->order_return_id) {
                $lockedReturn = OrderReturn::query()->whereKey($lockedPayment->order_return_id)->lockForUpdate()->first();
                if ($lockedReturn) {
                    $prevReturnStatus = $lockedReturn->status;

                    // Ensure coin/benefit reversal & full-return status reconciliation are never skipped even if async completed first.
                    app(CoinLedgerService::class)->reverseBenefitsForOrderReturn($lockedOrder, true, true);
                    $this->reconcileFullReturnOrderStatus($lockedOrder, $lockedPayment->initiated_by);

                    $lockedReturn->forceFill([
                        'status' => 'completed',
                        'gateway_refund_status' => 'completed',
                        'gateway_refund_id' => $gatewayRefundId ?: $lockedReturn->gateway_refund_id,
                        'merchant_refund_id' => $merchantRefundId ?: $lockedReturn->merchant_refund_id,
                        'refund_arn' => $arn ?: $lockedReturn->refund_arn,
                        'refund_completed_at' => now(),
                        'refund_failure_reason' => null,
                    ])->save();

                    OrderReturnHistory::create([
                        'order_return_id' => $lockedReturn->id,
                        'from_status' => $prevReturnStatus,
                        'to_status' => 'completed',
                        'event_type' => 'refund_completed',
                        'actor_type' => $actorType,
                        'actor_id' => null,
                        'actor_name' => $actorName,
                        'remark' => 'Refund completed for INR '.number_format((float) $lockedPayment->amount, 2).($arn ? " (Bank ARN: {$arn})." : '.'),
                        'metadata' => [
                            'provider' => $lockedPayment->provider,
                            'gateway_refund_id' => $gatewayRefundId,
                            'refund_arn' => $arn,
                            'refund_amount' => (float) $lockedPayment->amount,
                        ],
                    ]);

                    $mailReturnId = $lockedReturn->id;
                }
            }
        });

        if ($mailReturnId) {
            DB::afterCommit(function () use ($mailReturnId): void {
                $freshReturn = OrderReturn::with('order')->find($mailReturnId);
                if (! $freshReturn) {
                    return;
                }

                $email = $freshReturn->order?->customer_email;
                if ($email) {
                    Mail::to($email)->queue(new ReturnStatusUpdatedMail($freshReturn));
                }

                $phone = $freshReturn->order?->customer_phone ?: $freshReturn->order?->shipping_phone;
                if ($phone) {
                    SendLifecycleWhatsAppJob::dispatch(
                        event: 'return_refund_completed',
                        entityType: 'order_return',
                        entityId: $freshReturn->id,
                        phone: $phone,
                        customerName: $freshReturn->order?->customer_name,
                        values: [
                            'customer_name' => $freshReturn->order?->customer_name ?: 'Customer',
                            'return_number' => (string) $freshReturn->return_number,
                            'refund_amount' => 'Rs. '.number_format((float) $freshReturn->refund_amount, 2),
                        ],
                        orderId: $freshReturn->order_id,
                    );
                }
            });
        }
    }

    /**
     * Records refund failure cleanly on payment, order return, and return timeline so admin can retry.
     *
     * @param  array<string, mixed>  $rawPayload
     */
    public function markRefundFailed(Payment $refundPayment, string $reason, string $actorType, string $actorName, array $rawPayload = []): void
    {
        DB::transaction(function () use ($refundPayment, $reason, $actorType, $actorName, $rawPayload): void {
            $lockedPayment = Payment::query()->whereKey($refundPayment->id)->lockForUpdate()->first();
            if (! $lockedPayment || $lockedPayment->status === 'refunded') {
                return;
            }

            $lockedPayment->forceFill([
                'status' => 'failed',
                'failure_reason' => mb_substr($reason, 0, 1000),
                'gateway_payload' => array_merge($lockedPayment->gateway_payload ?? [], ['last_failure' => $rawPayload]),
                'notes' => trim(($lockedPayment->notes ?? '').' | Refund failed: '.mb_substr($reason, 0, 200)),
            ])->save();

            if ($lockedPayment->order_return_id) {
                $lockedReturn = OrderReturn::query()->whereKey($lockedPayment->order_return_id)->lockForUpdate()->first();
                if ($lockedReturn && $lockedReturn->status !== 'completed') {
                    $lockedReturn->forceFill([
                        'gateway_refund_status' => 'failed',
                        'refund_failure_reason' => mb_substr($reason, 0, 1000),
                    ])->save();

                    OrderReturnHistory::create([
                        'order_return_id' => $lockedReturn->id,
                        'from_status' => $lockedReturn->status,
                        'to_status' => $lockedReturn->status,
                        'event_type' => 'refund_failed',
                        'actor_type' => $actorType,
                        'actor_id' => null,
                        'actor_name' => $actorName,
                        'remark' => 'Gateway refund failed: '.$reason,
                        'metadata' => [
                            'provider' => $lockedPayment->provider,
                            'payment_id' => $lockedPayment->id,
                        ],
                    ]);
                }
            }
        });
    }

    public function reconcileFullReturnOrderStatus(Order $order, ?int $actorId = null): void
    {
        $order->loadMissing('items.returnItems.returnRequest');
        $orderedQty = (int) $order->items->sum('quantity');
        $returnedQty = (int) $order->items->sum(function ($item): int {
            return $item->returnItems
                ->filter(fn ($returnItem) => in_array($returnItem->returnRequest?->status, OrderFlow::REFUND_PHASE_RETURN_STATUSES, true))
                ->sum('quantity');
        });

        if ($orderedQty > 0 && $returnedQty >= $orderedQty && $order->status !== 'returned') {
            $prevStatus = $order->status;
            $order->forceFill(['status' => 'returned'])->save();

            $order->statusHistories()->create([
                'from_status' => $prevStatus,
                'to_status' => 'returned',
                'from_fulfillment_status' => $order->fulfillment_status,
                'to_fulfillment_status' => $order->fulfillment_status,
                'updated_by' => $actorId,
                'note' => 'Order marked returned after all quantities entered refund processing/completion.',
            ]);
        }
    }

    private function resolveCapturePayment(Order $order, string $provider): ?Payment
    {
        $captures = $order->payments
            ->filter(fn (Payment $p) => ($p->transaction_type ?? 'capture') !== 'refund')
            ->sortByDesc('id');

        return $captures->first(fn (Payment $p) => strtolower((string) $p->provider) === $provider && in_array($p->status, ['success', 'paid', 'captured'], true))
            ?? $captures->first(fn (Payment $p) => strtolower((string) $p->provider) === $provider)
            ?? $captures->first();
    }

    private function findRefundPayment(
        string $provider,
        ?string $gatewayRefundId,
        ?string $merchantRefundId,
        ?string $gatewayOrderId = null,
        ?string $gatewayPaymentId = null
    ): ?Payment {
        $base = Payment::query()
            ->where('provider', $provider)
            ->where('transaction_type', 'refund');

        if ($gatewayRefundId) {
            $match = (clone $base)->where('gateway_refund_id', $gatewayRefundId)->latest('id')->first();
            if ($match) {
                return $match;
            }
        }

        if ($merchantRefundId) {
            $match = (clone $base)->where('merchant_refund_id', $merchantRefundId)->latest('id')->first();
            if ($match) {
                return $match;
            }
        }

        if ($gatewayOrderId) {
            $match = (clone $base)->where('gateway_order_id', $gatewayOrderId)->whereIn('status', ['initiated', 'processing'])->latest('id')->first();
            if ($match) {
                return $match;
            }
        }

        if ($gatewayPaymentId) {
            $match = (clone $base)->where('gateway_payment_id', $gatewayPaymentId)->whereIn('status', ['initiated', 'processing'])->latest('id')->first();
            if ($match) {
                return $match;
            }
        }

        return null;
    }
}
