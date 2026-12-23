@extends('layouts.user-panel')
@section('title', 'Invoices — NutriBuddy Kids')
@section('panel-page-class', 'panel-order panel-invoices')

@push('styles')
<style>
    @media (max-width: 768px) {
        .panel-invoices .orders-card {
            background: transparent !important;
            border: none !important;
            padding: 0 !important;
            box-shadow: none !important;
        }
        .panel-invoices .mobile-orders {
            display: flex !important;
            flex-direction: column;
            gap: 14px;
        }
        .panel-invoices .orders-table {
            display: none !important;
        }
        .panel-invoices .pagination {
            background: #fff;
            border-radius: 16px;
            border: 2px solid var(--border);
            margin-top: 16px;
        }
    }
</style>
@endpush

@section('panel-content')
    <div class="page">
        <!-- PAGE HEADER -->
        <div class="page-header fade-in d1">
            <div class="page-header-left">
                <h1>Billing &amp; Invoices 📑</h1>
                <p>Download and review GST tax invoices for your orders and AutoPay subscription cycles</p>
            </div>
            <div style="display:flex;gap:8px;flex-wrap:wrap;align-items:center;">
                <a href="{{ route('user.invoices.index') }}" class="act-btn" style="text-decoration:none;padding:7px 14px;{{ empty($type) ? 'background:var(--pk);color:#fff;' : 'background:#f1f5f9;color:#334155;' }}">All</a>
                <a href="{{ route('user.invoices.index', ['type' => 'subscription']) }}" class="act-btn" style="text-decoration:none;padding:7px 14px;{{ ($type ?? '') === 'subscription' ? 'background:var(--pu);color:#fff;' : 'background:#f1f5f9;color:#334155;' }}">AutoPay Subscriptions</a>
                <a href="{{ route('user.invoices.index', ['type' => 'one_time']) }}" class="act-btn" style="text-decoration:none;padding:7px 14px;{{ ($type ?? '') === 'one_time' ? 'background:var(--pk);color:#fff;' : 'background:#f1f5f9;color:#334155;' }}">One-Time Orders</a>
            </div>
        </div>

        <div class="orders-card fade-in d1" style="margin-top: 24px;">
            <div style="overflow-x:auto">
                <table class="orders-table">
                    <thead>
                        <tr>
                            <th>Invoice #</th>
                            <th>Date</th>
                            <th>Order ID</th>
                            <th>Amount</th>
                            <th>Status</th>
                            <th>Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($orders as $order)
                            <tr>
                                <td>
                                    <a href="{{ route('user.orders.invoice-page', $order) }}" class="fw-bold" style="color: var(--pk); text-decoration: none;">
                                        {{ $order->display_invoice_number }}
                                    </a>
                                </td>
                                <td>{{ $order->invoice_date?->format('d/m/Y') }}</td>
                                <td>
                                    #{{ $order->order_number }}
                                    @if ($order->product_subscription_id)
                                        <div>
                                            <a href="{{ route('user.product-subscriptions.show', $order->product_subscription_id) }}" style="display:inline-block;margin-top:3px;font-size:0.72rem;font-weight:700;padding:2px 8px;border-radius:999px;background:#ede9fe;color:#6b21a8;text-decoration:none;">
                                                AutoPay Cycle #{{ $order->subscription_cycle ?: '?' }}{{ $order->productSubscription?->max_cycles ? '/' . $order->productSubscription->max_cycles : '' }}
                                            </a>
                                        </div>
                                    @endif
                                </td>
                                <td><strong>₹{{ number_format($order->grand_total, 2) }}</strong></td>
                                <td>
                                    <span class="status-badge {{ $order->invoice_status_label === 'PAID' ? 's-delivered' : 's-pending' }}">
                                        {{ $order->invoice_status_label }}
                                    </span>
                                    @foreach ($order->creditNotes as $creditNote)
                                        <div><a href="{{ route('user.credit-notes.download', $creditNote) }}" style="font-size:0.75rem;">Credit note {{ $creditNote->credit_note_number }}</a></div>
                                    @endforeach
                                </td>
                                <td>
                                    <div style="display: flex; gap: 8px;">
                                        <a href="{{ route('user.orders.invoice-page', $order) }}" class="act-btn act-view" style="padding: 6px 12px; font-size: 0.75rem; display:inline-flex; align-items:center; gap:5px;">
                                            <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/></svg>
                                            View
                                        </a>
                                        <a href="{{ route('user.orders.invoice-download', $order) }}" class="act-btn act-review" style="padding: 6px 12px; font-size: 0.75rem; background: var(--pul); color: var(--pu); display:inline-flex; align-items:center; gap:5px;">
                                            <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="7 10 12 15 17 10"/><line x1="12" y1="15" x2="12" y2="3"/></svg>
                                            PDF
                                        </a>
                                    </div>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="6" style="text-align: center; padding: 60px 20px;">
                                    <div style="font-size: 3rem; margin-bottom: 15px;">📑</div>
                                    <h3 style="color: var(--dk);">No Invoices Yet</h3>
                                    <p style="color: var(--muted);">Your invoice appears here once an online order is paid or a COD order is shipped.</p>
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            <!-- MOBILE CARDS -->
            <div class="mobile-orders">
                @forelse($orders as $order)
                    <div class="m-order-card">
                        <div class="m-card-top">
                            <div>
                                <div class="m-id">
                                    <a href="{{ route('user.orders.invoice-page', $order) }}" style="color: var(--pk); text-decoration: none;">
                                        {{ $order->display_invoice_number }}
                                    </a>
                                </div>
                                <div class="m-date">
                                    Order #{{ $order->order_number }} · {{ $order->invoice_date?->format('d/m/Y') }}
                                </div>
                            </div>
                            <span class="status-badge {{ $order->invoice_status_label === 'PAID' ? 's-delivered' : 's-pending' }}">
                                {{ $order->invoice_status_label }}
                            </span>
                        </div>
                        <div class="m-card-mid">
                            <div class="m-amount">₹{{ number_format($order->grand_total, 2) }}</div>
                            <small style="color:var(--muted);font-size:.73rem">{{ strtoupper($order->payment_method ?? 'COD') }}</small>
                        </div>
                        @foreach ($order->creditNotes as $creditNote)
                            <div><a href="{{ route('user.credit-notes.download', $creditNote) }}" style="font-size:0.75rem;">Credit note {{ $creditNote->credit_note_number }}</a></div>
                        @endforeach
                        <div class="m-card-actions">
                            <a href="{{ route('user.orders.invoice-page', $order) }}" class="act-btn act-view" style="flex:1; justify-content:center; text-decoration:none; display:inline-flex; align-items:center; gap:5px;">
                                <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/></svg>
                                View
                            </a>
                            <a href="{{ route('user.orders.invoice-download', $order) }}" class="act-btn act-review" style="flex:1; justify-content:center; background: var(--pul); color: var(--pu); text-decoration:none; display:inline-flex; align-items:center; gap:5px;">
                                <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="7 10 12 15 17 10"/><line x1="12" y1="15" x2="12" y2="3"/></svg>
                                PDF
                            </a>
                        </div>
                    </div>
                @empty
                    <div style="text-align: center; padding: 40px 20px; background: #fff; border-radius: 16px; border: 2px dashed var(--border);">
                        <div style="font-size: 2.5rem; margin-bottom: 12px;">📑</div>
                        <h4 style="color: var(--dk); margin-bottom: 6px;">No Invoices Yet</h4>
                        <p style="color: var(--muted); font-size: 0.85rem; margin: 0;">Your invoice appears here once an online order is paid or a COD order is shipped.</p>
                    </div>
                @endforelse
            </div>

            @if($orders->hasPages())
                <div class="pagination">
                    <span class="pag-info">
                        Showing {{ $orders->firstItem() }} to {{ $orders->lastItem() }} of {{ $orders->total() }} invoices
                    </span>
                    <div class="pag-btns">
                        {{-- Previous Page Link --}}
                        @if ($orders->onFirstPage())
                            <span class="pag-btn" style="opacity: 0.5; cursor: not-allowed;">‹</span>
                        @else
                            <a href="{{ $orders->previousPageUrl() }}" class="pag-btn">‹</a>
                        @endif

                        {{-- Page Links --}}
                        @php
                            $start = max($orders->currentPage() - 2, 1);
                            $end = min($start + 4, $orders->lastPage());
                            if ($end - $start < 4) {
                                $start = max($end - 4, 1);
                            }
                        @endphp

                        @for ($i = $start; $i <= $end; $i++)
                            @if ($i == $orders->currentPage())
                                <span class="pag-btn active">{{ $i }}</span>
                            @else
                                <a href="{{ $orders->url($i) }}" class="pag-btn">{{ $i }}</a>
                            @endif
                        @endfor

                        {{-- Next Page Link --}}
                        @if ($orders->hasMorePages())
                            <a href="{{ $orders->nextPageUrl() }}" class="pag-btn">›</a>
                        @else
                            <span class="pag-btn" style="opacity: 0.5; cursor: not-allowed;">›</span>
                        @endif
                    </div>
                </div>
            @endif
        </div>

    </div>
@endsection
