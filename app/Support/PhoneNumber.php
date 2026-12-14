<?php

namespace App\Support;

/**
 * Normalizes Indian 10-digit and 91-prefixed mobile numbers consistently across forms and requests.
 */
class PhoneNumber
{
    /**
     * Converts valid 10-digit or +91/91-prefixed Indian mobile input into `91XXXXXXXXXX`.
     * Leaves malformed inputs containing letters or unexpected digits untouched so validation fails cleanly.
     */
    public static function with91Prefix(?string $raw): ?string
    {
        if ($raw === null) {
            return null;
        }

        $trimmed = trim($raw);
        if ($trimmed === '') {
            return '';
        }

        $compact = preg_replace('/[\s\-]+/', '', $trimmed) ?? $trimmed;

        if (preg_match('/^\+?91([0-9]{10})$/', $compact, $matches)) {
            return '91'.$matches[1];
        }

        if (preg_match('/^([0-9]{10})$/', $compact, $matches)) {
            return '91'.$matches[1];
        }

        return $trimmed;
    }

    /**
     * Extracts the 10-digit national mobile number for UI inputs beside a fixed `+91` prefix.
     */
    public static function toTenDigits(?string $raw): string
    {
        $digits = preg_replace('/\D+/', '', (string) $raw) ?? '';
        if (strlen($digits) === 12 && str_starts_with($digits, '91')) {
            return substr($digits, 2);
        }

        return substr($digits, 0, 10);
    }
}
