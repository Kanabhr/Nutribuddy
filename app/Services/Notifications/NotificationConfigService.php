<?php

namespace App\Services\Notifications;

use App\Models\Setting;
use App\Support\StorefrontCache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;

/**
 * Resolves, stores (encrypted for secrets), and applies runtime SMTP and AiSensy WhatsApp configuration.
 */
class NotificationConfigService
{
    public const SECRET_KEYS = [
        'mail_password',
        'aisensy_api_key',
        'aisensy_webhook_secret',
    ];

    /**
     * Hydrates Laravel runtime mail and AiSensy config from saved database settings when present.
     */
    public function applyRuntimeOverrides(): void
    {
        try {
            if (! Schema::hasTable('settings')) {
                return;
            }
        } catch (\Throwable) {
            return;
        }

        // Mailer overrides
        $mailer = trim((string) Setting::get('mail_mailer', ''));
        if ($mailer !== '') {
            config(['mail.default' => $mailer]);
        }

        $host = trim((string) Setting::get('mail_host', ''));
        if ($host !== '') {
            config(['mail.mailers.smtp.host' => $host]);
        }

        $port = trim((string) Setting::get('mail_port', ''));
        if ($port !== '' && ctype_digit($port)) {
            config(['mail.mailers.smtp.port' => (int) $port]);
        }

        $encryption = Setting::get('mail_encryption', null);
        if ($encryption !== null) {
            $enc = strtolower(trim((string) $encryption));
            config(['mail.mailers.smtp.encryption' => ($enc === '' || $enc === 'none') ? null : $enc]);
        }

        $username = trim((string) Setting::get('mail_username', ''));
        if ($username !== '') {
            config(['mail.mailers.smtp.username' => $username]);
        }

        $mailPassword = $this->readSecret('mail_password');
        if ($mailPassword !== null && $mailPassword !== '') {
            config(['mail.mailers.smtp.password' => $mailPassword]);
        }

        $fromAddress = trim((string) Setting::get('mail_from_address', ''));
        if ($fromAddress !== '') {
            config(['mail.from.address' => $fromAddress]);
        }

        $fromName = trim((string) Setting::get('mail_from_name', ''));
        if ($fromName !== '') {
            config(['mail.from.name' => $fromName]);
        }

        // AiSensy overrides
        $aisensyEnabled = Setting::get('aisensy_enabled', null);
        if ($aisensyEnabled !== null && $aisensyEnabled !== '') {
            config(['services.aisensy.enabled' => filter_var($aisensyEnabled, FILTER_VALIDATE_BOOLEAN)]);
        }

        $aisensyEndpoint = trim((string) Setting::get('aisensy_endpoint', ''));
        if ($aisensyEndpoint !== '') {
            config(['services.aisensy.endpoint' => $aisensyEndpoint]);
        }

        $aisensyApiKey = $this->readSecret('aisensy_api_key');
        if ($aisensyApiKey !== null && $aisensyApiKey !== '') {
            config(['services.aisensy.api_key' => $aisensyApiKey]);
        }

        $aisensyWebhookSecret = $this->readSecret('aisensy_webhook_secret');
        if ($aisensyWebhookSecret !== null && $aisensyWebhookSecret !== '') {
            config(['services.aisensy.webhook_secret' => $aisensyWebhookSecret]);
        }

        // Purge resolved SMTP transport so newly saved credentials apply immediately without worker restart.
        try {
            Mail::purge('smtp');
        } catch (\Throwable) {
        }
    }

    /**
     * Returns non-secret form values plus boolean "is configured" indicators for secret fields.
     *
     * @return array<string, mixed>
     */
    public function viewConfig(): array
    {
        $enc = config('mail.mailers.smtp.encryption');

        return [
            'mail_mailer' => (string) Setting::get('mail_mailer', config('mail.default', 'smtp')),
            'mail_host' => (string) Setting::get('mail_host', config('mail.mailers.smtp.host', '')),
            'mail_port' => (string) Setting::get('mail_port', (string) config('mail.mailers.smtp.port', '587')),
            'mail_encryption' => (string) (Setting::get('mail_encryption', $enc === null ? 'none' : (string) $enc) ?? 'none'),
            'mail_username' => (string) Setting::get('mail_username', config('mail.mailers.smtp.username', '')),
            'mail_from_address' => (string) Setting::get('mail_from_address', config('mail.from.address', '')),
            'mail_from_name' => (string) Setting::get('mail_from_name', config('mail.from.name', config('app.name', 'NutriBuddy'))),
            'has_mail_password' => filled($this->readSecret('mail_password')) || filled(config('mail.mailers.smtp.password')),
            'has_db_mail_password' => filled($this->readSecret('mail_password')),

            'aisensy_enabled' => filter_var(Setting::get('aisensy_enabled', config('services.aisensy.enabled', true) ? '1' : '0'), FILTER_VALIDATE_BOOLEAN),
            'aisensy_endpoint' => (string) Setting::get('aisensy_endpoint', config('services.aisensy.endpoint', 'https://backend.aisensy.com/campaign/t1/api/v2')),
            'aisensy_otp_campaign' => (string) Setting::get(AiSensyService::SETTING_OTP_CAMPAIGN, config('services.aisensy.otp_campaign', '')),
            'aisensy_order_paid_campaign' => (string) Setting::get(AiSensyService::SETTING_ORDER_PAID_CAMPAIGN, config('services.aisensy.order_paid_campaign', '')),
            'has_aisensy_api_key' => filled($this->readSecret('aisensy_api_key')) || filled(config('services.aisensy.api_key')),
            'has_db_aisensy_api_key' => filled($this->readSecret('aisensy_api_key')),
            'has_aisensy_webhook_secret' => filled($this->readSecret('aisensy_webhook_secret')) || filled(config('services.aisensy.webhook_secret')),
            'has_db_aisensy_webhook_secret' => filled($this->readSecret('aisensy_webhook_secret')),
        ];
    }

    public function saveSecret(string $key, ?string $plainValue): void
    {
        $trimmed = trim((string) $plainValue);
        if ($trimmed === '') {
            return;
        }

        Setting::set($key, 'enc:'.Crypt::encryptString($trimmed), 'notifications');
        StorefrontCache::forgetSettings();
    }

    public function clearSecret(string $key): void
    {
        Setting::query()->where('key', $key)->delete();
        StorefrontCache::forgetSettings();
    }

    public function readSecret(string $key): ?string
    {
        $raw = Setting::get($key, null);
        if (! is_string($raw) || trim($raw) === '') {
            return null;
        }

        if (str_starts_with($raw, 'enc:')) {
            try {
                return Crypt::decryptString(substr($raw, 4));
            } catch (\Throwable) {
                return null;
            }
        }

        return $raw;
    }
}
