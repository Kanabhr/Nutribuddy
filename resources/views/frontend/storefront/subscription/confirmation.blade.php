@extends('layouts.main')
@section('title', 'Subscription Status - NutriBuddy')

@section('content')
    @php
        $record = $subscription ?? ($intent ?? null);
        $statusLabel = strtoupper((string) ($verificationStatus ?? ($record?->status ?? 'PENDING')));
        $isPendingApproval = in_array(
            $statusLabel,
            ['PENDING', 'INITIALIZED', 'BANK_APPROVAL_PENDING', 'INITIATED'],
            true,
        );
        $firstOrder =
            $fulfilledOrder ?? ($subscription ? $subscription->orders()->orderBy('subscription_cycle')->first() : null);
        $productName = $record?->product?->name ?? 'NutriBuddy Subscription';
        $maxCycles = $subscription?->max_cycles ?? ($intent?->plan?->duration_months ?? 1);
    @endphp
    <div
        style="background:#faf8f5;min-height:80vh;padding:60px 16px;display:flex;align-items:center;justify-content:center;">
        <div
            style="background:#fff;max-width:600px;width:100%;border-radius:20px;padding:40px;box-shadow:0 10px 30px rgba(0,0,0,0.06);border:1px solid #f1f5f9;text-align:center;">
            <div
                style="width:72px;height:72px;background:{{ $isPendingApproval ? '#fef3c7' : '#ecfdf5' }};color:{{ $isPendingApproval ? '#b45309' : '#059669' }};border-radius:50%;display:flex;align-items:center;justify-content:center;margin:0 auto 20px;font-size:2rem;">
                {{ $isPendingApproval ? '⏳' : '✓' }}
            </div>
            <h1 style="font-family:'DM Sans',sans-serif;font-size:1.85rem;color:#0f172a;font-weight:800;margin:0 0 8px;">
                {{ $isPendingApproval ? 'Authorizing with Your Bank' : 'Subscription Activated!' }}
            </h1>
            <p style="color:#64748b;font-size:0.95rem;margin:0 0 24px;line-height:1.5;">
                {{ $verificationMessage ?? 'Thank you for subscribing to ' . $productName . '.' }}
            </p>

            @if ($record)
                <div
                    style="background:#f8fafc;border-radius:12px;padding:20px;text-align:left;margin-bottom:28px;border:1px solid #e2e8f0;">
                    <div style="display:flex;justify-content:space-between;margin-bottom:10px;font-size:0.9rem;">
                        <span style="color:#64748b;">Subscription Ref</span>
                        <strong style="color:#1e293b;">{{ $record->cf_sub_reference }}</strong>
                    </div>
                    <div style="display:flex;justify-content:space-between;margin-bottom:10px;font-size:0.9rem;">
                        <span style="color:#64748b;">Product &amp; Plan</span>
                        <strong style="color:#6b21a8;">{{ $productName }} ({{ $maxCycles }} Months)</strong>
                    </div>
                    @if ($subscription)
                        <div style="display:flex;justify-content:space-between;margin-bottom:10px;font-size:0.9rem;">
                            <span style="color:#64748b;">Cycles Fulfilled</span>
                            <strong style="color:#1e293b;">{{ $subscription->cycles_completed }} of
                                {{ $subscription->max_cycles }}</strong>
                        </div>
                        <div style="display:flex;justify-content:space-between;margin-bottom:10px;font-size:0.9rem;">
                            <span style="color:#64748b;">{{ $subscription->cycles_completed > 0 ? 'Next Auto-Renewal' : 'First Scheduled AutoPay Charge' }}</span>
                            <strong style="color:#059669;">
                                {{ $subscription->next_billing_at ? $subscription->next_billing_at->format('M d, Y') : 'Completed' }}
                            </strong>
                        </div>
                    @endif
                    <div style="display:flex;justify-content:space-between;font-size:0.9rem;">
                        <span style="color:#64748b;">Status</span>
                        <strong
                            style="color:{{ $isPendingApproval ? '#b45309' : '#059669' }}">{{ $statusLabel }}</strong>
                    </div>
                </div>
            @endif

            <div style="display:flex;gap:12px;justify-content:center;flex-wrap:wrap;">
                @if ($subscription && Route::has('user.product-subscriptions.show'))
                    <a href="{{ route('user.product-subscriptions.show', $subscription) }}"
                        style="padding:12px 24px;background:#6b21a8;color:#fff;border-radius:10px;text-decoration:none;font-weight:700;font-size:0.92rem;">
                        Manage Subscription
                    </a>
                @elseif ($isPendingApproval && isset($intent))
                    <a href="{{ route('subscribe.return', ['sub_ref' => $intent->cf_sub_reference]) }}"
                        style="padding:12px 24px;background:#6b21a8;color:#fff;border-radius:10px;text-decoration:none;font-weight:700;font-size:0.92rem;">
                        Refresh Status
                    </a>
                @endif
                @if ($firstOrder)
                    <a href="{{ route('user.orders.invoice-download', $firstOrder) }}"
                        style="padding:12px 24px;background:#ecfdf5;color:#065f46;border:1px solid #a7f3d0;border-radius:10px;text-decoration:none;font-weight:700;font-size:0.92rem;">
                        Download Tax Invoice (PDF)
                    </a>
                @endif
                <a href="{{ route('order') }}"
                    style="padding:12px 24px;background:#f1f5f9;color:#334155;border-radius:10px;text-decoration:none;font-weight:700;font-size:0.92rem;">
                    View Orders
                </a>
            </div>
        </div>
    </div>

    @if ($isPendingApproval && isset($intent) && !$subscription)
        <script>
            document.addEventListener('DOMContentLoaded', function() {
                const statusUrl = @json(route('subscribe.intent.status', ['uuid' => $intent->uuid]));
                let attempts = 0;
                const poll = setInterval(async () => {
                    attempts++;
                    if (attempts > 18) {
                        clearInterval(poll);
                        return;
                    }
                    try {
                        const res = await fetch(statusUrl, {
                            headers: {
                                'Accept': 'application/json'
                            }
                        });
                        if (!res.ok) return;
                        const data = await res.json();
                        if (data.status === 'completed' && data.redirect_url) {
                            clearInterval(poll);
                            window.location.href = data.redirect_url;
                        } else if (['failed', 'cancelled', 'expired'].includes(data.status)) {
                            clearInterval(poll);
                            window.location.reload();
                        }
                    } catch (_) {}
                }, 5000);
            });
        </script>
    @endif
@endsection
