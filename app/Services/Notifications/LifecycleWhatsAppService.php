<?php

namespace App\Services\Notifications;

use App\Models\NotificationLog;
use App\Models\WhatsappCampaignTemplate;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Dispatches & deduplicates AiSensy WhatsApp lifecycle campaigns for non-Order events
 * (Returns, Product Subscriptions, Diet Subscriptions, and Stock-Conflict Auto-Refunds).
 */
class LifecycleWhatsAppService
{
    public function __construct(private readonly AiSensyService $aiSensy) {}

    public function findCampaign(string $event): ?WhatsappCampaignTemplate
    {
        if (! Schema::hasTable('whatsapp_campaign_templates')) {
            return null;
        }

        return WhatsappCampaignTemplate::query()->where('event', $event)->first();
    }

    /**
     * Sends a lifecycle WhatsApp campaign with idempotency logged to `notification_logs`.
     *
     * @param  array<string, string|int|float|null>  $values
     * @return bool True when a transient provider failure warrants retry, false when sent or permanently skipped.
     */
    public function send(
        string $event,
        string $entityType,
        int $entityId,
        ?string $phone,
        ?string $customerName,
        array $values,
        string $dedupeKey = '',
        ?int $orderId = null
    ): bool {
        $template = $this->findCampaign($event);
        if (! $template || ! $template->enabled) {
            return false;
        }

        $log = $this->claim($entityType, $entityId, $event, $dedupeKey, $orderId);
        if (! $log) {
            return false;
        }

        $campaign = trim((string) $template->campaign_name);
        if ($campaign === '') {
            $log->update(['status' => 'skipped', 'error' => 'No AiSensy campaign name saved.']);

            return false;
        }

        if (! (bool) config('services.aisensy.enabled', true) || blank(config('services.aisensy.api_key'))) {
            $log->update(['status' => 'skipped', 'error' => 'AiSensy is disabled or missing API key.']);

            return false;
        }

        $cleanPhone = trim((string) $phone);
        if (preg_replace('/\D+/', '', $cleanPhone) === '') {
            $log->update(['status' => 'skipped', 'error' => 'Recipient has no valid phone number.']);

            return false;
        }

        $params = array_map(function (string $paramKey) use ($values): string {
            $raw = trim((string) ($values[$paramKey] ?? ''));

            return $raw !== '' ? $raw : '-';
        }, (array) $template->template_params);

        $ok = $this->aiSensy->sendGenericCampaign(
            phone: $cleanPhone,
            userName: (string) ($customerName ?: 'Customer'),
            campaignName: $campaign,
            templateParams: $params,
            tags: ['lifecycle_notification', $event, $entityType],
            attributes: [
                'entity_type' => $entityType,
                'entity_id' => (string) $entityId,
                'event' => $event,
            ],
        );

        $log->update([
            'status' => $ok ? 'sent' : 'failed',
            'recipient' => $cleanPhone,
            'error' => $ok ? null : Str::limit((string) ($this->aiSensy->lastError() ?: 'AiSensy delivery failed.'), 480, ''),
        ]);

        return ! $ok;
    }

    private function claim(
        string $entityType,
        int $entityId,
        string $event,
        string $dedupeKey,
        ?int $orderId = null
    ): ?NotificationLog {
        $identity = [
            'entity_type' => $entityType,
            'entity_id' => $entityId,
            'event' => $event,
            'channel' => 'whatsapp',
            'dedupe_key' => $dedupeKey,
        ];

        try {
            $log = NotificationLog::firstOrCreate(
                $identity,
                $identity + ['order_id' => $orderId, 'status' => 'sending']
            );
        } catch (QueryException) {
            return null;
        }

        if ($log->wasRecentlyCreated) {
            return $log;
        }

        $stuck = $log->status === 'sending' && $log->created_at && $log->created_at->lt(now()->subMinutes(10));
        if ($log->status === 'failed' || $stuck) {
            $log->update(['status' => 'sending', 'error' => null]);

            return $log;
        }

        return null;
    }
}
