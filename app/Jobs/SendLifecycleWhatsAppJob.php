<?php

namespace App\Jobs;

use App\Services\Notifications\LifecycleWhatsAppService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

/**
 * Queued AiSensy WhatsApp sender for Returns, Product Subscriptions, Diet Subscriptions, and Stock Conflict Alerts.
 */
class SendLifecycleWhatsAppJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 4;

    /**
     * @param  array<string, string|int|float|null>  $values
     */
    public function __construct(
        public string $event,
        public string $entityType,
        public int $entityId,
        public ?string $phone,
        public ?string $customerName,
        public array $values,
        public string $dedupeKey = '',
        public ?int $orderId = null,
    ) {
        $this->afterCommit();
        $this->onQueue('notifications');
    }

    public function handle(LifecycleWhatsAppService $service): void
    {
        $failed = $service->send(
            event: $this->event,
            entityType: $this->entityType,
            entityId: $this->entityId,
            phone: $this->phone,
            customerName: $this->customerName,
            values: $this->values,
            dedupeKey: $this->dedupeKey,
            orderId: $this->orderId,
        );

        if ($failed && $this->attempts() < $this->tries) {
            $this->release([1 => 60, 2 => 300, 3 => 900][$this->attempts()] ?? 900);
        }
    }
}
