<?php

namespace App\Observers;

use App\Jobs\CancelShiprocketOrder;
use App\Jobs\PushOrderToShiprocket;
use App\Jobs\SendOrderNotification;
use App\Models\Order;
use App\Services\Ecommerce\InvoiceNumberService;
use App\Services\InventoryBatchService;
use App\Services\StockService;
use App\Support\NotificationEvents;

class OrderObserver
{
    protected $stockService;

    public function __construct(StockService $stockService)
    {
        $this->stockService = $stockService;
    }

    /**
     * Handle the Order "created" event.
     */
    public function created(Order $order): void
    {
        app(InvoiceNumberService::class)->assignIfDue($order);

        $isCod = in_array(strtolower((string) $order->payment_method), ['cod', 'cash_on_delivery'], true);

        // Push COD orders to Shiprocket immediately upon creation
        if ($isCod) {
            PushOrderToShiprocket::dispatch($order);
        }

        // Send Order Placed alert immediately only when COD or already paid (never for unpaid pending legacy orders).
        if ($isCod || $order->payment_status === 'paid') {
            SendOrderNotification::dispatch($order->id, NotificationEvents::PLACED);
        }
    }

    /**
     * Handle the Order "updated" event.
     */
    public function updated(Order $order): void
    {
        app(InvoiceNumberService::class)->assignIfDue($order);

        // Push to Shiprocket when prepaid order is marked paid
        $isPrepaidPaid = $order->wasChanged('payment_status') && $order->payment_status === 'paid';
        $isCodConfirmed = $order->wasChanged('status') && $order->status === 'confirmed' && in_array(strtolower($order->payment_method), ['cod', 'cash_on_delivery']);

        // We already pushed COD on creation, but if it failed or was skipped, we can push on confirmed too
        if ($isPrepaidPaid || $isCodConfirmed) {
            PushOrderToShiprocket::dispatch($order);
        }
        // If order status changed to 'cancelled', return stock & release any batch allocations/holds
        if ($order->wasChanged('status') && $order->status === 'cancelled') {
            app(InventoryBatchService::class)->releaseOrderAllocations($order);
            foreach ($order->items as $item) {
                $this->stockService->returnStock($item);
            }
        }
        // Cancelled orders must also be cancelled on Shiprocket, otherwise a courier may still be sent.
        if ($order->wasChanged('status') && $order->status === 'cancelled' && filled($order->shiprocket_order_id)) {
            CancelShiprocketOrder::dispatch($order);
        }
        // If a cancelled order is moved back to a non-cancelled status (rare, but good to handle)
        if ($order->wasChanged('status') && $order->getOriginal('status') === 'cancelled' && $order->status !== 'cancelled') {
            foreach ($order->items as $item) {
                $this->stockService->deductStock($item);
            }
        }

        // Customer notifications (point 26): confirmed, shipped, delivered, refund.
        if ($order->wasChanged('status') && ($event = NotificationEvents::forOrderStatus($order->status))) {
            SendOrderNotification::dispatch($order->id, $event);
        }
        if ($order->wasChanged('payment_status') && in_array($order->payment_status, ['refunded', 'partially_refunded'], true)) {
            SendOrderNotification::dispatch($order->id, NotificationEvents::REFUNDED);
        }
    }

    /**
     * Handle the Order "deleted" event.
     */
    public function deleted(Order $order): void
    {
        // If order is deleted, release allocated batches and return stock (unless already cancelled)
        if ($order->status !== 'cancelled') {
            app(InventoryBatchService::class)->releaseOrderAllocations($order);
            foreach ($order->items as $item) {
                $this->stockService->returnStock($item);
            }
        }
    }
}