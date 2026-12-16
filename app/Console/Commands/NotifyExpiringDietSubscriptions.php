<?php

namespace App\Console\Commands;

use App\Jobs\SendLifecycleWhatsAppJob;
use App\Mail\DietSubscriptionExpiringCustomerMail;
use App\Models\DietSubscription;
use App\Models\NotificationLog;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Mail;

class NotifyExpiringDietSubscriptions extends Command
{
    protected $signature = 'diet:notify-expiring';

    protected $description = 'Send 3-day expiration reminders (email + WhatsApp) to active diet subscription customers';

    public function handle(): int
    {
        $windowStart = now()->addDays(2)->startOfDay();
        $windowEnd = now()->addDays(3)->endOfDay();
        $sentCount = 0;

        DietSubscription::with(['user:id,name,email,phone', 'child:id,name', 'subscriptionPlan:id,name'])
            ->where('status', 'active')
            ->whereBetween('expires_at', [$windowStart, $windowEnd])
            ->chunkById(100, function ($subscriptions) use (&$sentCount): void {
                foreach ($subscriptions as $sub) {
                    $dedupeKey = $sub->expires_at?->format('Y-m-d') ?: now()->format('Y-m-d');
                    $daysRemaining = max(1, (int) now()->startOfDay()->diffInDays($sub->expires_at->copy()->startOfDay(), false));

                    if ($sub->user?->email) {
                        $log = NotificationLog::firstOrCreate(
                            [
                                'entity_type' => 'diet_subscription',
                                'entity_id' => $sub->id,
                                'event' => 'diet_sub_expiring',
                                'channel' => 'email',
                                'dedupe_key' => $dedupeKey,
                            ],
                            [
                                'order_id' => null,
                                'status' => 'sent',
                                'recipient' => $sub->user->email,
                            ]
                        );

                        if ($log->wasRecentlyCreated) {
                            Mail::to($sub->user->email)->queue(new DietSubscriptionExpiringCustomerMail($sub, $daysRemaining));
                            $sentCount++;
                        }
                    }

                    if ($sub->user?->phone) {
                        SendLifecycleWhatsAppJob::dispatch(
                            event: 'diet_sub_expiring',
                            entityType: 'diet_subscription',
                            entityId: $sub->id,
                            phone: $sub->user->phone,
                            customerName: $sub->user->name,
                            values: [
                                'customer_name' => $sub->user->name ?: 'Customer',
                                'plan_name' => $sub->subscriptionPlan?->name ?? $sub->model ?? 'Diet Plan',
                                'days_remaining' => (string) $daysRemaining,
                            ],
                            dedupeKey: $dedupeKey,
                        );
                    }
                }
            });

        $this->info("Processed {$sentCount} expiring diet subscription reminder(s).");

        return self::SUCCESS;
    }
}
