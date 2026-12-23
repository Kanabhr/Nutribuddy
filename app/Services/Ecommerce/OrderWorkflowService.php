<?php

namespace App\Services\Ecommerce;

use App\Events\OrderPaid;
use App\Models\Coupon;
use App\Models\CouponUsage;
use App\Models\Order;
use App\Services\InventoryBatchService;
use App\Services\Loyalty\CoinLedgerService;
use App\Services\StockService;
use App\Support\OrderFlow;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Validation\ValidationException;

/** Coordinates order state changes, payment effects, stock/coin reversals, and audit history. */
class OrderWorkflowService
{
    /** @param array{status: string, fulfillment_status?: string|null, payment_status?: string|null, admin_note?: string|null} $data */
    public function updateStatusByAdmin(Order $order, array $data, int $adminId): bool
    {
        $orderBecamePaid = false;
        $updated = DB::transaction(function () use ($order, $data, $adminId, &$orderBecamePaid): bool {
            $order = Order::query()->whereKey($order->id)->lockForUpdate()->firstOrFail();
            $data['fulfillment_status'] = $data['fulfillment_status'] ?? $order->fulfillment_status;
            // Refund states come from settled refunds; the order form must not set them back to paid.
            $data['payment_status'] = in_array($order->payment_status, ['refunded', 'partially_refunded'], true)
                ? $order->payment_status
                : ($data['payment_status'] ?? $order->payment_status);

            if (! OrderFlow::canAdminMoveTo($order->status, $data['status'])) {
                return false;
            }

            if ($data['status'] === 'cancelled' && $order->status !== 'cancelled') {
                return $this->applyCancellation(
                    $order,
                    $adminId,
                    'Cancelled by admin',
                    $data['admin_note'] ?? null,
                    false
                );
            }

            if (in_array($data['status'], ['confirmed', 'processing'], true)) {
                if (strtolower((string) $order->payment_status) === 'failed') {
                    abort(422, 'Cannot confirm an order whose payment has failed.');
                }
                $order->loadMissing('items');
                $stockAlreadyHeld = $order->status !== 'cancelled'
                    && $order->items->every(fn ($item) => empty(data_get($item->item_snapshot, 'stock_returned_at')));
                app(StockService::class)->assertOrderItemsAvailableForConfirmation($order, $stockAlreadyHeld);
            }

            if (in_array($data['status'], ['packed', 'shipped', 'delivered'], true)) {
                $batchCheck = app(InventoryBatchService::class)->hasCompleteBatchAllocations($order);
                if (! $batchCheck['complete']) {
                    throw ValidationException::withMessages([
                        'status' => [
                            'Select inventory batches for all batch-tracked items before marking order as '
                            .ucfirst($data['status']).': '.implode(', ', $batchCheck['missing']),
                        ],
                    ]);
                }
            }

            $previousStatus = $order->status;
            $previousFulfillmentStatus = $order->fulfillment_status;
            $previousPaymentStatus = $order->payment_status;
            $order->update($data);

            if ($order->status === 'delivered' && $order->payment_method === 'cod' && $order->payment_status === 'pending') {
                $order->update(['payment_status' => 'paid']);
                $latestPayment = $order->payments()->latest()->lockForUpdate()->first();
                $latestPayment?->update([
                    'status' => 'paid',
                    'paid_at' => now(),
                    'notes' => trim(($latestPayment->notes ?? '').' | Marked paid on delivery by admin'),
                ]);
            }

            $orderBecamePaid = $previousPaymentStatus !== 'paid' && $order->payment_status === 'paid';

            $order->statusHistories()->create([
                'from_status' => $previousStatus,
                'to_status' => $data['status'],
                'from_fulfillment_status' => $previousFulfillmentStatus,
                'to_fulfillment_status' => $data['fulfillment_status'],
                'updated_by' => $adminId,
                'note' => trim(
                    ($previousPaymentStatus !== $order->payment_status
                        ? 'Payment: '.str_replace('_', ' ', (string) $previousPaymentStatus).' to '.str_replace('_', ' ', (string) $order->payment_status).'. '
                        : '')
                    .($data['admin_note'] ?? '')
                ) ?: null,
            ]);

            return true;
        });

        if ($updated) {
            $order->refresh();
        }

        if ($orderBecamePaid) {
            Event::dispatch(new OrderPaid($order));
        }

        return $updated;
    }

    public function cancelByCustomer(Order $order, int $userId, ?string $reason = null, ?string $comments = null): bool
    {
        $cancelled = DB::transaction(function () use ($order, $userId, $reason, $comments): bool {
            $order = Order::query()->whereKey($order->id)->lockForUpdate()->firstOrFail();
            if (! OrderFlow::canMoveTo($order->status, 'cancelled')) {
                return false;
            }

            return $this->applyCancellation(
                $order,
                $userId,
                $reason ?: 'Cancelled by customer',
                $comments,
                true
            );
        });

        if ($cancelled) {
            $order->refresh();
        }

        return $cancelled;
    }

    /**
     * Performs status transition, coin reversal, coupon release, and history logging inside an active DB transaction.
     * Inventory restock & Shiprocket cancellation fire via OrderObserver::updated.
     */
    private function applyCancellation(
        Order $order,
        int $actorId,
        string $reason,
        ?string $note,
        bool $byCustomer
    ): bool {
        $previousStatus = $order->status;
        $previousFulfillmentStatus = $order->fulfillment_status;
        $cleanReason = trim($reason);
        $cleanNote = $note !== null && trim($note) !== '' ? trim($note) : null;

        $order->update([
            'status' => 'cancelled',
            'fulfillment_status' => $previousFulfillmentStatus === 'fulfilled' ? 'fulfilled' : 'unfulfilled',
            'cancellation_reason' => $cleanReason,
            'cancellation_note' => $cleanNote,
            'cancelled_at' => now(),
            'cancelled_by' => $actorId,
            'admin_note' => trim(($byCustomer ? 'Cancelled by customer: ' : 'Cancelled by admin: ').$cleanReason.($cleanNote ? " — {$cleanNote}" : '')),
        ]);

        // 1. Reverse pending earned coins and refund any redeemed coins back to wallet balance.
        $coinReversal = app(CoinLedgerService::class)->reverseForCancelledOrder($order);

        // 2. Release coupon usage when cancelled before shipment.
        $usages = CouponUsage::query()->where('order_id', $order->id)->get();
        foreach ($usages as $usage) {
            $coupon = Coupon::query()->whereKey($usage->coupon_id)->lockForUpdate()->first();
            if ($coupon && (int) $coupon->used_count > 0) {
                $coupon->decrement('used_count');
            }
            $usage->delete();
        }

        $noteParts = [
            $byCustomer ? 'Cancelled by customer from user panel.' : 'Cancelled by admin.',
            "Reason: {$cleanReason}.",
        ];
        if ($cleanNote) {
            $noteParts[] = "Details: {$cleanNote}.";
        }
        if ($coinReversal['refunded_redeemed'] > 0) {
            $noteParts[] = "Refunded {$coinReversal['refunded_redeemed']} redeemed NB coins to wallet.";
        }
        if ($coinReversal['cancelled_pending'] > 0) {
            $noteParts[] = "Cancelled {$coinReversal['cancelled_pending']} pending NB coins.";
        }
        if ($order->payment_status === 'paid') {
            $noteParts[] = 'Order was paid — refund processing required.';
        }

        $order->statusHistories()->create([
            'from_status' => $previousStatus,
            'to_status' => 'cancelled',
            'from_fulfillment_status' => $previousFulfillmentStatus,
            'to_fulfillment_status' => $order->fulfillment_status,
            'updated_by' => $actorId,
            'note' => implode(' ', $noteParts),
        ]);

        return true;
    }
}
