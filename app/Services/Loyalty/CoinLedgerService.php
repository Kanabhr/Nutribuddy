<?php

namespace App\Services\Loyalty;

use App\Models\CoinTransaction;
use App\Models\Coupon;
use App\Models\CouponUsage;
use App\Models\Order;
use App\Models\OrderReturn;
use App\Models\OrderStatusHistory;
use App\Models\Setting;
use App\Models\User;
use App\Support\OrderFlow;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * R2, R3, R5, R6, R7: coin ledger.
 *
 * - Coins are created as PENDING when payment is confirmed (visible, not usable).
 * - A scheduled job unlocks them once the return window after delivery has passed.
 * - Every unlocked lot expires N months after the credit date; a scheduled job expires what is unspent.
 * - users.coins_balance is the AVAILABLE balance (redemption uses it). Pending is summed from the ledger.
 * - Every write is guarded by a row lock plus a status or idempotency key, so jobs are safe to run twice.
 */
class CoinLedgerService
{
    public const STATUS_PENDING = 'pending';

    public const STATUS_AVAILABLE = 'available';

    public const STATUS_CANCELLED = 'cancelled';

    public const REASON_REDEEMED = 'redeemed';

    public const REASON_EXPIRED = 'expired';

    /** Lot types: rows that add coins. */
    private const CREDIT_TYPES = ['earned', 'bonus', 'refunded'];

    /** Days after delivery before Pending coins unlock (also the return window). Setting `return_window_days`. */
    public static function returnWindowDays(): int
    {
        $raw = Setting::get('return_window_days', 7);

        return is_numeric($raw) ? max(0, (int) $raw) : 7;
    }

    /** Months an unlocked lot stays valid. Setting `coin_expiry_months`. */
    public static function expiryMonths(): int
    {
        $raw = Setting::get('coin_expiry_months', 6);

        return is_numeric($raw) ? max(1, (int) $raw) : 6;
    }

    // ------------------------------------------------------------------ balances

    public function availableBalance(User $user): int
    {
        return (int) User::query()->whereKey($user->id)->value('coins_balance');
    }

    public function pendingBalance(User $user): int
    {
        return (int) CoinTransaction::query()
            ->where('user_id', $user->id)
            ->where('type', 'earned')
            ->where('status', self::STATUS_PENDING)
            ->sum('amount');
    }

    /** R7: company coin liability. Total = Available + Pending, valued at the redemption rate. */
    public function liabilitySummary(): array
    {
        $available = (int) User::query()->sum('coins_balance');
        $pending = (int) CoinTransaction::query()
            ->where('type', 'earned')
            ->where('status', self::STATUS_PENDING)
            ->sum('amount');
        $rate = CoinRewardCalculator::conversionRate();
        $total = $available + $pending;

        return [
            'available' => $available,
            'pending' => $pending,
            'total' => $total,
            'conversion_rate' => $rate,
            'rupee_value' => round($total / $rate, 2),
        ];
    }

    // ------------------------------------------------------------------ R2: create pending

    /**
     * Creates the Pending earn row for a paid order. Safe to call twice (unique key per order).
     * Call inside a transaction that already holds the order lock.
     */
    public function createPendingForOrder(Order $order): ?CoinTransaction
    {
        $coins = (int) data_get($order->pricing_snapshot, 'coins_earned', 0);
        if ($coins <= 0) {
            return null;
        }

        $key = 'earn:'.$order->id;
        $existing = CoinTransaction::query()->where('idempotency_key', $key)->first();
        if ($existing) {
            return $existing;
        }

        return CoinTransaction::create([
            'user_id' => $order->user_id,
            'order_id' => $order->id,
            'type' => 'earned',
            'amount' => $coins,
            'status' => self::STATUS_PENDING,
            'remaining' => 0,
            'idempotency_key' => $key,
            'description' => "Coins earned from purchase on order #{$order->order_number} (unlock after return window)",
        ]);
    }

    // ------------------------------------------------------------------ R3: unlock

    /** Earliest time the order reached 'delivered' (re-saved statuses write duplicate rows). */
    public function deliveredAt(Order $order): ?Carbon
    {
        $value = OrderStatusHistory::query()
            ->where('order_id', $order->id)
            ->where('to_status', 'delivered')
            ->min('created_at');

        return $value ? Carbon::parse($value) : null;
    }

    /** @return array{unlocked:int, cancelled:int, waiting:int} */
    public function unlockDueCoins(?Carbon $now = null): array
    {
        $now ??= Carbon::now();
        $result = ['unlocked' => 0, 'cancelled' => 0, 'waiting' => 0];

        CoinTransaction::query()
            ->where('type', 'earned')
            ->where('status', self::STATUS_PENDING)
            ->orderBy('id')
            ->chunkById(200, function ($lots) use ($now, &$result): void {
                foreach ($lots as $lot) {
                    $outcome = $this->unlockLot((int) $lot->id, $now);
                    if (isset($result[$outcome])) {
                        $result[$outcome]++;
                    }
                }
            });

        return $result;
    }

    /** @return 'unlocked'|'cancelled'|'waiting'|'skipped' */
    public function unlockLot(int $lotId, Carbon $now): string
    {
        return DB::transaction(function () use ($lotId, $now): string {
            $lot = CoinTransaction::query()->whereKey($lotId)->lockForUpdate()->first();
            if (! $lot || $lot->type !== 'earned' || $lot->status !== self::STATUS_PENDING) {
                return 'skipped';
            }

            $order = $lot->order_id ? Order::query()->find($lot->order_id) : null;
            if (! $order || in_array($order->status, ['cancelled', 'returned'], true)) {
                $lot->update(['status' => self::STATUS_CANCELLED]);

                return 'cancelled';
            }

            $deliveredAt = $this->deliveredAt($order);
            if (! $deliveredAt) {
                return 'waiting';
            }

            // Returns are allowed up to and including delivered + window, so coins unlock strictly after it.
            if (! $now->gt($deliveredAt->copy()->addDays(self::returnWindowDays()))) {
                return 'waiting';
            }

            // An open return keeps coins Pending until the admin resolves it or refund completes.
            $openStatuses = array_values(array_diff(OrderFlow::ACTIVE_RETURN_STATUSES, ['completed']));
            $hasOpenReturn = OrderReturn::query()
                ->where('order_id', $order->id)
                ->whereIn('status', $openStatuses)
                ->exists();
            if ($hasOpenReturn) {
                return 'waiting';
            }

            $user = User::query()->whereKey($lot->user_id)->lockForUpdate()->firstOrFail();

            $lot->update([
                'status' => self::STATUS_AVAILABLE,
                'remaining' => (int) $lot->amount,
                'available_at' => $now,
                'expires_at' => $now->copy()->addMonths(self::expiryMonths()),
                'description' => "Coins earned from purchase on order #{$order->order_number}",
            ]);
            $user->increment('coins_balance', (int) $lot->amount);

            return 'unlocked';
        });
    }

    // ------------------------------------------------------------------ R4: returns

    /** R4: a return is allowed up to and including delivered + window. Orders with no delivered history are not blocked. */
    public function isWithinReturnWindow(Order $order, ?Carbon $now = null): bool
    {
        $deliveredAt = $this->deliveredAt($order);
        if (! $deliveredAt) {
            return true;
        }

        return ! ($now ?? Carbon::now())->gt($deliveredAt->copy()->addDays(self::returnWindowDays()));
    }

    /**
     * R4: cancels Pending (or claws back unlocked Available) earned coins in proportion to returned order items
     * (products only; shipping and COD fee do not skew the ratio). Cumulative and idempotent.
     */
    public function cancelPendingForReturns(Order $order): int
    {
        $result = $this->reverseBenefitsForOrderReturn($order, false, false);

        return (int) ($result['cancelled_pending'] + $result['clawed_back_available']);
    }

    /**
     * Reverses earned coins (both pending AND already-unlocked available lots), optionally refunds redeemed coins
     * proportionally, and releases coupon usage when the entire order is returned/refunded.
     *
     * @return array{ratio: float, cancelled_pending: int, clawed_back_available: int, uncollected_shortfall: int, refunded_redeemed: int, coupons_released: int}
     */
    public function reverseBenefitsForOrderReturn(
        Order $order,
        bool $refundRedeemedCoins = true,
        bool $releaseCouponOnFull = true
    ): array {
        $ratio = $this->calculateReturnRatioForOrder($order);

        return $this->reverseBenefitsForOrder(
            $order,
            $ratio,
            $refundRedeemedCoins,
            $releaseCouponOnFull,
            'returned items'
        );
    }

    /** Computes fraction (0..1) of order items across returns in refund_processed / completed status. */
    public function calculateReturnRatioForOrder(Order $order): float
    {
        $order->loadMissing('items.returnItems.returnRequest');
        $totalWeight = 0.0;
        $returnedWeight = 0.0;

        foreach ($order->items as $item) {
            $qty = max(1, (int) $item->quantity);
            $itemWeight = (float) $item->line_total > 0
                ? (float) $item->line_total
                : max(0.0, ((float) $item->unit_price * $qty) + (float) $item->tax_amount);
            if ($itemWeight <= 0) {
                $itemWeight = (float) $qty;
            }

            $returnedQty = min($qty, (int) $item->returnItems
                ->filter(fn ($ri) => in_array($ri->returnRequest?->status, OrderFlow::REFUND_PHASE_RETURN_STATUSES, true))
                ->sum('quantity'));

            $totalWeight += $itemWeight;
            $returnedWeight += $itemWeight * ($returnedQty / $qty);
        }

        if ($totalWeight <= 0 || $returnedWeight <= 0) {
            return 0.0;
        }

        return min(1.0, $returnedWeight / $totalWeight);
    }

    /**
     * Idempotently reverses earned NB coins (pending and available), refunds redeemed coins proportionally,
     * and releases coupon usage on full refunds/cancellations.
     *
     * @return array{ratio: float, cancelled_pending: int, clawed_back_available: int, uncollected_shortfall: int, refunded_redeemed: int, coupons_released: int}
     */
    public function reverseBenefitsForOrder(
        Order $order,
        float $ratio = 1.0,
        bool $refundRedeemedCoins = true,
        bool $releaseCouponOnFull = true,
        string $reasonContext = 'refund'
    ): array {
        $ratio = min(1.0, max(0.0, $ratio));

        return DB::transaction(function () use ($order, $ratio, $refundRedeemedCoins, $releaseCouponOnFull, $reasonContext): array {
            $cancelledPending = 0;
            $clawedBackAvailable = 0;
            $shortfall = 0;
            $refundedRedeemed = 0;
            $couponsReleased = 0;

            if ($ratio <= 0.0) {
                return [
                    'ratio' => 0.0,
                    'cancelled_pending' => 0,
                    'clawed_back_available' => 0,
                    'uncollected_shortfall' => 0,
                    'refunded_redeemed' => 0,
                    'coupons_released' => 0,
                ];
            }

            $user = $order->user_id
                ? User::query()->whereKey($order->user_id)->lockForUpdate()->first()
                : null;

            $earnedLots = CoinTransaction::query()
                ->where('order_id', $order->id)
                ->where('type', 'earned')
                ->whereIn('status', [self::STATUS_PENDING, self::STATUS_AVAILABLE])
                ->lockForUpdate()
                ->get();

            foreach ($earnedLots as $lot) {
                $original = (int) data_get(
                    $order->pricing_snapshot,
                    'coins_earned',
                    (int) $lot->amount + (int) ($lot->reversed_amount ?? 0)
                );
                if ($original <= 0) {
                    continue;
                }

                $targetReversed = min($original, (int) round($original * $ratio));
                $alreadyReversed = (int) ($lot->reversed_amount ?? 0);
                $delta = max(0, $targetReversed - $alreadyReversed);
                if ($delta <= 0) {
                    continue;
                }

                if ($lot->status === self::STATUS_PENDING) {
                    $cancelNow = min((int) $lot->amount, $delta);
                    if ($cancelNow <= 0) {
                        continue;
                    }
                    $newAmount = (int) $lot->amount - $cancelNow;
                    $lot->update($newAmount > 0
                        ? [
                            'amount' => $newAmount,
                            'reversed_amount' => $alreadyReversed + $cancelNow,
                            'description' => $lot->description." | {$targetReversed} coins cancelled for {$reasonContext}",
                        ]
                        : [
                            'amount' => 0,
                            'reversed_amount' => $original,
                            'remaining' => 0,
                            'status' => self::STATUS_CANCELLED,
                            'description' => "Cancelled {$original} pending coins: order #{$order->order_number} ({$reasonContext})",
                        ]);
                    $cancelledPending += $cancelNow;

                    continue;
                }

                // Lot is already unlocked (AVAILABLE): claw back up to available balance + lot remaining.
                $lotRemaining = max(0, (int) $lot->remaining);
                $userBalance = $user ? max(0, (int) $user->coins_balance) : 0;
                $clawback = min($delta, $lotRemaining, $userBalance);
                $shortfall += max(0, $delta - $clawback);

                if ($clawback > 0 && $user) {
                    $idempotencyKey = "clawback:{$lot->id}:{$targetReversed}";
                    if (! CoinTransaction::query()->where('idempotency_key', $idempotencyKey)->exists()) {
                        $user->decrement('coins_balance', $clawback);
                        $lot->decrement('remaining', $clawback);

                        CoinTransaction::create([
                            'user_id' => $user->id,
                            'order_id' => $order->id,
                            'type' => 'spent',
                            'amount' => $clawback,
                            'status' => self::STATUS_AVAILABLE,
                            'reason' => 'return_clawback',
                            'idempotency_key' => $idempotencyKey,
                            'description' => "Reversed {$clawback} earned coins due to {$reasonContext} on order #{$order->order_number}",
                        ]);
                        $clawedBackAvailable += $clawback;
                    }
                }

                $lot->update([
                    'reversed_amount' => $alreadyReversed + $delta,
                    'description' => $lot->description." | Reversed {$targetReversed} coins ({$reasonContext})",
                ]);
            }

            if ($refundRedeemedCoins && $user && (int) $order->coins_redeemed > 0) {
                $totalRedeemed = (int) $order->coins_redeemed;
                $targetRefund = min($totalRedeemed, (int) round($totalRedeemed * $ratio));
                $alreadyRefunded = (int) CoinTransaction::query()
                    ->where('order_id', $order->id)
                    ->where('type', 'refunded')
                    ->sum('amount');
                $refundNow = max(0, $targetRefund - $alreadyRefunded);

                if ($refundNow > 0) {
                    $refundKey = $targetRefund >= $totalRedeemed && $alreadyRefunded === 0
                        ? 'refund_redeem:'.$order->id
                        : "refund_redeem:{$order->id}:{$targetRefund}";

                    if (! CoinTransaction::query()->where('idempotency_key', $refundKey)->exists()) {
                        $now = Carbon::now();
                        CoinTransaction::create([
                            'user_id' => $user->id,
                            'order_id' => $order->id,
                            'type' => 'refunded',
                            'amount' => $refundNow,
                            'reversed_amount' => 0,
                            'status' => self::STATUS_AVAILABLE,
                            'remaining' => $refundNow,
                            'available_at' => $now,
                            'expires_at' => $now->copy()->addMonths(self::expiryMonths()),
                            'idempotency_key' => $refundKey,
                            'description' => "Refunded {$refundNow} redeemed coins for {$reasonContext} on order #{$order->order_number}",
                        ]);
                        $user->increment('coins_balance', $refundNow);
                        $refundedRedeemed = $refundNow;
                    }
                }
            }

            if ($releaseCouponOnFull && $ratio >= 0.9999) {
                $usages = CouponUsage::query()->where('order_id', $order->id)->lockForUpdate()->get();
                foreach ($usages as $usage) {
                    $coupon = Coupon::query()->whereKey($usage->coupon_id)->lockForUpdate()->first();
                    if ($coupon && (int) $coupon->used_count > 0) {
                        $coupon->decrement('used_count');
                    }
                    $usage->delete();
                    $couponsReleased++;
                }
            }

            return [
                'ratio' => round($ratio, 4),
                'cancelled_pending' => $cancelledPending,
                'clawed_back_available' => $clawedBackAvailable,
                'uncollected_shortfall' => $shortfall,
                'refunded_redeemed' => $refundedRedeemed,
                'coupons_released' => $couponsReleased,
            ];
        });
    }

    /**
     * Reverses pending/earned reward coins AND refunds redeemed coins back to user balance when an order is cancelled.
     * Safe and idempotent to call inside an order lock transaction.
     *
     * @return array{cancelled_pending: int, refunded_redeemed: int}
     */
    public function reverseForCancelledOrder(Order $order): array
    {
        return DB::transaction(function () use ($order): array {
            $cancelledPending = 0;
            $refundedRedeemed = 0;

            $earnedLots = CoinTransaction::query()
                ->where('order_id', $order->id)
                ->where('type', 'earned')
                ->whereIn('status', [self::STATUS_PENDING, self::STATUS_AVAILABLE])
                ->lockForUpdate()
                ->get();

            $user = User::query()->whereKey($order->user_id)->lockForUpdate()->first();

            foreach ($earnedLots as $lot) {
                $lotAmount = (int) $lot->amount;
                if ($lot->status === self::STATUS_AVAILABLE && (int) $lot->remaining > 0 && $user) {
                    $clawback = min((int) $lot->remaining, max(0, (int) $user->coins_balance));
                    if ($clawback > 0) {
                        $user->decrement('coins_balance', $clawback);
                    }
                }

                if ($lotAmount > 0 || $lot->status === self::STATUS_PENDING) {
                    $originalAmount = $lotAmount > 0
                        ? $lotAmount
                        : (int) data_get($order->pricing_snapshot, 'coins_earned', 0);
                    $cancelledPending += $originalAmount;
                    $lot->update([
                        'amount' => 0,
                        'reversed_amount' => $originalAmount,
                        'remaining' => 0,
                        'status' => self::STATUS_CANCELLED,
                        'description' => "Cancelled {$originalAmount} coins: order #{$order->order_number} cancelled",
                    ]);
                }
            }

            $coinsRedeemed = (int) $order->coins_redeemed;
            if ($coinsRedeemed > 0 && $user) {
                $refundKey = 'refund_redeem:'.$order->id;
                $alreadyRefunded = CoinTransaction::query()->where('idempotency_key', $refundKey)->exists();

                if (! $alreadyRefunded) {
                    $now = Carbon::now();
                    CoinTransaction::create([
                        'user_id' => $user->id,
                        'order_id' => $order->id,
                        'type' => 'refunded',
                        'amount' => $coinsRedeemed,
                        'reversed_amount' => 0,
                        'status' => self::STATUS_AVAILABLE,
                        'remaining' => $coinsRedeemed,
                        'available_at' => $now,
                        'expires_at' => $now->copy()->addMonths(self::expiryMonths()),
                        'idempotency_key' => $refundKey,
                        'description' => "Refunded {$coinsRedeemed} redeemed coins for cancelled order #{$order->order_number}",
                    ]);
                    $user->increment('coins_balance', $coinsRedeemed);
                    $refundedRedeemed = $coinsRedeemed;
                }
            }

            return [
                'cancelled_pending' => $cancelledPending,
                'refunded_redeemed' => $refundedRedeemed,
            ];
        });
    }

    // ------------------------------------------------------------------ redemption (R6: Available only, oldest first)

    /**
     * Takes coins from the user's balance, oldest unexpired lot first, and writes the 'spent' row.
     * Called from order placement (inside its transaction).
     */
    public function spend(User $user, int $coins, Order $order): void
    {
        if ($coins <= 0) {
            return;
        }

        User::query()->whereKey($user->id)->lockForUpdate()->first();

        $left = $coins;
        $now = Carbon::now();
        $lots = CoinTransaction::query()
            ->where('user_id', $user->id)
            ->whereIn('type', self::CREDIT_TYPES)
            ->where('status', self::STATUS_AVAILABLE)
            ->where('remaining', '>', 0)
            ->where(function ($query) use ($now): void {
                $query->whereNull('expires_at')->orWhere('expires_at', '>', $now);
            })
            ->orderByRaw('COALESCE(available_at, created_at) asc')
            ->orderBy('id')
            ->lockForUpdate()
            ->get();

        foreach ($lots as $lot) {
            if ($left <= 0) {
                break;
            }
            $take = min((int) $lot->remaining, $left);
            $lot->decrement('remaining', $take);
            $left -= $take;
        }

        $user->decrement('coins_balance', $coins);

        CoinTransaction::create([
            'user_id' => $user->id,
            'order_id' => $order->id,
            'type' => 'spent',
            'amount' => $coins,
            'status' => self::STATUS_AVAILABLE,
            'reason' => self::REASON_REDEEMED,
            'description' => "Coins redeemed for discount on order #{$order->order_number}",
        ]);
    }

    // ------------------------------------------------------------------ R5: expiry

    /** @return int total coins expired in this run */
    public function expireDueCoins(?Carbon $now = null): int
    {
        $now ??= Carbon::now();
        $expired = 0;

        CoinTransaction::query()
            ->whereIn('type', self::CREDIT_TYPES)
            ->where('status', self::STATUS_AVAILABLE)
            ->where('remaining', '>', 0)
            ->whereNotNull('expires_at')
            ->where('expires_at', '<=', $now)
            ->orderBy('id')
            ->chunkById(200, function ($lots) use ($now, &$expired): void {
                foreach ($lots as $lot) {
                    $expired += $this->expireLot((int) $lot->id, $now);
                }
            });

        return $expired;
    }

    /** Expires the unspent part of one lot. Returns coins expired (0 when nothing to do). */
    public function expireLot(int $lotId, Carbon $now): int
    {
        return DB::transaction(function () use ($lotId, $now): int {
            $lot = CoinTransaction::query()->whereKey($lotId)->lockForUpdate()->first();
            if (! $lot
                || $lot->status !== self::STATUS_AVAILABLE
                || (int) $lot->remaining <= 0
                || ! $lot->expires_at
                || $lot->expires_at->gt($now)) {
                return 0;
            }

            $user = User::query()->whereKey($lot->user_id)->lockForUpdate()->firstOrFail();
            $coins = min((int) $lot->remaining, max(0, (int) $user->coins_balance));

            $lot->update(['remaining' => 0]);

            if ($coins <= 0) {
                return 0;
            }

            $user->decrement('coins_balance', $coins);
            CoinTransaction::create([
                'user_id' => $user->id,
                'order_id' => $lot->order_id,
                'type' => 'spent',
                'amount' => $coins,
                'status' => self::STATUS_AVAILABLE,
                'reason' => self::REASON_EXPIRED,
                'idempotency_key' => 'expire:'.$lot->id,
                'description' => 'Coins expired',
            ]);

            return $coins;
        });
    }

    // ------------------------------------------------------------------ Admin Manual Adjustments & UAT Maturity Controls

    /**
     * Atomically credit or debit a customer's available coins balance with a mandatory audit reason.
     */
    public function adjustManually(User $customer, string $direction, int $amount, string $reason, ?User $admin = null): CoinTransaction
    {
        $normalizedDirection = strtolower(trim($direction));
        $trimmedReason = trim($reason);

        if (! in_array($normalizedDirection, ['credit', 'debit'], true)) {
            throw new \InvalidArgumentException('Adjustment direction must be credit or debit.');
        }

        if ($amount <= 0) {
            throw new \InvalidArgumentException('Coin adjustment amount must be greater than zero.');
        }

        if ($trimmedReason === '') {
            throw new \InvalidArgumentException('Please provide a reason for the coin adjustment.');
        }

        $actorLabel = $admin?->name ?: 'Admin';

        return DB::transaction(function () use ($customer, $normalizedDirection, $amount, $trimmedReason, $actorLabel): CoinTransaction {
            $lockedUser = User::query()->whereKey($customer->id)->lockForUpdate()->firstOrFail();
            $now = Carbon::now();

            if ($normalizedDirection === 'credit') {
                $lockedUser->increment('coins_balance', $amount);

                return CoinTransaction::create([
                    'user_id' => $lockedUser->id,
                    'order_id' => null,
                    'type' => 'bonus',
                    'amount' => $amount,
                    'status' => self::STATUS_AVAILABLE,
                    'reason' => 'admin_adjustment',
                    'remaining' => $amount,
                    'available_at' => $now,
                    'expires_at' => $now->copy()->addMonths(self::expiryMonths()),
                    'description' => "Admin credit ({$actorLabel}): {$trimmedReason}",
                ]);
            }

            $available = max(0, (int) $lockedUser->coins_balance);
            if ($amount > $available) {
                throw new \InvalidArgumentException("Cannot debit {$amount} coins; customer only has {$available} available coins.");
            }

            $left = $amount;
            $lots = CoinTransaction::query()
                ->where('user_id', $lockedUser->id)
                ->whereIn('type', self::CREDIT_TYPES)
                ->where('status', self::STATUS_AVAILABLE)
                ->where('remaining', '>', 0)
                ->where(function ($query) use ($now): void {
                    $query->whereNull('expires_at')->orWhere('expires_at', '>', $now);
                })
                ->orderByRaw('COALESCE(available_at, created_at) asc')
                ->orderBy('id')
                ->lockForUpdate()
                ->get();

            foreach ($lots as $lot) {
                if ($left <= 0) {
                    break;
                }
                $take = min((int) $lot->remaining, $left);
                $lot->decrement('remaining', $take);
                $left -= $take;
            }

            $lockedUser->decrement('coins_balance', $amount);

            return CoinTransaction::create([
                'user_id' => $lockedUser->id,
                'order_id' => null,
                'type' => 'spent',
                'amount' => $amount,
                'status' => self::STATUS_AVAILABLE,
                'reason' => 'admin_adjustment',
                'remaining' => 0,
                'description' => "Admin debit ({$actorLabel}): {$trimmedReason}",
            ]);
        });
    }

    /**
     * UAT / admin helper to mature a single pending earned coin lot immediately when order is not cancelled/returned.
     */
    public function forceMatureLot(int $lotId, ?User $admin = null, ?Carbon $now = null): string
    {
        $now ??= Carbon::now();
        $actorLabel = $admin?->name ?: 'Admin';

        return DB::transaction(function () use ($lotId, $now, $actorLabel): string {
            $lot = CoinTransaction::query()->whereKey($lotId)->lockForUpdate()->first();
            if (! $lot || $lot->type !== 'earned' || $lot->status !== self::STATUS_PENDING) {
                return 'skipped';
            }

            $order = $lot->order_id ? Order::query()->find($lot->order_id) : null;
            if (! $order || in_array($order->status, ['cancelled', 'returned'], true)) {
                $lot->update(['status' => self::STATUS_CANCELLED]);

                return 'cancelled';
            }

            $user = User::query()->whereKey($lot->user_id)->lockForUpdate()->firstOrFail();

            $lot->update([
                'status' => self::STATUS_AVAILABLE,
                'remaining' => (int) $lot->amount,
                'available_at' => $now,
                'expires_at' => $now->copy()->addMonths(self::expiryMonths()),
                'description' => "Coins matured early by {$actorLabel} for order #{$order->order_number}",
            ]);
            $user->increment('coins_balance', (int) $lot->amount);

            return 'unlocked';
        });
    }

    /**
     * UAT / admin helper to mark an unexpired available lot due and run standard FIFO expiry on it.
     */
    public function forceExpireLot(int $lotId, ?Carbon $now = null): int
    {
        $now ??= Carbon::now();

        DB::transaction(function () use ($lotId, $now): void {
            $lot = CoinTransaction::query()->whereKey($lotId)->lockForUpdate()->first();
            if ($lot && $lot->status === self::STATUS_AVAILABLE && (int) $lot->remaining > 0) {
                $lot->update(['expires_at' => $now->copy()->subSecond()]);
            }
        });

        return $this->expireLot($lotId, $now);
    }
}
