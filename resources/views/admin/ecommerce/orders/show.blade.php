@extends('layouts.admin')
@php
    $title = 'Order #' . $order->order_number;
    $subTitle = 'Ecommerce / Orders / #' . $order->order_number;
    $coinsEarned = (int) data_get($order->pricing_snapshot, 'coins_earned', 0);
    $codFee = (float) data_get($order->pricing_snapshot, 'cod_fee', 0);
    $onlineSwitchDiscount = (float) data_get($order->pricing_snapshot, 'online_switch_discount', 0);
    $isPostDiscountTaxed = (bool) data_get($order->pricing_snapshot, 'post_discount_tax_engine', false);
    $totalDiscount = (float) $order->discount_total + (float) $order->coin_discount + $onlineSwitchDiscount;
    $grossTotal = $isPostDiscountTaxed
        ? ((float) $order->subtotal + (float) $order->tax_total + (float) $order->shipping_total + $totalDiscount)
        : ((float) $order->subtotal + (float) $order->tax_total + (float) $order->shipping_total);

    $statusBadgeClass = match (strtolower((string) $order->status)) {
        'delivered', 'completed' => 'success',
        'confirmed', 'processing', 'packed', 'shipped' => 'info',
        'cancelled', 'returned' => 'danger',
        default => 'warning',
    };
    $paymentBadgeClass = match (strtolower((string) $order->payment_status)) {
        'paid' => 'success',
        'failed', 'refunded' => 'danger',
        default => 'warning',
    };
    $latestReturn = $order->returns->sortByDesc('id')->first();
@endphp

@section('content')
    <style>
        .order-detail-sidebar {
            position: sticky;
            top: 20px;
        }
        .amount-flow-row {
            display: flex;
            justify-content: space-between;
            align-items: flex-start;
            gap: 16px;
            padding: 9px 0;
            border-bottom: 1px solid #eef2f7;
            font-size: 14px;
        }
        .amount-flow-row:last-child {
            border-bottom: 0;
        }
        .amount-flow-label {
            color: #334155;
            font-weight: 600;
        }
        .amount-flow-note {
            display: block;
            color: #64748b;
            font-size: 12px;
            margin-top: 2px;
        }
        .order-timeline-item {
            position: relative;
            padding-left: 18px;
            border-left: 2px solid #e2e8f0;
            padding-bottom: 14px;
        }
        .order-timeline-item:last-child {
            padding-bottom: 0;
            border-left-color: transparent;
        }
        .order-timeline-item::before {
            content: '';
            position: absolute;
            left: -6px;
            top: 4px;
            width: 10px;
            height: 10px;
            border-radius: 50%;
            background: #063c36;
        }
        @media (max-width: 1199.98px) {
            .order-detail-sidebar {
                position: static;
            }
        }
    </style>

    {{-- Top Order Header & Document Actions --}}
    <div class="card border-0 radius-12 mb-20">
        <div class="card-body p-20 d-flex flex-wrap align-items-center justify-content-between gap-3">
            <div>
                <div class="d-flex flex-wrap align-items-center gap-2 mb-1">
                    <h5 class="mb-0 fw-bold">#{{ $order->order_number }}</h5>
                    <span class="badge bg-{{ $statusBadgeClass }}-100 text-{{ $statusBadgeClass }}-600">
                        {{ ucfirst($order->status) }}
                    </span>
                    <span class="badge bg-{{ $paymentBadgeClass }}-100 text-{{ $paymentBadgeClass }}-600">
                        {{ strtoupper($order->payment_method) }} · {{ ucfirst(str_replace('_', ' ', $order->payment_status)) }}
                    </span>
                </div>
                @if ($order->status === 'cancelled' && $order->cancellation_reason)
                    <div class="text-xs text-danger-600 mt-1 fw-medium">
                        Cancelled: {{ $order->cancellation_reason }}
                        @if ($order->cancellation_note) · {{ $order->cancellation_note }} @endif
                    </div>
                @endif
                <div class="text-secondary-light text-sm d-flex flex-wrap gap-3">
                    <span>Placed: {{ optional($order->placed_at ?? $order->created_at)->format('d M Y, h:i A') ?? 'N/A' }}</span>
                    <span>Collect: <strong class="text-primary-600">INR {{ number_format((float) $order->grand_total, 2) }}</strong></span>
                    <span>Items: <strong>{{ $order->items->sum('quantity') }}</strong></span>
                </div>
            </div>
            <div class="d-flex flex-wrap gap-2">
                <a href="{{ route('admin.ecommerce.orders.index') }}" class="btn btn-sm btn-outline-secondary d-inline-flex align-items-center gap-1">
                    <iconify-icon icon="lucide:arrow-left"></iconify-icon> All Orders
                </a>
                <a href="{{ route('admin.ecommerce.invoices.show', $order) }}" class="btn btn-sm btn-info text-white d-inline-flex align-items-center gap-1">
                    <iconify-icon icon="lucide:file-text"></iconify-icon> Invoice
                </a>
                <a href="{{ route('admin.ecommerce.orders.invoice-download', $order) }}" class="btn btn-sm btn-success text-white d-inline-flex align-items-center gap-1">
                    <iconify-icon icon="lucide:download"></iconify-icon> PDF
                </a>
                <a href="{{ route('admin.ecommerce.orders.invoice-download', $order) }}?print=1" target="_blank" class="btn btn-sm btn-outline-primary-600 d-inline-flex align-items-center gap-1">
                    <iconify-icon icon="lucide:printer"></iconify-icon> Print Slip
                </a>
            </div>
        </div>
    </div>

    <div class="row g-4 align-items-start">
        {{-- Left Column: Primary Fulfillment & Order Data --}}
        <div class="col-xl-8 d-flex flex-column gap-4">

            {{-- Return Banner if Present --}}
            @if ($latestReturn)
                @php
                    $retVariant = \App\Support\OrderFlow::returnStatusBadgeVariant($latestReturn->status);
                    $retLabel = \App\Support\OrderFlow::returnStatusLabel($latestReturn->status);
                @endphp
                <div class="card border border-{{ $retVariant }} radius-12 mb-0">
                    <div class="card-body p-20 d-flex flex-wrap align-items-center justify-content-between gap-3">
                        <div>
                            <div class="d-flex align-items-center gap-2 mb-1">
                                <span class="fw-bold text-dark">Return #{{ $latestReturn->return_number }}</span>
                                <span class="badge bg-{{ $retVariant }}-100 text-{{ $retVariant }}-600">{{ $retLabel }}</span>
                                <small class="text-secondary-light">Requested {{ $latestReturn->created_at?->format('d M Y') }}</small>
                            </div>
                            <div class="text-sm text-secondary">{{ $latestReturn->reason }}</div>
                        </div>
                        <a href="{{ route('admin.ecommerce.order-returns.show', $latestReturn) }}" class="btn btn-sm btn-{{ $retVariant }}">
                            Review Return
                        </a>
                    </div>
                </div>
            @endif

            {{-- Order Items --}}
            <div class="card border-0 radius-12">
                <div class="card-header bg-base border-bottom py-16 px-24 d-flex justify-content-between align-items-center">
                    <h5 class="card-title mb-0">Order Items ({{ $order->items->count() }})</h5>
                    <span class="text-secondary-light text-sm">Subtotal: <strong class="text-dark">INR {{ number_format((float) $order->subtotal, 2) }}</strong></span>
                </div>
                <div class="card-body p-0">
                    <div class="table-responsive">
                        <table class="table bordered-table mb-0 align-middle">
                            <thead>
                                <tr>
                                    <th class="ps-24">Product</th>
                                    <th>SKU</th>
                                    <th>Qty</th>
                                    <th>Unit Price</th>
                                    <th>Tax</th>
                                    <th>Discount</th>
                                    <th class="text-end pe-24">Total</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($order->items as $item)
                                    @php
                                        $vName = $item->item_snapshot['variant_name'] ?? ($item->productVariant?->name ?? null);
                                        $variant = $item->productVariant;
                                        $product = $item->product;
                                        $specs = collect();
                                        if ($product) {
                                            if ($product->flavor || $product->flavour) {
                                                $specs->put('flavor', ['k' => 'Flavor', 'v' => $product->flavor ?? $product->flavour]);
                                            }
                                            if ($product->pack_size) {
                                                $specs->put('pack', ['k' => 'Pack', 'v' => $product->pack_size]);
                                            }
                                        }
                                        $vAttributes = $variant?->attributes ?? ($item->item_snapshot['variant_attributes'] ?? null);
                                        if ($vAttributes) {
                                            foreach ($vAttributes as $k => $v) {
                                                $key = strtolower(str_replace(['_', '-'], ' ', $k));
                                                if (str_contains($key, 'flav') || str_contains($key, 'pack')) {
                                                    continue;
                                                }
                                                $specs->put($key, ['k' => ucfirst($k), 'v' => $v]);
                                            }
                                        }
                                    @endphp
                                    <tr>
                                        <td class="ps-24">
                                            <div class="fw-semibold text-dark">{{ $item->product_name }}</div>
                                            @if ($vName && $vName !== $item->product_name)
                                                <small class="text-secondary-light d-block">{{ $vName }}</small>
                                            @endif
                                            @if ($specs->isNotEmpty())
                                                <small class="text-secondary-light d-block mt-1">
                                                    {{ $specs->map(fn ($s) => "{$s['k']}: {$s['v']}")->implode(' · ') }}
                                                </small>
                                            @endif
                                        </td>
                                        <td><code class="text-xs">{{ $item->sku }}</code></td>
                                        <td class="fw-bold">{{ $item->quantity }}</td>
                                        <td>INR {{ number_format((float) $item->unit_price, 2) }}</td>
                                        <td>INR {{ number_format((float) $item->tax_amount, 2) }}</td>
                                        <td>INR {{ number_format((float) $item->discount_amount, 2) }}</td>
                                        <td class="text-end pe-24 fw-bold text-dark">INR {{ number_format((float) $item->line_total, 2) }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>

            {{-- Warehouse Batch Fulfillment --}}
            @include('admin.ecommerce.orders.partials.batch-allocation')

            {{-- Shiprocket & Courier Operations --}}
            @include('admin.ecommerce.orders.partials.shipping')

            {{-- Amount Breakdown --}}
            <div class="card border-0 radius-12">
                <div class="card-header bg-base border-bottom py-16 px-24">
                    <h5 class="card-title mb-0">Amount Breakdown</h5>
                </div>
                <div class="card-body p-24">
                    @php
                        $isPostDiscountTaxed = (bool) data_get($order->pricing_snapshot, 'post_discount_tax_engine', false);
                    @endphp
                    <div class="amount-flow-row">
                        <div>
                            <span class="amount-flow-label">{{ $isPostDiscountTaxed ? 'Net Taxable Value' : 'Products Subtotal' }}</span>
                            <span class="amount-flow-note">{{ $isPostDiscountTaxed ? 'After all item discounts, before GST & shipping' : 'Before tax, shipping, coupons & coins' }}</span>
                        </div>
                        <strong>INR {{ number_format((float) $order->subtotal, 2) }}</strong>
                    </div>
                    <div class="amount-flow-row">
                        <div>
                            <span class="amount-flow-label">Tax / GST</span>
                            <span class="amount-flow-note">
                                CGST INR {{ number_format((float) $order->cgst_total, 2) }} ·
                                SGST INR {{ number_format((float) $order->sgst_total, 2) }} ·
                                IGST INR {{ number_format((float) $order->igst_total, 2) }}
                            </span>
                        </div>
                        <strong>INR {{ number_format((float) $order->tax_total, 2) }}</strong>
                    </div>
                    <div class="amount-flow-row">
                        <div><span class="amount-flow-label">Shipping Charges</span></div>
                        <strong>INR {{ number_format((float) $order->shipping_total, 2) }}</strong>
                    </div>
                    <div class="amount-flow-row">
                        <div><span class="amount-flow-label">Gross Order Value</span></div>
                        <strong>INR {{ number_format($grossTotal, 2) }}</strong>
                    </div>
                    @if ((float) $order->discount_total > 0)
                        <div class="amount-flow-row text-success-600">
                            <div>
                                <span class="amount-flow-label">Coupon Discount</span>
                                <span class="amount-flow-note">{{ $order->coupon_code ?: 'Applied coupon' }}</span>
                            </div>
                            <strong>- INR {{ number_format((float) $order->discount_total, 2) }}</strong>
                        </div>
                    @endif
                    @if ((float) $order->coin_discount > 0 || (int) $order->coins_redeemed > 0)
                        <div class="amount-flow-row text-warning-600">
                            <div>
                                <span class="amount-flow-label">NB Coins Redeemed</span>
                                <span class="amount-flow-note">{{ number_format((int) $order->coins_redeemed) }} coins used</span>
                            </div>
                            <strong>- INR {{ number_format((float) $order->coin_discount, 2) }}</strong>
                        </div>
                    @endif
                    @if ($onlineSwitchDiscount > 0)
                        <div class="amount-flow-row text-success-600">
                            <div>
                                <span class="amount-flow-label">Online Payment Discount</span>
                                <span class="amount-flow-note">Applied on switching from COD to online</span>
                            </div>
                            <strong>- INR {{ number_format($onlineSwitchDiscount, 2) }}</strong>
                        </div>
                    @endif
                    @if ($codFee > 0)
                        <div class="amount-flow-row">
                            <div>
                                <span class="amount-flow-label">COD Fee</span>
                                <span class="amount-flow-note">Included in full received-amount refunds</span>
                            </div>
                            <strong>+ INR {{ number_format($codFee, 2) }}</strong>
                        </div>
                    @endif
                    @if ($totalDiscount > 0)
                        <div class="amount-flow-row">
                            <div><span class="amount-flow-label">Total Savings</span></div>
                            <strong>INR {{ number_format($totalDiscount, 2) }}</strong>
                        </div>
                    @endif
                    <div class="amount-flow-row">
                        <div><span class="amount-flow-label">NB Coins Earned</span></div>
                        <strong>{{ number_format($coinsEarned) }} coins</strong>
                    </div>
                    <div class="amount-flow-row bg-primary-50 px-3 py-3 rounded-3 mt-2">
                        <div><span class="amount-flow-label text-primary-600">Final Payable Amount</span></div>
                        <h5 class="mb-0 text-primary-600">INR {{ number_format((float) $order->grand_total, 2) }}</h5>
                    </div>
                </div>
            </div>

            {{-- Payment Transactions --}}
            @if ($order->payments->isNotEmpty())
                <div class="card border-0 radius-12">
                    <div class="card-header bg-base border-bottom py-16 px-24 d-flex align-items-center justify-content-between">
                        <h5 class="card-title mb-0">Payment Transactions</h5>
                        <span class="badge bg-primary-50 text-primary-600 border border-primary-100">
                            {{ $order->payments->count() }} {{ \Illuminate\Support\Str::plural('Record', $order->payments->count()) }}
                        </span>
                    </div>
                    <div class="card-body p-0">
                        <div class="table-responsive">
                            <table class="table bordered-table mb-0 align-middle">
                                <thead>
                                    <tr>
                                        <th class="ps-24">Gateway</th>
                                        <th>Transaction ID</th>
                                        <th>Gateway Order</th>
                                        <th>Status</th>
                                        <th>Amount</th>
                                        <th class="pe-24">Date</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @foreach ($order->payments as $payment)
                                        @php
                                            $pClass = match (strtolower((string) $payment->status)) {
                                                'success', 'paid', 'captured', 'refunded' => 'success',
                                                'failed', 'cancelled' => 'danger',
                                                'pending', 'initiated', 'processing' => 'warning',
                                                default => 'neutral',
                                            };
                                            $isRefundTxn = ($payment->transaction_type ?? 'capture') === 'refund';
                                        @endphp
                                        <tr>
                                            <td class="ps-24">
                                                <span class="badge bg-light text-dark fw-bold border">{{ strtoupper($payment->provider ?: $order->payment_method) }}</span>
                                                <span class="badge {{ $isRefundTxn ? 'bg-danger-50 text-danger-600' : 'bg-primary-50 text-primary-600' }} border ms-1">
                                                    {{ $isRefundTxn ? 'Refund' : 'Capture' }}
                                                </span>
                                            </td>
                                            <td>
                                                @if ($isRefundTxn && $payment->gateway_refund_id)
                                                    <code class="text-primary-600 bg-primary-50 px-2 py-1 rounded border border-primary-100 fw-bold">{{ $payment->gateway_refund_id }}</code>
                                                @elseif ($payment->gateway_payment_id)
                                                    <code class="text-primary-600 bg-primary-50 px-2 py-1 rounded border border-primary-100 fw-bold">{{ $payment->gateway_payment_id }}</code>
                                                @else
                                                    <span class="text-muted">N/A</span>
                                                @endif
                                                @if ($isRefundTxn && $payment->merchant_refund_id)
                                                    <small class="d-block text-secondary-light mt-1">Ref: {{ $payment->merchant_refund_id }}</small>
                                                @endif
                                                @if ($payment->failure_reason)
                                                    <small class="d-block text-danger-600 mt-1">{{ $payment->failure_reason }}</small>
                                                @endif
                                            </td>
                                            <td><small class="text-secondary">{{ $payment->gateway_order_id ?: $order->order_number }}</small></td>
                                            <td>
                                                <span class="badge bg-{{ $pClass }}-100 text-{{ $pClass }}-600">{{ ucfirst($payment->status) }}</span>
                                                @if ($isRefundTxn && $payment->status === 'failed' && auth('admin')->user()?->can('manage orders'))
                                                    <form method="POST" action="{{ route('admin.ecommerce.refund-logs.retry', $payment) }}" class="mt-1">
                                                        @csrf
                                                        <button type="submit" class="btn btn-xs btn-danger-600 py-0 px-2">Retry</button>
                                                    </form>
                                                @elseif ($isRefundTxn && in_array($payment->status, ['initiated', 'processing'], true) && auth('admin')->user()?->can('manage orders'))
                                                    <form method="POST" action="{{ route('admin.ecommerce.refund-logs.sync', $payment) }}" class="mt-1">
                                                        @csrf
                                                        <button type="submit" class="btn btn-xs btn-outline-primary-600 py-0 px-2">Sync Status</button>
                                                    </form>
                                                @endif
                                            </td>
                                            <td><strong>INR {{ number_format((float) ($payment->amount ?? $order->grand_total), 2) }}</strong></td>
                                            <td class="pe-24"><small class="text-secondary">{{ optional($payment->paid_at ?? $payment->created_at)->format('d M Y, h:i A') ?? 'N/A' }}</small></td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            @endif
        </div>

        {{-- Right Sticky Operations Rail --}}
        <div class="col-xl-4">
            <div class="order-detail-sidebar d-flex flex-column gap-4">

                {{-- Update Status Control --}}
                <div class="card border-0 radius-12">
                    <div class="card-header bg-base border-bottom py-16 px-20">
                        <h6 class="card-title mb-0 fw-bold">Order Fulfillment Control</h6>
                    </div>
                    <div class="card-body p-20">
                        <form method="POST" action="{{ route('admin.ecommerce.orders.update-status', $order) }}">
                            @csrf
                            @method('PATCH')
                            <div class="mb-3">
                                <label class="form-label text-sm fw-semibold">Order Status</label>
                                <select name="status" class="form-select" required>
                                    @foreach ($statuses as $status)
                                        <option value="{{ $status }}" {{ $order->status === $status ? 'selected' : '' }}>
                                            {{ ucfirst($status) }}
                                        </option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="mb-3">
                                <label class="form-label text-sm fw-semibold">Payment Status</label>
                                <select name="payment_status" class="form-select">
                                    @foreach (\App\Support\OrderFlow::PAYMENT_STATUSES as $paymentStatus)
                                        <option value="{{ $paymentStatus }}" {{ $order->payment_status === $paymentStatus ? 'selected' : '' }}>
                                            {{ ucfirst(str_replace('_', ' ', $paymentStatus)) }}
                                        </option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="mb-3">
                                <label class="form-label text-sm fw-semibold">Admin Internal Note</label>
                                <textarea name="admin_note" rows="3" class="form-control" placeholder="Add internal handling notes...">{{ $order->admin_note }}</textarea>
                            </div>
                            <button type="submit" class="btn btn-primary-600 w-100">Save Status</button>
                        </form>
                    </div>
                </div>

                {{-- Direct Async Gateway Refund (Paid Cancelled / Unrefunded Online Orders) --}}
                @php
                    $orderProvider = strtolower((string) $order->payment_method);
                    $receivedOrderAmount = \App\Services\Ecommerce\OrderReturnService::receivedAmountForOrder($order);
                    $allocatedRefunds = \App\Services\Ecommerce\OrderReturnService::allocatedRefundAmountForOrder($order);
                    $remainingOrderRefundable = round(max(0.0, $receivedOrderAmount - $allocatedRefunds), 2);
                    $directRefundBlockReason = \App\Services\Ecommerce\OrderReturnService::directRefundBlockReason($order);
                    $hasInFlightRefund = $order->payments->contains(fn ($p) => ($p->transaction_type ?? '') === 'refund' && in_array($p->status, ['initiated', 'processing'], true));
                @endphp
                @if (in_array($orderProvider, ['cashfree', 'razorpay'], true)
                    && in_array($order->payment_status, ['paid', 'partially_refunded'], true)
                    && $directRefundBlockReason === null
                    && $remainingOrderRefundable > 0
                    && ! $hasInFlightRefund
                    && auth('admin')->user()?->can('manage orders'))
                    <div class="card border-0 radius-12 border border-danger-200">
                        <div class="card-header bg-danger-50 border-bottom py-16 px-20">
                            <h6 class="card-title mb-0 fw-bold text-danger-600">Mark Refund Processed ({{ ucfirst($orderProvider) }})</h6>
                        </div>
                        <div class="card-body p-20">
                            <p class="text-xs text-secondary-light mb-3">
                                Full received amount: <strong>INR {{ number_format($receivedOrderAmount, 2) }}</strong> (no GST deduction). Remaining refundable: <strong>INR {{ number_format($remainingOrderRefundable, 2) }}</strong>. Coins &amp; coupons will be reversed automatically and {{ ucfirst($orderProvider) }} Refund API will run asynchronously.
                            </p>
                            <form method="POST" action="{{ route('admin.ecommerce.orders.refund', $order) }}">
                                @csrf
                                <div class="mb-3">
                                    <label class="form-label text-sm fw-semibold">Refund Amount (INR)</label>
                                    <input type="number" step="0.01" min="0.01" max="{{ $remainingOrderRefundable }}" name="refund_amount" value="{{ $remainingOrderRefundable }}" class="form-control" required>
                                </div>
                                <div class="mb-3">
                                    <label class="form-label text-sm fw-semibold">Refund Remark</label>
                                    <input type="text" name="admin_note" class="form-control form-control-sm" placeholder="e.g. Pre-dispatch cancellation full refund">
                                </div>
                                <button type="submit" class="btn btn-danger-600 w-100" onclick="return confirm('Mark Refund Processed and trigger async {{ ucfirst($orderProvider) }} refund for INR {{ number_format($remainingOrderRefundable, 2) }}?')">
                                    Mark Refund Processed (Async)
                                </button>
                            </form>
                            <div class="mt-2 text-end">
                                <a href="{{ route('admin.ecommerce.refund-logs.index', ['search' => $order->order_number]) }}" class="text-xs text-primary-600 text-decoration-underline">
                                    View Refund API Logs
                                </a>
                            </div>
                        </div>
                    </div>
                @elseif ($order->refundApiLogs->isNotEmpty())
                    @if ($order->status === 'returned' && $directRefundBlockReason)
                        <div class="alert alert-info text-sm mb-0">{{ $directRefundBlockReason }}</div>
                    @endif
                    <div class="card border-0 radius-12">
                        <div class="card-body p-16 d-flex justify-content-between align-items-center">
                            <span class="text-sm fw-semibold">{{ $order->refundApiLogs->count() }} Refund API Log(s)</span>
                            <a href="{{ route('admin.ecommerce.refund-logs.index', ['search' => $order->order_number]) }}" class="btn btn-sm btn-outline-primary-600">
                                View Logs
                            </a>
                        </div>
                    </div>
                @endif

                {{-- Customer & Shipping Address --}}
                <div class="card border-0 radius-12">
                    <div class="card-header bg-base border-bottom py-16 px-20">
                        <h6 class="card-title mb-0 fw-bold">Customer &amp; Delivery</h6>
                    </div>
                    <div class="card-body p-20 d-flex flex-column gap-3 text-sm">
                        <div>
                            <div class="text-secondary-light text-xs text-uppercase fw-bold mb-1">Customer</div>
                            <div class="fw-semibold text-dark">
                                @if ($order->user_id && auth('admin')->user()?->canAny(['view customers', 'manage customers']))
                                    <a href="{{ route('admin.ecommerce.customers.show', $order->user_id) }}" class="text-primary-600">{{ $order->customer_name }}</a>
                                @else
                                    {{ $order->customer_name }}
                                @endif
                            </div>
                            <div>{{ $order->customer_phone ?: 'No phone' }}</div>
                            @if ($order->customer_email)
                                <div class="text-secondary-light">{{ $order->customer_email }}</div>
                            @endif
                            @if (strtolower((string) $order->payment_method) === 'cod' && ($order->status === 'cancelled' || $order->payment_status === 'paid'))
                                @php $adminCodPayout = $order->user?->fullRefundPayoutSnapshot(); @endphp
                                @if (!empty($adminCodPayout))
                                    <div class="mt-2 p-2 rounded bg-light border text-xs">
                                        <div class="fw-bold text-dark">Customer COD Refund Payout</div>
                                        @if (($adminCodPayout['method'] ?? '') === 'upi')
                                            <div>UPI: <code>{{ $adminCodPayout['upi_id'] ?? '' }}</code></div>
                                        @else
                                            <div>{{ $adminCodPayout['account_name'] ?? '' }} · {{ $adminCodPayout['bank_name'] ?? '' }}</div>
                                            <div>A/C: <code>{{ $adminCodPayout['account_number'] ?? '' }}</code> · IFSC: <code>{{ $adminCodPayout['ifsc'] ?? '' }}</code></div>
                                        @endif
                                    </div>
                                @endif
                            @endif
                        </div>

                        <div class="pt-2 border-top">
                            <div class="text-secondary-light text-xs text-uppercase fw-bold mb-1">
                                Billing Address
                                @if ($order->billing_same_as_shipping ?? true)
                                    <span class="badge bg-neutral-100 text-neutral-700 border ms-1" style="font-size:10px;text-transform:none;">Same as shipping</span>
                                @endif
                            </div>
                            <div class="fw-medium">{{ $order->billing_name ?: $order->shipping_name }} &middot; {{ $order->billing_phone ?: $order->shipping_phone }}</div>
                            <div class="text-secondary">
                                {{ $order->billing_address_line_1 ?: $order->shipping_address_line_1 }}
                                @if ($order->billing_address_line_1 ? $order->billing_address_line_2 : $order->shipping_address_line_2)
                                    , {{ $order->billing_address_line_1 ? $order->billing_address_line_2 : $order->shipping_address_line_2 }}
                                @endif
                                <br>
                                {{ $order->billing_city ?: $order->shipping_city }}, {{ $order->billing_state ?: $order->shipping_state }} - {{ $order->billing_postal_code ?: $order->shipping_postal_code }}<br>
                                {{ $order->billing_country ?: $order->shipping_country }}
                            </div>
                        </div>

                        <div class="pt-2 border-top">
                            <div class="text-secondary-light text-xs text-uppercase fw-bold mb-1">Shipping Address</div>
                            <div class="fw-medium">{{ $order->shipping_name }} · {{ $order->shipping_phone }}</div>
                            <div class="text-secondary">
                                {{ $order->shipping_address_line_1 }}
                                @if ($order->shipping_address_line_2)
                                    , {{ $order->shipping_address_line_2 }}
                                @endif
                                <br>
                                {{ $order->shipping_city }}, {{ $order->shipping_state }} - {{ $order->shipping_postal_code }}<br>
                                {{ $order->shipping_country }}
                            </div>
                        </div>

                        <div class="pt-2 border-top">
                            <div class="text-secondary-light text-xs text-uppercase fw-bold mb-1">Payment Txn ID:</div>
                            @if ($order->transaction_id)
                                <code class="text-primary-600 bg-primary-50 px-2 py-1 rounded border border-primary-100 fw-bold d-inline-block">{{ $order->transaction_id }}</code>
                            @else
                                <span class="text-muted">N/A</span>
                            @endif
                        </div>

                        @if ($order->coupon_code || $order->customer_gstin || $order->customer_note)
                            <div class="pt-2 border-top d-flex flex-column gap-1">
                                @if ($order->coupon_code)
                                    <div><strong>Coupon:</strong> <span class="badge bg-success-100 text-success-600">{{ $order->coupon_code }}</span></div>
                                @endif
                                @if ($order->customer_gstin)
                                    <div><strong>Customer GSTIN:</strong> {{ $order->customer_gstin }}</div>
                                @endif
                                @if ($order->customer_note)
                                    <div><strong>Customer Note:</strong> {{ $order->customer_note }}</div>
                                @endif
                            </div>
                        @endif
                    </div>
                </div>

                {{-- Manual AWB Override --}}
                <div class="card border-0 radius-12">
                    <div class="card-header bg-base border-bottom py-16 px-20">
                        <h6 class="card-title mb-0 fw-bold">Manual AWB / Courier</h6>
                    </div>
                    <div class="card-body p-20">
                        <form method="POST" action="{{ route('admin.ecommerce.orders.awb.update', $order) }}">
                            @csrf
                            @method('PUT')
                            <div class="mb-3">
                                <label class="form-label text-sm">AWB / Tracking Number</label>
                                <input type="text" name="awb_code" value="{{ old('awb_code', $order->awb_code) }}" maxlength="100" class="form-control form-control-sm" required>
                            </div>
                            <div class="mb-3">
                                <label class="form-label text-sm">Courier Name</label>
                                <input type="text" name="courier_name" value="{{ old('courier_name', $order->courier_name) }}" maxlength="100" class="form-control form-control-sm">
                            </div>
                            <button type="submit" class="btn btn-sm btn-outline-primary-600 w-100">Save AWB</button>
                        </form>
                    </div>
                </div>

                {{-- Status History Timeline --}}
                <div class="card border-0 radius-12">
                    <div class="card-header bg-base border-bottom py-16 px-20">
                        <h6 class="card-title mb-0 fw-bold">Status Timeline</h6>
                    </div>
                    <div class="card-body p-20">
                        @forelse ($order->statusHistories as $history)
                            <div class="order-timeline-item">
                                <div class="fw-bold text-sm text-dark">{{ ucfirst($history->to_status) }}</div>
                                <div class="text-xs text-secondary-light">
                                    {{ optional($history->created_at)->format('d M Y, h:i A') }} · from {{ ucfirst($history->from_status ?? 'new') }}
                                    · by {{ $history->updatedBy->name ?? 'System' }}
                                </div>
                                @if ($history->note)
                                    <div class="text-xs text-secondary mt-1">{{ $history->note }}</div>
                                @endif
                            </div>
                        @empty
                            <p class="mb-0 text-sm text-secondary-light">No status history recorded yet.</p>
                        @endforelse
                    </div>
                </div>
            </div>
        </div>
    </div>
@endsection
