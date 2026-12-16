<?php

namespace App\Services\Ecommerce;

use App\Jobs\SendLifecycleWhatsAppJob;
use App\Models\Order;
use App\Models\OrderReturn;
use App\Models\OrderReturnHistory;
use App\Models\Payment;
use App\Models\User;
use App\Services\InventoryBatchService;
use App\Services\Loyalty\CoinLedgerService;
use App\Services\Payments\RefundProcessingService;
use App\Support\OrderFlow;
use Illuminate\Support\Facades\DB;

/** Applies return review decisions, timeline tracking, restocking, benefit reversal, and async refunds. */
class OrderReturnAdminService
{
    /** @param array{status: string, refund_amount: int|float|string, restock_to_batch?: bool|null, admin_note?: string|null} $data */
    public function updateStatus(OrderReturn $orderReturn, array $data, int $adminId): OrderReturn
    {
        return DB::transaction(function () use ($orderReturn, $data, $adminId): OrderReturn {
            $lockedReturn = OrderReturn::query()->whereKey($orderReturn->id)->lockForUpdate()->firstOrFail();
            $previousStatus = $lockedReturn->status;
            $previousNote = $lockedReturn->admin_note;

            $restockRequested = (bool) ($data['restock_to_batch'] ?? false);
            unset($data['restock_to_batch']);

            $lockedReturn->update($data);

            $adminUser = User::query()->find($adminId);
            $actorName = $adminUser?->name ?: "Admin #{$adminId}";
            $newStatus = (string) $lockedReturn->status;
            $remark = isset($data['admin_note']) && trim((string) $data['admin_note']) !== ''
                ? trim((string) $data['admin_note'])
                : null;

            $statusChanged = $previousStatus !== $newStatus;
            $noteChanged = $remark !== null && $remark !== trim((string) $previousNote);

            if ($statusChanged || $noteChanged) {
                OrderReturnHistory::create([
                    'order_return_id' => $lockedReturn->id,
                    'from_status' => $previousStatus,
                    'to_status' => $newStatus,
                    'event_type' => $statusChanged ? 'status_change' : 'note_added',
                    'actor_type' => 'admin',
                    'actor_id' => $adminId,
                    'actor_name' => $actorName,
                    'remark' => $remark ?: ($statusChanged ? 'Status updated to '.OrderFlow::returnStatusLabel($newStatus).'.' : null),
                    'metadata' => [
                        'refund_amount' => (float) $lockedReturn->refund_amount,
                    ],
                ]);
            }

            $order = $lockedReturn->order()->with('payments')->lockForUpdate()->first();
            if (! $order) {
                return $lockedReturn;
            }

            if (in_array($newStatus, ['approved', 'pickup_scheduled', 'pickup_done', 'in_transit', 'product_received'], true)) {
                $order->update(['admin_note' => $data['admin_note'] ?? $order->admin_note]);
            }

            if (in_array($newStatus, OrderFlow::REFUND_PHASE_RETURN_STATUSES, true)) {
                if ($restockRequested && ! $lockedReturn->restocked_at) {
                    $lockedReturn->loadMissing('items.orderItem');
                    $restockedUnits = app(InventoryBatchService::class)->restockReturnedItemsToBatch($order, $lockedReturn->items);
                    $lockedReturn->forceFill([
                        'restock_to_batch' => true,
                        'restocked_at' => now(),
                        'admin_note' => trim(($lockedReturn->admin_note ? $lockedReturn->admin_note."\n" : '')."Restocked {$restockedUnits} unit(s) back to original unexpired batch(es)."),
                    ])->save();

                    OrderReturnHistory::create([
                        'order_return_id' => $lockedReturn->id,
                        'from_status' => $newStatus,
                        'to_status' => $newStatus,
                        'event_type' => 'restocked',
                        'actor_type' => 'admin',
                        'actor_id' => $adminId,
                        'actor_name' => $actorName,
                        'remark' => "Restocked {$restockedUnits} returned unit(s) back into original unexpired batch(es).",
                        'metadata' => ['restocked_units' => $restockedUnits],
                    ]);
                }

                // Reverse earned NB coins (both pending & already-unlocked available) + proportional redeemed coins + coupon on full return.
                $reversal = app(CoinLedgerService::class)->reverseBenefitsForOrderReturn($order, true, true);
                $reversalParts = [];
                if ($reversal['cancelled_pending'] > 0) {
                    $reversalParts[] = "Cancelled {$reversal['cancelled_pending']} pending coins";
                }
                if ($reversal['clawed_back_available'] > 0) {
                    $reversalParts[] = "Clawed back {$reversal['clawed_back_available']} unlocked coins";
                }
                if ($reversal['uncollected_shortfall'] > 0) {
                    $reversalParts[] = "Shortfall {$reversal['uncollected_shortfall']} coins (already spent)";
                }
                if ($reversal['refunded_redeemed'] > 0) {
                    $reversalParts[] = "Refunded {$reversal['refunded_redeemed']} redeemed coins";
                }
                if ($reversal['coupons_released'] > 0) {
                    $reversalParts[] = 'Released coupon usage';
                }

                if ($reversalParts !== []) {
                    OrderReturnHistory::create([
                        'order_return_id' => $lockedReturn->id,
                        'from_status' => $newStatus,
                        'to_status' => $newStatus,
                        'event_type' => 'benefits_reversed',
                        'actor_type' => 'system',
                        'actor_id' => $adminId,
                        'actor_name' => $actorName,
                        'remark' => implode(' · ', $reversalParts).'.',
                        'metadata' => $reversal,
                    ]);
                }

                $refundService = app(RefundProcessingService::class);
                $refundService->reconcileFullReturnOrderStatus($order, $adminId);

                if ($newStatus === 'refund_processed') {
                    $refundService->initiateForReturn($lockedReturn, $adminId, $remark);
                } elseif ($newStatus === 'completed') {
                    $this->handleManualCompletion($lockedReturn, $order, $adminId, $actorName);
                }
            }

            if ($statusChanged && in_array($newStatus, ['approved', 'pickup_scheduled', 'rejected', 'completed'], true)) {
                $returnId = $lockedReturn->id;
                $orderId = $order->id;
                $phone = $order->customer_phone ?: $order->shipping_phone;
                $customerName = $order->customer_name ?: 'Customer';
                $returnNumber = (string) $lockedReturn->return_number;
                $orderNumber = (string) $order->order_number;
                $refundFormatted = 'Rs. '.number_format((float) $lockedReturn->refund_amount, 2);

                if ($phone) {
                    $waEvent = match ($newStatus) {
                        'approved', 'pickup_scheduled' => 'return_approved',
                        'rejected' => 'return_rejected',
                        'completed' => 'return_refund_completed',
                        default => null,
                    };

                    if ($waEvent) {
                        $waValues = $waEvent === 'return_refund_completed'
                            ? [
                                'customer_name' => $customerName,
                                'return_number' => $returnNumber,
                                'refund_amount' => $refundFormatted,
                            ]
                            : [
                                'customer_name' => $customerName,
                                'return_number' => $returnNumber,
                                'order_number' => $orderNumber,
                            ];

                        SendLifecycleWhatsAppJob::dispatch(
                            event: $waEvent,
                            entityType: 'order_return',
                            entityId: $returnId,
                            phone: $phone,
                            customerName: $customerName,
                            values: $waValues,
                            orderId: $orderId,
                        );
                    }
                }
            }

            return $lockedReturn->fresh();
        });
    }

    private function handleManualCompletion(OrderReturn $orderReturn, Order $order, int $adminId, string $actorName): void
    {
        $provider = strtolower((string) $order->payment_method);

        $orderReturn->forceFill([
            'gateway_refund_status' => 'completed',
            'refund_initiated_at' => $orderReturn->refund_initiated_at ?? now(),
            'refund_completed_at' => $orderReturn->refund_completed_at ?? now(),
            'refund_initiated_by' => $orderReturn->refund_initiated_by ?? $adminId,
            'refund_failure_reason' => null,
        ])->save();

        $refundPayment = Payment::query()
            ->where('order_return_id', $orderReturn->id)
            ->where('transaction_type', 'refund')
            ->latest('id')
            ->first();

        if ($refundPayment && $refundPayment->status !== 'refunded') {
            $refundPayment->forceFill([
                'status' => 'refunded',
                'paid_at' => now(),
                'notes' => trim(($refundPayment->notes ?? '')." | Marked Refund Completed by {$actorName}"),
            ])->save();
        } elseif (! $refundPayment && (float) $orderReturn->refund_amount > 0) {
            Payment::create([
                'order_id' => $order->id,
                'order_return_id' => $orderReturn->id,
                'provider' => $provider ?: 'cod',
                'transaction_type' => 'refund',
                'status' => 'refunded',
                'currency' => $order->currency ?: 'INR',
                'amount' => $orderReturn->refund_amount,
                'initiated_by' => $adminId,
                'paid_at' => now(),
                'notes' => "Return #{$orderReturn->return_number} marked Refund Completed by {$actorName}",
            ]);
        }

        $receivedAmount = OrderReturnService::receivedAmountForOrder($order);
        $settledSum = (float) Payment::query()
            ->where('order_id', $order->id)
            ->where('transaction_type', 'refund')
            ->whereIn('status', ['refunded', 'success', 'paid'])
            ->sum('amount');

        $nextPaymentStatus = $settledSum >= ($receivedAmount - 0.01) ? 'refunded' : 'partially_refunded';
        if ($order->payment_status !== $nextPaymentStatus && $order->payment_status !== 'refunded') {
            $order->forceFill(['payment_status' => $nextPaymentStatus])->save();
        }

        $latestCapture = $order->payments()
            ->where(fn ($q) => $q->where('transaction_type', 'capture')->orWhereNull('transaction_type'))
            ->latest('id')
            ->first();
        if ($latestCapture && $provider === 'cod' && $order->status === 'returned') {
            $latestCapture->update([
                'status' => 'refunded',
                'notes' => trim(($latestCapture->notes ?? '').' | Return completed and COD refund transferred'),
            ]);
        }
    }
}
