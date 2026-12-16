<?php

namespace App\Services;

use App\Mail\LowStockAlertMail;
use App\Models\Inventory;
use App\Models\InventoryBatch;
use App\Models\OrderItem;
use App\Models\OrderItemBatchAllocation;
use App\Models\Product;
use App\Models\ProductComboItem;
use App\Models\ProductVariant;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

class StockService
{
    public function __construct(
        private readonly ?InventoryBatchService $batchService = null
    ) {}

    private function batches(): InventoryBatchService
    {
        return $this->batchService ?? app(InventoryBatchService::class);
    }

    /** Deducts sellable inventory for an order item (expanding virtual combo bundles cleanly). */
    public function deductStock(OrderItem $item): void
    {
        $this->adjustStock($item, 'deduct');
    }

    /** Returns sellable inventory for an order item (releasing unallocated holds / batch allocations). */
    public function returnStock(OrderItem $item): void
    {
        $this->adjustStock($item, 'return');
    }

    /**
     * Computes live sellable stock for a standalone SKU, whole product aggregate, or virtual combo product.
     * Returns null when stock tracking is disabled for the item and all of its components.
     */
    public function availableQuantityForProduct(Product $product, ?ProductVariant $variant = null): ?int
    {
        if (! $product->is_active) {
            return 0;
        }

        if ($variant !== null && ! $variant->is_active) {
            return 0;
        }

        if ($product->is_combo) {
            $product->loadMissing('comboItems.childVariant.product');
            if ($product->comboItems->isEmpty()) {
                return 0;
            }

            $minComboUnits = null;
            foreach ($product->comboItems as $comboItem) {
                $childVariant = $comboItem->childVariant;
                if (! $childVariant || ! $childVariant->is_active || ! $childVariant->product?->is_active) {
                    return 0;
                }

                $childAvailable = $this->availableQuantityForSku(
                    (int) $childVariant->product_id,
                    (int) $childVariant->id
                );

                if ($childAvailable === null) {
                    continue;
                }

                $possibleUnits = intdiv($childAvailable, max(1, (int) $comboItem->quantity));
                $minComboUnits = $minComboUnits === null ? $possibleUnits : min($minComboUnits, $possibleUnits);
            }

            return $minComboUnits;
        }

        if ($variant === null && $product->is_variant_enabled) {
            $activeVariants = $product->relationLoaded('variants')
                ? $product->variants->where('is_active', true)
                : $product->variants()->where('is_active', true)->get();

            if ($activeVariants->isNotEmpty()) {
                $total = 0;
                $hasTracked = false;
                foreach ($activeVariants as $activeVariant) {
                    $qty = $this->availableQuantityForSku((int) $product->id, (int) $activeVariant->id);
                    if ($qty !== null) {
                        $hasTracked = true;
                        $total += $qty;
                    }
                }

                return $hasTracked ? $total : null;
            }
        }

        return $this->availableQuantityForSku((int) $product->id, $variant?->id ? (int) $variant->id : null);
    }

    /** Computes live sellable stock for one concrete SKU (respecting expiry rules if batch-tracked). */
    public function availableQuantityForSku(int $productId, ?int $variantId, bool $lock = false): ?int
    {
        $product = Product::query()->select(['id', 'is_active', 'is_variant_enabled', 'is_combo'])->find($productId);
        if (! $product || ! $product->is_active) {
            return 0;
        }

        $resolvedVariantId = $this->resolveSimpleVariantIdIfNeeded($productId, $variantId);
        if ($resolvedVariantId !== null) {
            $variantActive = ProductVariant::query()
                ->where('id', $resolvedVariantId)
                ->where('product_id', $productId)
                ->value('is_active');
            if ($variantActive === false || $variantActive === 0 || $variantActive === null) {
                return 0;
            }
        }

        $inventory = $this->findInventoryRow($productId, $resolvedVariantId, $lock);

        if (! $inventory && $resolvedVariantId !== null) {
            $inventory = $this->findInventoryRow($productId, null, $lock);
            $resolvedVariantId = null;
        }

        if (! $inventory) {
            return null;
        }

        if (! $inventory->track_stock) {
            return $inventory->is_in_stock === false ? 0 : null;
        }

        if ($inventory->is_batch_tracked) {
            $validShelfQty = (int) InventoryBatch::query()
                ->where('product_id', $productId)
                ->when(
                    $resolvedVariantId !== null,
                    fn ($q) => $q->where('product_variant_id', $resolvedVariantId),
                    fn ($q) => $q->whereNull('product_variant_id')
                )
                ->active()
                ->notExpired($this->batches()->minShelfDays())
                ->sum('qty_available');

            return max(0, $validShelfQty - max(0, (int) $inventory->unallocated_batch_qty));
        }

        return max(0, (int) $inventory->stock_qty - max(0, (int) $inventory->reserved_qty));
    }

    /**
     * Validates aggregated inventory demand across item specifications (`['product_id', 'variant_id', 'quantity', 'label']`).
     *
     * @param  iterable<int, array<string, mixed>>  $demands
     */
    public function assertLineDemandsAvailable(iterable $demands, bool $lock = true): void
    {
        $skuDemands = [];

        foreach ($demands as $entry) {
            $productId = (int) ($entry['product_id'] ?? 0);
            $variantId = isset($entry['variant_id']) && $entry['variant_id'] ? (int) $entry['variant_id'] : null;
            $quantity = max(1, (int) ($entry['quantity'] ?? 1));
            $label = trim((string) ($entry['label'] ?? 'Item'));

            $product = Product::with('comboItems.childVariant.product')->find($productId);
            if (! $product || ! $product->is_active) {
                abort(422, "Product '{$label}' is currently unavailable or out of stock.");
            }

            if ($variantId !== null) {
                $variant = ProductVariant::query()
                    ->where('id', $variantId)
                    ->where('product_id', $productId)
                    ->first();
                if (! $variant || ! $variant->is_active) {
                    abort(422, "Selected variant for '{$product->name}' is unavailable or out of stock.");
                }
            }

            if ($product->is_combo) {
                if ($product->comboItems->isEmpty()) {
                    abort(422, "Combo '{$product->name}' is currently out of stock.");
                }
                foreach ($product->comboItems as $comboItem) {
                    $childVariant = $comboItem->childVariant;
                    if (! $childVariant || ! $childVariant->is_active || ! $childVariant->product?->is_active) {
                        abort(422, "One of the items in combo '{$product->name}' is currently unavailable.");
                    }
                    $key = $childVariant->product_id.':'.$childVariant->id;
                    if (! isset($skuDemands[$key])) {
                        $skuDemands[$key] = [
                            'product_id' => (int) $childVariant->product_id,
                            'variant_id' => (int) $childVariant->id,
                            'qty' => 0,
                            'message' => "Item '{$childVariant->name}' in combo '{$product->name}' is out of stock.",
                        ];
                    }
                    $skuDemands[$key]['qty'] += max(1, (int) $comboItem->quantity) * $quantity;
                }

                continue;
            }

            $key = $productId.':'.($variantId ?? 'base');
            if (! isset($skuDemands[$key])) {
                $skuDemands[$key] = [
                    'product_id' => $productId,
                    'variant_id' => $variantId,
                    'qty' => 0,
                    'message' => "Insufficient stock for '{$product->name}'.",
                ];
            }
            $skuDemands[$key]['qty'] += $quantity;
        }

        foreach ($skuDemands as $demand) {
            $available = $this->availableQuantityForSku($demand['product_id'], $demand['variant_id'], $lock);
            if ($available !== null && $available < $demand['qty']) {
                abort(422, $demand['message']);
            }
        }
    }

    /**
     * Ensures an unshipped order being confirmed/re-activated has valid available stock when stock was not yet deducted
     * (or has valid active product/variant/batch state).
     */
    public function assertOrderItemsAvailableForConfirmation(\App\Models\Order $order, bool $stockAlreadyHeld): void
    {
        if ($stockAlreadyHeld) {
            return;
        }

        $order->loadMissing('items');
        $demands = $order->items->map(fn (OrderItem $item) => [
            'product_id' => (int) $item->product_id,
            'variant_id' => $item->product_variant_id ? (int) $item->product_variant_id : null,
            'quantity' => (int) $item->quantity,
            'label' => $item->product_name,
        ])->all();

        $this->assertLineDemandsAvailable($demands, true);
    }

    private function adjustStock(OrderItem $item, string $action): void
    {
        $product = $item->product ?: Product::with('comboItems.childVariant')->find($item->product_id);

        if ($product && $product->is_combo) {
            $comboItems = $product->comboItems->isNotEmpty()
                ? $product->comboItems
                : ProductComboItem::with('childVariant')->where('combo_product_id', $product->id)->get();

            if ($comboItems->isNotEmpty()) {
                foreach ($comboItems as $comboItem) {
                    $childVariant = $comboItem->childVariant;
                    if (! $childVariant) {
                        continue;
                    }

                    $childQty = (int) $item->quantity * max(1, (int) $comboItem->quantity);
                    $this->adjustSkuStock(
                        $item,
                        (int) $childVariant->product_id,
                        (int) $childVariant->id,
                        $childQty,
                        $action,
                        "Item '{$childVariant->name}' in combo is"
                    );
                }

                return;
            }
        }

        $this->adjustSkuStock(
            $item,
            (int) $item->product_id,
            $item->product_variant_id ? (int) $item->product_variant_id : null,
            (int) $item->quantity,
            $action,
            'Some cart items are'
        );
    }

    private function adjustSkuStock(
        OrderItem $item,
        int $productId,
        ?int $variantId,
        int $qty,
        string $action,
        string $oosPrefix
    ): void {
        $resolvedVariantId = $this->resolveSimpleVariantIdIfNeeded($productId, $variantId);
        $inventory = $this->findInventoryRow($productId, $resolvedVariantId, true);

        if (! $inventory && $resolvedVariantId !== null) {
            $inventory = $this->findInventoryRow($productId, null, true);
            $resolvedVariantId = null;
        }

        if (! $inventory || ! $inventory->track_stock) {
            return;
        }

        $componentKey = $this->batches()->componentKey($productId, $resolvedVariantId);

        if ($inventory->is_batch_tracked) {
            if ($action === 'deduct') {
                $sellable = $this->batches()->recalculateSellableStock($productId, $resolvedVariantId);
                if ($sellable < $qty) {
                    abort(422, "{$oosPrefix} out of stock.");
                }

                $inventory->refresh();
                $inventory->update([
                    'unallocated_batch_qty' => (int) $inventory->unallocated_batch_qty + $qty,
                ]);

                $snapshot = $item->item_snapshot ?? [];
                $batchHold = $snapshot['batch_hold'] ?? [];
                $batchHold[$componentKey] = (int) ($batchHold[$componentKey] ?? 0) + $qty;
                $snapshot['batch_hold'] = $batchHold;
                $item->updateQuietly(['item_snapshot' => $snapshot]);

                $sellableAfter = $this->batches()->recalculateSellableStock($productId, $resolvedVariantId);
                $this->notifyLowStockIfCrossed($inventory->fresh() ?: $inventory, $sellableAfter);

                return;
            }

            // On return (e.g. item deleted individually or re-cancelled): return any active allocations + remaining hold.
            $activeAllocations = OrderItemBatchAllocation::query()
                ->where('order_item_id', $item->id)
                ->when(
                    $resolvedVariantId !== null,
                    fn ($q) => $q->where('component_variant_id', $resolvedVariantId),
                    fn ($q) => $q->whereNull('component_variant_id')->where('component_product_id', $productId)
                )
                ->active()
                ->lockForUpdate()
                ->get();

            $allocatedQty = 0;
            foreach ($activeAllocations as $allocation) {
                $allocatedQty += (int) $allocation->quantity;
                $batch = InventoryBatch::query()->whereKey($allocation->inventory_batch_id)->lockForUpdate()->first();
                if ($batch) {
                    $batch->update([
                        'qty_available' => (int) $batch->qty_available + (int) $allocation->quantity,
                        'qty_allocated' => max(0, (int) $batch->qty_allocated - (int) $allocation->quantity),
                    ]);
                }
                $allocation->update(['released_at' => now()]);
            }

            $snapshot = $item->item_snapshot ?? [];
            $heldQty = (int) ($snapshot['batch_hold'][$componentKey] ?? 0);
            $unallocatedToRelease = max(0, $heldQty - $allocatedQty);
            if ($unallocatedToRelease > 0) {
                $inventory->update([
                    'unallocated_batch_qty' => max(0, (int) $inventory->unallocated_batch_qty - $unallocatedToRelease),
                ]);
            }
            if (isset($snapshot['batch_hold'][$componentKey])) {
                unset($snapshot['batch_hold'][$componentKey]);
                $item->updateQuietly(['item_snapshot' => $snapshot]);
            }

            $this->batches()->recalculateSellableStock($productId, $resolvedVariantId);

            return;
        }

        // Standard non-batch inventory adjustment (guard return against duplicate execution)
        $snapshot = $item->item_snapshot ?? [];
        if ($action === 'return' && ! empty($snapshot['stock_returned_at'])) {
            return;
        }

        $multiplier = ($action === 'deduct') ? -1 : 1;
        $newQty = (int) $inventory->stock_qty + ($qty * $multiplier);

        if ($action === 'deduct' && $newQty < 0) {
            abort(422, "{$oosPrefix} out of stock.");
        }

        $inventory->update([
            'stock_qty' => max(0, $newQty),
            'is_in_stock' => $newQty > 0,
        ]);

        if ($action === 'return') {
            $snapshot['stock_returned_at'] = now()->toIso8601String();
            $item->updateQuietly(['item_snapshot' => $snapshot]);
        } elseif ($action === 'deduct' && isset($snapshot['stock_returned_at'])) {
            unset($snapshot['stock_returned_at']);
            $item->updateQuietly(['item_snapshot' => $snapshot]);
        }

        Log::info("Stock {$action}ed for Product #{$productId} (Variant #{$resolvedVariantId}): {$qty}. New Qty: {$newQty}");

        if ($resolvedVariantId !== null) {
            $this->batches()->recalculateParentAggregate($productId);
        }

        if ($action === 'deduct') {
            $sellableAfter = max(0, $newQty - (int) $inventory->reserved_qty);
            $this->notifyLowStockIfCrossed($inventory, $sellableAfter);
        }
    }

    /** Queues one LowStockAlertMail per SKU every 24h when sellable stock hits/drops below threshold. */
    public function notifyLowStockIfCrossed(Inventory $inventory, int $currentStock): void
    {
        $threshold = max(0, (int) ($inventory->low_stock_threshold ?? 5));
        if (! $inventory->track_stock || $threshold <= 0 || $currentStock > $threshold) {
            return;
        }

        $productId = (int) $inventory->product_id;
        $variantId = $inventory->product_variant_id ? (int) $inventory->product_variant_id : null;
        $dedupeKey = "low_stock_alert:{$productId}:".($variantId ?? 'base');

        if (! Cache::add($dedupeKey, 1, now()->addHours(24))) {
            return;
        }

        DB::afterCommit(function () use ($productId, $variantId, $currentStock, $threshold): void {
            try {
                $product = Product::find($productId);
                if (! $product) {
                    return;
                }

                $variant = $variantId ? ProductVariant::find($variantId) : null;
                $adminEmails = User::query()
                    ->where('role', 'admin')
                    ->where('is_active', true)
                    ->whereNotNull('email')
                    ->pluck('email')
                    ->filter()
                    ->unique()
                    ->values()
                    ->all();

                if ($adminEmails === []) {
                    return;
                }

                foreach ($adminEmails as $email) {
                    Mail::to($email)->queue(new LowStockAlertMail(
                        product: $product,
                        currentStock: $currentStock,
                        threshold: $threshold,
                        variantName: $variant?->name,
                        sku: $variant?->sku ?: $product->sku,
                    ));
                }
            } catch (\Throwable $e) {
                Log::warning('Low stock alert mail dispatch failed.', [
                    'product_id' => $productId,
                    'variant_id' => $variantId,
                    'message' => $e->getMessage(),
                ]);
            }
        });
    }

    private function resolveSimpleVariantIdIfNeeded(int $productId, ?int $variantId): ?int
    {
        if ($variantId !== null) {
            return $variantId;
        }

        $product = Product::query()->select(['id', 'is_variant_enabled', 'is_combo'])->find($productId);
        if (! $product || $product->is_variant_enabled || $product->is_combo) {
            return null;
        }

        $defaultVariantId = ProductVariant::query()
            ->where('product_id', $productId)
            ->where('is_active', true)
            ->orderByDesc('is_default')
            ->orderBy('id')
            ->value('id');

        return $defaultVariantId ? (int) $defaultVariantId : null;
    }

    private function findInventoryRow(int $productId, ?int $variantId, bool $lock = false): ?Inventory
    {
        $query = Inventory::query()
            ->where('product_id', $productId)
            ->when(
                $variantId !== null,
                fn ($q) => $q->where('product_variant_id', $variantId),
                fn ($q) => $q->whereNull('product_variant_id')
            );

        return $lock ? $query->lockForUpdate()->first() : $query->first();
    }
}
