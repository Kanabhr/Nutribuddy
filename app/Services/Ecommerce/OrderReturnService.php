<?php

namespace App\Services\Ecommerce;

use App\Models\Order;
use App\Models\OrderItem;
use App\Models\OrderReturn;
use App\Models\OrderReturnHistory;
use App\Models\OrderReturnItem;
use App\Models\Payment;
use App\Services\Loyalty\CoinLedgerService;
use App\Support\OrderFlow;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

/**
 * Validates returnable quantities and creates return records atomically.
 */
class OrderReturnService
{
    /**
     * Resolves the total amount actually received for an order (including GST, shipping, and payment fees),
     * preferring verified captured payment totals when recorded and falling back to order.grand_total.
     */
    public static function receivedAmountForOrder(Order $order): float
    {
        $capturedSum = (float) Payment::query()
            ->where('order_id', $order->id)
            ->where(function ($q): void {
                $q->where('transaction_type', 'capture')->orWhereNull('transaction_type');
            })
            ->whereIn('status', ['success', 'paid', 'captured'])
            ->sum('amount');

        if ($capturedSum > 0) {
            return round($capturedSum, 2);
        }

        return round(max(0.0, (float) $order->grand_total), 2);
    }

    /**
     * Sum of active/approved return refunds plus any standalone direct order refunds already allocated.
     */
    public static function allocatedRefundAmountForOrder(Order $order, ?int $excludeReturnId = null): float
    {
        $returnsTotal = (float) OrderReturn::query()
            ->where('order_id', $order->id)
            ->when($excludeReturnId !== null, fn ($q) => $q->where('id', '!=', $excludeReturnId))
            ->whereIn('status', OrderFlow::ACTIVE_RETURN_STATUSES)
            ->sum('refund_amount');

        $directOrderRefunds = (float) Payment::query()
            ->where('order_id', $order->id)
            ->where('transaction_type', 'refund')
            ->whereNull('order_return_id')
            ->whereIn('status', ['initiated', 'processing', 'refunded', 'success', 'paid'])
            ->sum('amount');

        return round($returnsTotal + $directOrderRefunds, 2);
    }

    /**
     * Maximum default refund allowed for a return based strictly on the returned line items'
     * proportional share of the paid order total (including their share of discount and GST).
     */
    public static function returnedItemsCapForReturn(OrderReturn $orderReturn): float
    {
        $orderReturn->loadMissing(['order.items', 'items.orderItem']);
        $order = $orderReturn->order;
        if (! $order) {
            return round(max(0.0, (float) $orderReturn->refund_amount), 2);
        }

        $receivedAmount = self::receivedAmountForOrder($order);
        $alreadyAllocated = self::allocatedRefundAmountForOrder($order, $orderReturn->id);
        $remainingRefundable = round(max(0.0, $receivedAmount - $alreadyAllocated), 2);

        if ($orderReturn->items->isEmpty() || $order->items->isEmpty()) {
            return $remainingRefundable;
        }

        $itemGrossWeight = static function (OrderItem $item): float {
            $gross = max(0.0, (float) $item->line_total + (float) $item->tax_amount);
            if ($gross <= 0) {
                $gross = max(0.0, (float) $item->unit_price * max(1, (int) $item->quantity));
            }

            return $gross;
        };

        $totalOrderWeight = (float) $order->items->sum($itemGrossWeight);
        $returnedWeight = 0.0;
        foreach ($orderReturn->items as $returnItem) {
            $orderItem = $returnItem->orderItem;
            if (! $orderItem) {
                continue;
            }
            $returnedWeight += $itemGrossWeight($orderItem) * ($returnItem->quantity / max(1, (int) $orderItem->quantity));
        }

        if ($totalOrderWeight > 0 && $receivedAmount > 0) {
            $proportional = round($receivedAmount * ($returnedWeight / $totalOrderWeight), 2);

            return round(min($remainingRefundable, $proportional), 2);
        }

        $fallbackTotal = round((float) $orderReturn->items->sum('line_total'), 2);

        return $fallbackTotal > 0 ? round(min($remainingRefundable, $fallbackTotal), 2) : $remainingRefundable;
    }

    /**
     * NB-001: a direct order refund pays out everything still refundable, so it is only for orders where the
     * customer keeps nothing. A partial return must go through the return, with its cap and second approval.
     */
    public static function directRefundBlockReason(Order $order): ?string
    {
        if ($order->status === 'cancelled') {
            return null;
        }

        if ($order->status !== 'returned') {
            return 'Direct refunds are only for cancelled or fully returned orders. Refund a delivered order through its return request.';
        }

        $returns = $order->returns()->with('items')->get();
        if ($returns->isEmpty()) {
            return null;
        }

        $orderedQty = (int) $order->items()->sum('quantity');
        $returnedQty = (int) $returns->whereIn('status', OrderFlow::ACTIVE_RETURN_STATUSES)
            ->sum(fn (OrderReturn $return): int => (int) $return->items->sum('quantity'));

        return $returnedQty < $orderedQty
            ? "Only {$returnedQty} of {$orderedQty} items were returned. Refund them through the return request; a higher amount needs a reason and a second admin's approval there."
            : null;
    }

    public static function hasApprovedRefundOverride(OrderReturn $orderReturn): bool
    {
        return $orderReturn->refund_override_approved_by !== null
            && $orderReturn->refund_override_requested_by !== null
            && (int) $orderReturn->refund_override_approved_by !== (int) $orderReturn->refund_override_requested_by
            && filled($orderReturn->refund_override_reason);
    }

    /**
     * @param  array{reason: string, comments?: string|null, items: array<int, array{order_item_id: int, quantity: int}>}  $validated
     * @param  array<int, UploadedFile>  $attachments
     * @return array{success: bool, message?: string, errors?: array<int, string>, return?: OrderReturn}
     */
    public function create(Order $order, array $validated, array $attachments = []): array
    {
        $storedPaths = [];

        try {
            return DB::transaction(function () use ($order, $validated, $attachments, &$storedPaths): array {
                $lockedOrder = Order::query()->whereKey($order->id)->lockForUpdate()->firstOrFail();
                if ($lockedOrder->status !== 'delivered') {
                    return ['success' => false, 'message' => 'Return allowed only for delivered orders.'];
                }

                // R4: returns are accepted only within the return window after delivery.
                if (! app(CoinLedgerService::class)->isWithinReturnWindow($lockedOrder)) {
                    return ['success' => false, 'message' => 'The '.CoinLedgerService::returnWindowDays().'-day return window for this order has passed.'];
                }

                $returnLines = collect($validated['items'])
                    ->mapWithKeys(fn ($line) => [(int) $line['order_item_id'] => (int) $line['quantity']]);
                $orderItems = OrderItem::query()
                    ->where('order_id', $lockedOrder->id)
                    ->whereIn('id', $returnLines->keys())
                    ->lockForUpdate()
                    ->with('returnItems.returnRequest')
                    ->get()
                    ->keyBy('id');

                $invalidLines = [];
                $validLines = [];

                foreach ($returnLines as $orderItemId => $quantity) {
                    /** @var OrderItem|null $item */
                    $item = $orderItems->get($orderItemId);
                    if (! $item) {
                        $invalidLines[] = 'Invalid item selected.';

                        continue;
                    }

                    $alreadyRequested = $item->returnItems
                        ->filter(fn ($returnItem) => in_array($returnItem->returnRequest?->status, OrderFlow::ACTIVE_RETURN_STATUSES, true))
                        ->sum('quantity');
                    $available = max(0, (int) $item->quantity - (int) $alreadyRequested);

                    if ($quantity > $available) {
                        $invalidLines[] = "{$item->product_name} has only {$available} returnable quantity left.";

                        continue;
                    }

                    $validLines[] = [$item, $quantity];
                }

                if ($invalidLines || empty($validLines)) {
                    return [
                        'success' => false,
                        'message' => $invalidLines[0] ?? 'Please select at least one return item.',
                        'errors' => $invalidLines ?: ['Please select at least one return item.'],
                    ];
                }

                foreach ($attachments as $file) {
                    $storedPaths[] = $file->store('returns', 'public');
                }

                $payoutSnapshot = strtolower((string) $lockedOrder->payment_method) === 'cod'
                    ? $lockedOrder->user?->fullRefundPayoutSnapshot()
                    : null;

                // Load all order items cleanly so full vs partial received-amount allocation never deducts GST or fees.
                $allOrderItems = OrderItem::query()
                    ->where('order_id', $lockedOrder->id)
                    ->with('returnItems.returnRequest')
                    ->get();

                $receivedAmount = self::receivedAmountForOrder($lockedOrder);
                $alreadyAllocatedRefund = self::allocatedRefundAmountForOrder($lockedOrder);
                $remainingRefundable = round(max(0.0, $receivedAmount - $alreadyAllocatedRefund), 2);

                $totalOrderedQty = (int) $allOrderItems->sum('quantity');
                $priorActiveReturnedQty = (int) $allOrderItems->sum(function ($item): int {
                    return $item->returnItems
                        ->filter(fn ($ri) => in_array($ri->returnRequest?->status, OrderFlow::ACTIVE_RETURN_STATUSES, true))
                        ->sum('quantity');
                });
                $currentRequestQty = (int) collect($validLines)->sum(fn ($line) => (int) $line[1]);
                $isFullOrFinalReturn = $totalOrderedQty > 0 && ($priorActiveReturnedQty + $currentRequestQty) >= $totalOrderedQty;

                $itemGrossWeight = static function (OrderItem $item): float {
                    $gross = max(0.0, (float) $item->line_total + (float) $item->tax_amount);
                    if ($gross <= 0) {
                        $gross = max(0.0, (float) $item->unit_price * max(1, (int) $item->quantity));
                    }

                    return $gross;
                };

                $totalOrderWeight = (float) $allOrderItems->sum($itemGrossWeight);
                $lineWeights = [];
                $totalRequestedWeight = 0.0;
                foreach ($validLines as [$item, $quantity]) {
                    $weight = $itemGrossWeight($item) * ($quantity / max(1, (int) $item->quantity));
                    $lineWeights[] = $weight;
                    $totalRequestedWeight += $weight;
                }

                if ($isFullOrFinalReturn) {
                    $refundAmount = $remainingRefundable;
                } elseif ($totalOrderWeight > 0 && $receivedAmount > 0) {
                    $proportional = round($receivedAmount * ($totalRequestedWeight / $totalOrderWeight), 2);
                    $refundAmount = min($remainingRefundable, $proportional);
                } else {
                    $fallbackTotal = collect($validLines)->sum(
                        fn ($line) => round((($itemGrossWeight($line[0])) / max(1, (int) $line[0]->quantity)) * (int) $line[1], 2)
                    );
                    $refundAmount = min($remainingRefundable, $fallbackTotal);
                }

                $orderReturn = OrderReturn::create([
                    'order_id' => $lockedOrder->id,
                    'return_number' => 'RET-'.now()->format('Ymd').strtoupper(Str::random(5)),
                    'reason' => $validated['reason'].(! empty($validated['comments']) ? ': '.$validated['comments'] : ''),
                    'status' => 'pending',
                    'refund_amount' => $refundAmount,
                    'refund_payout_snapshot' => $payoutSnapshot,
                    'media_paths' => $storedPaths ?: null,
                ]);

                // Distribute exact refund_amount cleanly across return line items without rounding drift.
                $allocatedLinesSum = 0.0;
                $lastIndex = count($validLines) - 1;
                foreach ($validLines as $idx => [$item, $quantity]) {
                    if ($idx === $lastIndex) {
                        $lineTotal = round(max(0.0, $refundAmount - $allocatedLinesSum), 2);
                    } elseif ($totalRequestedWeight > 0) {
                        $lineTotal = round($refundAmount * ($lineWeights[$idx] / $totalRequestedWeight), 2);
                    } else {
                        $lineTotal = round($refundAmount / max(1, count($validLines)), 2);
                    }
                    $allocatedLinesSum += $lineTotal;

                    OrderReturnItem::create([
                        'order_return_id' => $orderReturn->id,
                        'order_item_id' => $item->id,
                        'product_name' => $item->product_name,
                        'sku' => $item->sku,
                        'quantity' => $quantity,
                        'unit_price' => $item->unit_price,
                        'line_total' => $lineTotal,
                    ]);
                }

                OrderReturnHistory::create([
                    'order_return_id' => $orderReturn->id,
                    'from_status' => null,
                    'to_status' => 'pending',
                    'event_type' => 'requested',
                    'actor_type' => 'customer',
                    'actor_id' => $lockedOrder->user_id,
                    'actor_name' => $lockedOrder->user?->name ?? $lockedOrder->customer_name ?? 'Customer',
                    'remark' => $orderReturn->reason,
                    'metadata' => [
                        'refund_amount' => (float) $refundAmount,
                        'received_order_amount' => $receivedAmount,
                        'total_quantity' => $currentRequestQty,
                    ],
                ]);

                return ['success' => true, 'return' => $orderReturn->load('items.orderItem')];
            });
        } catch (Throwable $exception) {
            Storage::disk('public')->delete($storedPaths);
            throw $exception;
        }
    }
}
