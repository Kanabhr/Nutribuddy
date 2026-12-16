<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote')->hourly();

use Illuminate\Support\Facades\Schedule;

Schedule::command('diet:expire-subscriptions')->daily();
Schedule::command('diet:notify-expiring')->dailyAt('09:00')->withoutOverlapping();
Schedule::command('diet:generate-monthly-charts')->dailyAt('01:00');
Schedule::command('coins:unlock-pending')->hourly();
Schedule::command('coins:expire')->daily();
Schedule::command('inventory:expire-batches')->hourly();
Schedule::command('orders:reconcile-pending')->everyFiveMinutes()->withoutOverlapping();
Schedule::command('orders:release-expired-online')->everyFifteenMinutes()->withoutOverlapping();
Schedule::command('refunds:reconcile')->everyFifteenMinutes()->withoutOverlapping();
Schedule::command('queue:prune-failed --hours=168')->daily();

Schedule::call(function (): void {
    \App\Models\WebhookEvent::query()
        ->where('processed', true)
        ->where('created_at', '<', now()->subDays(30))
        ->delete();
})->daily()->name('prune-processed-webhooks')->withoutOverlapping();
