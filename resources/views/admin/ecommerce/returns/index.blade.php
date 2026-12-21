@extends('layouts.admin')
@php
    $title = 'Order Returns & Refunds';
    $subTitle = 'Ecommerce / Returns & Refunds';
    $activeStatus = $selectedStatus ?? request('status', '');
    $searchTerm = $search ?? request('search', '');
    $hasFilters = $activeStatus !== '' || $searchTerm !== '';
@endphp

@section('content')
    <style>
        .returns-pill-nav {
            display: flex;
            flex-wrap: nowrap;
            overflow-x: auto;
            gap: 8px;
            padding-bottom: 4px;
            scrollbar-width: thin;
        }
        .returns-pill {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            padding: 7px 13px;
            border-radius: 999px;
            border: 1px solid #e2e8f0;
            background: #fff;
            color: #475569;
            font-size: 13px;
            font-weight: 600;
            white-space: nowrap;
            text-decoration: none;
            transition: all 0.15s ease;
        }
        .returns-pill:hover {
            border-color: #063c36;
            color: #063c36;
        }
        .returns-pill.active {
            background: #063c36;
            border-color: #063c36;
            color: #fff;
        }
        .returns-pill .count-chip {
            font-size: 11px;
            font-weight: 700;
            padding: 1px 7px;
            border-radius: 999px;
            background: rgba(15, 23, 42, 0.08);
        }
        .returns-pill.active .count-chip {
            background: rgba(255, 255, 255, 0.22);
            color: #fff;
        }
        .returns-table td {
            vertical-align: middle;
        }
    </style>

    {{-- Quick Status Filter Pills --}}
    <div class="returns-pill-nav mb-16">
        <a href="{{ route('admin.ecommerce.order-returns.index', request()->except(['status', 'page'])) }}"
            class="returns-pill {{ $activeStatus === '' ? 'active' : '' }}">
            All Returns <span class="count-chip">{{ number_format($totalReturnsCount ?? 0) }}</span>
        </a>
        @foreach (\App\Support\OrderFlow::RETURN_STATUSES as $statusOption)
            <a href="{{ route('admin.ecommerce.order-returns.index', array_merge(request()->except(['page']), ['status' => $statusOption])) }}"
                class="returns-pill {{ $activeStatus === $statusOption ? 'active' : '' }}">
                {{ \App\Support\OrderFlow::returnStatusLabel($statusOption) }}
                <span class="count-chip">{{ number_format((int) ($statusCounts[$statusOption] ?? 0)) }}</span>
            </a>
        @endforeach
    </div>

    {{-- Search & Status Filter Bar --}}
    <div class="card border-0 radius-12 mb-20">
        <div class="card-body p-20">
            <form method="GET" action="{{ route('admin.ecommerce.order-returns.index') }}" class="row g-3 align-items-end">
                <div class="col-lg-5 col-md-6">
                    <label class="form-label text-xs fw-bold text-uppercase text-secondary-light mb-1">Search Returns</label>
                    <input type="text" name="search" value="{{ $searchTerm }}" class="form-control"
                        placeholder="Return #, order #, batch #, customer, email...">
                </div>
                <div class="col-lg-4 col-md-6">
                    <label class="form-label text-xs fw-bold text-uppercase text-secondary-light mb-1">Status</label>
                    <select name="status" class="form-select">
                        <option value="">All Statuses</option>
                        @foreach (\App\Support\OrderFlow::RETURN_STATUSES as $statusOption)
                            <option value="{{ $statusOption }}" {{ $activeStatus === $statusOption ? 'selected' : '' }}>
                                {{ \App\Support\OrderFlow::returnStatusLabel($statusOption) }}
                            </option>
                        @endforeach
                    </select>
                </div>
                <div class="col-lg-3 col-md-12 d-flex gap-2 justify-content-lg-end">
                    <button type="submit" class="btn btn-primary-600 d-inline-flex align-items-center gap-1 flex-grow-1 justify-content-center">
                        <iconify-icon icon="lucide:search" style="font-size:15px;"></iconify-icon> Filter
                    </button>
                    @if ($hasFilters)
                        <a href="{{ route('admin.ecommerce.order-returns.index') }}" class="btn btn-outline-secondary">Reset</a>
                    @endif
                </div>
            </form>
        </div>
    </div>

    {{-- Returns Table --}}
    <div class="card border-0 radius-12 mb-24">
        <div class="card-header bg-base border-bottom py-16 px-24 d-flex flex-wrap justify-content-between align-items-center gap-2">
            <h5 class="card-title mb-0">
                Return Requests
                @if ($activeStatus !== '')
                    <span class="text-secondary-light fw-normal text-sm ms-1">· {{ \App\Support\OrderFlow::returnStatusLabel($activeStatus) }}</span>
                @endif
            </h5>
            <span class="text-secondary-light text-sm">
                Showing {{ $returns->firstItem() ?? 0 }}–{{ $returns->lastItem() ?? 0 }} of {{ number_format($returns->total()) }}
            </span>
        </div>
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table bordered-table returns-table mb-0">
                    <thead>
                        <tr>
                            <th class="ps-24">Return &amp; Order</th>
                            <th>Customer</th>
                            <th>Returned Items &amp; Batch Lots</th>
                            <th>Refund</th>
                            <th>Status</th>
                            <th class="text-end pe-24">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($returns as $return)
                            @php
                                $statusVariant = \App\Support\OrderFlow::returnStatusBadgeVariant($return->status);
                                $statusLabel = \App\Support\OrderFlow::returnStatusLabel($return->status);
                                $customerName = $return->order?->user?->name ?? $return->order?->customer_name ?? 'Guest Customer';
                                $customerEmail = $return->order?->user?->email ?? $return->order?->customer_email ?? 'N/A';
                                $avatarInitial = strtoupper(substr(trim($customerName), 0, 1) ?: 'C');

                                $batchPills = $return->items
                                    ->flatMap(fn ($retItem) => $retItem->orderItem?->batchAllocations ?? collect())
                                    ->unique(fn ($alloc) => ($alloc->inventory_batch_id ?? '0').':'.($alloc->batch_no ?? ''))
                                    ->values();
                            @endphp
                            <tr>
                                <td class="ps-24">
                                    <div class="d-flex flex-column gap-1">
                                        <a href="{{ route('admin.ecommerce.order-returns.show', $return) }}"
                                            class="fw-bold text-primary-600 text-decoration-none">
                                            #{{ $return->return_number }}
                                        </a>
                                        <small class="text-secondary-light">
                                            {{ optional($return->created_at)->format('d M Y, h:i A') }}
                                        </small>
                                        @if ($return->order_id)
                                            <small>
                                                Order:
                                                <a href="{{ route('admin.ecommerce.orders.show', $return->order_id) }}" class="fw-semibold text-dark text-decoration-underline">
                                                    #{{ $return->order?->order_number ?? 'N/A' }}
                                                </a>
                                            </small>
                                        @endif
                                    </div>
                                </td>
                                <td>
                                    <div class="d-flex align-items-center gap-2">
                                        <div class="w-32-px h-32-px radius-circle bg-primary-100 d-flex align-items-center justify-content-center text-primary-600 fw-bold text-xs flex-shrink-0">
                                            {{ $avatarInitial }}
                                        </div>
                                        <div class="d-flex flex-column min-w-0">
                                            @if ($return->order?->user_id && auth('admin')->user()?->canAny(['view customers', 'manage customers']))
                                                <a href="{{ route('admin.ecommerce.customers.show', $return->order->user_id) }}" class="fw-semibold text-primary-600 text-decoration-none text-truncate">
                                                    {{ $customerName }}
                                                </a>
                                            @else
                                                <span class="fw-semibold text-dark text-truncate">{{ $customerName }}</span>
                                            @endif
                                            <small class="text-secondary-light text-truncate">{{ $customerEmail }}</small>
                                        </div>
                                    </div>
                                </td>
                                <td style="min-width: 230px; max-width: 340px;">
                                    <div class="d-flex flex-column gap-1">
                                        @foreach ($return->items->take(2) as $retItem)
                                            <div class="d-flex align-items-center justify-content-between gap-2 text-sm">
                                                <span class="fw-medium text-dark text-truncate" style="max-width: 230px;" title="{{ $retItem->product_name }}">
                                                    {{ $retItem->product_name }}
                                                </span>
                                                <span class="badge bg-light text-dark border text-xs flex-shrink-0">×{{ $retItem->quantity }}</span>
                                            </div>
                                        @endforeach
                                        @if ($return->items->count() > 2)
                                            <small class="text-primary-600 fw-semibold">+{{ $return->items->count() - 2 }} more item(s)</small>
                                        @endif

                                        @if ($batchPills->isNotEmpty())
                                            <div class="d-flex flex-wrap gap-1 mt-1">
                                                @foreach ($batchPills->take(3) as $alloc)
                                                    <a href="{{ route('admin.ecommerce.inventory.batches.show', $alloc->inventory_batch_id) }}"
                                                        class="badge bg-info-50 text-info-700 border border-info-200 text-decoration-none text-xs"
                                                        title="Exp: {{ $alloc->expiry_date?->format('d M Y') }} · {{ $alloc->manufacturer_name }}">
                                                        {{ $alloc->batch_no }}
                                                        @if ($alloc->expiry_date)
                                                            · {{ $alloc->expiry_date->format('M Y') }}
                                                        @endif
                                                    </a>
                                                @endforeach
                                                @if ($batchPills->count() > 3)
                                                    <span class="badge bg-light text-secondary-light border text-xs">+{{ $batchPills->count() - 3 }} batches</span>
                                                @endif
                                            </div>
                                        @else
                                            <small class="text-secondary-light" style="font-size: 11px;">No batch allocated</small>
                                        @endif
                                    </div>
                                </td>
                                <td>
                                    <div class="fw-bold text-dark">INR {{ number_format((float) $return->refund_amount, 2) }}</div>
                                    @if ($return->restocked_at)
                                        <span class="badge bg-success-50 text-success-700 border border-success-200 text-xs mt-1">
                                            Restocked
                                        </span>
                                    @endif
                                </td>
                                <td>
                                    <span class="badge bg-{{ $statusVariant }}-100 text-{{ $statusVariant }}-600 w-fit">
                                        {{ $statusLabel }}
                                    </span>
                                    @if ($return->gateway_refund_status)
                                        @php
                                            $gwClass = match ($return->gateway_refund_status) {
                                                'completed' => 'success',
                                                'failed' => 'danger',
                                                'queued', 'processing' => 'warning',
                                                default => 'neutral',
                                            };
                                        @endphp
                                        <span class="badge bg-{{ $gwClass }}-50 text-{{ $gwClass }}-700 border border-{{ $gwClass }}-200 d-block w-fit mt-1 text-xs">
                                            GW: {{ ucfirst(str_replace('_', ' ', $return->gateway_refund_status)) }}
                                        </span>
                                    @endif
                                </td>
                                <td class="text-end pe-24">
                                    <div class="d-inline-flex align-items-center justify-content-end gap-1 flex-wrap">
                                        <a href="{{ route('admin.ecommerce.order-returns.show', $return) }}"
                                            class="btn btn-sm btn-primary-600 radius-8 d-inline-flex align-items-center gap-1">
                                            <iconify-icon icon="lucide:eye"></iconify-icon> Manage
                                        </a>
                                        @if ($return->status === 'refund_processed' && in_array(strtolower((string) ($return->order?->payment_method ?? '')), ['cashfree', 'razorpay'], true))
                                            <form action="{{ route('admin.ecommerce.order-returns.sync-refund', $return) }}" method="POST" class="d-inline">
                                                @csrf
                                                <button type="submit"
                                                    class="btn btn-sm {{ $return->gateway_refund_status === 'failed' ? 'btn-danger-600' : 'btn-outline-primary-600' }} radius-8 d-inline-flex align-items-center gap-1"
                                                    title="Sync / Process Gateway Refund">
                                                    <iconify-icon icon="lucide:refresh-cw"></iconify-icon>
                                                    {{ $return->gateway_refund_status === 'failed' ? 'Retry Refund' : 'Sync Refund' }}
                                                </button>
                                            </form>
                                        @endif
                                        <button type="button"
                                            class="btn btn-sm btn-outline-success-600 radius-8 d-inline-flex align-items-center gap-1 status-edit-btn"
                                            data-bs-toggle="modal"
                                            data-bs-target="#editReturnStatusModal"
                                            data-return-number="#{{ $return->return_number }}"
                                            data-status="{{ $return->status }}"
                                            data-amount="{{ number_format(\App\Services\Ecommerce\OrderReturnService::hasApprovedRefundOverride($return) ? (float) $return->refund_amount : min((float) $return->refund_amount, \App\Services\Ecommerce\OrderReturnService::returnedItemsCapForReturn($return)), 2, '.', '') }}"
                                            data-cap="{{ number_format(\App\Services\Ecommerce\OrderReturnService::returnedItemsCapForReturn($return), 2, '.', '') }}"
                                            data-action="{{ route('admin.ecommerce.order-returns.update', $return) }}">
                                            <iconify-icon icon="lucide:edit"></iconify-icon> Status
                                        </button>
                                        <form action="{{ route('admin.ecommerce.order-returns.destroy', $return) }}" method="POST" class="d-inline">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit"
                                                class="btn btn-sm btn-outline-danger-600 radius-8 d-inline-flex align-items-center gap-1"
                                                onclick="return confirm('Are you sure you want to delete this return record?')"
                                                title="Delete Return">
                                                <iconify-icon icon="lucide:trash-2"></iconify-icon>
                                            </button>
                                        </form>
                                    </div>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="6" class="text-center py-48 text-secondary-light">
                                    No return requests matched your current filters.
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            @if ($returns->hasPages())
                <div class="p-20 border-top">
                    @include('admin.partials.pagination', ['items' => $returns])
                </div>
            @endif
        </div>
    </div>

    <!-- Quick Edit Return Status Modal -->
    <div class="modal fade" id="editReturnStatusModal" tabindex="-1" aria-labelledby="editReturnStatusModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title" id="editReturnStatusModalLabel">Update Return Status</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <form id="editReturnStatusForm" method="POST">
                    @csrf
                    @method('PUT')
                    <div class="modal-body">
                        <div class="mb-3">
                            <label class="form-label fw-semibold">Return Status</label>
                            <select name="status" id="edit_return_status" class="form-select" required>
                                @foreach (\App\Support\OrderFlow::RETURN_STATUSES as $statusOption)
                                    <option value="{{ $statusOption }}">{{ \App\Support\OrderFlow::returnStatusLabel($statusOption) }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="mb-3">
                            <label class="form-label fw-semibold">Refund Amount (INR)</label>
                            <input type="number" step="0.01" min="0" name="refund_amount" id="edit_refund_amount" class="form-control" required>
                            <small class="text-secondary-light d-block mt-1">
                                Returned items value (default cap): <strong id="edit_refund_cap_label">INR 0.00</strong>
                            </small>
                        </div>
                        <div class="mb-3 d-none" id="edit_override_reason_wrap">
                            <label class="form-label fw-semibold text-warning-main">Override Reason <span class="text-danger">*</span></label>
                            <textarea name="refund_override_reason" id="edit_override_reason" rows="2" class="form-control" placeholder="Required when refund exceeds returned items value (requires second-admin approval)..."></textarea>
                        </div>
                        <div class="mb-3">
                            <label class="form-label fw-semibold">Remark / Internal Note</label>
                            <textarea name="admin_note" id="edit_admin_note" rows="2" class="form-control" placeholder="Reason or note recorded on return timeline..."></textarea>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" class="btn btn-primary-600">Save Changes</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <script>
        document.addEventListener('DOMContentLoaded', function() {
            const editModal = document.getElementById('editReturnStatusModal');
            if (editModal) {
                editModal.addEventListener('show.bs.modal', function(event) {
                    const button = event.relatedTarget;
                    const form = editModal.querySelector('#editReturnStatusForm');
                    form.setAttribute('action', button.getAttribute('data-action'));

                    const retNum = button.getAttribute('data-return-number');
                    editModal.querySelector('#editReturnStatusModalLabel').textContent = retNum
                        ? `Update Return ${retNum}`
                        : 'Update Return Status';

                    editModal.querySelector('#edit_return_status').value = button.getAttribute('data-status');
                    const cap = parseFloat(button.getAttribute('data-cap') || '0');
                    const amountEl = editModal.querySelector('#edit_refund_amount');
                    amountEl.value = button.getAttribute('data-amount');
                    amountEl.dataset.cap = String(cap);
                    const capLabel = editModal.querySelector('#edit_refund_cap_label');
                    if (capLabel) capLabel.textContent = `INR ${cap.toFixed(2)}`;
                    const reasonWrap = editModal.querySelector('#edit_override_reason_wrap');
                    const reasonInput = editModal.querySelector('#edit_override_reason');
                    const syncOverride = () => {
                        const val = parseFloat(amountEl.value || '0');
                        const needsOverride = Number.isFinite(val) && val > (cap + 0.01);
                        if (reasonWrap) reasonWrap.classList.toggle('d-none', !needsOverride);
                        if (reasonInput) reasonInput.required = needsOverride;
                    };
                    amountEl.oninput = syncOverride;
                    syncOverride();
                });
            }
        });
    </script>
@endsection
