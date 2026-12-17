<?php

namespace App\Http\Controllers\Frontend\Account;

use App\Http\Controllers\Controller;
use App\Http\Requests\Frontend\Account\SendEmailOtpRequest;
use App\Http\Requests\Frontend\Account\UpdateProfileRequest;
use App\Http\Requests\Frontend\Account\UpdateRefundPayoutRequest;
use App\Http\Requests\Frontend\Account\VerifyEmailOtpRequest;
use App\Services\Storefront\UserProfileService;
use Illuminate\Http\JsonResponse;

class UserProfileController extends Controller
{
    public function update(UpdateProfileRequest $request, UserProfileService $profiles): JsonResponse
    {
        $user = $profiles->update($request->user(), $request->validated(), $request->file('avatar'));

        return response()->json([
            'success' => true,
            'message' => 'Profile updated successfully!',
            'avatar_url' => $user->avatar ? asset('storage/' . $user->avatar) : null,
        ]);
    }

    public function sendEmailOtp(SendEmailOtpRequest $request, UserProfileService $profiles): JsonResponse
    {
        $email = (string) $request->validated('email');
        $profiles->sendEmailOtp($request->user(), $email);

        return response()->json([
            'success' => true,
            'email' => $email,
            'message' => 'A 6-digit verification code has been sent to '.$email.'.',
        ]);
    }

    public function verifyEmailOtp(VerifyEmailOtpRequest $request, UserProfileService $profiles): JsonResponse
    {
        $validated = $request->validated();
        $user = $profiles->verifyEmailOtp($request->user(), (string) $validated['email'], (string) $validated['otp']);

        return response()->json([
            'success' => true,
            'email' => $user->email,
            'email_verified' => $user->email_verified_at !== null,
            'message' => 'Email address verified and updated successfully!',
        ]);
    }

    public function updateRefundPayout(UpdateRefundPayoutRequest $request, UserProfileService $profiles): JsonResponse
    {
        $user = $profiles->updateRefundPayout($request->user(), $request->validated());

        return response()->json([
            'success' => true,
            'message' => 'COD refund payout details saved successfully.',
            'summary' => $user->maskedRefundPayoutSummary(),
            'method' => $user->refund_payout_method,
        ]);
    }
}
