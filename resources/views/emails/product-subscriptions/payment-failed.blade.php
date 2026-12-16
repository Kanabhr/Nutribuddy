@extends('emails.layout')

@section('title', 'Action Required: AutoPay Payment Failed')
@section('preheader', 'Your NutriBuddy subscription renewal payment failed. Please check your AutoPay mandate.')

@section('hero')
    <p style="margin: 0 0 10px; color: #dc2626; font-size: 11px; font-weight: 800; letter-spacing: 1.5px; text-transform: uppercase;">
        PAYMENT FAILED
    </p>
    <h1 class="hero-h1" style="margin: 0 auto 12px; color: #0d0020; font-family: 'Nunito', Arial, sans-serif; font-size: 26px; font-weight: 900; line-height: 1.25;">
        Monthly AutoPay Debit Failed
    </h1>
    <p style="margin: 0 auto; color: #555166; font-size: 15px; line-height: 1.6;">
        Subscription Ref: <strong>{{ $subscription->subscription_ref }}</strong>
    </p>
@endsection

@section('content')
    <p style="margin: 0 0 16px; font-size: 16px;">Hi <strong>{{ $user?->name ?: 'Customer' }}</strong>,</p>
    <p style="margin: 0 0 18px; color: #555166; line-height: 1.7;">
        We could not collect your scheduled monthly renewal payment for <strong>{{ $product?->name ?? 'NutriBuddy Product' }}</strong>.
    </p>

    <div style="background-color: #fff1f2; border: 1px solid #fecdd3; border-radius: 14px; padding: 18px 20px; margin-bottom: 24px;">
        <p style="margin: 0 0 6px; font-size: 13px; color: #9f1239; font-weight: 700;">Gateway Message:</p>
        <p style="margin: 0; font-size: 14px; color: #0d0020;">{{ $reason }}</p>
    </div>

    <div style="text-align: center; margin: 24px 0 10px;">
        <a href="{{ route('user.product-subscriptions.show', $subscription) }}" class="cta-btn" target="_blank">Review Subscription &rarr;</a>
    </div>
@endsection
