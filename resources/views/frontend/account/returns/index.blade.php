@extends('layouts.user-panel')
@section('title', 'My Returns — NutriBuddy Kids')
@section('panel-page-class', 'panel-order panel-returns')

@push('styles')
<style>
    .panel-returns .ret-filter-pills {
        display: flex;
        gap: 8px;
        flex-wrap: wrap;
        align-items: center;
    }

    .panel-returns .ret-reason-cell {
        max-width: 240px;
        color: #475569;
        font-weight: 600;
        font-size: 0.85rem;
        line-height: 1.4;
    }

    .panel-returns .ret-subline {
        display: block;
        margin-top: 3px;
        font-size: 0.74rem;
        color: var(--muted);
        font-weight: 700;
    }

    .panel-returns .pagination {
        margin-top: 14px;
        display: flex;
        justify-content: space-between;
        align-items: center;
        gap: 8px;
        flex-wrap: wrap;
        padding: 14px 20px;
        border-top: 1.5px solid var(--border);
    }

    .panel-returns .pag-info {
        color: var(--muted);
        font-size: 0.78rem;
    }

    .panel-returns .pag-btns {
        display: inline-flex;
        gap: 8px;
    }

    .panel-returns .pag-btn {
        border: 1.5px solid var(--border);
        background: #fff;
        width: 34px;
        height: 34px;
        display: flex;
        align-items: center;
        justify-content: center;
        border-radius: 10px;
        font-weight: 800;
        color: var(--muted);
        text-decoration: none;
        font-size: 0.85rem;
        transition: 0.2s;
    }

    .panel-returns .pag-btn.active {
        background: var(--pkl);
        border-color: var(--pk);
        color: var(--pkd);
    }

    .panel-returns .ret-empty-state {
        text-align: center;
        padding: 72px 20px;
        background: #fff;
        border-radius: 24px;
        border: 2px dashed var(--border);
    }

    @media (max-width: 768px) {
        .panel-returns .orders-card {
            background: transparent !important;
            border: none !important;
            padding: 0 !important;
            box-shadow: none !important;
        }

        .panel-returns .mobile-orders {
            display: flex !important;
            flex-direction: column;
            gap: 14px;
        }

        .panel-returns .orders-table {
            display: none !important;
        }

        .panel-returns .pagination {
            background: #fff;
            border-radius: 16px;
            border: 2px solid var(--border);
            margin-top: 16px;
        }

        .panel-returns .ret-empty-state {
            padding: 48px 18px;
            border-radius: 18px;
        }
    }
</style>
@endpush

@section('panel-content')
    <div class="page">
        @if(session('success'))
            <div class="alert alert-success" style="background: #e8f5e9; color: #2e7d32; padding: 15px; border-radius: 10px; margin-bottom: 20px;">
                {{ session('success') }}
            </div>
        @endif

        @if(session('error'))
            <div class="alert alert-danger" style="background: #ffebee; color: #c62828; padding: 15px; border-radius: 10px; margin-bottom: 20px;">
                {{ session('error') }}
            </div>
        @endif

        @php
            $activeStatus = $statusFilter ?? '';
            $statusBadgeClass = static function (?string $status): string {
                return match ($status) {
                    'completed' => 's-delivered',
                    'rejected' => 's-cancelled',
                    'approved', 'pickup_scheduled', 'pickup_done', 'in_transit', 'product_received', 'received', 'refund_processed' => 's-shipped',
                    default => 's-pending',
                };
            };
        @endphp

        <div class="page-header fade-in d1">
            <div class="page-header-left">
                <h1>My Returns 📦</h1>
                <p>Track your product return requests, pickup stages, and refund status</p>
            </div>
            <div class="ret-filter-pills">
                <a href="{{ route('user.orders.returns.index') }}" class="act-btn" style="text-decoration:none;padding:7px 14px;{{ $activeStatus === '' ? 'background:var(--pk);color:#fff;' : 'background:#f1f5f9;color:#334155;' }}">All</a>
                <a href="{{ route('user.orders.returns.index', ['status' => 'pending']) }}" class="act-btn" style="text-decoration:none;padding:7px 14px;{{ $activeStatus === 'pending' ? 'background:var(--pk);color:#fff;' : 'background:#f1f5f9;color:#334155;' }}">Pending</a>
                <a href="{{ route('user.orders.returns.index', ['status' => 'in_progress']) }}" class="act-btn" style="text-decoration:none;padding:7px 14px;{{ $activeStatus === 'in_progress' ? 'background:var(--pu);color:#fff;' : 'background:#f1f5f9;color:#334155;' }}">In Progress</a>
                <a href="{{ route('user.orders.returns.index', ['status' => 'completed']) }}" class="act-btn" style="text-decoration:none;padding:7px 14px;{{ $activeStatus === 'completed' ? 'background:var(--mn);color:#fff;' : 'background:#f1f5f9;color:#334155;' }}">Completed</a>
                <a href="{{ route('user.orders.returns.index', ['status' => 'rejected']) }}" class="act-btn" style="text-decoration:none;padding:7px 14px;{{ $activeStatus === 'rejected' ? 'background:#e11d48;color:#fff;' : 'background:#f1f5f9;color:#334155;' }}">Rejected</a>
            </div>
        </div>

        @if($returns->isEmpty())
            <div class="ret-empty-state fade-in d1" style="margin-top: 24px;">
                <div style="margin-bottom: 24px; color: var(--pu);">
                    <svg class="return-page-icon" viewBox="0 0 24 24" width="68" height="68" fill="none" stroke="currentColor" stroke-width="1.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="m3 7 9-4 9 4-9 4-9-4Z" /><path d="M3 7v10l9 4 9-4V7M12 11v10" /></svg>
                </div>
                <h3 style="font-family: 'Fredoka One', cursive; color: var(--dk); font-size: 1.6rem; margin-bottom: 12px;">No return requests yet</h3>
                @if($activeStatus !== '')
                    <p style="color: #999; font-size: 1rem; max-width: 480px; margin: 0 auto 24px; line-height: 1.6;">No return requests found for this status filter.</p>
                    <a href="{{ route('user.orders.returns.index') }}" style="text-decoration: none; display: inline-flex; align-items: center; gap: 8px; padding: 14px 30px; border-radius: 50px; background: linear-gradient(135deg, var(--pk), var(--pkd)); color: #fff; font-weight: 800; font-size: 1rem; box-shadow: 0 10px 25px rgba(255, 77, 143, 0.3);">
                        <svg class="return-page-icon" viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="M3 12a9 9 0 1 0 3-6.7L3 8" /><path d="M3 3v5h5" /></svg>
                        Show All Returns
                    </a>
                @else
                    <p style="color: #999; font-size: 1rem; max-width: 480px; margin: 0 auto 24px; line-height: 1.6;">If you have any issues with your products, you can request a return from your order history within 7 days of delivery.</p>
                    <a href="{{ route('order') }}" style="text-decoration: none; display: inline-flex; align-items: center; gap: 10px; padding: 16px 34px; border-radius: 50px; background: linear-gradient(135deg, var(--pk), var(--pkd)); color: #fff; font-weight: 900; font-size: 1.02rem; box-shadow: 0 10px 25px rgba(255, 77, 143, 0.35);">
                        <svg class="return-page-icon" viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><circle cx="9" cy="21" r="1" /><circle cx="20" cy="21" r="1" /><path d="M1 1h4l2.7 13.4a2 2 0 0 0 2 1.6h9.7a2 2 0 0 0 2-1.6L23 6H6" /></svg> View My Orders
                    </a>
                @endif
            </div>
        @else
            <div class="orders-card fade-in d1" style="margin-top: 24px;">
                <div style="overflow-x:auto">
                    <table class="orders-table">
                        <thead>
                            <tr>
                                <th>Return #</th>
                                <th>Date</th>
                                <th>Order ID</th>
                                <th>Reason</th>
                                <th>Refund</th>
                                <th>Status</th>
                                <th>Action</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($returns as $return)
                                @php
                                    $itemQty = (int) $return->items->sum('quantity');
                                @endphp
                                <tr>
                                    <td>
                                        <a href="{{ route('user.orders.returns.show', $return) }}" class="fw-bold" style="color: var(--pk); text-decoration: none;">
                                            #{{ $return->return_number }}
                                        </a>
                                    </td>
                                    <td>
                                        {{ optional($return->created_at)->format('d/m/Y') }}
                                        <span class="ret-subline">{{ optional($return->created_at)->format('h:i A') }}</span>
                                    </td>
                                    <td>
                                        @if($return->order)
                                            <a href="{{ route('user.orders.detail-page', $return->order_id) }}" style="color: var(--dk); font-weight: 700; text-decoration: none;">
                                                #{{ $return->order->order_number }}
                                            </a>
                                        @else
                                            <span>#{{ $return->order_id }}</span>
                                        @endif
                                        @if($itemQty > 0)
                                            <span class="ret-subline">{{ $itemQty }} {{ \Illuminate\Support\Str::plural('item', $itemQty) }}</span>
                                        @endif
                                    </td>
                                    <td class="ret-reason-cell">
                                        {{ \Illuminate\Support\Str::limit($return->reason, 48) }}
                                    </td>
                                    <td>
                                        <strong>₹{{ number_format((float) $return->refund_amount, 2) }}</strong>
                                    </td>
                                    <td>
                                        <span class="status-badge {{ $statusBadgeClass($return->status) }}">
                                            {{ strtoupper(\App\Support\OrderFlow::returnStatusLabel($return->status)) }}
                                        </span>
                                    </td>
                                    <td>
                                        <a href="{{ route('user.orders.returns.show', $return) }}" class="act-btn act-view" style="padding: 6px 12px; font-size: 0.75rem; display:inline-flex; align-items:center; gap:5px; text-decoration:none;">
                                            <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/></svg>
                                            View
                                        </a>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>

                <!-- MOBILE CARDS -->
                <div class="mobile-orders">
                    @foreach($returns as $return)
                        @php
                            $itemQty = (int) $return->items->sum('quantity');
                        @endphp
                        <div class="m-order-card">
                            <div class="m-card-top">
                                <div>
                                    <div class="m-id">
                                        <a href="{{ route('user.orders.returns.show', $return) }}" style="color: var(--pk); text-decoration: none;">
                                            #{{ $return->return_number }}
                                        </a>
                                    </div>
                                    <div class="m-date">
                                        @if($return->order)
                                            Order #{{ $return->order->order_number }} ·
                                        @endif
                                        {{ optional($return->created_at)->format('d/m/Y') }}
                                    </div>
                                </div>
                                <span class="status-badge {{ $statusBadgeClass($return->status) }}">
                                    {{ strtoupper(\App\Support\OrderFlow::returnStatusLabel($return->status)) }}
                                </span>
                            </div>
                            <div class="m-card-mid">
                                <div>
                                    <div class="m-amount">₹{{ number_format((float) $return->refund_amount, 2) }}</div>
                                    <small style="color:var(--muted);font-size:.75rem;">
                                        {{ \Illuminate\Support\Str::limit($return->reason, 55) }}
                                    </small>
                                </div>
                                @if($itemQty > 0)
                                    <small style="color:var(--muted);font-size:.73rem;white-space:nowrap;">
                                        {{ $itemQty }} {{ \Illuminate\Support\Str::plural('item', $itemQty) }}
                                    </small>
                                @endif
                            </div>
                            <div class="m-card-actions">
                                <a href="{{ route('user.orders.returns.show', $return) }}" class="act-btn act-view" style="flex:1; justify-content:center; text-decoration:none; display:inline-flex; align-items:center; gap:5px;">
                                    <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/></svg>
                                    View Details
                                </a>
                            </div>
                        </div>
                    @endforeach
                </div>

                @if($returns->hasPages())
                    <div class="pagination">
                        <span class="pag-info">
                            Showing {{ $returns->firstItem() }} to {{ $returns->lastItem() }} of {{ $returns->total() }} returns
                        </span>
                        <div class="pag-btns">
                            @if ($returns->onFirstPage())
                                <span class="pag-btn" style="opacity: 0.5; cursor: not-allowed;">‹</span>
                            @else
                                <a href="{{ $returns->previousPageUrl() }}" class="pag-btn">‹</a>
                            @endif

                            @php
                                $start = max($returns->currentPage() - 2, 1);
                                $end = min($start + 4, $returns->lastPage());
                                if ($end - $start < 4) {
                                    $start = max($end - 4, 1);
                                }
                            @endphp

                            @for ($i = $start; $i <= $end; $i++)
                                @if ($i == $returns->currentPage())
                                    <span class="pag-btn active">{{ $i }}</span>
                                @else
                                    <a href="{{ $returns->url($i) }}" class="pag-btn">{{ $i }}</a>
                                @endif
                            @endfor

                            @if ($returns->hasMorePages())
                                <a href="{{ $returns->nextPageUrl() }}" class="pag-btn">›</a>
                            @else
                                <span class="pag-btn" style="opacity: 0.5; cursor: not-allowed;">›</span>
                            @endif
                        </div>
                    </div>
                @endif
            </div>
        @endif
    </div>
@endsection
