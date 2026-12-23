@extends('emails.layout')

@section('title', 'Return Update — Return #' . $orderReturn->return_number)
@section('preheader', 'Your return request status is now ' . strtoupper(\App\Support\OrderFlow::returnStatusLabel($orderReturn->status)))

@section('hero')
    @php
        $statusLabel = strtoupper(\App\Support\OrderFlow::returnStatusLabel($orderReturn->status));
        $badgeColor = match($orderReturn->status) {
            'approved', 'pickup_done', 'product_received' => '#10b981',
            'pickup_scheduled' => '#f59e0b',
            'in_transit' => '#3b82f6',
            'refund_processed' => '#7c3aed',
            'rejected' => '#ef4444',
            'completed' => '#059669',
            default => '#7c3aed'
        };
    @endphp
    <p style="margin: 0 0 10px; color: #c0306f; font-size: 11px; font-weight: 800; letter-spacing: 1.5px; text-transform: uppercase;">
        RETURN STATUS UPDATE 📦
    </p>
    <h1 class="hero-h1" style="margin: 0 auto 12px; color: #0d0020; font-family: 'Nunito', Arial, sans-serif; font-size: 28px; font-weight: 900; line-height: 1.25;">
        Return #{{ $orderReturn->return_number }}
    </h1>
    <div style="display: inline-block; padding: 6px 16px; border-radius: 20px; background-color: {{ $badgeColor }}; color: #ffffff; font-weight: 800; font-size: 12px; text-transform: uppercase; letter-spacing: 1px; margin-top: 4px;">
        {{ $statusLabel }}
    </div>
@endsection

@section('content')
    <p style="margin: 0 0 16px; font-size: 16px;">
        Hello <strong>{{ $orderReturn->order?->customer_name ?? 'Customer' }}</strong>,
    </p>
    <p style="margin: 0 0 20px; color: #555166; line-height: 1.7;">
        Your return request for order <strong>#{{ $orderReturn->order?->order_number }}</strong> has been updated to <strong>{{ $statusLabel }}</strong>.
    </p>

    <!-- STATUS CARD -->
    <div style="background-color: #faf5ff; border: 1px solid #f1e8f5; border-radius: 14px; padding: 20px; margin-bottom: 24px;">
        <table width="100%" cellspacing="0" cellpadding="0" border="0" style="font-size: 14px;">
            <tr>
                <td style="padding: 5px 0; color: #6b6b80;" width="40%">Return Number:</td>
                <td style="padding: 5px 0; color: #0d0020; font-weight: 700;">#{{ $orderReturn->return_number }}</td>
            </tr>
            <tr>
                <td style="padding: 5px 0; color: #6b6b80;">Status:</td>
                <td style="padding: 5px 0; font-weight: 800; color: {{ $badgeColor }};">{{ $statusLabel }}</td>
            </tr>
            @if($orderReturn->admin_note)
                <tr>
                    <td style="padding: 5px 0; color: #6b6b80; vertical-align: top;">Note from Team:</td>
                    <td style="padding: 5px 0; color: #0d0020;">{{ $orderReturn->admin_note }}</td>
                </tr>
            @endif
            @if($orderReturn->refund_amount > 0)
                <tr>
                    <td style="padding: 8px 0 5px; color: #6b6b80; border-top: 1px dashed #f4e7ed;">Refund Amount:</td>
                    <td style="padding: 8px 0 5px; color: #10b981; font-weight: 800; font-size: 16px; border-top: 1px dashed #f4e7ed;">
                        ₹{{ number_format($orderReturn->refund_amount, 2) }}
                    </td>
                </tr>
            @endif
        </table>
    </div>

    @if($orderReturn->refund_amount > 0 && $orderReturn->status === 'completed')
        <div style="padding: 14px 18px; border-radius: 10px; background-color: #ecfdf5; border: 1px solid #a7f3d0; color: #065f46; font-size: 13px; line-height: 1.6; margin-bottom: 24px;">
            ✅ <strong>Refund Completed:</strong> Your refund of <strong>₹{{ number_format($orderReturn->refund_amount, 2) }}</strong> has been completed{{ $orderReturn->refund_arn ? ' (Bank Ref / ARN: ' . e($orderReturn->refund_arn) . ')' : '' }}.
        </div>
    @elseif($orderReturn->refund_amount > 0 && $orderReturn->status === 'refund_processed' && $orderReturn->refund_arn && strtolower((string) $orderReturn->order?->payment_method) === 'cod')
        <div style="padding: 14px 18px; border-radius: 10px; background-color: #f5f3ff; border: 1px solid #ddd6fe; color: #5b21b6; font-size: 13px; line-height: 1.6; margin-bottom: 24px;">
            💰 <strong>Refund Sent:</strong> Your refund of <strong>₹{{ number_format($orderReturn->refund_amount, 2) }}</strong> has been sent to your saved UPI / bank account (Payment Ref: {{ $orderReturn->refund_arn }}).
        </div>
    @elseif($orderReturn->refund_amount > 0 && $orderReturn->status === 'refund_processed')
        <div style="padding: 14px 18px; border-radius: 10px; background-color: #f5f3ff; border: 1px solid #ddd6fe; color: #5b21b6; font-size: 13px; line-height: 1.6; margin-bottom: 24px;">
            💰 <strong>Refund Initiated:</strong> Your refund of <strong>₹{{ number_format($orderReturn->refund_amount, 2) }}</strong> has been initiated to your original payment method. You will be notified as soon as it completes (typically 3–5 business days).
        </div>
    @elseif($orderReturn->refund_amount > 0 && $orderReturn->status !== 'rejected')
        <div style="padding: 14px 18px; border-radius: 10px; background-color: #ecfdf5; border: 1px solid #a7f3d0; color: #065f46; font-size: 13px; line-height: 1.6; margin-bottom: 24px;">
            💰 <strong>Estimated Refund Amount:</strong> ₹{{ number_format($orderReturn->refund_amount, 2) }} will be refunded once the return is processed.
        </div>
    @endif

    <div style="text-align: center; margin: 28px 0 16px;">
        <a href="{{ route('user.orders.returns.index') }}" class="cta-btn" target="_blank">
            View Returns in Account &rarr;
        </a>
    </div>
@endsection
