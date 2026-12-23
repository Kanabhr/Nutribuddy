@extends('layouts.user-panel')
@section('title', 'Return #' . $orderReturn->return_number . ' — NutriBuddy Kids')
@section('panel-page-class', 'panel-order panel-returns panel-return-detail')

@push('styles')
<style>
    .panel-return-detail .ret-topbar {
        display: flex;
        justify-content: space-between;
        align-items: center;
        gap: 12px;
        flex-wrap: wrap;
        margin-bottom: 18px;
    }

    .panel-return-detail .ret-back-link {
        display: inline-flex;
        align-items: center;
        gap: 7px;
        padding: 9px 16px;
        border-radius: 999px;
        border: 1.5px solid var(--border);
        background: #fff;
        color: var(--dk);
        font-weight: 800;
        font-size: 0.84rem;
        text-decoration: none;
        transition: 0.2s ease;
    }

    .panel-return-detail .ret-back-link:hover {
        border-color: var(--pk);
        color: var(--pk);
    }

    .panel-return-detail .ret-detail-head {
        display: flex;
        justify-content: space-between;
        align-items: flex-start;
        gap: 16px;
        flex-wrap: wrap;
        margin-bottom: 22px;
    }

    .panel-return-detail .ret-title-row {
        display: flex;
        align-items: center;
        gap: 12px;
        flex-wrap: wrap;
        margin-bottom: 10px;
    }

    .panel-return-detail .ret-number {
        font-family: 'Fredoka One', cursive;
        font-size: 1.35rem;
        color: var(--dk);
        overflow-wrap: anywhere;
    }

    .panel-return-detail .ret-refund-box {
        text-align: right;
        background: var(--cr);
        padding: 12px 20px;
        border-radius: 15px;
        border: 1.5px solid var(--border);
        min-width: 150px;
    }

    .panel-return-detail .ret-refund-val {
        font-family: 'Fredoka One', cursive;
        color: var(--pk);
        font-size: 1.45rem;
        line-height: 1.2;
        margin-bottom: 2px;
    }

    .panel-return-detail .ret-refund-lbl {
        font-size: 0.7rem;
        color: #888;
        font-weight: 800;
        text-transform: uppercase;
        letter-spacing: 1px;
    }

    .panel-return-detail .ret-panel-box {
        background: #fdfdfd;
        border-radius: 18px;
        padding: 20px;
        margin-bottom: 20px;
        border: 1.5px solid var(--border);
    }

    .panel-return-detail .ret-sec-heading {
        display: flex;
        align-items: center;
        gap: 6px;
        font-size: 0.75rem;
        color: #888;
        text-transform: uppercase;
        margin-bottom: 14px;
        letter-spacing: 0.5px;
        font-weight: 800;
    }

    .panel-return-detail .ret-timeline-card {
        background: #fff;
        border: 1.5px solid var(--border);
        border-radius: 14px;
        padding: 22px 16px;
    }

    .panel-return-detail .ret-stages {
        display: grid;
        grid-template-columns: repeat(8, minmax(0, 1fr));
        gap: 8px;
        align-items: start;
    }

    .panel-return-detail .ret-stage {
        position: relative;
        display: flex;
        flex-direction: column;
        align-items: center;
        text-align: center;
    }

    .panel-return-detail .ret-stage:not(:last-child)::after {
        content: '';
        position: absolute;
        top: 21px;
        left: calc(50% + 22px);
        width: calc(100% - 44px);
        height: 3px;
        background: #e2e8f0;
        z-index: 1;
    }

    .panel-return-detail .ret-stage.is-passed:not(:last-child)::after {
        background: var(--mn);
    }

    .panel-return-detail .ret-stage-circle {
        position: relative;
        z-index: 2;
        width: 44px;
        height: 44px;
        border-radius: 50%;
        display: flex;
        align-items: center;
        justify-content: center;
        margin-bottom: 10px;
        transition: all 0.25s ease;
        flex-shrink: 0;
    }

    .panel-return-detail .ret-stage-name {
        font-size: 0.75rem;
        line-height: 1.3;
        max-width: 92px;
    }

    .panel-return-detail .ret-stage-sub {
        display: none;
    }

    .panel-return-detail .ret-items-mobile {
        display: none;
        flex-direction: column;
        gap: 10px;
    }

    .panel-return-detail .ret-item-mcard {
        background: #fff;
        border: 1.5px solid var(--border);
        border-radius: 14px;
        padding: 12px 14px;
    }

    .panel-return-detail .ret-media-grid {
        display: flex;
        gap: 14px;
        flex-wrap: wrap;
    }

    @media (max-width: 992px) {
        .panel-return-detail .ret-stages {
            grid-template-columns: repeat(4, minmax(0, 1fr));
            gap: 18px 10px;
        }

        .panel-return-detail .ret-stage:not(:last-child)::after {
            display: none;
        }
    }

    @media (max-width: 768px) {
        .panel-return-detail .ret-refund-box {
            width: 100%;
            text-align: left;
            display: flex;
            align-items: center;
            justify-content: space-between;
            padding: 12px 16px;
        }

        .panel-return-detail .ret-panel-box {
            padding: 15px;
        }

        .panel-return-detail .ret-timeline-card {
            padding: 16px 14px;
        }

        .panel-return-detail .ret-stages {
            grid-template-columns: 1fr;
            gap: 14px;
        }

        .panel-return-detail .ret-stage {
            flex-direction: row;
            align-items: center;
            text-align: left;
            gap: 12px;
        }

        .panel-return-detail .ret-stage:not(:last-child)::after {
            display: block;
            top: 44px;
            left: 20px;
            width: 3px;
            height: 16px;
        }

        .panel-return-detail .ret-stage-circle {
            width: 40px;
            height: 40px;
            margin-bottom: 0;
        }

        .panel-return-detail .ret-stage-text {
            display: flex;
            flex-direction: column;
            gap: 2px;
            min-width: 0;
        }

        .panel-return-detail .ret-stage-name {
            max-width: none;
            font-size: 0.85rem;
        }

        .panel-return-detail .ret-stage-sub {
            display: inline-block;
            font-size: 0.72rem;
            color: var(--muted);
            font-weight: 700;
        }

        .panel-return-detail .ret-items-table-wrap {
            display: none;
        }

        .panel-return-detail .ret-items-mobile {
            display: flex;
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

        <div class="ret-topbar fade-in d1">
            <a href="{{ route('user.orders.returns.index') }}" class="ret-back-link">
                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m15 18-6-6 6-6"/></svg>
                Back to Returns
            </a>

            @if($orderReturn->order)
                <a href="{{ route('user.orders.detail-page', $orderReturn->order_id) }}" class="act-btn act-view" style="text-decoration:none;padding:8px 16px;font-size:0.8rem;">
                    View Order #{{ $orderReturn->order->order_number }}
                </a>
            @endif
        </div>

        @php
            $badgeClass = match ($orderReturn->status) {
                'completed' => 's-delivered',
                'rejected' => 's-cancelled',
                'approved', 'pickup_scheduled', 'pickup_done', 'in_transit', 'product_received', 'received', 'refund_processed' => 's-shipped',
                default => 's-pending',
            };
        @endphp

        <div class="orders-card fade-in d1">
            <div class="ret-detail-head">
                <div>
                    <div class="ret-title-row">
                        <span class="ret-number">#{{ $orderReturn->return_number }}</span>
                        <span class="status-badge {{ $badgeClass }}" style="font-size: 0.75rem; padding: 6px 14px; border-radius: 50px; font-weight: 800; letter-spacing: 0.5px;">
                            {{ strtoupper(\App\Support\OrderFlow::returnStatusLabel($orderReturn->status)) }}
                        </span>
                    </div>
                    <div style="display: flex; flex-direction: column; gap: 6px;">
                        <p style="margin: 0; color: #555; font-size: 0.94rem; font-weight: 600;">
                            Reference Order:
                            @if($orderReturn->order)
                                <a href="{{ route('user.orders.detail-page', $orderReturn->order_id) }}" style="color: var(--pk); text-decoration: none; border-bottom: 1px dashed var(--pk);">#{{ $orderReturn->order->order_number }}</a>
                            @else
                                <span>#{{ $orderReturn->order_id }}</span>
                            @endif
                        </p>
                        <p style="margin: 0; font-size: 0.85rem; color: #888; display: flex; align-items: center; gap: 6px;">
                            <svg class="return-page-icon" viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><rect x="3" y="5" width="18" height="16" rx="2" /><path d="M16 3v4M8 3v4M3 11h18" /></svg>
                            Requested on {{ optional($orderReturn->created_at)->format('d M Y, h:i A') }}
                        </p>
                    </div>
                </div>

                <div class="ret-refund-box">
                    <span class="ret-refund-lbl" style="display:block;">Refund Amount</span>
                    <div class="ret-refund-val">₹{{ number_format((float) $orderReturn->refund_amount, 2) }}</div>
                </div>
            </div>

            <div class="ret-panel-box">
                <div style="margin-bottom: 20px;">
                    <strong class="ret-sec-heading">
                        <svg class="return-page-icon" viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="M20 10c0 5-8 12-8 12S4 15 4 10a8 8 0 1 1 16 0Z" /><circle cx="12" cy="10" r="2.5" /></svg>
                        Return Progress
                    </strong>

                    @if($orderReturn->status === 'rejected')
                        <div style="margin-bottom: 14px; padding: 12px 15px; border-radius: 12px; background: #fff1f2; border: 1.5px solid #fecdd3; color: #be123c; font-size: 0.88rem; font-weight: 700;">
                            This return request was rejected. Please review the admin response or activity timeline below for details.
                        </div>
                    @endif

                    <div class="ret-timeline-card">
                        @php
                            $stages = [
                                'pending' => ['name' => 'Requested', 'color' => '#fff3cd'],
                                'approved' => ['name' => 'Approved', 'color' => '#d1fae5'],
                                'pickup_scheduled' => ['name' => 'Pickup Scheduled', 'color' => '#fef3c7'],
                                'pickup_done' => ['name' => 'Pickup Done', 'color' => '#e0f2fe'],
                                'in_transit' => ['name' => 'In Transit', 'color' => '#cfe2ff'],
                                'product_received' => ['name' => 'Product Received', 'color' => '#e2e3e5'],
                                'refund_processed' => ['name' => 'Refund Processed', 'color' => '#ede9fe'],
                                'completed' => ['name' => 'Refund Completed', 'color' => '#d1e7dd'],
                            ];
                            $stageOrder = \App\Support\OrderFlow::RETURN_PROGRESS_STAGES;
                            $normalizedStage = $orderReturn->status === 'received' ? 'product_received' : $orderReturn->status;
                            $currentIndex = array_search($normalizedStage, $stageOrder, true);
                        @endphp

                        <div class="ret-stages">
                            @foreach($stageOrder as $index => $stage)
                                @php
                                    $stageInfo = $stages[$stage];
                                    $isCompleted = $currentIndex !== false && $index <= $currentIndex;
                                    $isCurrent = $currentIndex !== false && $index === $currentIndex;
                                    $isPassed = $currentIndex !== false && $index < $currentIndex;
                                @endphp
                                <div class="ret-stage {{ $isPassed ? 'is-passed' : '' }}">
                                    <div class="ret-stage-circle" style="color: {{ $isCompleted ? 'var(--pu)' : '#9ca3af' }}; background: {{ $isCompleted ? $stageInfo['color'] : '#f0f0f0' }}; border: 2.5px solid {{ $isCompleted ? ($isCurrent ? 'var(--pk)' : 'var(--mn)') : '#ddd' }}; box-shadow: {{ $isCurrent ? '0 0 14px rgba(255, 77, 143, 0.28)' : 'none' }};">
                                        <svg class="return-page-icon" viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">
                                            @switch($stage)
                                                @case('pending')<circle cx="12" cy="12" r="9" /><path d="M12 7v5l3 2" />@break
                                                @case('approved')<circle cx="12" cy="12" r="9" /><path d="m7.5 12.5 3 3 6-7" />@break
                                                @case('pickup_scheduled')<rect x="3" y="4" width="18" height="18" rx="2" /><path d="M16 2v4M8 2v4M3 10h18" />@break
                                                @case('pickup_done')<path d="M21 16V8a2 2 0 0 0-1-1.73l-7-4a2 2 0 0 0-2 0l-7 4A2 2 0 0 0 3 8v8a2 2 0 0 0 1 1.73l7 4a2 2 0 0 0 2 0l7-4A2 2 0 0 0 21 16Z" /><path d="m9 12 2 2 4-4" />@break
                                                @case('in_transit')<path d="M10 17h4V5H2v12h3" /><path d="M20 17h2v-3.3a4 4 0 0 0-1.2-2.9L19 9h-5" /><circle cx="7.5" cy="17.5" r="2.5" /><circle cx="17.5" cy="17.5" r="2.5" />@break
                                                @case('product_received')<path d="m3 7 9-4 9 4-9 4-9-4Z" /><path d="M3 7v10l9 4 9-4V7M12 11v10" />@break
                                                @case('refund_processed')<rect x="3" y="5" width="18" height="14" rx="2" /><path d="M3 10h18" />@break
                                                @case('completed')<circle cx="12" cy="12" r="9" /><path d="m8 12 2.5 2.5L16 9" />@break
                                            @endswitch
                                        </svg>
                                    </div>
                                    <div class="ret-stage-text">
                                        <span class="ret-stage-name" style="font-weight: {{ $isCompleted ? '800' : '600' }}; color: {{ $isCompleted ? 'var(--dk)' : '#999' }};">
                                            {{ $stageInfo['name'] }}
                                        </span>
                                        <span class="ret-stage-sub">
                                            {{ $isCurrent ? 'Current stage' : ($isCompleted ? 'Completed' : 'Pending') }}
                                        </span>
                                    </div>
                                </div>
                            @endforeach
                        </div>
                    </div>
                </div>

                @if($orderReturn->items->isNotEmpty())
                    <div style="margin-bottom: 20px;">
                        <strong class="ret-sec-heading">Returned Items</strong>

                        <div class="ret-items-table-wrap" style="overflow-x:auto; background:#fff; border:1.5px solid var(--border); border-radius:14px;">
                            <table class="orders-table" style="min-width: 520px;">
                                <thead>
                                    <tr>
                                        <th>Product</th>
                                        <th>SKU</th>
                                        <th>Qty</th>
                                        <th>Unit Price</th>
                                        <th>Line Total</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @foreach($orderReturn->items as $retItem)
                                        @php
                                            $variantName = $retItem->orderItem?->productVariant?->name;
                                        @endphp
                                        <tr>
                                            <td>
                                                <strong>{{ $retItem->product_name ?: ($retItem->orderItem?->product_name ?? 'Product') }}</strong>
                                                @if($variantName)
                                                    <span style="display:block;font-size:0.75rem;color:var(--muted);">{{ $variantName }}</span>
                                                @endif
                                            </td>
                                            <td style="color:var(--muted);font-size:0.82rem;">{{ $retItem->sku ?: '—' }}</td>
                                            <td>{{ $retItem->quantity }}</td>
                                            <td>₹{{ number_format((float) $retItem->unit_price, 2) }}</td>
                                            <td><strong>₹{{ number_format((float) $retItem->line_total, 2) }}</strong></td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>

                        <div class="ret-items-mobile">
                            @foreach($orderReturn->items as $retItem)
                                @php
                                    $variantName = $retItem->orderItem?->productVariant?->name;
                                @endphp
                                <div class="ret-item-mcard">
                                    <div style="font-weight:800;color:var(--dk);font-size:0.92rem;">
                                        {{ $retItem->product_name ?: ($retItem->orderItem?->product_name ?? 'Product') }}
                                    </div>
                                    @if($variantName)
                                        <div style="font-size:0.76rem;color:var(--muted);margin-top:2px;">{{ $variantName }}</div>
                                    @endif
                                    <div style="display:flex;justify-content:space-between;align-items:center;margin-top:8px;font-size:0.82rem;color:#555;">
                                        <span>Qty: <strong>{{ $retItem->quantity }}</strong> × ₹{{ number_format((float) $retItem->unit_price, 2) }}</span>
                                        <strong style="color:var(--pk);">₹{{ number_format((float) $retItem->line_total, 2) }}</strong>
                                    </div>
                                </div>
                            @endforeach
                        </div>
                    </div>
                @endif

                <div style="margin-bottom: 12px;">
                    <strong class="ret-sec-heading">
                        <svg class="return-page-icon" viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="M21 11.5a8.4 8.4 0 0 1-.9 3.8 8.5 8.5 0 0 1-7.6 4.7 8.4 8.4 0 0 1-3.8-.9L3 21l1.9-5.7a8.4 8.4 0 0 1-.9-3.8A8.5 8.5 0 0 1 8.7 3.9a8.4 8.4 0 0 1 3.8-.9h.5a8.5 8.5 0 0 1 8 8v.5Z" /></svg>
                        Reason &amp; Comments
                    </strong>
                    <p style="margin: 0; color: var(--dk); font-weight: 700; font-size: 0.98rem; line-height: 1.55; background: #fff; padding: 12px 14px; border-radius: 12px; border: 1px solid var(--border);">{{ $orderReturn->reason }}</p>
                </div>

                @if($orderReturn->refund_arn || $orderReturn->refund_completed_at)
                    <div style="margin-top: 14px; padding: 12px 14px; border-radius: 12px; background: #ecfdf5; border: 1px solid #a7f3d0; font-size: 0.88rem; color: #065f46;">
                        <strong>Refund Completed:</strong>
                        @if($orderReturn->refund_completed_at)
                            Settled on {{ $orderReturn->refund_completed_at->format('d M Y, h:i A') }}
                        @endif
                        @if($orderReturn->refund_arn)
                            · Bank Reference (ARN): <code>{{ $orderReturn->refund_arn }}</code>
                        @endif
                    </div>
                @endif

                @if($orderReturn->histories && $orderReturn->histories->isNotEmpty())
                    <div style="margin-top: 18px; padding-top: 16px; border-top: 1px dashed #e2e8f0;">
                        <strong class="ret-sec-heading">Activity Timeline</strong>
                        <div style="display: flex; flex-direction: column; gap: 8px;">
                            @foreach($orderReturn->histories->whereIn('event_type', ['requested', 'status_change', 'refund_queued', 'refund_transferred', 'refund_completed'])->take(10) as $hist)
                                <div style="background: #fff; border: 1px solid #f0ecf6; border-radius: 10px; padding: 10px 12px; font-size: 0.85rem;">
                                    <div style="display: flex; justify-content: space-between; gap: 10px; flex-wrap: wrap;">
                                        <strong style="color: var(--dk);">{{ \App\Support\OrderFlow::returnStatusLabel($hist->to_status) }}</strong>
                                        <span style="color: #888; font-size: 0.78rem;">{{ optional($hist->created_at)->format('d M Y, h:i A') }}</span>
                                    </div>
                                    @if($hist->remark)
                                        <div style="color: #555; margin-top: 4px;">{{ $hist->remark }}</div>
                                    @endif
                                </div>
                            @endforeach
                        </div>
                    </div>
                @endif

                @if($orderReturn->admin_note)
                    <div style="margin-top: 18px; padding-top: 16px; border-top: 1px dashed #e2e8f0;">
                        <strong class="ret-sec-heading" style="color: var(--mn);">
                            <svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="M12 22s8-4 8-11V5l-8-3-8 3v6c0 7 8 11 8 11Z" /><path d="m9 12 2 2 4-4" /></svg>
                            Admin Response
                        </strong>
                        <p style="margin: 0; color: #444; font-size: 0.94rem; font-weight: 500; font-style: italic; background: #fff; padding: 12px 14px; border-radius: 10px; border-left: 4px solid var(--mn);">{{ $orderReturn->admin_note }}</p>
                    </div>
                @endif
            </div>

            @if($orderReturn->media_paths && count($orderReturn->media_paths) > 0)
                <div style="margin-top: 18px;">
                    <strong class="ret-sec-heading">
                        <svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="M14 4h-4L8 7H5a2 2 0 0 0-2 2v10a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2V9a2 2 0 0 0-2-2h-3l-2-3Z" /><circle cx="12" cy="13" r="3" /></svg>
                        Uploaded Media ({{ count($orderReturn->media_paths) }})
                    </strong>
                    <div class="ret-media-grid">
                        @foreach($orderReturn->media_paths as $path)
                            @php
                                $extension = strtolower(pathinfo($path, PATHINFO_EXTENSION));
                                $isVideo = in_array($extension, ['mp4', 'mov', 'avi', 'wmv']);
                            @endphp
                            <div class="media-preview" style="width: 110px; height: 110px; border-radius: 16px; overflow: hidden; border: 2.5px solid var(--border); position: relative; background: #fafafa;">
                                @if($isVideo)
                                    <video src="{{ asset('storage/' . $path) }}" style="width: 100%; height: 100%; object-fit: cover;"></video>
                                    <div style="position: absolute; inset: 0; display: flex; align-items: center; justify-content: center; background: rgba(0,0,0,0.25);">
                                        <svg viewBox="0 0 24 24" width="30" height="30" fill="none" stroke="white" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><circle cx="12" cy="12" r="9" /><path d="m10 8 6 4-6 4V8Z" /></svg>
                                    </div>
                                @else
                                    <img src="{{ asset('storage/' . $path) }}" alt="Return proof" style="width: 100%; height: 100%; object-fit: cover;" onclick="window.open('{{ asset('storage/' . $path) }}', '_blank')">
                                @endif
                                <a href="{{ asset('storage/' . $path) }}" target="_blank" rel="noopener noreferrer" aria-label="Open return attachment" style="position: absolute; bottom: 8px; right: 8px; background: #fff; width: 28px; height: 28px; border-radius: 50%; display: flex; align-items: center; justify-content: center; text-decoration: none; box-shadow: 0 4px 10px rgba(0,0,0,0.15); border: 1px solid #eee;">
                                    <svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><circle cx="11" cy="11" r="7" /><path d="m20 20-4-4" /></svg>
                                </a>
                            </div>
                        @endforeach
                    </div>
                </div>
            @endif
        </div>
    </div>
@endsection
