@extends('layouts.admin')
@php
    $title = 'Coin Transactions';
    $subTitle = 'Monitor all NB Coins earning and spending history';
    $canManageLoyalty = auth('admin')->user()?->can('manage loyalty') ?? false;
    $showUatControls = $canManageLoyalty && ($canUseUatMaturity ?? !app()->isProduction());
@endphp

@section('content')
<div class="card mb-24" id="coin-liability">
    <div class="card-body d-flex flex-wrap justify-content-between align-items-center gap-4">
        <div class="d-flex flex-wrap gap-4">
            <div><small class="text-secondary-light">Available coins</small><div class="fw-bold">{{ number_format($liability['available']) }}</div></div>
            <div><small class="text-secondary-light">Pending coins</small><div class="fw-bold">{{ number_format($liability['pending']) }}</div></div>
            <div><small class="text-secondary-light">Total coins owed</small><div class="fw-bold">{{ number_format($liability['total']) }}</div></div>
            <div><small class="text-secondary-light">Value (₹)</small><div class="fw-bold">₹{{ number_format($liability['rupee_value'], 2) }}</div></div>
        </div>
        @if($canManageLoyalty)
            <div class="d-flex flex-wrap gap-2">
                <form action="{{ route('admin.ecommerce.loyalty.unlock-pending') }}" method="POST" class="d-inline">
                    @csrf
                    <button type="submit" class="btn btn-sm btn-outline-success radius-8">Unlock Eligible Coins</button>
                </form>
                <form action="{{ route('admin.ecommerce.loyalty.expire-due') }}" method="POST" class="d-inline">
                    @csrf
                    <button type="submit" class="btn btn-sm btn-outline-warning radius-8">Expire Due Coins</button>
                </form>
            </div>
        @endif
    </div>
</div>
<div class="card basic-data-table">
    <div class="card-header">
        <h5 class="card-title mb-0">Transaction History</h5>
    </div>
    <div class="card-body">
        <div class="table-responsive">
            <table class="table bordered-table mb-0">
                <thead>
                    <tr>
                        <th>Date</th>
                        <th>User</th>
                        <th>Type</th>
                        <th>Amount</th>
                        <th>Description</th>
                        <th>Order Ref</th>
                        @if($showUatControls)
                            <th class="text-end">UAT Controls</th>
                        @endif
                    </tr>
                </thead>
                <tbody>
                    @foreach($transactions as $trx)
                    <tr>
                        <td>{{ $trx->created_at->format('d M Y, h:i A') }}</td>
                        <td>
                            <div class="d-flex align-items-center gap-2">
                                <div class="w-32-px h-32-px bg-primary-100 text-primary-600 rounded-circle d-flex align-items-center justify-content-center fw-bold">
                                    {{ substr($trx->user->name ?? 'U', 0, 1) }}
                                </div>
                                <div>
                                    @if($trx->user)
                                        <a href="{{ route('admin.ecommerce.customers.show', $trx->user) }}" class="fw-semibold text-dark text-decoration-none">{{ $trx->user->name }}</a>
                                    @else
                                        <div class="fw-semibold">Unknown User</div>
                                    @endif
                                    <small class="text-secondary-light d-block">{{ $trx->user->email ?? '' }}</small>
                                </div>
                            </div>
                        </td>
                        <td>
                            @if($trx->status === 'pending')
                                <span class="badge bg-warning-100 text-warning-600">PENDING</span>
                            @elseif($trx->status === 'cancelled')
                                <span class="badge bg-secondary-100 text-secondary-600">CANCELLED</span>
                            @elseif($trx->type === 'bonus')
                                <span class="badge bg-info-100 text-info-600">ADMIN CREDIT</span>
                            @elseif($trx->type === 'earned')
                                <span class="badge bg-success-100 text-success-600">EARNED</span>
                            @elseif($trx->reason === 'expired')
                                <span class="badge bg-danger-100 text-danger-600">EXPIRED</span>
                            @elseif($trx->reason === 'admin_adjustment')
                                <span class="badge bg-danger-100 text-danger-600">ADMIN DEBIT</span>
                            @else
                                <span class="badge bg-danger-100 text-danger-600">SPENT</span>
                            @endif
                        </td>
                        <td>
                            @php $isPositiveTrx = in_array($trx->type, ['earned', 'refunded', 'bonus'], true); @endphp
                            <span class="fw-bold {{ $isPositiveTrx ? 'text-success-600' : 'text-danger-600' }}">
                                {{ $isPositiveTrx ? '+' : '-' }}{{ $trx->amount }}
                            </span>
                        </td>
                        <td>{{ $trx->description }}</td>
                        <td>
                            @if($trx->order)
                                <a href="{{ route('admin.ecommerce.orders.show', $trx->order) }}" class="text-primary-600 fw-medium">
                                    #{{ $trx->order->order_number }}
                                </a>
                            @else
                                -
                            @endif
                        </td>
                        @if($showUatControls)
                            <td class="text-end">
                                @if($trx->type === 'earned' && $trx->status === 'pending')
                                    <form action="{{ route('admin.ecommerce.loyalty.transactions.mature', $trx) }}" method="POST" class="d-inline">
                                        @csrf
                                        <button type="submit" class="btn btn-xs btn-outline-success radius-6">Mature Now</button>
                                    </form>
                                @elseif(in_array($trx->type, ['earned', 'bonus', 'refunded'], true) && $trx->status === 'available' && (int) $trx->remaining > 0)
                                    <form action="{{ route('admin.ecommerce.loyalty.transactions.expire', $trx) }}" method="POST" class="d-inline">
                                        @csrf
                                        <button type="submit" class="btn btn-xs btn-outline-danger radius-6">Expire Now</button>
                                    </form>
                                @else
                                    <span class="text-xs text-secondary-light">—</span>
                                @endif
                            </td>
                        @endif
                    </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        <div class="mt-4">
            {{ $transactions->links() }}
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script>
    document.addEventListener('DOMContentLoaded', function() {
        if (document.getElementById('dataTable')) {
            // We use simple bootstrap pagination for this view as provided by $transactions->links()
            // but the table can still benefit from dataTable styles
        }
    });
</script>
@endpush
