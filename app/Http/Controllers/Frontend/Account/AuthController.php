<?php

namespace App\Http\Controllers\Frontend\Account;

use App\Http\Controllers\Controller;
use App\Http\Requests\Frontend\Account\SendOtpRequest;
use App\Http\Requests\Frontend\Account\VerifyOtpRequest;
use App\Models\User;
use App\Services\Notifications\AiSensyService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;

class AuthController extends Controller
{
    private const OTP_ATTEMPTS_PREFIX = 'login_otp_attempts:';

    private const MAX_OTP_VERIFY_ATTEMPTS = 5;

    public function showLogin()
    {
        return redirect()->route('home', ['login' => 1]);
    }

    public function sendOtp(SendOtpRequest $request, AiSensyService $aiSensy)
    {
        $phone = $request->phone;
        $isUnitTest = app()->environment('local');
        $otp = $isUnitTest ? '123456' : (string) random_int(100000, 999999);
        $expiresAt = now()->addMinutes(10);

        $user = User::where('phone', $phone)->first();
        if ($user && $user->role !== 'customer') {
            return response()->json([
                'success' => false,
                'message' => 'Admin accounts cannot login via OTP. Please use the admin portal.',
            ], 403);
        }

        if (! $user) {
            $user = User::create([
                'name' => 'Customer '.substr($phone, -4),
                'phone' => $phone,
                'email' => null,
                'password' => Hash::make(Str::random(16)),
                'role' => 'customer',
            ]);
        }

        $user->otp = Hash::make($otp);
        $user->otp_expires_at = $expiresAt;
        $user->save();
        Cache::forget(self::OTP_ATTEMPTS_PREFIX.$phone);

        $localDebugOnly = app()->environment('local') && config('app.debug') && ! (bool) config('services.aisensy.enabled', true);

        if (! $isUnitTest) {
            if ($localDebugOnly) {
                Log::debug('Local OTP generated without AiSensy delivery.', [
                    'phone_last4' => substr((string) $phone, -4),
                    'otp' => $otp,
                ]);
            } elseif (! $aiSensy->sendOtp($phone, $otp)) {
                $user->forceFill(['otp' => null, 'otp_expires_at' => null])->save();

                return response()->json([
                    'success' => false,
                    'message' => 'Unable to send a verification code right now. Please try again later.',
                ], 503);
            }
        }

        return response()->json([
            'success' => true,
            'message' => 'OTP sent successfully.',
        ]);
    }

    public function verifyOtp(VerifyOtpRequest $request)
    {
        $phone = (string) $request->phone;
        $attemptsKey = self::OTP_ATTEMPTS_PREFIX.$phone;
        $attempts = (int) Cache::get($attemptsKey, 0);

        if ($attempts >= self::MAX_OTP_VERIFY_ATTEMPTS) {
            User::where('phone', $phone)->update(['otp' => null, 'otp_expires_at' => null]);

            return response()->json([
                'success' => false,
                'message' => 'Too many invalid OTP attempts. Please request a new OTP.',
            ], 429);
        }

        $user = User::where('phone', $phone)
            ->where('otp_expires_at', '>', now())
            ->first();

        if ($user && $user->otp && Hash::check($request->otp, $user->otp)) {
            if ($user->role !== 'customer') {
                return response()->json([
                    'success' => false,
                    'message' => 'Admin accounts cannot login via OTP.',
                ], 403);
            }

            if (! $user->is_active) {
                return response()->json([
                    'success' => false,
                    'message' => 'Your account has been deactivated. Please contact support.',
                ], 403);
            }

            $user->otp = null;
            $user->otp_expires_at = null;
            $user->save();
            Cache::forget($attemptsKey);

            Auth::guard('web')->login($user, true);
            $request->session()->regenerate();

            $redirect = $this->safeRedirect($request->redirect_to);

            return response()->json([
                'success' => true,
                'message' => 'Logged in successfully.',
                'redirect' => $redirect,
                'csrf_token' => csrf_token(),
            ]);
        }

        $nextAttempts = $attempts + 1;
        Cache::put($attemptsKey, $nextAttempts, now()->addMinutes(10));
        if ($nextAttempts >= self::MAX_OTP_VERIFY_ATTEMPTS) {
            User::where('phone', $phone)->update(['otp' => null, 'otp_expires_at' => null]);

            return response()->json([
                'success' => false,
                'message' => 'Too many invalid OTP attempts. Please request a new OTP.',
            ], 429);
        }

        return response()->json([
            'success' => false,
            'message' => 'Invalid or expired OTP.',
        ], 422);
    }

    public function logout(Request $request)
    {
        // Only log out the frontend 'web' guard.
        // Do NOT call $request->session()->invalidate() here because that
        // destroys the ENTIRE session (including the admin guard session),
        // which would log the admin out of the backend panel too.
        Auth::guard('web')->logout();
        $request->session()->regenerate();
        $request->session()->regenerateToken();

        return redirect()->route('home')->with('success', 'Logged out successfully.');
    }

    private function safeRedirect(?string $redirectTo): string
    {
        if (! $redirectTo) {
            return route('userdashboard');
        }

        if (str_starts_with($redirectTo, '/') && ! str_starts_with($redirectTo, '//')) {
            return $redirectTo;
        }

        if (URL::isValidUrl($redirectTo) && parse_url($redirectTo, PHP_URL_HOST) === request()->getHost()) {
            return $redirectTo;
        }

        return route('userdashboard');
    }
}
