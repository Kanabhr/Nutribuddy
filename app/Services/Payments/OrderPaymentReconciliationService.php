<?php

namespace App\Services\Payments;

use App\Models\CheckoutIntent;
use App\Models\Coupon;
use App\Models\CouponUsage;
use App\Models\Order;
use App\Models\ProductSubscriptionIntent;
use App\Services\Checkout\OrderPlacementService;
use App\Services\Loyalty\CoinLedgerService;
use App\Services\Subscriptions\ProductSubscriptionService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Reconciles stuck or unverified CheckoutIntents, legacy unpaid Orders, and ProductSubscriptionIntents
 * directly against Cashfree & Razorpay APIs before releasing or cancelling unpaid records.
 */
class OrderPaymentReconciliationService
{
    public function __construct(
        private readonly CashfreePaymentService $cashfree,
        private readonly RazorpayPaymentService $razorpay,
        private readonly OrderPlacementService $placement,
        private readonly ProductSubscriptionService $productSubscriptions,
    ) {}

    /**
     * Reconciles all eligible pending/processing online payments and expired holds.
     *
     * @return array{intents_checked: int, intents_confirmed: int, intents_expired: int, orders_checked: int, orders_confirmed: int, orders_cancelled: int, sub_intents_checked: int, sub_intents_promoted: int}
     */
    public function reconcileAll(int $expiryMinutes = 30, bool $cancelUnpaidPastCutoff = true): array
    {
        $intentStats = $this->reconcileCheckoutIntents();
        $orderStats = $this->reconcileStuckOrders($expiryMinutes, $cancelUnpaidPastCutoff);
        $subStats = $this->reconcileProductSubscriptionIntents();

        return array_merge($intentStats, $orderStats, $subStats);
    }

    /**
     * @return array{intents_checked: int, intents_confirmed: int, intents_expired: int}
     */
    public function reconcileCheckoutIntents(int $limit = 50): array
    {
        $checked = 0;
        $confirmed = 0;
        $expired = 0;

        $candidates = CheckoutIntent::query()
            ->where(function ($q) {
                $q->whereIn('status', ['initiated', 'processing'])
                    ->where('created_at', '<=', now()->subSeconds(90))
                    ->orWhere(function ($recentFailed) {
                        $recentFailed->where('status', 'failed')
                            ->where('updated_at', '>=', now()->subHours(2))
                            ->where('updated_at', '<=', now()->subMinutes(2));
                    });
            })
            ->where(fn ($q) => $q->whereNotNull('gateway_order_ref')->orWhereNotNull('razorpay_order_id'))
            ->orderBy('updated_at')
            ->limit($limit)
            ->get();

        foreach ($candidates as $intent) {
            $checked++;

            try {
                if ($intent->payment_method === 'cashfree' && $this->cashfree->hasCredentials()) {
                    $result = $this->cashfree->syncIntentStatus($intent, $this->placement);
                } elseif ($intent->payment_method === 'razorpay' && config('services.razorpay.key_id') && config('services.razorpay.key_secret')) {
                    $result = $this->razorpay->syncIntentStatus($intent, $this->placement);
                } else {
                    continue;
                }

                if (($result['status'] ?? null) === 'completed') {
                    $confirmed++;
                    continue;
                }

                $fresh = $intent->fresh();
                if ($fresh && $fresh->status === 'initiated' && $fresh->expires_at && $fresh->expires_at->isPast()) {
                    $fresh->forceFill([
                        'status' => 'expired',
                        'failure_reason' => $fresh->failure_reason ?: 'Checkout session expired before payment confirmation.',
                    ])->save();
                    $expired++;
                } elseif ($fresh && $fresh->status === 'expired') {
                    $expired++;
                }
            } catch (Throwable $e) {
                Log::warning('CheckoutIntent reconciliation skipped due to gateway error.', [
                    'intent_id' => $intent->id,
                    'uuid' => $intent->uuid,
                    'provider' => $intent->payment_method,
                    'message' => $e->getMessage(),
                ]);
            }
        }

        return [
            'intents_checked' => $checked,
            'intents_confirmed' => $confirmed,
            'intents_expired' => $expired,
        ];
    }

    /**
     * @return array{orders_checked: int, orders_confirmed: int, orders_cancelled: int}
     */
    public function reconcileStuckOrders(int $expiryMinutes = 30, bool $cancelUnpaidPastCutoff = true, int $limit = 50): array
    {
        $checked = 0;
        $confirmed = 0;
        $cancelled = 0;

        $cutoff = now()->subMinutes(max(1, $expiryMinutes));

        $orders = Order::query()
            ->whereIn('status', ['pending', 'processing'])
            ->whereIn('payment_status', ['pending', 'failed'])
            ->whereIn('payment_method', ['cashfree', 'razorpay'])
            ->where('created_at', '<=', now()->subSeconds(90))
            ->orderBy('created_at')
            ->limit($limit)
            ->get();

        foreach ($orders as $order) {
            $checked++;

            try {
                $updated = null;
                if ($order->payment_method === 'cashfree' && $this->cashfree->hasCredentials()) {
                    $cfOrder = $this->cashfree->fetchOrder($order->order_number);
                    $updated = $this->cashfree->syncOrderStatus($order, $cfOrder);
                } elseif ($order->payment_method === 'razorpay' && config('services.razorpay.key_id') && config('services.razorpay.key_secret')) {
                    $updated = $this->razorpay->syncOrderStatus($order);
                }

                if ($updated && $updated->payment_status === 'paid') {
                    $confirmed++;
                    continue;
                }
            } catch (Throwable $e) {
                Log::warning('Legacy order gateway verification skipped due to API error.', [
                    'order_id' => $order->id,
                    'order_number' => $order->order_number,
                    'provider' => $order->payment_method,
                    'message' => $e->getMessage(),
                ]);

                // Do NOT blindly cancel when the gateway could not even be reached.
                continue;
            }

            $fresh = $order->fresh();
            if ($cancelUnpaidPastCutoff
                && $fresh
                && $fresh->status === 'pending'
                && $fresh->payment_status !== 'paid'
                && $fresh->created_at
                && $fresh->created_at->lte($cutoff)) {
                if ($this->cancelExpiredUnpaidOrder($fresh, $expiryMinutes)) {
                    $cancelled++;
                }
            }
        }

        return [
            'orders_checked' => $checked,
            'orders_confirmed' => $confirmed,
            'orders_cancelled' => $cancelled,
        ];
    }

    /**
     * @return array{sub_intents_checked: int, sub_intents_promoted: int}
     */
    public function reconcileProductSubscriptionIntents(int $limit = 50): array
    {
        $checked = 0;
        $promoted = 0;

        $intents = ProductSubscriptionIntent::query()
            ->whereIn('status', ['initiated', 'bank_approval_pending'])
            ->whereNull('product_subscription_id')
            ->where('created_at', '<=', now()->subSeconds(90))
            ->orderBy('updated_at')
            ->limit($limit)
            ->get();

        foreach ($intents as $intent) {
            $checked++;

            try {
                $res = $this->productSubscriptions->syncIntentFromGateway($intent);
                if (! empty($res['subscription'])) {
                    $promoted++;
                }
            } catch (Throwable $e) {
                Log::warning('ProductSubscriptionIntent reconciliation skipped due to gateway error.', [
                    'intent_uuid' => $intent->uuid,
                    'cf_sub_reference' => $intent->cf_sub_reference,
                    'message' => $e->getMessage(),
                ]);
            }
        }

        return [
            'sub_intents_checked' => $checked,
            'sub_intents_promoted' => $promoted,
        ];
    }

    private function cancelExpiredUnpaidOrder(Order $order, int $expiryMinutes): bool
    {
        return (bool) DB::transaction(function () use ($order, $expiryMinutes): bool {
            $lockedOrder = Order::query()->whereKey($order->id)->lockForUpdate()->first();
            if (! $lockedOrder || $lockedOrder->status !== 'pending' || $lockedOrder->payment_status === 'paid') {
                return false;
            }

            app(CoinLedgerService::class)->reverseForCancelledOrder($lockedOrder);

            $usages = CouponUsage::query()->where('order_id', $lockedOrder->id)->get();
            foreach ($usages as $usage) {
                $coupon = Coupon::query()->whereKey($usage->coupon_id)->lockForUpdate()->first();
                if ($coupon && (int) $coupon->used_count > 0) {
                    $coupon->decrement('used_count');
                }
                $usage->delete();
            }

            $lockedOrder->update([
                'status' => 'cancelled',
                'payment_status' => 'failed',
                'cancelled_at' => now(),
                'cancellation_reason' => "Online payment expired after {$expiryMinutes} minutes without gateway confirmation.",
            ]);

            $lockedOrder->statusHistories()->create([
                'from_status' => 'pending',
                'to_status' => 'cancelled',
                'from_fulfillment_status' => $lockedOrder->fulfillment_status,
                'to_fulfillment_status' => $lockedOrder->fulfillment_status,
                'note' => "Automatically cancelled unpaid online order after gateway verification (> {$expiryMinutes} minutes).",
            ]);

            return true;
        });
    }
}
