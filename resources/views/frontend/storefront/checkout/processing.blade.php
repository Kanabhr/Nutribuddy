@extends('layouts.main')
@section('title', 'Verifying Your Payment - NutriBuddy')

@section('content')
<div style="background:#faf8f5;min-height:78vh;padding:64px 16px;display:flex;align-items:center;justify-content:center;">
    <div style="background:#fff;max-width:560px;width:100%;border-radius:20px;padding:40px;box-shadow:0 10px 30px rgba(0,0,0,0.06);border:1px solid #f1f5f9;text-align:center;">
        <div style="width:72px;height:72px;background:#fef3c7;color:#b45309;border-radius:50%;display:flex;align-items:center;justify-content:center;margin:0 auto 20px;font-size:2rem;">
            ⏳
        </div>
        <h1 style="font-family:'DM Sans',sans-serif;font-size:1.75rem;color:#0f172a;font-weight:800;margin:0 0 10px;">
            Verifying Payment Confirmation
        </h1>
        <p id="processingMsg" style="color:#64748b;font-size:0.95rem;margin:0 0 24px;line-height:1.55;">
            We are awaiting confirmation from your bank / payment provider for checkout reference
            <strong style="color:#0f172a;">{{ $intent->gateway_order_ref }}</strong>.
            Do not worry — your cart items are safe and your order will be created automatically once confirmed.
        </p>

        <div style="background:#f8fafc;border-radius:12px;padding:18px;text-align:left;margin-bottom:24px;border:1px solid #e2e8f0;font-size:0.9rem;">
            <div style="display:flex;justify-content:space-between;margin-bottom:8px;">
                <span style="color:#64748b;">Payment Method</span>
                <strong style="color:#0f172a;">{{ strtoupper($intent->payment_method) }}</strong>
            </div>
            <div style="display:flex;justify-content:space-between;">
                <span style="color:#64748b;">Amount</span>
                <strong style="color:#059669;">₹{{ number_format((float) $intent->amount, 2) }}</strong>
            </div>
        </div>

        <div style="display:flex;gap:12px;justify-content:center;flex-wrap:wrap;">
            <a href="{{ route('user.checkout.processing', ['uuid' => $intent->uuid]) }}" style="padding:12px 22px;background:#063c36;color:#fff;border-radius:10px;text-decoration:none;font-weight:700;font-size:0.9rem;">
                Check Status Again
            </a>
            <a href="{{ route('order') }}" style="padding:12px 22px;background:#f1f5f9;color:#334155;border-radius:10px;text-decoration:none;font-weight:700;font-size:0.9rem;">
                Go to My Orders
            </a>
        </div>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function () {
    const statusUrl = @json(route('user.checkout.intent-status', ['uuid' => $intent->uuid]));
    let attempts = 0;
    const pollTimer = setInterval(async () => {
        attempts++;
        if (attempts > 20) {
            clearInterval(pollTimer);
            const msg = document.getElementById('processingMsg');
            if (msg) {
                msg.textContent = 'Bank confirmation is taking longer than expected. If debited, your order will confirm automatically via webhook within a few minutes.';
            }
            return;
        }
        try {
            const res = await fetch(statusUrl, { headers: { 'Accept': 'application/json' } });
            if (!res.ok) return;
            const data = await res.json();
            if (data.redirect_url) {
                clearInterval(pollTimer);
                window.location.href = data.redirect_url;
            }
        } catch (_) {}
    }, 4500);
});
</script>
@endsection
