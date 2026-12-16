@extends('emails.layout')

@section('title', 'Product AutoPay Subscription Activated')
@section('preheader', 'Your NutriBuddy monthly AutoPay mandate (' . $subscription->subscription_ref . ') is active!')

@section('hero')
    <p style="margin: 0 0 10px; color: #059669; font-size: 11px; font-weight: 800; letter-spacing: 1.5px; text-transform: uppercase;">
        AUTOPAY MANDATE ACTIVE
    </p>
    <h1 class="hero-h1" style="margin: 0 auto 12px; color: #0d0020; font-family: 'Nunito', Arial, sans-serif; font-size: 26px; font-weight: 900; line-height: 1.25;">
        Monthly Delivery Scheduled!
    </h1>
    <p style="margin: 0 auto; color: #555166; font-size: 15px; line-height: 1.6;">
        Subscription Ref: <strong>{{ $subscription->subscription_ref }}</strong>
    </p>
@endsection

@section('content')
    <p style="margin: 0 0 16px; font-size: 16px;">Hi <strong>{{ $user?->name ?: 'Customer' }}</strong>,</p>
    <p style="margin: 0 0 18px; color: #555166; line-height: 1.7;">
        Your AutoPay mandate for <strong>{{ $product?->name ?? 'NutriBuddy Product' }}</strong>@if($variant) ({{ $variant->name }})@endif has been confirmed! Any temporary ₹1 authorization check is automatically reversed by your bank. Your scheduled recurring deliveries start next month.
    </p>

    <div style="background-color: #faf5ff; border: 1px solid #f1e8f5; border-radius: 14px; padding: 18px 20px; margin-bottom: 24px;">
        <table width="100%" cellspacing="0" cellpadding="0" border="0" style="font-size: 14px;">
            <tr>
                <td style="padding: 5px 0; color: #6b6b80;" width="42%">Product &amp; Plan:</td>
                <td style="padding: 5px 0; color: #0d0020; font-weight: 700;">{{ $product?->name }} ({{ $subscription->max_cycles }} Months)</td>
            </tr>
            <tr>
                <td style="padding: 5px 0; color: #6b6b80;">Recurring Amount:</td>
                <td style="padding: 5px 0; color: #0d0020; font-weight: 700;">₹{{ number_format((float) $subscription->recurring_price, 2) }} / month</td>
            </tr>
            <tr>
                <td style="padding: 5px 0; color: #6b6b80;">First Scheduled Charge:</td>
                <td style="padding: 5px 0; color: #5b21b6; font-weight: 700;">{{ optional($subscription->next_billing_at)->format('d M Y') ?: 'Next month' }}</td>
            </tr>
            <tr>
                <td style="padding: 5px 0; color: #6b6b80;">Cycles Delivered:</td>
                <td style="padding: 5px 0; color: #0d0020;">{{ $subscription->cycles_completed }} / {{ $subscription->max_cycles }}</td>
            </tr>
        </table>
    </div>

    <div style="text-align: center; margin: 24px 0 10px;">
        <a href="{{ route('user.product-subscriptions.show', $subscription) }}" class="cta-btn" target="_blank">Manage AutoPay Schedule &rarr;</a>
    </div>
@endsection
