<?php

namespace App\Services\Storefront;

use App\Mail\EmailVerificationOtpMail;
use App\Models\User;
use App\Services\Notifications\NotificationConfigService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Throwable;

/** Updates profile fields, handles verified Email OTP changes, and safely replaces avatars. */
class UserProfileService
{
    private const EMAIL_OTP_PREFIX = 'profile_email_otp:';

    private const MAX_EMAIL_OTP_ATTEMPTS = 5;

    /** @param array<string, mixed> $data */
    public function update(User $user, array $data, ?UploadedFile $avatar = null): User
    {
        $attributes = [
            'name' => trim(($data['first_name'] ?? '') . ' ' . ($data['last_name'] ?? '')),
            'phone' => $data['phone'] ?? null,
            'dob' => $data['dob'] ?? null,
            'gender' => $data['gender'] ?? null,
            'bio' => $data['bio'] ?? null,
        ];
        $newAvatar = $avatar?->store('avatars', 'public');
        $previousAvatar = $user->avatar;
        if ($newAvatar) {
            $attributes['avatar'] = $newAvatar;
        }

        try {
            DB::transaction(function () use ($user, $attributes): void {
                $lockedUser = User::query()->whereKey($user->id)->lockForUpdate()->firstOrFail();
                $lockedUser->update($attributes);
            });
        } catch (Throwable $exception) {
            if ($newAvatar) {
                Storage::disk('public')->delete($newAvatar);
            }
            throw $exception;
        }

        $user->refresh();
        if ($newAvatar && $previousAvatar) {
            Storage::disk('public')->delete($previousAvatar);
        }

        return $user;
    }

    /** @param array<string, mixed> $data */
    public function updateRefundPayout(User $user, array $data): User
    {
        $method = (string) ($data['refund_payout_method'] ?? 'upi');

        DB::transaction(function () use ($user, $method, $data): void {
            $lockedUser = User::query()->whereKey($user->id)->lockForUpdate()->firstOrFail();

            if ($method === 'upi') {
                $lockedUser->update([
                    'refund_payout_method' => 'upi',
                    'refund_upi_id' => $data['refund_upi_id'],
                    'refund_details_updated_at' => now(),
                ]);

                return;
            }

            $accountNumber = ! empty($data['refund_bank_account_number'])
                ? $data['refund_bank_account_number']
                : $lockedUser->refund_bank_account_number;

            $lockedUser->update([
                'refund_payout_method' => 'bank',
                'refund_bank_account_name' => $data['refund_bank_account_name'],
                'refund_bank_name' => $data['refund_bank_name'],
                'refund_bank_account_number' => $accountNumber,
                'refund_bank_ifsc' => strtoupper((string) $data['refund_bank_ifsc']),
                'refund_details_updated_at' => now(),
            ]);
        });

        return $user->refresh();
    }

    /** Generates & sends a 6-digit OTP synchronously to verify a new/updated email address. */
    public function sendEmailOtp(User $user, string $email): void
    {
        $normalizedEmail = strtolower(trim($email));
        $isUnitTest = app()->environment('testing') && app()->runningUnitTests();
        $otp = $isUnitTest ? '123456' : (string) random_int(100000, 999999);
        $cacheKey = self::EMAIL_OTP_PREFIX.$user->id;

        Cache::put($cacheKey, [
            'email' => $normalizedEmail,
            'hash' => Hash::make($otp),
            'attempts' => 0,
            'expires_at' => now()->addMinutes(10)->timestamp,
        ], now()->addMinutes(10));

        try {
            app(NotificationConfigService::class)->applyRuntimeOverrides();
            Mail::to($normalizedEmail)->send(new EmailVerificationOtpMail($user, $otp, $normalizedEmail, 10));
        } catch (Throwable $exception) {
            Cache::forget($cacheKey);
            Log::error('Failed to send profile email verification OTP.', [
                'user_id' => $user->id,
                'message' => $exception->getMessage(),
            ]);

            throw new HttpException(503, 'Unable to send email verification code right now. Please try again later.');
        }
    }

    /** Confirms the 6-digit email OTP, atomically updates email & marks email_verified_at. */
    public function verifyEmailOtp(User $user, string $email, string $otp): User
    {
        $normalizedEmail = strtolower(trim($email));
        $cacheKey = self::EMAIL_OTP_PREFIX.$user->id;
        $record = Cache::get($cacheKey);

        if (! is_array($record) || empty($record['hash']) || empty($record['email'])) {
            throw ValidationException::withMessages([
                'otp' => ['Verification code expired or not found. Please request a new code.'],
            ]);
        }

        $attempts = (int) ($record['attempts'] ?? 0);
        if ($attempts >= self::MAX_EMAIL_OTP_ATTEMPTS) {
            Cache::forget($cacheKey);

            throw ValidationException::withMessages([
                'otp' => ['Too many invalid attempts. Please request a new verification code.'],
            ]);
        }

        $ttlSeconds = max(60, ((int) ($record['expires_at'] ?? now()->addMinutes(5)->timestamp)) - now()->timestamp);
        if (! hash_equals((string) $record['email'], $normalizedEmail) || ! Hash::check($otp, (string) $record['hash'])) {
            $record['attempts'] = $attempts + 1;
            Cache::put($cacheKey, $record, $ttlSeconds);

            throw ValidationException::withMessages([
                'otp' => ['Invalid verification code. Please check your inbox and try again.'],
            ]);
        }

        DB::transaction(function () use ($user, $normalizedEmail): void {
            $lockedUser = User::query()->whereKey($user->id)->lockForUpdate()->firstOrFail();

            $duplicate = User::query()
                ->whereRaw('LOWER(email) = ?', [$normalizedEmail])
                ->where('id', '!=', $lockedUser->id)
                ->exists();

            if ($duplicate) {
                throw ValidationException::withMessages([
                    'email' => ['This email address is already registered with another account.'],
                ]);
            }

            $lockedUser->forceFill([
                'email' => $normalizedEmail,
                'email_verified_at' => now(),
            ])->save();
        });

        Cache::forget($cacheKey);

        return $user->refresh();
    }
}
