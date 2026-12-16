@extends('layouts.user-panel')
@section('title', 'Subscription Details — NutriBuddy Kids')
@section('panel-page-class', 'panel-order panel-product-subscription-show')

@section('panel-content')
    @php
        $statusUpper = strtoupper((string) $subscription->status);
        $addr = $subscription->shipping_address ?: [];
    @endphp
    <div class="page">
        <div class="page-header fade-in d1">
            <div class="page-header-left">
                <a href="{{ route('user.product-subscriptions.index') }}"
                    style="font-size:0.85rem;color:var(--pk);text-decoration:none;font-weight:700;">&larr; Back to Product
                    Subscriptions</a>
                <h1 style="margin-top:6px;">{{ $subscription->product?->name ?? 'Subscription' }} 🔄</h1>
                <p>Ref: <strong>{{ $subscription->cf_sub_reference }}</strong> &middot; Cashfree AutoPay Status:
                    <strong>{{ $statusUpper }}</strong>
                </p>
            </div>
            <div style="display:flex;gap:8px;flex-wrap:wrap;align-items:center;">
                <a href="{{ route('user.product-subscriptions.statement', $subscription) }}" class="act-btn"
                    style="background:var(--pul);color:var(--pu);text-decoration:none;padding:9px 14px;">
                    Download Statement PDF
                </a>
                <form method="POST" action="{{ route('user.product-subscriptions.sync', $subscription) }}"
                    style="margin:0;">
                    @csrf
                    <button type="submit" class="act-btn act-view"
                        style="border:none;padding:9px 14px;cursor:pointer;">Sync Status</button>
                </form>
            </div>
        </div>

        @if (session('success'))
            <div
                style="background:#ecfdf5;border:1px solid #a7f3d0;color:#065f46;border-radius:12px;padding:12px 16px;margin:16px 0;font-weight:700;">
                {{ session('success') }}
            </div>
        @endif
        @if (session('error'))
            <div
                style="background:#fef2f2;border:1px solid #fecaca;color:#991b1b;border-radius:12px;padding:12px 16px;margin:16px 0;font-weight:700;">
                {{ session('error') }}
            </div>
        @endif

        @if ($subscription->last_payment_status === 'FAILED' && $subscription->last_payment_failure_reason)
            <div
                style="background:#fef2f2;border:1px solid #fecaca;color:#991b1b;border-radius:12px;padding:14px 18px;margin-bottom:16px;">
                <strong>Last AutoPay Debit Issue:</strong> {{ $subscription->last_payment_failure_reason }}
            </div>
        @endif

        <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(280px,1fr));gap:18px;margin:20px 0;">
            {{-- Overview & Controls --}}
            <div class="orders-card" style="padding:22px;">
                <h3 style="margin:0 0 14px;color:var(--dk);font-size:1.05rem;">AutoPay Schedule &amp; Controls</h3>
                <div style="display:flex;flex-direction:column;gap:9px;font-size:0.9rem;color:#334155;">
                    <div style="display:flex;justify-content:space-between;">
                        <span>Variant</span><strong>{{ $subscription->variant?->name ?: 'Standard' }}</strong>
                    </div>
                    <div style="display:flex;justify-content:space-between;"><span>Cashfree Plan
                            ID</span><code>{{ $subscription->cashfree_plan_id ?: 'N/A' }}</code></div>
                    <div style="display:flex;justify-content:space-between;"><span>Cycles
                            Delivered</span><strong>{{ $subscription->cycles_completed }} /
                            {{ $subscription->max_cycles }} months</strong></div>
                    <div style="display:flex;justify-content:space-between;"><span>Last
                            Billed</span><strong>{{ $subscription->last_billed_at ? $subscription->last_billed_at->format('d M Y') : 'N/A' }}</strong>
                    </div>
                    <div style="display:flex;justify-content:space-between;"><span>{{ $subscription->cycles_completed > 0 ? 'Next AutoPay Debit' : 'First Scheduled AutoPay Debit' }}</span><strong>{{ $subscription->next_billing_at ? $subscription->next_billing_at->format('d M Y') : '—' }}</strong>
                    </div>
                    @if ($nextCyclePricing && !$subscription->canRenew())
                        <div style="display:flex;justify-content:space-between;">
                            <span>Next Cycle Estimate {{ $nextCyclePricing['tax_amount'] > 0 ? '(incl. GST)' : '' }}</span>
                            <strong>₹{{ number_format($nextCyclePricing['grand_total'], 2) }}</strong>
                        </div>
                    @endif
                    @if ($subscription->customer_gstin)
                        <div style="display:flex;justify-content:space-between;"><span>Buyer
                                GSTIN</span><code>{{ $subscription->customer_gstin }}</code></div>
                    @endif
                    @if ($subscription->plan?->free_gift_label)
                        <div style="display:flex;justify-content:space-between;"><span>Cycle 1 Perk</span><strong>🎁
                                {{ $subscription->plan->free_gift_label }}</strong></div>
                    @endif
                </div>

                <div
                    style="display:flex;flex-wrap:wrap;gap:10px;margin-top:20px;padding-top:16px;border-top:1px solid #f1f5f9;">
                    @if ($subscription->canPause())
                        <form method="POST" action="{{ route('user.product-subscriptions.pause', $subscription) }}"
                            style="margin:0;">
                            @csrf
                            <input type="hidden" name="reason" value="Paused by customer">
                            <button type="submit" class="act-btn"
                                style="background:#fef3c7;color:#92400e;border:none;padding:10px 16px;cursor:pointer;font-weight:700;">
                                ⏸ Pause AutoPay
                            </button>
                        </form>
                    @endif
                    @if ($subscription->canResume())
                        <form method="POST" action="{{ route('user.product-subscriptions.resume', $subscription) }}"
                            style="margin:0;">
                            @csrf
                            <button type="submit" class="act-btn"
                                style="background:#d1fae5;color:#065f46;border:none;padding:10px 16px;cursor:pointer;font-weight:700;">
                                ▶ Resume AutoPay
                            </button>
                        </form>
                    @endif
                    @if ($subscription->canCancel())
                        <form method="POST" action="{{ route('user.product-subscriptions.cancel', $subscription) }}"
                            style="margin:0;"
                            onsubmit="return nbConfirmSubmit(this, 'Cancel future AutoPay charges? Paid cycles will still be delivered.', { title: 'Cancel Subscription?', tone: 'danger', okText: 'Yes, Cancel' });">
                            @csrf
                            <input type="hidden" name="reason" value="Cancelled by customer">
                            <button type="submit" class="act-btn"
                                style="background:#fee2e2;color:#991b1b;border:none;padding:10px 16px;cursor:pointer;font-weight:700;">
                                ✕ Cancel Subscription
                            </button>
                        </form>
                    @endif
                    @if ($subscription->canRenew())
                        <a href="{{ route('user.product-subscriptions.renew', $subscription) }}" class="act-btn"
                            style="background:#6b21a8;color:#fff;text-decoration:none;padding:10px 18px;font-weight:700;">
                            🔄 Renew Subscription
                        </a>
                    @endif
                </div>
            </div>

            {{-- Shipping Address --}}
            <div class="orders-card" style="padding:22px;">
                <h3 style="margin:0 0 14px;color:var(--dk);font-size:1.05rem;">Delivery Address</h3>
                <p style="margin:0;color:#334155;font-size:0.92rem;line-height:1.6;">
                    <strong>{{ $addr['name'] ?? $subscription->user?->name }}</strong><br>
                    {{ $addr['phone'] ?? $subscription->user?->phone }}<br>
                    {{ $addr['address_line_1'] ?? '' }}<br>
                    @if (!empty($addr['address_line_2']))
                        {{ $addr['address_line_2'] }}<br>
                    @endif
                    {{ $addr['city'] ?? '' }}, {{ $addr['state'] ?? '' }} - {{ $addr['postal_code'] ?? '' }}<br>
                    {{ $addr['country'] ?? 'India' }}
                </p>
            </div>
        </div>

        {{-- Billing History & GST Tax Invoices --}}
        <div class="orders-card" style="padding:22px;">
            <h3 style="margin:0 0 14px;color:var(--dk);font-size:1.05rem;">Billing Cycles &amp; GST Tax Invoices</h3>
            <div style="overflow-x:auto;">
                <table class="orders-table">
                    <thead>
                        <tr>
                            <th>Cycle</th>
                            <th>Order #</th>
                            <th>Invoice #</th>
                            <th>Date</th>
                            <th>Taxable (₹)</th>
                            <th>GST (₹)</th>
                            <th>Total Paid (₹)</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        @php $cycleRows = $cycleOrders ?? $subscription->orders; @endphp
                        @forelse ($cycleRows as $cycleOrder)
                            <tr>
                                <td><strong>Cycle #{{ $cycleOrder->subscription_cycle ?: $loop->iteration }}</strong></td>
                                <td>#{{ $cycleOrder->order_number }}</td>
                                <td>{{ $cycleOrder->invoice_number ?: 'INV-' . $cycleOrder->order_number }}</td>
                                <td>{{ optional($cycleOrder->placed_at ?? $cycleOrder->created_at)->format('d M Y') }}</td>
                                <td>₹{{ number_format((float) $cycleOrder->subtotal, 2) }}</td>
                                <td>₹{{ number_format((float) $cycleOrder->tax_total, 2) }}</td>
                                <td><strong>₹{{ number_format((float) $cycleOrder->grand_total, 2) }}</strong></td>
                                <td>
                                    <div style="display:flex;gap:8px;">
                                        <a href="{{ route('user.orders.invoice-page', $cycleOrder) }}"
                                            class="act-btn act-view"
                                            style="padding:6px 12px;font-size:0.75rem;text-decoration:none;">View
                                            Invoice</a>
                                        <a href="{{ route('user.orders.invoice-download', $cycleOrder) }}" class="act-btn"
                                            style="padding:6px 12px;font-size:0.75rem;background:var(--pul);color:var(--pu);text-decoration:none;">PDF</a>
                                    </div>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="8" style="text-align:center;padding:28px;color:var(--muted);">
                                    No billed cycles recorded yet. Your GST tax invoice will appear here automatically once
                                    Cycle #1 confirms.
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            @include('partials.user-panel-pagination', ['paginator' => $cycleOrders ?? null, 'label' => 'cycles'])
        </div>
    </div>
@endsection
