<?php

namespace App\Console\Commands;

use App\Services\Payments\OrderPaymentReconciliationService;
use Illuminate\Console\Command;

/**
 * Reconciles legacy online-payment orders with Cashfree / Razorpay first, then cancels
 * confirmed-unpaid orders older than the configured grace window so held stock is released.
 */
class ReleaseExpiredOnlineOrders extends Command
{
    protected $signature = 'orders:release-expired-online {--minutes=30 : Age threshold in minutes before unpaid online orders expire}';

    protected $description = 'Verify unpaid pending online-payment orders against gateway APIs and cancel confirmed-expired holds.';

    public function handle(OrderPaymentReconciliationService $reconciler): int
    {
        $minutes = max(5, (int) $this->option('minutes'));
        $stats = $reconciler->reconcileStuckOrders($minutes, true, 100);

        $this->info("Confirmed {$stats['orders_confirmed']} and released {$stats['orders_cancelled']} expired online order(s).");

        return self::SUCCESS;
    }
}
