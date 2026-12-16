<?php

namespace App\Console\Commands;

use App\Models\ProductSubscriptionIntent;
use App\Models\WebhookEvent;
use App\Services\Payments\OrderPaymentReconciliationService;
use Illuminate\Console\Command;

/**
 * Polls Cashfree & Razorpay for stuck `CheckoutIntent`s, unpaid/processing `Order`s,
 * and pending `ProductSubscriptionIntent`s so missed webhooks or dropped redirects recover automatically.
 */
class ReconcilePendingPayments extends Command
{
    protected $signature = 'orders:reconcile-pending {--minutes=30 : Age threshold in minutes before cancelling confirmed-unpaid pending orders}';

    protected $description = 'Reconcile stuck pending/processing CheckoutIntents, online Orders, and ProductSubscriptionIntents against gateway APIs.';

    public function handle(OrderPaymentReconciliationService $reconciler): int
    {
        $minutes = max(5, (int) $this->option('minutes'));
        $stats = $reconciler->reconcileAll($minutes, true);

        // Prune aged terminal pre-auth subscription intents (30 days) and old webhook idempotency rows (90 days).
        ProductSubscriptionIntent::query()
            ->whereIn('status', ['failed', 'cancelled', 'expired'])
            ->whereNull('product_subscription_id')
            ->where('updated_at', '<=', now()->subDays(30))
            ->delete();

        WebhookEvent::query()
            ->where('created_at', '<=', now()->subDays(90))
            ->delete();

        $this->info(sprintf(
            'Reconciled intents=%d (confirmed=%d, expired=%d), orders=%d (confirmed=%d, cancelled=%d), sub_intents=%d (promoted=%d).',
            $stats['intents_checked'],
            $stats['intents_confirmed'],
            $stats['intents_expired'],
            $stats['orders_checked'],
            $stats['orders_confirmed'],
            $stats['orders_cancelled'],
            $stats['sub_intents_checked'],
            $stats['sub_intents_promoted']
        ));

        return self::SUCCESS;
    }
}
