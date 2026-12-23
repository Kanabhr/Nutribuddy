@extends('layouts.admin')
@php
    $title = 'Billing & Invoices';
    $subTitle = 'Ecommerce / Invoices';
@endphp

@section('content')
    <div class="card basic-data-table">
        <div class="card-header d-flex align-items-center justify-content-between gap-3 flex-wrap">
            <h5 class="card-title mb-0">Invoice List</h5>
            <form action="{{ route('admin.ecommerce.invoices.index') }}" method="GET" class="d-flex gap-2 flex-wrap justify-content-end align-items-center">
                <input type="text" name="search" class="form-control form-control-sm w-auto" placeholder="Order #, Name..." value="{{ request('search') }}">
                <select name="product_id" class="form-select form-select-sm w-auto"><option value="">All products / plans</option>@foreach($products as $product)<option value="{{ $product->id }}" @selected((string) request('product_id') === (string) $product->id)>{{ $product->name }}</option>@endforeach</select>
                <select name="payment_status" class="form-select form-select-sm w-auto"><option value="">All payments</option>@foreach(['paid', 'pending', 'failed', 'refunded', 'partially_refunded'] as $status)<option value="{{ $status }}" @selected(request('payment_status') === $status)>{{ ucfirst(str_replace('_', ' ', $status)) }}</option>@endforeach</select>
                <div class="d-inline-flex align-items-center gap-1">
                    <span class="text-xs text-secondary-light">From:</span>
                    <input type="date" name="from_date" class="form-control form-control-sm w-auto" value="{{ request('from_date', $fromDate ?? '') }}" title="From Date">
                </div>
                <div class="d-inline-flex align-items-center gap-1">
                    <span class="text-xs text-secondary-light">To:</span>
                    <input type="date" name="to_date" class="form-control form-control-sm w-auto" value="{{ request('to_date', $toDate ?? '') }}" title="To Date">
                </div>
                <button type="submit" class="btn btn-sm btn-primary">Search</button>
                @if(request()->anyFilled(['search', 'product_id', 'payment_status', 'from_date', 'to_date']))
                    <a href="{{ route('admin.ecommerce.invoices.index') }}" class="btn btn-sm btn-outline-secondary">Reset</a>
                @endif
                <a href="{{ route('admin.ecommerce.invoices.export', request()->query()) }}" class="btn btn-sm btn-success d-inline-flex align-items-center gap-1 text-white" title="Download Invoice Summary Excel">
                    <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                        <path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/><line x1="8" y1="13" x2="16" y2="13"/><line x1="8" y1="17" x2="16" y2="17"/>
                    </svg>
                    Download Invoice Summary
                </a>
            </form>
        </div>
        <div class="card-body">
            <div class="table-responsive">
                <table class="table bordered-table mb-0">
                    <thead>
                        <tr>
                            <th>Invoice ID</th>
                            <th>Date</th>
                            <th>Customer</th>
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
                                    <a href="{{ route('admin.ecommerce.invoices.show', $order) }}" class="text-primary-600 fw-bold">{{ $order->display_invoice_number }}</a>
                                </td>
                                <td>{{ $order->invoice_date?->format('d M Y') }}</td>
                                <td>
                                    <div class="d-flex align-items-center">
                                        <div class="flex-grow-1">
                                            <h6 class="text-md mb-0 fw-medium">{{ $order->customer_name }}</h6>
                                            <span class="text-sm text-secondary-light">{{ $order->customer_email }}</span>
                                        </div>
                                    </div>
                                </td>
                                <td><a href="{{ route('admin.ecommerce.orders.show', $order) }}" class="text-primary-600 fw-bold">#{{ $order->order_number }}</a></td>
                                <td>₹{{ number_format($order->grand_total, 2) }}</td>
                                <td>
                                    <span class="badge {{ $order->invoice_status_label === 'PAID' ? 'bg-success-100 text-success-600' : 'bg-warning-100 text-warning-600' }}">
                                        {{ $order->invoice_status_label }}
                                    </span>
                                    @foreach ($order->creditNotes as $creditNote)
                                        <div class="text-xs mt-1">
                                            <a href="{{ route('admin.ecommerce.credit-notes.download', $creditNote) }}" class="text-primary-600" title="Download credit note">{{ $creditNote->credit_note_number }}</a>
                                        </div>
                                    @endforeach
                                </td>
                                <td>
                                    <div class="d-flex align-items-center gap-2">
                                        <a href="{{ route('admin.ecommerce.invoices.show', $order) }}" class="w-32-px h-32-px bg-primary-light text-primary-600 rounded-circle d-flex align-items-center justify-content-center" title="View Details" aria-label="View Invoice">
                                            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                                <path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/>
                                            </svg>
                                        </a>
                                        <a href="{{ route('admin.ecommerce.orders.invoice-download', $order) }}" class="w-32-px h-32-px bg-info-focus text-info-600 rounded-circle d-flex align-items-center justify-content-center" title="Download PDF" aria-label="Download Invoice PDF">
                                            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                                <path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="7 10 12 15 17 10"/><line x1="12" y1="15" x2="12" y2="3"/>
                                            </svg>
                                        </a>
                                        <a href="{{ route('admin.ecommerce.orders.invoice-download', $order) }}?print=1" target="_blank" class="w-32-px h-32-px bg-success-light text-success-600 rounded-circle d-flex align-items-center justify-content-center" title="Print Invoice" aria-label="Print Invoice">
                                            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                                <polyline points="6 9 6 2 18 2 18 9"/><path d="M6 18H4a2 2 0 0 1-2-2v-5a2 2 0 0 1 2-2h16a2 2 0 0 1 2 2v5a2 2 0 0 1-2 2h-2"/><rect x="6" y="14" width="12" height="8"/>
                                            </svg>
                                        </a>
                                    </div>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="7" class="text-center py-4">No invoices found.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            <div class="d-flex align-items-center justify-content-between flex-wrap gap-2 mt-24">
                <p class="text-secondary-light">Showing {{ $orders->firstItem() ?? 0 }} to {{ $orders->lastItem() ?? 0 }} of {{ $orders->total() }} entries</p>
                {{ $orders->links() }}
            </div>
        </div>
    </div>
@endsection
