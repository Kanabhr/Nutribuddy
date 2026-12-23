@extends('layouts.user-panel')
@section('title', 'NB Coins Wallet — NutriBuddy Kids')
@section('panel-page-class', 'panel-userdashboard panel-wallet')

@push('styles')
<style>
    .panel-wallet .wallet-box-head {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 12px;
        flex-wrap: wrap;
        padding: 18px 24px;
        border-bottom: 1.5px solid var(--border);
    }

    .panel-wallet .wallet-filter-pills {
        display: flex;
        align-items: center;
        gap: 8px;
        flex-wrap: wrap;
    }

    .panel-wallet .wallet-filter-pill {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        padding: 6px 13px;
        border-radius: 999px;
        font-size: 0.76rem;
        font-weight: 800;
        text-decoration: none;
        background: #f1f5f9;
        color: #334155;
        transition: 0.2s ease;
    }

    .panel-wallet .wallet-filter-pill.is-active {
        background: var(--pk);
        color: #fff;
    }

    .panel-wallet .wallet-filter-pill.is-active.is-mint {
        background: #16a36a;
    }

    .panel-wallet .wallet-filter-pill.is-active.is-danger {
        background: #e11d48;
    }

    .panel-wallet .wallet-filter-pill.is-active.is-amber {
        background: #d97706;
    }

    .panel-wallet .wallet-pagination {
        display: flex;
        justify-content: space-between;
        align-items: center;
        gap: 10px;
        flex-wrap: wrap;
        padding: 16px 24px;
        border-top: 1.5px solid var(--border);
    }

    .panel-wallet .pag-info {
        color: var(--muted);
        font-size: 0.78rem;
        font-weight: 600;
    }

    .panel-wallet .pag-btns {
        display: inline-flex;
        align-items: center;
        gap: 8px;
        flex-wrap: wrap;
    }

    .panel-wallet .pag-btn {
        border: 1.5px solid var(--border);
        background: #fff;
        width: 34px;
        height: 34px;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        border-radius: 10px;
        font-weight: 800;
        color: var(--muted);
        text-decoration: none;
        font-size: 0.85rem;
        transition: 0.2s;
    }

    .panel-wallet .pag-btn.active {
        background: var(--pkl);
        border-color: var(--pk);
        color: var(--pkd);
    }

    .panel-wallet .pag-btn.is-disabled {
        opacity: 0.45;
        cursor: not-allowed;
    }

    @media (max-width: 768px) {
        .panel-wallet .stats-grid {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 10px;
            margin-top: 0 !important;
            margin-bottom: 14px;
        }

        .panel-wallet .wallet-box-head {
            padding: 14px;
        }

        .panel-wallet .wallet-box-head h3 {
            font-size: 0.98rem;
            margin: 0;
        }

        .panel-wallet .orders-table {
            width: 100%;
            border-collapse: collapse;
        }

        .panel-wallet .orders-table thead {
            display: none;
        }

        .panel-wallet .orders-table tbody,
        .panel-wallet .orders-table tr {
            display: block;
            width: 100%;
        }

        .panel-wallet .orders-table tbody tr {
            display: grid;
            grid-template-columns: minmax(0, 1fr) auto;
            column-gap: 10px;
            row-gap: 6px;
            padding: 13px 14px;
            border-top: 1px solid var(--border);
        }

        .panel-wallet .orders-table tbody tr:first-child {
            border-top: none;
        }

        .panel-wallet .orders-table td {
            padding: 0;
            border-top: none;
            border-bottom: none;
            background: transparent !important;
        }

        .panel-wallet .orders-table td:nth-child(1) {
            grid-column: 1;
            grid-row: 1;
            font-size: 0.74rem;
            font-weight: 700;
            color: var(--muted);
            align-self: center;
        }

        .panel-wallet .orders-table td:nth-child(3) {
            grid-column: 2;
            grid-row: 1;
            justify-self: end;
            align-self: center;
        }

        .panel-wallet .orders-table td:nth-child(2) {
            display: block;
            grid-column: 1;
            grid-row: 2;
            font-size: 0.84rem !important;
            line-height: 1.4;
            color: var(--dk) !important;
            word-break: break-word;
        }

        .panel-wallet .orders-table td:nth-child(4) {
            grid-column: 2;
            grid-row: 2;
            justify-self: end;
            align-self: center;
            font-size: 0.94rem;
            white-space: nowrap;
        }

        .panel-wallet .orders-table td:only-child {
            grid-column: 1 / -1;
            padding: 24px 10px !important;
            text-align: center;
        }

        .ud-panel-content.panel-wallet .box > div.wallet-pagination {
            padding: 14px 16px !important;
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 10px 12px;
            flex-wrap: wrap;
        }

        .panel-wallet .wallet-pagination .pag-info {
            font-size: 0.74rem;
            line-height: 1.4;
        }

        .panel-wallet .wallet-pagination .pag-btns {
            gap: 6px;
        }

        .panel-wallet .wallet-pagination .pag-btn {
            width: 32px;
            height: 32px;
        }
    }

    @media (max-width: 420px) {
        .panel-wallet .stats-grid {
            gap: 8px;
        }

        .panel-wallet .stat-card {
            padding: 10px;
        }

        .panel-wallet .wallet-filter-pill {
            padding: 5px 10px;
            font-size: 0.72rem;
        }
    }
</style>
@endpush

@section('panel-content')
    <div class="ud-main">

        <div class="page">
            <!-- QUICK INFO -->
            <div class="stats-grid">
                <div class="stat-card" style="background: #fff; border: 2px solid var(--border);">
                    <div class="sc-icon" style="background: var(--mnl); color: #16a36a">
                        <svg class="wallet-stat-icon" viewBox="0 0 24 24" width="24" height="24" fill="none"
                            stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"
                            aria-hidden="true" focusable="false">
                            <circle cx="12" cy="12" r="9" />
                            <path d="m7.5 12.5 3 3 6-7" />
                        </svg>
                    </div>
                    <div class="sc-info">
                        <div class="num" id="wallet-available">{{ $availableCoins }}</div>
                        <div class="lbl">Available Coins</div>
                    </div>
                </div>
                <div class="stat-card" style="background: #fff; border: 2px solid var(--border);">
                    <div class="sc-icon" style="background: #fef3c7; color: #b7791f">
                        <svg class="wallet-stat-icon" viewBox="0 0 24 24" width="24" height="24" fill="none"
                            stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"
                            aria-hidden="true" focusable="false">
                            <circle cx="12" cy="12" r="9" />
                            <path d="M12 7v5l3 2" />
                        </svg>
                    </div>
                    <div class="sc-info">
                        <div class="num" id="wallet-pending">{{ $pendingCoins }}</div>
                        <div class="lbl">Pending Coins</div>
                    </div>
                </div>
                <div class="stat-card" style="background: #fff; border: 2px solid var(--border);">
                    <div class="sc-icon" style="background: var(--mnl); color: var(--or)">
                        <svg class="wallet-stat-icon" viewBox="0 0 24 24" width="24" height="24" fill="none"
                            stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"
                            aria-hidden="true" focusable="false">
                            <ellipse cx="12" cy="6" rx="8" ry="3" />
                            <path d="M4 6v12c0 1.7 3.6 3 8 3s8-1.3 8-3V6M4 12c0 1.7 3.6 3 8 3s8-1.3 8-3" />
                        </svg>
                    </div>
                    <div class="sc-info">
                        <div class="num">
                            {{ $totalEarned ?? $transactions->where('type', 'earned')->where('status', '!=', 'cancelled')->sum('amount') }}
                        </div>
                        <div class="lbl">Total Earned</div>
                    </div>
                </div>
                <div class="stat-card" style="background: #fff; border: 2px solid var(--border);">
                    <div class="sc-icon" style="background: #ffe4e6; color: #e11d48">
                        <svg class="wallet-stat-icon" viewBox="0 0 24 24" width="24" height="24" fill="none"
                            stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"
                            aria-hidden="true" focusable="false">
                            <rect x="3" y="6" width="18" height="15" rx="2" />
                            <path d="M3 10h18m-9 3 3 3m0 0-3 3m3-3h-5" />
                        </svg>
                    </div>
                    <div class="sc-info">
                        <div class="num">{{ $totalSpent ?? $transactions->where('type', 'spent')->sum('amount') }}</div>
                        <div class="lbl">Total Spent</div>
                    </div>
                </div>
            </div>

            @php $activeFilter = $typeFilter ?? ''; @endphp

            <!-- TRANSACTION HISTORY -->
            <div class="box" style="margin-top: 24px;">
                <div class="box-head wallet-box-head">
                    <h3>📜 Transaction History</h3>
                    <div class="wallet-filter-pills">
                        <a href="{{ route('wallet') }}" class="wallet-filter-pill {{ $activeFilter === '' ? 'is-active' : '' }}">All</a>
                        <a href="{{ route('wallet', ['type' => 'earned']) }}" class="wallet-filter-pill is-mint {{ $activeFilter === 'earned' ? 'is-active' : '' }}">Earned</a>
                        <a href="{{ route('wallet', ['type' => 'spent']) }}" class="wallet-filter-pill is-danger {{ $activeFilter === 'spent' ? 'is-active' : '' }}">Spent</a>
                        <a href="{{ route('wallet', ['type' => 'pending']) }}" class="wallet-filter-pill is-amber {{ $activeFilter === 'pending' ? 'is-active' : '' }}">Pending</a>
                    </div>
                </div>
                <div style="overflow-x:auto">
                    <table class="orders-table">
                        <thead>
                            <tr>
                                <th>Date</th>
                                <th>Description</th>
                                <th>Type</th>
                                <th>Amount</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse($transactions as $trx)
                                <tr>
                                    <td>{{ $trx->created_at->format('d M, Y') }}</td>
                                    <td style="font-size: 0.85rem; color: var(--text-light);">
                                        {{ $trx->description }}
                                        @if($trx->order)
                                            <br><small>Order: #{{ $trx->order->order_number }}</small>
                                        @endif
                                    </td>
                                    @php
                                        $isCancelledLot = $trx->status === 'cancelled';
                                        $cancelledDisplayAmt = $isCancelledLot
                                            ? max((int) ($trx->reversed_amount ?? 0), (int) $trx->amount)
                                            : (int) $trx->amount;
                                        $isPositiveType = in_array($trx->type, ['earned', 'refunded', 'bonus'], true);
                                    @endphp
                                    <td>
                                        <span
                                            class="status-badge {{ $isCancelledLot ? 's-cancelled' : ($isPositiveType ? 's-delivered' : 's-cancelled') }}"
                                            style="font-size: 0.7rem;">
                                            {{ $trx->status === 'pending' ? 'PENDING' : ($isCancelledLot ? 'CANCELLED' : ($trx->reason === 'expired' ? 'EXPIRED' : strtoupper($trx->type))) }}
                                        </span>
                                    </td>
                                    <td>
                                        @if ($isCancelledLot)
                                            <strong style="color: #94a3b8; text-decoration: line-through;">
                                                {{ $cancelledDisplayAmt > 0 ? '- ' . $cancelledDisplayAmt : 'Cancelled' }}
                                            </strong>
                                        @else
                                            <strong style="color: {{ $isPositiveType ? '#00a870' : '#e11d48' }};">
                                                {{ $isPositiveType ? '+' : '-' }} {{ $trx->amount }}
                                            </strong>
                                        @endif
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="4" style="text-align: center; padding: 40px; color: var(--text-light);">
                                        <div style="font-size: 2rem; margin-bottom: 10px;">🍃</div>
                                        @if($activeFilter !== '')
                                            No transactions found for this filter.
                                        @else
                                            No transactions yet. Start shopping to earn NB Coins!
                                        @endif
                                    </td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
                @if($transactions->hasPages())
                    <div class="wallet-pagination">
                        <span class="pag-info">
                            Showing {{ $transactions->firstItem() }} to {{ $transactions->lastItem() }} of {{ $transactions->total() }} transactions
                        </span>
                        <div class="pag-btns">
                            @if ($transactions->onFirstPage())
                                <span class="pag-btn is-disabled">‹</span>
                            @else
                                <a href="{{ $transactions->previousPageUrl() }}" class="pag-btn">‹</a>
                            @endif

                            @php
                                $start = max($transactions->currentPage() - 2, 1);
                                $end = min($start + 4, $transactions->lastPage());
                                if ($end - $start < 4) {
                                    $start = max($end - 4, 1);
                                }
                            @endphp

                            @for ($i = $start; $i <= $end; $i++)
                                @if ($i == $transactions->currentPage())
                                    <span class="pag-btn active">{{ $i }}</span>
                                @else
                                    <a href="{{ $transactions->url($i) }}" class="pag-btn">{{ $i }}</a>
                                @endif
                            @endfor

                            @if ($transactions->hasMorePages())
                                <a href="{{ $transactions->nextPageUrl() }}" class="pag-btn">›</a>
                            @else
                                <span class="pag-btn is-disabled">›</span>
                            @endif
                        </div>
                    </div>
                @endif
            </div>

            <!-- HOW IT WORKS -->
            @php
                $policy = $loyaltyPolicy ?? \App\Services\Loyalty\CoinRewardCalculator::policy();
            @endphp
            <div class="box" style="margin-top: 30px; background: #fcfdfe;">
                <div class="box-head">
                    <h3>💡 How NB Coins Work?</h3>
                </div>
                <div class="info-grid">
                    <div class="info-item">
                        <h4>🛍️ Earn</h4>
                        <p>Earn <strong>{{ rtrim(rtrim(number_format($policy['earn_percent'], 2), '0'), '.') }}%</strong> of the pre-GST product value (excluding shipping &amp; COD fee) on every paid order. Coins stay pending for <strong>{{ $policy['return_window_days'] }} {{ \Illuminate\Support\Str::plural('day', $policy['return_window_days']) }}</strong> after delivery.</p>
                    </div>
                    <div class="info-item">
                        <h4>✨ Redeem</h4>
                        <p>Use your available coins automatically at checkout for instant discounts. <strong>{{ $policy['conversion_rate'] }} {{ \Illuminate\Support\Str::plural('coin', $policy['conversion_rate']) }} = ₹1</strong> off your order.</p>
                    </div>
                    <div class="info-item">
                        <h4>🛡️ Limits &amp; Expiry</h4>
                        <p>
                            You can redeem coins for up to <strong>{{ $policy['max_redemption_percent'] }}%</strong> of your order value
                            @if(($policy['max_redeemable_coins'] ?? 0) > 0)
                                (capped at <strong>{{ number_format($policy['max_redeemable_coins']) }} coins</strong> per order)
                            @endif
                            . Unlocked coins are valid for <strong>{{ $policy['expiry_months'] }} {{ \Illuminate\Support\Str::plural('month', $policy['expiry_months']) }}</strong>.
                        </p>
                    </div>
                </div>
            </div>
        </div>
    </div>
@endsection
