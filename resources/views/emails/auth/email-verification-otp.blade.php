@extends('emails.layout')

@section('title', 'Verify Your Email Address — NutriBuddy')
@section('preheader', 'Use verification code ' . $otp . ' to confirm your NutriBuddy email address.')

@section('hero')
    <p style="margin: 0 0 10px; color: #7c3aed; font-size: 11px; font-weight: 800; letter-spacing: 1.5px; text-transform: uppercase;">
        EMAIL VERIFICATION CODE
    </p>
    <h1 class="hero-h1" style="margin: 0 auto 12px; color: #0d0020; font-family: 'Nunito', Arial, sans-serif; font-size: 26px; font-weight: 900; line-height: 1.25;">
        Confirm Your Email Address
    </h1>
    <p style="margin: 0 auto; color: #555166; font-size: 15px; line-height: 1.6;">
        Enter the 6-digit code below in your NutriBuddy profile.
    </p>
@endsection

@section('content')
    <p style="margin: 0 0 16px; font-size: 16px;">Hi <strong>{{ $user->name ?: 'Customer' }}</strong>,</p>
    <p style="margin: 0 0 18px; color: #555166; line-height: 1.7;">
        Use the verification code below to confirm <strong>{{ $targetEmail }}</strong> on your NutriBuddy account. This code expires in <strong>{{ $expiresMinutes }} minutes</strong>.
    </p>

    <div style="background-color: #faf5ff; border: 1px dashed #c4b5fd; border-radius: 14px; padding: 22px; text-align: center; margin-bottom: 24px;">
        <div style="font-size: 12px; font-weight: 800; color: #6d28d9; text-transform: uppercase; letter-spacing: 1px; margin-bottom: 8px;">
            Your 6-Digit Verification Code
        </div>
        <div style="font-family: 'Courier New', Courier, monospace; font-size: 34px; font-weight: 900; letter-spacing: 8px; color: #0d0020;">
            {{ $otp }}
        </div>
    </div>

    <p style="margin: 0; color: #64748b; font-size: 13px; line-height: 1.6;">
        If you did not request this email update on NutriBuddy, please ignore this email or contact support immediately. Do not share this code with anyone.
    </p>
@endsection
