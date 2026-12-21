<?php

namespace App\Services\Security;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class RecaptchaService
{
    public const SITEVERIFY_URL = 'https://www.google.com/recaptcha/api/siteverify';

    public function isEnabled(): bool
    {
        return (bool) config('services.recaptcha.enabled', false)
            && filled(config('services.recaptcha.site_key'))
            && filled(config('services.recaptcha.secret_key'));
    }

    public function verify(?string $token, string $expectedAction, ?string $ip = null): bool
    {
        if (! $this->isEnabled()) {
            return true;
        }

        $token = trim((string) $token);
        if ($token === '') {
            return false;
        }

        try {
            $payload = [
                'secret' => (string) config('services.recaptcha.secret_key'),
                'response' => $token,
            ];

            if ($ip !== null && $ip !== '') {
                $payload['remoteip'] = $ip;
            }

            $response = Http::asForm()
                ->timeout(5)
                ->post(self::SITEVERIFY_URL, $payload);

            if (! $response->successful()) {
                Log::warning('reCAPTCHA siteverify HTTP error.', [
                    'status' => $response->status(),
                    'action' => $expectedAction,
                ]);

                return false;
            }

            $body = $response->json();
            if (! is_array($body) || ($body['success'] ?? false) !== true) {
                Log::warning('reCAPTCHA verification rejected.', [
                    'action' => $expectedAction,
                    'error_codes' => is_array($body) ? ($body['error-codes'] ?? []) : [],
                ]);

                return false;
            }

            $actualAction = (string) ($body['action'] ?? '');
            if ($actualAction !== $expectedAction) {
                Log::warning('reCAPTCHA action mismatch.', [
                    'expected' => $expectedAction,
                    'actual' => $actualAction,
                ]);

                return false;
            }

            $minScore = (float) config('services.recaptcha.min_score', 0.5);
            $score = (float) ($body['score'] ?? 0);

            if ($score < $minScore) {
                Log::warning('reCAPTCHA score below threshold.', [
                    'action' => $expectedAction,
                    'score' => $score,
                    'min_score' => $minScore,
                ]);

                return false;
            }

            return true;
        } catch (\Throwable $e) {
            Log::warning('reCAPTCHA verification exception.', [
                'action' => $expectedAction,
                'exception' => get_class($e),
            ]);

            return false;
        }
    }
}
