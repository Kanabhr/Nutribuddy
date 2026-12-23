@extends('layouts.admin')
@php
    $title = 'Return #' . $orderReturn->return_number;
    $subTitle = 'Ecommerce / Returns / #' . $orderReturn->return_number;
    $statusVariant = \App\Support\OrderFlow::returnStatusBadgeVariant($orderReturn->status);
    $statusLabel = \App\Support\OrderFlow::returnStatusLabel($orderReturn->status);
    $customerName = $orderReturn->order?->user?->name ?? $orderReturn->order?->customer_name ?? 'Guest Customer';
    $customerEmail = $orderReturn->order?->user?->email ?? $orderReturn->order?->customer_email ?? 'N/A';
    $customerPhone = $orderReturn->order?->customer_phone ?? null;
    $avatarInitial = strtoupper(substr(trim($customerName), 0, 1) ?: 'C');
@endphp

@section('content')
    <style>
        .return-detail-sidebar {
            position: sticky;
            top: 20px;
        }
        @media (max-width: 1199.98px) {
            .return-detail-sidebar {
                position: static;
            }
        }
    </style>

    {{-- Top Return Summary Header --}}
    <div class="card border-0 radius-12 mb-20">
        <div class="card-body p-20 d-flex flex-wrap align-items-center justify-content-between gap-3">
            <div>
                <div class="d-flex flex-wrap align-items-center gap-2 mb-1">
                    <h5 class="mb-0 fw-bold">#{{ $orderReturn->return_number }}</h5>
                    <span class="badge bg-{{ $statusVariant }}-100 text-{{ $statusVariant }}-600">
                        {{ strtoupper($statusLabel) }}
                    </span>
                    @if ($orderReturn->restocked_at)
                        <span class="badge bg-success-100 text-success-600">
                            Restocked {{ $orderReturn->restocked_at->format('d M Y') }}
                        </span>
                    @endif
                </div>
                <div class="text-secondary-light text-sm d-flex flex-wrap gap-3">
                    <span>Requested: {{ optional($orderReturn->created_at)->format('d M Y, h:i A') ?? 'N/A' }}</span>
                    <span>Refund: <strong class="text-primary-600">INR {{ number_format((float) $orderReturn->refund_amount, 2) }}</strong></span>
                    <span>Qty Returning: <strong>{{ $orderReturn->items->sum('quantity') }}</strong></span>
                    @if ($orderReturn->order_id)
                        <span>
                            Order:
                            <a href="{{ route('admin.ecommerce.orders.show', $orderReturn->order_id) }}" class="fw-bold text-primary-600 text-decoration-underline">
                                #{{ $orderReturn->order?->order_number ?? 'N/A' }}
                            </a>
                        </span>
                    @endif
                </div>
            </div>
            <div class="d-flex flex-wrap gap-2">
                <a href="{{ route('admin.ecommerce.order-returns.index') }}" class="btn btn-sm btn-outline-secondary d-inline-flex align-items-center gap-1">
                    <iconify-icon icon="lucide:arrow-left"></iconify-icon> All Returns
                </a>
                @if ($orderReturn->order_id)
                    <a href="{{ route('admin.ecommerce.orders.show', $orderReturn->order_id) }}" class="btn btn-sm btn-outline-primary-600 d-inline-flex align-items-center gap-1">
                        <iconify-icon icon="lucide:package"></iconify-icon> View Order
                    </a>
                @endif
            </div>
        </div>
    </div>

    <div class="row g-4 align-items-start">
        {{-- Left Column: Returned Items + Batch Provenance, Reason, Order Comparison --}}
        <div class="col-xl-8 d-flex flex-column gap-4">

            {{-- Returned Items & Warehouse Batch Provenance (Card-based, Zero Overflow) --}}
            <div class="card border-0 radius-12">
                <div class="card-header bg-base border-bottom py-16 px-24 d-flex flex-wrap justify-content-between align-items-center gap-2">
                    <div>
                        <h5 class="card-title mb-0">Returned Items &amp; Batch Provenance</h5>
                        <small class="text-secondary-light">Check batch numbers, expiry dates &amp; manufacturer before restocking returned seal-intact units.</small>
                    </div>
                    <span class="badge bg-light text-dark border">{{ $orderReturn->items->count() }} Item(s)</span>
                </div>
                <div class="card-body p-20">
                    @forelse ($orderReturn->items as $returnItem)
                        @php
                            $productImgPath = $returnItem->orderItem?->product?->images?->first()?->image_path;
                            $productImage = $productImgPath ? asset('storage/' . $productImgPath) : asset('assets/images/logo-icon.png');
                            $variantLabel = $returnItem->orderItem?->item_snapshot['variant_name'] ?? ($returnItem->orderItem?->productVariant?->name ?? null);
                            $allocations = $returnItem->orderItem?->batchAllocations ?? collect();
                            $activeAllocations = $allocations->whereNull('released_at');
                            $displayAllocations = $activeAllocations->isNotEmpty() ? $activeAllocations : $allocations;
                        @endphp

                        <div class="border radius-12 p-16 {{ ! $loop->last ? 'mb-3' : '' }}">
                            <div class="d-flex flex-wrap justify-content-between align-items-start gap-3 mb-3">
                                <div class="d-flex align-items-center gap-3 min-w-0">
                                    <img src="{{ $productImage }}" class="w-48-px h-48-px radius-8 border object-fit-cover flex-shrink-0" alt="{{ $returnItem->product_name }}">
                                    <div class="min-w-0">
                                        <div class="fw-bold text-dark">{{ $returnItem->product_name }}</div>
                                        <div class="d-flex flex-wrap align-items-center gap-2 text-xs text-secondary-light mt-1">
                                            @if ($variantLabel && $variantLabel !== $returnItem->product_name)
                                                <span>{{ $variantLabel }}</span>
                                            @endif
                                            @if ($returnItem->sku)
                                                <span>SKU: <code>{{ $returnItem->sku }}</code></span>
                                            @endif
                                        </div>
                                    </div>
                                </div>
                                <div class="d-flex flex-wrap align-items-center gap-2 flex-shrink-0">
                                    <span class="badge bg-light text-dark border">Qty: {{ $returnItem->quantity }}</span>
                                    <span class="badge bg-light text-dark border">Unit: INR {{ number_format((float) $returnItem->unit_price, 2) }}</span>
                                    <span class="badge bg-primary-50 text-primary-600 border border-primary-100 fw-bold">
                                        Refund: INR {{ number_format((float) $returnItem->line_total, 2) }}
                                    </span>
                                </div>
                            </div>

                            {{-- Batch Provenance Block --}}
                            <div class="pt-3 border-top">
                                <div class="text-xs fw-bold text-uppercase text-secondary-light mb-2">Dispatched Warehouse Batch Details</div>
                                @if ($displayAllocations->isEmpty())
                                    <div class="text-sm text-secondary-light">No warehouse batch allocation was recorded for this order item.</div>
                                @else
                                    <div class="d-flex flex-column gap-2">
                                        @foreach ($displayAllocations as $alloc)
                                            @php
                                                $batch = $alloc->batch;
                                                $isReleased = $alloc->released_at !== null;
                                                $isExpired = $batch ? $batch->isExpired() : ($alloc->expiry_date && $alloc->expiry_date->copy()->startOfDay()->lte(now()->startOfDay()));
                                                $isQuarantined = $batch ? ! $batch->isEffectivelyActive() : false;
                                            @endphp
                                            <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 p-12 rounded-8 border bg-light">
                                                <div class="min-w-0">
                                                    <div class="d-flex flex-wrap align-items-center gap-2">
                                                        <a href="{{ route('admin.ecommerce.inventory.batches.show', $alloc->inventory_batch_id) }}"
                                                            class="fw-bold text-primary-600 text-decoration-underline">
                                                            {{ $alloc->batch_no }}
                                                        </a>
                                                        @if ($alloc->componentProduct || $alloc->componentVariant)
                                                            <span class="badge bg-primary-50 text-primary-600 text-xs">
                                                                {{ trim(($alloc->componentProduct?->name ?? '') . ($alloc->componentVariant ? ' — ' . $alloc->componentVariant->name : '')) }}
                                                            </span>
                                                        @endif
                                                        <span class="badge bg-light text-dark border text-xs">Dispatched: {{ $alloc->quantity }} pcs</span>
                                                    </div>
                                                    <small class="text-secondary-light d-block mt-1">
                                                        Mfg: <strong class="text-dark">{{ $alloc->mfg_date?->format('d M Y') ?? 'N/A' }}</strong>
                                                        · Exp: <strong class="{{ $isExpired ? 'text-danger-600' : 'text-dark' }}">{{ $alloc->expiry_date?->format('d M Y') ?? 'N/A' }}</strong>
                                                        · Manufacturer: <strong class="text-dark">{{ $alloc->manufacturer_name ?: 'N/A' }}</strong>
                                                    </small>
                                                </div>

                                                <div class="flex-shrink-0">
                                                    @if ($isReleased && $orderReturn->restocked_at)
                                                        <span class="badge bg-success-100 text-success-600">Restocked</span>
                                                    @elseif ($isReleased)
                                                        <span class="badge bg-light text-secondary border">Released</span>
                                                    @elseif ($isExpired)
                                                        <span class="badge bg-danger-100 text-danger-600">Expired (Not Restockable)</span>
                                                    @elseif ($isQuarantined)
                                                        <span class="badge bg-warning-100 text-warning-600">Quarantined Batch</span>
                                                    @else
                                                        <span class="badge bg-success-100 text-success-600">Valid · Eligible for Restock</span>
                                                    @endif
                                                </div>
                                            </div>
                                        @endforeach
                                    </div>
                                @endif
                            </div>
                        </div>
                    @empty
                        <p class="text-secondary-light mb-0">No individual return line items recorded.</p>
                    @endforelse
                </div>
            </div>

            {{-- Return Reason & Evidence --}}
            <div class="card border-0 radius-12">
                <div class="card-header bg-base border-bottom py-16 px-24">
                    <h5 class="card-title mb-0">Reason &amp; Customer Evidence</h5>
                </div>
                <div class="card-body p-24 d-flex flex-column gap-3">
                    <div>
                        <div class="text-xs fw-bold text-uppercase text-secondary-light mb-1">Return Reason</div>
                        <div class="p-16 radius-8 bg-light border text-dark fw-medium">{{ $orderReturn->reason }}</div>
                    </div>

                    @if (!empty($orderReturn->media_paths) && count($orderReturn->media_paths) > 0)
                        <div>
                            <div class="text-xs fw-bold text-uppercase text-secondary-light mb-2">Uploaded Media ({{ count($orderReturn->media_paths) }})</div>
                            <div class="d-flex flex-wrap gap-3 p-16 radius-8 bg-light border">
                                @foreach ($orderReturn->media_paths as $media)
                                    @php
                                        $ext = strtolower(pathinfo($media, PATHINFO_EXTENSION));
                                    @endphp
                                    @if (in_array($ext, ['mp4', 'mov', 'avi'], true))
                                        <video width="200" height="150" controls class="radius-8 border" style="object-fit: cover;">
                                            <source src="{{ asset('storage/' . $media) }}" type="video/{{ $ext === 'mov' ? 'quicktime' : $ext }}">
                                        </video>
                                    @else
                                        <a href="{{ asset('storage/' . $media) }}" target="_blank">
                                            <img src="{{ asset('storage/' . $media) }}" alt="Return Media" class="radius-8 border" style="width: 160px; height: 120px; object-fit: cover;">
                                        </a>
                                    @endif
                                @endforeach
                            </div>
                        </div>
                    @endif

                    @if ($orderReturn->admin_note)
                        <div>
                            <div class="text-xs fw-bold text-uppercase text-secondary-light mb-1">Latest Admin Internal Note</div>
                            <div class="p-16 radius-8 bg-light border text-secondary" style="white-space: pre-line;">{{ $orderReturn->admin_note }}</div>
                        </div>
                    @endif
                </div>
            </div>

            {{-- Immutable Return Timeline (Remarks & Actors) --}}
            <div class="card border-0 radius-12">
                <div class="card-header bg-base border-bottom py-16 px-24 d-flex justify-content-between align-items-center">
                    <div>
                        <h5 class="card-title mb-0">Return Timeline &amp; Activity</h5>
                        <small class="text-secondary-light">Every status transition, remark, restock, coin reversal, and gateway update with actor tracking.</small>
                    </div>
                    <span class="badge bg-light text-dark border">{{ $orderReturn->histories->count() }} Event(s)</span>
                </div>
                <div class="card-body p-24">
                    @forelse ($orderReturn->histories as $history)
                        @php
                            $actorBadge = match ($history->actor_type) {
                                'admin' => 'primary',
                                'customer' => 'info',
                                'webhook' => 'success',
                                default => 'neutral',
                            };
                            $toVariant = \App\Support\OrderFlow::returnStatusBadgeVariant($history->to_status);
                        @endphp
                        <div class="d-flex gap-3 {{ ! $loop->last ? 'pb-3 mb-3 border-bottom' : '' }}">
                            <div class="flex-shrink-0 pt-1">
                                <span class="badge bg-{{ $toVariant }}-100 text-{{ $toVariant }}-600">
                                    {{ \App\Support\OrderFlow::returnStatusLabel($history->to_status) }}
                                </span>
                            </div>
                            <div class="flex-grow-1 min-w-0">
                                <div class="d-flex flex-wrap align-items-center gap-2">
                                    <span class="fw-bold text-dark text-sm">{{ ucfirst(str_replace('_', ' ', $history->event_type)) }}</span>
                                    @if ($history->from_status && $history->from_status !== $history->to_status)
                                        <small class="text-secondary-light">
                                            from {{ \App\Support\OrderFlow::returnStatusLabel($history->from_status) }}
                                        </small>
                                    @endif
                                    <span class="badge bg-{{ $actorBadge }}-100 text-{{ $actorBadge }}-700 border text-xs">
                                        {{ strtoupper($history->actor_type) }}: {{ $history->actor_name ?: ($history->actor?->name ?? 'System') }}
                                    </span>
                                    <small class="text-secondary-light ms-auto">{{ optional($history->created_at)->format('d M Y, h:i A') }}</small>
                                </div>
                                @if ($history->remark)
                                    <div class="mt-2 p-12 rounded-8 bg-light border text-sm text-dark" style="white-space: pre-line;">{{ $history->remark }}</div>
                                @endif
                            </div>
                        </div>
                    @empty
                        <p class="text-secondary-light mb-0 text-sm">No timeline entries recorded yet. Future updates will appear here automatically.</p>
                    @endforelse
                </div>
            </div>

            {{-- Gateway Refund Execution & API Logs --}}
            @php
                $latestRefundPayment = $orderReturn->refundPayments->first();
                $providerSlug = strtolower((string) ($orderReturn->order?->payment_method ?? ''));
            @endphp
            @if (in_array($providerSlug, ['cashfree', 'razorpay'], true) || $orderReturn->refundLogs->isNotEmpty() || $latestRefundPayment)
                <div class="card border-0 radius-12">
                    <div class="card-header bg-base border-bottom py-16 px-24 d-flex flex-wrap justify-content-between align-items-center gap-2">
                        <div>
                            <h5 class="card-title mb-0">Gateway Refund &amp; API Logs</h5>
                            <small class="text-secondary-light">Asynchronous {{ strtoupper($providerSlug ?: 'GATEWAY') }} refund status and API responses.</small>
                        </div>
                        <div class="d-flex flex-wrap gap-2">
                            @if ($latestRefundPayment && $latestRefundPayment->status === 'failed')
                                <form method="POST" action="{{ route('admin.ecommerce.refund-logs.retry', $latestRefundPayment) }}">
                                    @csrf
                                    <button type="submit" class="btn btn-sm btn-danger-600">Retry Refund API</button>
                                </form>
                            @endif
                            @if ($orderReturn->status === 'refund_processed' && in_array($providerSlug, ['cashfree', 'razorpay'], true))
                                <form method="POST" action="{{ route('admin.ecommerce.order-returns.sync-refund', $orderReturn) }}">
                                    @csrf
                                    <button type="submit" class="btn btn-sm btn-outline-primary-600">Sync Gateway Status</button>
                                </form>
                            @elseif ($latestRefundPayment && in_array($latestRefundPayment->status, ['initiated', 'processing'], true))
                                <form method="POST" action="{{ route('admin.ecommerce.refund-logs.sync', $latestRefundPayment) }}">
                                    @csrf
                                    <button type="submit" class="btn btn-sm btn-outline-primary-600">Sync Gateway Status</button>
                                </form>
                            @endif
                            <a href="{{ route('admin.ecommerce.refund-logs.index', ['search' => $orderReturn->return_number]) }}" class="btn btn-sm btn-outline-secondary">
                                All API Logs
                            </a>
                        </div>
                    </div>
                    <div class="card-body p-20">
                        <div class="row g-3 mb-3 text-sm">
                            <div class="col-md-4">
                                <div class="text-xs text-secondary-light fw-bold text-uppercase">Gateway Status</div>
                                <div class="fw-bold text-dark mt-1">{{ strtoupper($orderReturn->gateway_refund_status ?? ($latestRefundPayment?->status ?? 'Not Initiated')) }}</div>
                            </div>
                            <div class="col-md-4">
                                <div class="text-xs text-secondary-light fw-bold text-uppercase">Gateway / Merchant Refund ID</div>
                                <div class="mt-1"><code>{{ $orderReturn->gateway_refund_id ?: ($orderReturn->merchant_refund_id ?: '—') }}</code></div>
                            </div>
                            <div class="col-md-4">
                                <div class="text-xs text-secondary-light fw-bold text-uppercase">Bank ARN / Settled</div>
                                <div class="mt-1">
                                    <code>{{ $orderReturn->refund_arn ?: '—' }}</code>
                                    @if ($orderReturn->refund_completed_at)
                                        <small class="d-block text-success-600">{{ $orderReturn->refund_completed_at->format('d M Y, h:i A') }}</small>
                                    @endif
                                </div>
                            </div>
                        </div>

                        @if ($orderReturn->refund_failure_reason)
                            <div class="alert alert-danger py-2 px-3 text-sm mb-3">
                                <strong>Last Gateway Error:</strong> {{ $orderReturn->refund_failure_reason }}
                            </div>
                        @endif

                        @if ($orderReturn->refundLogs->isNotEmpty())
                            <div class="table-responsive">
                                <table class="table table-sm bordered-table mb-0 align-middle">
                                    <thead>
                                        <tr>
                                            <th>Time</th>
                                            <th>Type</th>
                                            <th>HTTP</th>
                                            <th>Status</th>
                                            <th>Error / Note</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        @foreach ($orderReturn->refundLogs->take(10) as $rLog)
                                            @php
                                                $rClass = match ($rLog->status) {
                                                    'success' => 'success',
                                                    'failed', 'error' => 'danger',
                                                    default => 'warning',
                                                };
                                            @endphp
                                            <tr>
                                                <td><small>{{ optional($rLog->created_at)->format('d M, h:i:s A') }}</small></td>
                                                <td><small><code>{{ $rLog->action }}</code></small></td>
                                                <td><small>{{ $rLog->http_status ?? '—' }}</small></td>
                                                <td><span class="badge bg-{{ $rClass }}-100 text-{{ $rClass }}-600">{{ strtoupper($rLog->status) }}</span></td>
                                                <td><small class="text-break">{{ $rLog->error_message ?: 'OK' }}</small></td>
                                            </tr>
                                        @endforeach
                                    </tbody>
                                </table>
                            </div>
                        @endif
                    </div>
                </div>
            @endif

            {{-- Original Order Items Overview --}}
            @if ($orderReturn->order && $orderReturn->order->items->isNotEmpty())
                <div class="card border-0 radius-12">
                    <div class="card-header bg-base border-bottom py-16 px-24">
                        <h5 class="card-title mb-0">Items in Original Order #{{ $orderReturn->order->order_number }}</h5>
                    </div>
                    <div class="card-body p-0">
                        <div class="table-responsive">
                            <table class="table bordered-table mb-0 align-middle">
                                <thead>
                                    <tr>
                                        <th class="ps-24">Product</th>
                                        <th>Batch(es)</th>
                                        <th>Price</th>
                                        <th>Ordered</th>
                                        <th>Returned Qty</th>
                                        <th class="text-end pe-24">Total</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @foreach ($orderReturn->order->items as $item)
                                        @php
                                            $itemFirstImage = $item->product?->images?->first();
                                            $vName = $item->item_snapshot['variant_name'] ?? ($item->productVariant?->name ?? null);
                                            $itemBatches = $item->batchAllocations->pluck('batch_no')->filter()->unique()->values();
                                            $returnedQtyForItem = $item->returnItems
                                                ->filter(fn ($retItem) => in_array($retItem->returnRequest?->status, \App\Support\OrderFlow::ACTIVE_RETURN_STATUSES, true))
                                                ->sum('quantity');
                                        @endphp
                                        <tr>
                                            <td class="ps-24">
                                                <div class="d-flex align-items-center gap-2">
                                                    <img src="{{ $itemFirstImage ? asset('storage/' . $itemFirstImage->image_path) : asset('assets/images/logo-icon.png') }}"
                                                        class="w-40-px h-40-px radius-8 border object-fit-cover" alt="{{ $item->product_name }}">
                                                    <div>
                                                        <div class="fw-medium text-dark">{{ $item->product_name }}</div>
                                                        @if ($vName && $vName !== $item->product_name)
                                                            <small class="text-secondary-light d-block">{{ $vName }}</small>
                                                        @endif
                                                    </div>
                                                </div>
                                            </td>
                                            <td>
                                                @if ($itemBatches->isNotEmpty())
                                                    <div class="d-flex flex-wrap gap-1">
                                                        @foreach ($itemBatches as $bNo)
                                                            <span class="badge bg-info-50 text-info-700 border border-info-200 text-xs">{{ $bNo }}</span>
                                                        @endforeach
                                                    </div>
                                                @else
                                                    <span class="text-secondary-light text-xs">—</span>
                                                @endif
                                            </td>
                                            <td>INR {{ number_format((float) $item->unit_price, 2) }}</td>
                                            <td>{{ $item->quantity }}</td>
                                            <td><span class="fw-bold">{{ $returnedQtyForItem }}</span></td>
                                            <td class="text-end pe-24 fw-bold text-dark">INR {{ number_format((float) $item->line_total, 2) }}</td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            @endif
        </div>

        {{-- Right Sticky Moderation Sidebar --}}
        <div class="col-xl-4">
            <div class="return-detail-sidebar d-flex flex-column gap-4">

                {{-- Moderation & Refund Control --}}
                <div class="card border-0 radius-12">
                    <div class="card-header bg-base border-bottom py-16 px-20">
                        <h6 class="card-title mb-0 fw-bold">Moderation &amp; Refund</h6>
                    </div>
                    <div class="card-body p-20">
                        @php
                            $returnedItemsCap = \App\Services\Ecommerce\OrderReturnService::returnedItemsCapForReturn($orderReturn);
                            $orderReceivedAmount = $orderReturn->order ? \App\Services\Ecommerce\OrderReturnService::receivedAmountForOrder($orderReturn->order) : $returnedItemsCap;
                            $otherAllocated = $orderReturn->order ? \App\Services\Ecommerce\OrderReturnService::allocatedRefundAmountForOrder($orderReturn->order, $orderReturn->id) : 0.0;
                            $remainingOrderCap = round(max(0.0, $orderReceivedAmount - $otherAllocated), 2);
                            $hasApprovedOverride = \App\Services\Ecommerce\OrderReturnService::hasApprovedRefundOverride($orderReturn);
                            $defaultRefundValue = $hasApprovedOverride
                                ? (float) $orderReturn->refund_amount
                                : round(min((float) $orderReturn->refund_amount, $returnedItemsCap), 2);
                            $codPayout = $orderReturn->refund_payout_snapshot ?: $orderReturn->order?->user?->fullRefundPayoutSnapshot();
                            $pendingOverride = $orderReturn->refund_override_amount !== null && $orderReturn->refund_override_approved_by === null;
                        @endphp

                        @if ($pendingOverride)
                            <div class="alert alert-warning radius-8 mb-3">
                                <div class="fw-semibold mb-1">Pending Second-Admin Refund Override</div>
                                <div class="text-sm mb-2">
                                    Requested: <strong>INR {{ number_format((float) $orderReturn->refund_override_amount, 2) }}</strong>
                                    (Cap: INR {{ number_format($returnedItemsCap, 2) }})<br>
                                    Requested by: <strong>{{ $orderReturn->refundOverrideRequestedBy?->name ?? 'Admin #' . $orderReturn->refund_override_requested_by }}</strong><br>
                                    Reason: {{ $orderReturn->refund_override_reason }}
                                </div>
                                @if ((int) auth('admin')->id() !== (int) $orderReturn->refund_override_requested_by)
                                    <form action="{{ route('admin.ecommerce.order-returns.approve-override', $orderReturn) }}" method="POST">
                                        @csrf
                                        <button type="submit" class="btn btn-sm btn-warning fw-semibold w-100">
                                            Approve Override (INR {{ number_format((float) $orderReturn->refund_override_amount, 2) }})
                                        </button>
                                    </form>
                                @else
                                    <small class="text-danger d-block fw-semibold">A different admin must approve this override before refund processing.</small>
                                @endif
                            </div>
                        @elseif ($hasApprovedOverride)
                            <div class="alert alert-success radius-8 mb-3 text-sm">
                                <strong>Override Approved:</strong> INR {{ number_format((float) $orderReturn->refund_override_amount, 2) }}
                                approved by {{ $orderReturn->refundOverrideApprovedBy?->name ?? 'Admin #' . $orderReturn->refund_override_approved_by }}.
                            </div>
                        @endif

                        <form action="{{ route('admin.ecommerce.order-returns.update', $orderReturn) }}" method="POST">
                            @csrf
                            @method('PUT')
                            <div class="mb-3">
                                <label class="form-label text-sm fw-semibold">Return Status</label>
                                <select name="status" class="form-select" required>
                                    @foreach (\App\Support\OrderFlow::RETURN_STATUSES as $statusOption)
                                        <option value="{{ $statusOption }}" {{ $orderReturn->status === $statusOption ? 'selected' : '' }}>
                                            {{ \App\Support\OrderFlow::returnStatusLabel($statusOption) }}
                                        </option>
                                    @endforeach
                                </select>
                            </div>

                            <div class="mb-3">
                                <label class="form-label text-sm fw-semibold">Refund Amount (INR)</label>
                                <input type="number" step="0.01" min="0" max="{{ $remainingOrderCap }}" name="refund_amount"
                                    id="returnRefundAmountInput"
                                    data-cap="{{ number_format($returnedItemsCap, 2, '.', '') }}"
                                    class="form-control"
                                    value="{{ old('refund_amount', number_format($defaultRefundValue, 2, '.', '')) }}" required>
                                <small class="text-secondary-light d-block mt-1">
                                    Returned items value (default cap): <strong class="text-dark">INR {{ number_format($returnedItemsCap, 2) }}</strong>
                                    @if ($remainingOrderCap > $returnedItemsCap + 0.01)
                                        <br>Remaining order refundable max: <strong>INR {{ number_format($remainingOrderCap, 2) }}</strong> (requires reason + second-admin approval above cap)
                                    @endif
                                </small>
                                @if (in_array(strtolower((string) $orderReturn->order?->payment_method), ['cashfree', 'razorpay'], true))
                                    <small class="text-primary-600 d-block mt-1">
                                        Marking <strong>Refund Processed</strong> dispatches {{ ucfirst($orderReturn->order->payment_method) }} Refund API asynchronously and auto-completes when settled.
                                    </small>
                                @endif
                            </div>

                            <div class="mb-3 {{ old('refund_amount', $defaultRefundValue) > ($returnedItemsCap + 0.01) ? '' : 'd-none' }}" id="refundOverrideReasonWrap">
                                <label class="form-label text-sm fw-semibold text-warning-main">Override Reason <span class="text-danger">*</span></label>
                                <textarea name="refund_override_reason" id="refundOverrideReasonInput" class="form-control" rows="2"
                                    placeholder="Explain why refund exceeds returned items value...">{{ old('refund_override_reason', $orderReturn->refund_override_reason) }}</textarea>
                                <small class="text-muted d-block mt-1">Saving an amount above INR {{ number_format($returnedItemsCap, 2) }} submits a request for second-admin approval.</small>
                            </div>

                            @if (strtolower((string) $orderReturn->order?->payment_method) === 'cod')
                                <div class="mb-3">
                                    <label class="form-label text-sm fw-semibold" for="returnRefundReference">UTR / Payment Reference</label>
                                    <input type="text" name="refund_arn" id="returnRefundReference" maxlength="50" autocomplete="off"
                                        class="form-control @error('refund_arn') is-invalid @enderror"
                                        value="{{ old('refund_arn', $orderReturn->refund_arn) }}" placeholder="e.g. 412345678901">
                                    @if (empty($codPayout))
                                        <small class="text-danger d-block mt-1">Refund is blocked: customer has not added UPI or bank refund details yet.</small>
                                    @else
                                        <small class="text-secondary-light d-block mt-1">Send the money first, then enter its reference. Required for Refund Processed and Refund Completed.</small>
                                    @endif
                                </div>
                            @endif

                            <div class="mb-3 p-12 rounded-8 border bg-light">
                                <div class="form-check form-switch m-0">
                                    <input type="hidden" name="restock_to_batch" value="0">
                                    <input class="form-check-input" type="checkbox" name="restock_to_batch" value="1" id="restockToBatchSwitch"
                                        {{ old('restock_to_batch', $orderReturn->restock_to_batch) ? 'checked' : '' }}
                                        {{ $orderReturn->restocked_at ? 'disabled' : '' }}>
                                    <label class="form-check-label fw-semibold text-sm" for="restockToBatchSwitch">
                                        Restock to Original Batch(es)
                                    </label>
                                </div>
                                <small class="text-secondary-light d-block mt-1">
                                    @if ($orderReturn->restocked_at)
                                        Restocked on {{ $orderReturn->restocked_at->format('d M Y, h:i A') }}.
                                    @else
                                        Enable when marking Completed if seal is intact and batch is unexpired.
                                    @endif
                                </small>
                            </div>

                            <div class="mb-3">
                                <label class="form-label text-sm fw-semibold">Admin Internal Note</label>
                                <textarea name="admin_note" class="form-control" rows="3"
                                    placeholder="Add inspection, pickup, or refund notes...">{{ $orderReturn->admin_note }}</textarea>
                            </div>

                            <button type="submit" class="btn btn-primary-600 w-100">Update Return Status</button>
                        </form>
                        @if ($orderReturn->status === 'refund_processed' && in_array(strtolower((string) ($orderReturn->order?->payment_method ?? '')), ['cashfree', 'razorpay'], true))
                            <form action="{{ route('admin.ecommerce.order-returns.sync-refund', $orderReturn) }}" method="POST" class="mt-2 pt-2 border-top">
                                @csrf
                                <button type="submit" class="btn btn-outline-primary-600 w-100 d-inline-flex align-items-center justify-content-center gap-1">
                                    <iconify-icon icon="lucide:refresh-cw"></iconify-icon>
                                    Sync {{ ucfirst(strtolower((string) $orderReturn->order->payment_method)) }} Refund Status
                                </button>
                            </form>
                        @endif
                    </div>
                </div>

                @push('scripts')
                <script>
                    document.addEventListener('DOMContentLoaded', function () {
                        const amountInput = document.getElementById('returnRefundAmountInput');
                        const reasonWrap = document.getElementById('refundOverrideReasonWrap');
                        const reasonInput = document.getElementById('refundOverrideReasonInput');
                        if (!amountInput || !reasonWrap) return;

                        const cap = parseFloat(amountInput.dataset.cap || '0');
                        const toggleReason = () => {
                            const val = parseFloat(amountInput.value || '0');
                            const needsOverride = Number.isFinite(val) && val > (cap + 0.01);
                            reasonWrap.classList.toggle('d-none', !needsOverride);
                            if (reasonInput) {
                                reasonInput.required = needsOverride;
                            }
                        };

                        amountInput.addEventListener('input', toggleReason);
                        toggleReason();
                    });
                </script>
                @endpush

                {{-- COD Refund Payout Destination --}}
                @if (strtolower((string) $orderReturn->order?->payment_method) === 'cod')
                    <div class="card border-0 radius-12">
                        <div class="card-header bg-base border-bottom py-16 px-20">
                            <h6 class="card-title mb-0 fw-bold">COD Refund Payout Details</h6>
                        </div>
                        <div class="card-body p-20 text-sm">
                            @if (!empty($codPayout))
                                @if (($codPayout['method'] ?? '') === 'upi')
                                    <div><span class="text-secondary-light">Method:</span> <strong>UPI</strong></div>
                                    <div class="mt-1"><span class="text-secondary-light">UPI ID:</span> <code>{{ $codPayout['upi_id'] ?? '' }}</code></div>
                                @else
                                    <div><span class="text-secondary-light">Method:</span> <strong>Bank Transfer</strong></div>
                                    <div class="mt-1"><span class="text-secondary-light">Holder:</span> <strong>{{ $codPayout['account_name'] ?? '' }}</strong></div>
                                    <div><span class="text-secondary-light">Bank:</span> {{ $codPayout['bank_name'] ?? '' }}</div>
                                    <div><span class="text-secondary-light">Account No:</span> <code>{{ $codPayout['account_number'] ?? '' }}</code></div>
                                    <div><span class="text-secondary-light">IFSC:</span> <code>{{ $codPayout['ifsc'] ?? '' }}</code></div>
                                @endif
                            @else
                                <span class="text-warning-600 fw-medium">Customer has not added UPI or bank refund details yet.</span>
                            @endif
                            @if ($orderReturn->refund_arn)
                                <div class="mt-2 pt-2 border-top"><span class="text-secondary-light">UTR / Reference:</span> <code>{{ $orderReturn->refund_arn }}</code></div>
                            @endif
                        </div>
                    </div>
                @endif

                {{-- Customer & Order Summary --}}
                <div class="card border-0 radius-12">
                    <div class="card-header bg-base border-bottom py-16 px-20">
                        <h6 class="card-title mb-0 fw-bold">Customer &amp; Order Info</h6>
                    </div>
                    <div class="card-body p-20 d-flex flex-column gap-3 text-sm">
                        <div class="d-flex align-items-center gap-3">
                            <div class="w-40-px h-40-px radius-circle bg-primary-100 d-flex align-items-center justify-content-center text-primary-600 fw-bold flex-shrink-0">
                                {{ $avatarInitial }}
                            </div>
                            <div class="min-w-0">
                                <div class="fw-semibold text-dark text-truncate">
                                    @if ($orderReturn->order?->user_id && auth('admin')->user()?->canAny(['view customers', 'manage customers']))
                                        <a href="{{ route('admin.ecommerce.customers.show', $orderReturn->order->user_id) }}" class="text-primary-600">
                                            {{ $customerName }}
                                        </a>
                                    @else
                                        {{ $customerName }}
                                    @endif
                                </div>
                                <div class="text-secondary-light text-truncate">{{ $customerEmail }}</div>
                                @if ($customerPhone)
                                    <div class="text-secondary-light">{{ $customerPhone }}</div>
                                @endif
                            </div>
                        </div>

                        @if ($orderReturn->order)
                            <div class="pt-2 border-top d-flex flex-column gap-1">
                                <div><strong>Order #:</strong> #{{ $orderReturn->order->order_number }}</div>
                                <div><strong>Payment:</strong> {{ strtoupper($orderReturn->order->payment_method) }} · {{ ucfirst(str_replace('_', ' ', $orderReturn->order->payment_status)) }}</div>
                                <div><strong>Order Total:</strong> INR {{ number_format((float) $orderReturn->order->grand_total, 2) }}</div>
                            </div>
                        @endif
                    </div>
                </div>
            </div>
        </div>
    </div>
@endsection
