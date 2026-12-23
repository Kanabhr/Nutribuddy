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
use Illuminate\Validation\ValidationException;

/** Applies return review decisions, timeline tracking, restocking, benefit reversal, and async refunds. */
class OrderReturnAdminService
{
    /** @param array{status: string, refund_amount: int|float|string, refund_override_reason?: string|null, refund_arn?: string|null, restock_to_batch?: bool|null, admin_note?: string|null} $data */
    public function updateStatus(OrderReturn $orderReturn, array $data, int $adminId): OrderReturn
    {
        return DB::transaction(function () use ($orderReturn, $data, $adminId): OrderReturn {
            $lockedReturn = OrderReturn::query()->whereKey($orderReturn->id)->lockForUpdate()->firstOrFail();
            $previousStatus = $lockedReturn->status;
            $previousNote = $lockedReturn->admin_note;

            $restockRequested = (bool) ($data['restock_to_batch'] ?? false);
            $overrideReason = isset($data['refund_override_reason']) ? trim((string) $data['refund_override_reason']) : null;
            unset($data['restock_to_batch'], $data['refund_override_reason']);

            $adminUser = User::query()->find($adminId);
            $actorName = $adminUser?->name ?: "Admin #{$adminId}";

            $order = $lockedReturn->order()->with('payments')->lockForUpdate()->first();
            $requestedAmount = round((float) ($data['refund_amount'] ?? $lockedReturn->refund_amount), 2);
            $returnedItemsCap = OrderReturnService::returnedItemsCapForReturn($lockedReturn);
            $remainingOrderCap = $order
                ? round(max(0.0, OrderReturnService::receivedAmountForOrder($order) - OrderReturnService::allocatedRefundAmountForOrder($order, $lockedReturn->id)), 2)
                : $returnedItemsCap;

            if ($requestedAmount > ($remainingOrderCap + 0.01)) {
                throw ValidationException::withMessages([
                    'refund_amount' => ['Refund amount (INR '.number_format($requestedAmount, 2).') exceeds remaining refundable order total (INR '.number_format($remainingOrderCap, 2).').'],
                ]);
            }

            $overrideRequestedThisSave = false;
            if ($requestedAmount > ($returnedItemsCap + 0.01)) {
                $alreadyApprovedForAmount = OrderReturnService::hasApprovedRefundOverride($lockedReturn)
                    && abs((float) $lockedReturn->refund_override_amount - $requestedAmount) <= 0.01;

                if (! $alreadyApprovedForAmount) {
                    if ($overrideReason === null || $overrideReason === '') {
                        throw ValidationException::withMessages([
                            'refund_override_reason' => ['A reason is required to request a refund above the returned items value (INR '.number_format($returnedItemsCap, 2).').'],
                        ]);
                    }

                    $targetStatus = (string) ($data['status'] ?? $lockedReturn->status);
                    if (in_array($targetStatus, ['refund_processed', 'completed'], true)) {
                        throw ValidationException::withMessages([
                            'status' => ['Refunds above the returned items value (INR '.number_format($returnedItemsCap, 2).') require approval from a second admin before marking Refund Processed or Completed.'],
                        ]);
                    }

                    // Keep active refund_amount capped until a second admin approves the override.
                    $data['refund_amount'] = min((float) $lockedReturn->refund_amount, $returnedItemsCap);
                    $data['refund_override_amount'] = $requestedAmount;
                    $data['refund_override_reason'] = $overrideReason;
                    $data['refund_override_requested_by'] = $adminId;
                    $data['refund_override_requested_at'] = now();
                    $data['refund_override_approved_by'] = null;
                    $data['refund_override_approved_at'] = null;
                    $overrideRequestedThisSave = true;
                }
            } else {
                $data['refund_override_amount'] = null;
                $data['refund_override_reason'] = null;
                $data['refund_override_requested_by'] = null;
                $data['refund_override_requested_at'] = null;
                $data['refund_override_approved_by'] = null;
                $data['refund_override_approved_at'] = null;
            }

            $data = $this->applyCodPayoutRules($lockedReturn, $order, $data);

            $lockedReturn->update($data);

            if ($overrideRequestedThisSave) {
                OrderReturnHistory::create([
                    'order_return_id' => $lockedReturn->id,
                    'from_status' => $previousStatus,
                    'to_status' => $lockedReturn->status,
                    'event_type' => 'refund_override_requested',
                    'actor_type' => 'admin',
                    'actor_id' => $adminId,
                    'actor_name' => $actorName,
                    'remark' => 'Requested refund override to INR '.number_format($requestedAmount, 2).' (cap INR '.number_format($returnedItemsCap, 2).'): '.$overrideReason,
                    'metadata' => [
                        'requested_amount' => $requestedAmount,
                        'returned_items_cap' => $returnedItemsCap,
                    ],
                ]);
            }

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
                    // A COD refund with its UTR on file has already been sent, so the order is refunded now.
                    if (strtolower((string) $order->payment_method) === 'cod' && filled($lockedReturn->refund_arn)) {
                        $this->recordManualRefund($lockedReturn, $order, $adminId, $actorName);
                    }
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

    public function approveRefundOverride(OrderReturn $orderReturn, int $adminId): OrderReturn
    {
        return DB::transaction(function () use ($orderReturn, $adminId): OrderReturn {
            $lockedReturn = OrderReturn::query()->whereKey($orderReturn->id)->lockForUpdate()->firstOrFail();

            if ($lockedReturn->refund_override_amount === null || $lockedReturn->refund_override_requested_by === null || ! filled($lockedReturn->refund_override_reason)) {
                throw ValidationException::withMessages([
                    'refund_override' => ['There is no pending refund override request on this return.'],
                ]);
            }

            if ((int) $lockedReturn->refund_override_requested_by === $adminId) {
                throw ValidationException::withMessages([
                    'refund_override' => ['A different admin user must approve a refund override.'],
                ]);
            }

            $order = $lockedReturn->order()->with('payments')->lockForUpdate()->first();
            $overrideAmount = round((float) $lockedReturn->refund_override_amount, 2);
            if ($order) {
                $remainingOrderCap = round(max(0.0, OrderReturnService::receivedAmountForOrder($order) - OrderReturnService::allocatedRefundAmountForOrder($order, $lockedReturn->id)), 2);
                if ($overrideAmount > ($remainingOrderCap + 0.01)) {
                    throw ValidationException::withMessages([
                        'refund_override' => ['Requested override (INR '.number_format($overrideAmount, 2).') exceeds remaining refundable order total (INR '.number_format($remainingOrderCap, 2).').'],
                    ]);
                }
            }

            $lockedReturn->forceFill([
                'refund_amount' => $overrideAmount,
                'refund_override_approved_by' => $adminId,
                'refund_override_approved_at' => now(),
            ])->save();

            $adminUser = User::query()->find($adminId);
            $actorName = $adminUser?->name ?: "Admin #{$adminId}";

            OrderReturnHistory::create([
                'order_return_id' => $lockedReturn->id,
                'from_status' => $lockedReturn->status,
                'to_status' => $lockedReturn->status,
                'event_type' => 'refund_override_approved',
                'actor_type' => 'admin',
                'actor_id' => $adminId,
                'actor_name' => $actorName,
                'remark' => 'Second-admin approved refund override of INR '.number_format($overrideAmount, 2).'.',
                'metadata' => [
                    'approved_amount' => $overrideAmount,
                    'requested_by' => (int) $lockedReturn->refund_override_requested_by,
                ],
            ]);

            return $lockedReturn->fresh();
        });
    }

    /**
     * NB-012: a COD refund is paid by hand, so it cannot be marked processed or completed until we know
     * where the money goes and have the UTR / reference that proves it was sent.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function applyCodPayoutRules(OrderReturn $orderReturn, ?Order $order, array $data): array
    {
        $reference = trim((string) ($data['refund_arn'] ?? ''));
        unset($data['refund_arn']);

        // Gateway refunds get their reference from the gateway, never from this form.
        if (! $order || strtolower((string) $order->payment_method) !== 'cod') {
            return $data;
        }

        $targetStatus = (string) ($data['status'] ?? $orderReturn->status);
        if (! in_array($targetStatus, OrderFlow::REFUND_PHASE_RETURN_STATUSES, true)) {
            return $data;
        }

        $payout = $orderReturn->refund_payout_snapshot ?: $order->user?->fullRefundPayoutSnapshot();
        $reference = $reference !== '' ? $reference : trim((string) $orderReturn->refund_arn);
        $amount = (float) ($data['refund_amount'] ?? $orderReturn->refund_amount);

        // Only a move into a refund status is blocked, so notes on older closed returns can still be saved.
        if ($targetStatus !== $orderReturn->status && $amount > 0) {
            $errors = [];
            if (empty($payout)) {
                $errors['status'] = ['Customer has not added UPI or bank refund details yet. Ask them to add these in My Account > Personal Info before processing this COD refund.'];
            }
            if ($reference === '') {
                $errors['refund_arn'] = ['Enter the UTR / payment reference of the COD refund transfer.'];
            }
            if ($errors !== []) {
                throw ValidationException::withMessages($errors);
            }
        }

        if (! empty($payout)) {
            $data['refund_payout_snapshot'] = $payout;
        }
        if ($reference !== '') {
            $data['refund_arn'] = $reference;
        }

        return $data;
    }

    private function handleManualCompletion(OrderReturn $orderReturn, Order $order, int $adminId, string $actorName): void
    {
        $orderReturn->forceFill([
            'gateway_refund_status' => 'completed',
            'refund_initiated_at' => $orderReturn->refund_initiated_at ?? now(),
            'refund_completed_at' => $orderReturn->refund_completed_at ?? now(),
            'refund_initiated_by' => $orderReturn->refund_initiated_by ?? $adminId,
            'refund_failure_reason' => null,
        ])->save();

        $this->recordManualRefund($orderReturn, $order, $adminId, $actorName);
    }

    /** Record the settled refund payment and move the order to refunded / partially refunded. Safe to repeat. */
    private function recordManualRefund(OrderReturn $orderReturn, Order $order, int $adminId, string $actorName): void
    {
        $provider = strtolower((string) $order->payment_method);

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
                'notes' => "Return #{$orderReturn->return_number} marked Refund Completed by {$actorName}".($orderReturn->refund_arn ? " | Ref: {$orderReturn->refund_arn}" : ''),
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
