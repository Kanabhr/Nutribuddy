<?php

namespace App\Services\Notifications;

use App\Models\Order;
use App\Models\Setting;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class AiSensyService
{
    public const SETTING_OTP_CAMPAIGN = 'aisensy_otp_campaign';

    public const SETTING_ORDER_PAID_CAMPAIGN = 'aisensy_order_paid_campaign';

    public function sendOtp(string $phone, string $otp): bool
    {
        $apiKey = (string) config('services.aisensy.api_key');
        $campaignName = $this->resolveCampaign(self::SETTING_OTP_CAMPAIGN, 'services.aisensy.otp_campaign');
        $destination = $this->normalizePhone($phone);

        if (! (bool) config('services.aisensy.enabled', true) || $apiKey === '' || $campaignName === '' || $destination === '') {
            return false;
        }

        try {
            $response = Http::acceptJson()
                ->asJson()
                ->withOptions(['proxy' => ''])
                ->timeout(20)
                ->post((string) config('services.aisensy.endpoint'), [
                    'apiKey' => $apiKey,
                    'campaignName' => $campaignName,
                    'destination' => $destination,
                    'userName' => 'Customer',
                    'templateParams' => [$otp],
                    'tags' => ['authentication', 'otp'],
                    'attributes' => [],
                ]);

            return $response->successful();
        } catch (\Throwable $exception) {
            Log::error('AiSensy OTP delivery failed.', ['message' => $exception->getMessage()]);

            return false;
        }
    }

    public function sendOrderPaid(Order $order): bool
    {
        return $this->sendCampaign(
            $this->resolveCampaign(self::SETTING_ORDER_PAID_CAMPAIGN, 'services.aisensy.order_paid_campaign'),
            $order,
            [
                (string) ($order->customer_name ?: 'Customer'),
                (string) $order->order_number,
                'Rs. '.number_format((float) $order->grand_total, 0),
                route('user.orders.detail-page', $order),
            ],
            ['order_paid', $order->payment_method ?: 'online']
        );
    }

    private function resolveCampaign(string $settingKey, string $configKey): string
    {
        $dbCampaign = trim((string) Setting::get($settingKey, ''));
        if ($dbCampaign !== '') {
            return $dbCampaign;
        }

        return trim((string) config($configKey, ''));
    }
    private ?string $lastError = null;

    public function lastError(): ?string
    {
        return $this->lastError;
    }

    /** Sends an editable lifecycle WhatsApp campaign via AiSensy REST API v2. */
    public function sendGenericCampaign(
        string $phone,
        string $userName,
        string $campaignName,
        array $templateParams,
        array $tags = [],
        array $attributes = [],
    ): bool {
        $this->lastError = null;

        if (! (bool) config('services.aisensy.enabled', true)) {
            $this->lastError = 'AiSensy integration is disabled.';

            return false;
        }

        $apiKey = (string) config('services.aisensy.api_key');
        $destination = $this->normalizePhone($phone);
        $cleanCampaign = trim($campaignName);

        if ($apiKey === '' || $cleanCampaign === '' || $destination === '') {
            $this->lastError = match (true) {
                $apiKey === '' => 'AISENSY_API_KEY is missing.',
                $cleanCampaign === '' => 'Campaign name is empty.',
                default => 'Customer WhatsApp phone number is invalid or missing.',
            };

            Log::warning('AiSensy lifecycle message skipped.', [
                'campaign' => $cleanCampaign,
                'has_api_key' => $apiKey !== '',
                'has_destination' => $destination !== '',
            ]);

            return false;
        }

        $sanitizedParams = array_values(array_map(
            fn ($v): string => trim((string) $v) !== '' ? trim((string) $v) : '-',
            $templateParams
        ));

        $payload = [
            'apiKey' => $apiKey,
            'campaignName' => $cleanCampaign,
            'destination' => $destination,
            'userName' => trim($userName) !== '' ? trim($userName) : 'Customer',
            'templateParams' => $sanitizedParams,
            'tags' => array_values($tags),
            'attributes' => $attributes,
        ];

        try {
            $response = Http::acceptJson()
                ->asJson()
                ->withOptions(['proxy' => ''])
                ->timeout(15)
                ->post((string) config('services.aisensy.endpoint'), $payload);

            if ($response->successful()) {
                return true;
            }

            $this->lastError = 'HTTP '.$response->status().': '.mb_substr((string) ($response->json('message') ?? $response->body()), 0, 220);

            Log::error('AiSensy campaign send failed.', [
                'campaign' => $cleanCampaign,
                'status' => $response->status(),
                'body' => $response->json() ?: $response->body(),
            ]);
        } catch (\Throwable $exception) {
            $this->lastError = $exception->getMessage();

            Log::error('AiSensy campaign send exception.', [
                'campaign' => $cleanCampaign,
                'message' => $exception->getMessage(),
            ]);
        }

        return false;
    }

    /** Generic order message from an approved AiSensy campaign (customer notifications, point 26). */
    public function sendOrderTemplate(Order $order, string $campaignName, array $templateParams, array $tags = []): bool
    {
        return $this->sendCampaign($campaignName, $order, $templateParams, $tags);
    }

    private function sendCampaign(string $campaignName, Order $order, array $templateParams, array $tags = []): bool
    {
        return $this->sendGenericCampaign(
            phone: (string) ($order->customer_phone ?: $order->shipping_phone),
            userName: (string) ($order->customer_name ?: 'Customer'),
            campaignName: $campaignName,
            templateParams: $templateParams,
            tags: $tags,
            attributes: [
                'order_id' => (string) $order->id,
                'order_number' => $order->order_number,
                'payment_status' => $order->payment_status,
            ],
        );
    }

    private function normalizePhone(?string $phone): string
    {
        $digits = preg_replace('/\D+/', '', (string) $phone);

        if (strlen($digits) === 11 && str_starts_with($digits, '0')) {
            $digits = substr($digits, 1);
        }

        if (strlen($digits) === 10) {
            return '91'.$digits;
        }

        if (strlen($digits) === 12 && str_starts_with($digits, '91')) {
            return $digits;
        }

        return $digits;
    }
}
