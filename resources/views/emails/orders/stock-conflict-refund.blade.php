@extends('emails.layout')

@section('title', 'Automatic Refund Initiated — ' . $reference)
@section('preheader', 'Payment received, item sold out concurrently — your automatic refund of ₹' . number_format($amount, 2) . ' has been queued.')

@section('hero')
    <p style="margin: 0 0 10px; color: #d97706; font-size: 11px; font-weight: 800; letter-spacing: 1.5px; text-transform: uppercase;">
        AUTOMATIC REFUND INITIATED
    </p>
    <h1 class="hero-h1" style="margin: 0 auto 12px; color: #0d0020; font-family: 'Nunito', Arial, sans-serif; font-size: 26px; font-weight: 900; line-height: 1.25;">
        We’re Refunding ₹{{ number_format($amount, 2) }} Automatically
    </h1>
    <p style="margin: 0 auto; color: #555166; font-size: 15px; line-height: 1.6;">
        One or more items sold out just before payment settled.
    </p>
@endsection

@section('content')
    <p style="margin: 0 0 16px; font-size: 16px;">Hi <strong>{{ $customerName }}</strong>,</p>
    <p style="margin: 0 0 18px; color: #555166; line-height: 1.7;">
        Thank you for shopping with NutriBuddy. Unfortunately, the last remaining stock of an item in your cart sold out right as your payment confirmed. To protect you, we did not confirm a partial/unfulfillable order and immediately initiated a <strong>full automatic refund</strong>.
    </p>

    <div style="background-color: #fffbeb; border: 1px solid #fde68a; border-radius: 14px; padding: 18px 20px; margin-bottom: 24px;">
        <table width="100%" cellspacing="0" cellpadding="0" border="0" style="font-size: 14px;">
            <tr>
                <td style="padding: 5px 0; color: #6b6b80;" width="42%">Payment Reference:</td>
                <td style="padding: 5px 0; color: #0d0020; font-weight: 700;">{{ $reference }}</td>
            </tr>
            <tr>
                <td style="padding: 5px 0; color: #6b6b80;">Refund Amount:</td>
                <td style="padding: 5px 0; color: #059669; font-weight: 800;">₹{{ number_format($amount, 2) }}</td>
            </tr>
            <tr>
                <td style="padding: 5px 0; color: #6b6b80;">Payment Gateway:</td>
                <td style="padding: 5px 0; color: #0d0020;">{{ ucfirst($payment->provider ?? 'Online') }}</td>
            </tr>
            <tr>
                <td style="padding: 5px 0; color: #6b6b80;">Estimated Credit:</td>
                <td style="padding: 5px 0; color: #555166;">3–5 business days back to your original method</td>
            </tr>
        </table>
    </div>

    <div style="text-align: center; margin: 24px 0 10px;">
        <a href="{{ route('product') }}" class="cta-btn" target="_blank">Browse In-Stock Products &rarr;</a>
    </div>
@endsection
