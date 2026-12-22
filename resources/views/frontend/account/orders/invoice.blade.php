@extends('layouts.user-panel')
@section('title', 'Invoice Details — NutriBuddy Kids')
@section('panel-page-class', 'panel-order panel-order-invoice')

@section('panel-content')

@php
    $company = \App\Services\Ecommerce\InvoiceCompanyProfile::resolve();
    $logoUrl = $company['logoUrl'];
    $companyName = $company['companyName'];
    $companyAddress = $company['companyAddress'];
    $companyPhone = $company['companyPhone'];
    $companyEmail = $company['companyEmail'];
    $companyWebsite = $company['companyWebsite'];
    $companyGst = $company['companyGst'];
    $companyPan = $company['companyPan'];
    $companyCin = $company['companyCin'];
    $sellerState = $company['sellerState'];

    $customerState = $order->shipping_state ?: ($order->billing_state ?: 'Karnataka');
    $isIntraState = \App\Services\PricingService::isSameState($customerState, $sellerState);
    $resolvedInvoiceNo = \App\Services\Ecommerce\InvoiceNumberService::formatForDisplay($invoiceNumber ?? $order->invoice_number, (string) $order->order_number);

    $isPostDiscountTaxed = (bool) data_get($order->pricing_snapshot, 'post_discount_tax_engine', false);
    $taxSummary = [];
    foreach($order->items as $item) {
        $rate = (float) $item->tax_percent;
        $hsn = $item->item_snapshot['hsn_code'] ?? ($item->product?->hsn_code ?? '210690');
        $snapshotNetTaxable = data_get($item->item_snapshot, 'net_taxable_value');
        $taxableValue = $snapshotNetTaxable !== null
            ? (float) $snapshotNetTaxable
            : ((float) $item->unit_price * (int) $item->quantity);
        $taxAmt = (float) $item->tax_amount;

        $key = $hsn . '_' . $rate;
        if (!isset($taxSummary[$key])) {
            $taxSummary[$key] = [
                'hsn' => $hsn,
                'rate' => $rate,
                'taxable_value' => 0.0,
                'tax_amount' => 0.0,
            ];
        }
        $taxSummary[$key]['taxable_value'] += $taxableValue;
        $taxSummary[$key]['tax_amount'] += $taxAmt;
    }
    ksort($taxSummary);
    $totalTaxable = collect($taxSummary)->sum('taxable_value');
    $totalTax = collect($taxSummary)->sum('tax_amount');
@endphp

    <div class="page">
        <div class="inv-wrap fade-in">
            <div style="display:flex;align-items:center;justify-content:space-between;flex-wrap:wrap;gap:10px;margin-bottom:18px;">
                <a href="{{ route('user.orders.detail-page', $order) }}" style="display:inline-flex;align-items:center;gap:6px;padding:8px 14px;border-radius:10px;background:#fff;border:1px solid #e5e7eb;color:#374151;font-size:0.86rem;font-weight:700;text-decoration:none;">
                    &larr; Back to Order
                </a>
                <div style="display:inline-flex;align-items:center;gap:8px;flex-wrap:wrap;">
                    <a href="{{ route('user.orders.invoice-download', $order) }}?print=1" target="_blank" style="display:inline-flex;align-items:center;gap:6px;padding:9px 16px;border-radius:10px;background:#fff;border:1px solid #e5e7eb;color:#374151;font-size:0.86rem;font-weight:700;text-decoration:none;">
                        Print
                    </a>
                    <a href="{{ route('user.orders.invoice-download', $order) }}" style="display:inline-flex;align-items:center;gap:7px;padding:9px 18px;border-radius:10px;background:linear-gradient(135deg, var(--pk), var(--pu));color:#fff;font-size:0.86rem;font-weight:700;text-decoration:none;box-shadow:0 6px 16px rgba(124,58,237,0.22);">
                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" aria-hidden="true"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="7 10 12 15 17 10"/><line x1="12" y1="15" x2="12" y2="3"/></svg>
                        Download PDF
                    </a>
                </div>
            </div>
            <div class="inv-card">
                <div class="inv-card-topbar"></div>

                <div class="inv-body">
                    {{-- HEADER --}}
                    <div class="inv-header">
                        <div class="inv-company-left">
                            <div class="inv-company-logo">
                                <img src="{{ $logoUrl }}" alt="{{ $companyName }}" style="max-height: 120px; max-width: 320px; width: auto; height: auto; object-fit: contain; margin-bottom: 10px;">
                            </div>
                            <div class="inv-company-name">{{ $companyName }}</div>
                            <div class="inv-company-meta">
                                @if($companyAddress)
                                    <span>{{ $companyAddress }}</span><br>
                                @endif
                                <span>State: <strong>{{ $sellerState }}</strong> &nbsp;|&nbsp; Country: India</span><br>
                                <span style="display:inline-flex;align-items:center;gap:10px;flex-wrap:wrap;">
                                    @if($companyPhone)
                                        <span style="display:inline-flex;align-items:center;gap:4px;">
                                            <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M22 16.92v3a2 2 0 0 1-2.18 2 19.79 19.79 0 0 1-8.63-3.07 19.5 19.5 0 0 1-6-6 19.79 19.79 0 0 1-3.07-8.67A2 2 0 0 1 4.11 2h3a2 2 0 0 1 2 1.72c.127.96.361 1.903.7 2.81a2 2 0 0 1-.45 2.11L8.09 9.91a16 16 0 0 0 6 6l1.27-1.27a2 2 0 0 1 2.11-.45c.907.339 1.85.573 2.81.7A2 2 0 0 1 22 16.92z"/></svg>
                                            {{ $companyPhone }}
                                        </span>
                                    @endif
                                    @if($companyEmail)
                                        <span style="display:inline-flex;align-items:center;gap:4px;">
                                            <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M4 4h16c1.1 0 2 .9 2 2v12c0 1.1-.9 2-2 2H4c-1.1 0-2-.9-2-2V6c0-1.1.9-2 2-2z"/><polyline points="22,6 12,13 2,6"/></svg>
                                            {{ $companyEmail }}
                                        </span>
                                    @endif
                                    @if($companyWebsite)
                                        <span style="display:inline-flex;align-items:center;gap:4px;">
                                            <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><circle cx="12" cy="12" r="10"/><line x1="2" y1="12" x2="22" y2="12"/><path d="M12 2a15.3 15.3 0 0 1 4 10 15.3 15.3 0 0 1-4 10 15.3 15.3 0 0 1-4-10 15.3 15.3 0 0 1 4-10z"/></svg>
                                            {{ $companyWebsite }}
                                        </span>
                                    @endif
                                </span>
                            </div>
                            <div class="inv-legal-tags">
                                <span class="inv-legal-tag">GSTIN: {{ $companyGst ?: 'Not Set' }}</span>
                                @if($companyPan)
                                    <span class="inv-legal-tag">PAN: {{ $companyPan }}</span>
                                @endif
                                @if($companyCin)
                                    <span class="inv-legal-tag">CIN: {{ $companyCin }}</span>
                                @endif
                            </div>
                        </div>

                        <div class="inv-title-block">
                            <div class="inv-word">TAX INVOICE</div>
                            <div class="inv-num">{{ $resolvedInvoiceNo }}</div>
                            <div class="inv-date">
                                Issued: {{ optional($order->placed_at)->format('d M Y') ?? $order->created_at->format('d M Y') }}
                            </div>
                            <div style="font-size: 0.8rem; color: var(--muted); margin-bottom: 6px;">
                                Place of Supply: <strong>{{ $customerState }} ({{ $isIntraState ? 'Intra-State' : 'Inter-State' }})</strong>
                            </div>
                            <span class="inv-status-pill" style="background: {{ $order->payment_status === 'paid' ? '#d1fae5' : '#fef3c7' }}; color: {{ $order->payment_status === 'paid' ? '#065f46' : '#92400e' }}">
                                {{ strtoupper($order->payment_status) }}
                            </span>
                        </div>
                    </div>

                    {{-- INFO GRID --}}
                    <table class="inv-info-grid">
                        <tr>
                            <td>
                                <span class="col-label">Billed To</span>
                                @php
                                    $billName = $order->billing_name ?: $order->customer_name;
                                    $billPhone = $order->billing_phone ?: $order->customer_phone;
                                    $billLine1 = $order->billing_address_line_1 ?: $order->shipping_address_line_1;
                                    $billLine2 = $order->billing_address_line_1 ? $order->billing_address_line_2 : $order->shipping_address_line_2;
                                    $billCity = $order->billing_city ?: $order->shipping_city;
                                    $billState = $order->billing_state ?: ($order->shipping_state ?: $customerState);
                                    $billPostal = $order->billing_postal_code ?: $order->shipping_postal_code;
                                @endphp
                                <p><strong>{{ $billName }}</strong></p>
                                @if($billLine1)<p style="color: var(--muted); font-size: 0.85rem;">{{ $billLine1 }}</p>@endif
                                @if($billLine2)<p style="color: var(--muted); font-size: 0.85rem;">{{ $billLine2 }}</p>@endif
                                @if($billCity || $billState || $billPostal)
                                    <p style="color: var(--muted); font-size: 0.85rem;">{{ $billCity }}{{ $billCity && $billState ? ', ' : '' }}{{ $billState }} {{ $billPostal }}</p>
                                @endif
                                @if($order->customer_email)<p style="color: var(--muted); font-size: 0.85rem;">{{ $order->customer_email }}</p>@endif
                                <p style="color: var(--muted); font-size: 0.85rem;">{{ $billPhone }}</p>
                                <p style="color: var(--muted); font-size: 0.85rem;">Customer GSTIN: <strong>{{ $order->customer_gstin ?: 'URP (Unregistered)' }}</strong></p>
                            </td>
                            <td>
                                <span class="col-label">Shipped To</span>
                                <p><strong>{{ $order->shipping_name }}</strong></p>
                                <p style="color: var(--muted); font-size: 0.85rem;">{{ $order->shipping_address_line_1 }}</p>
                                @if($order->shipping_address_line_2)
                                    <p style="color: var(--muted); font-size: 0.85rem;">{{ $order->shipping_address_line_2 }}</p>
                                @endif
                                <p style="color: var(--muted); font-size: 0.85rem;">{{ $order->shipping_city }}, {{ $order->shipping_state }} {{ $order->shipping_postal_code }}</p>
                            </td>
                            <td>
                                <span class="col-label">Payment & Order</span>
                                <p>Method: <strong>{{ strtoupper($order->payment_method) }}</strong></p>
                                <p>Order ID: <strong>#{{ $order->order_number }}</strong></p>
                                @if($order->product_subscription_id)
                                    <p>AutoPay: <strong>Cycle #{{ $order->subscription_cycle ?: '?' }}{{ $order->productSubscription?->max_cycles ? ' of '.$order->productSubscription->max_cycles : '' }}</strong></p>
                                @endif
                                <p>Supply Type: <strong>{{ $isIntraState ? 'CGST + SGST (Intra-State)' : 'IGST (Inter-State)' }}</strong></p>
                                <p>Status: <strong style="color: {{ $order->payment_status === 'paid' ? '#10b981' : '#f59e0b' }}">{{ strtoupper($order->payment_status) }}</strong></p>
                            </td>
                        </tr>
                    </table>

                    {{-- ITEMS TABLE WITH HSN CODE --}}
                    <div class="inv-table-wrap">
                        <table class="inv-table">
                            <thead>
                                <tr>
                                    <th style="width: 5%;" class="c">#</th>
                                    <th style="width: 38%;">Product Description</th>
                                    <th style="width: 12%;" class="c">HSN/SAC</th>
                                    <th style="width: 8%;" class="c">Qty</th>
                                    <th style="width: 12%;" class="r">Price (₹)</th>
                                    <th style="width: 10%;" class="r">GST</th>
                                    <th style="width: 15%;" class="r">Total (₹)</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach($order->items as $idx => $item)
                                @php
                                    $vName = $item->item_snapshot['variant_name'] ?? ($item->productVariant?->name ?? null);
                                    $hsn = $item->item_snapshot['hsn_code'] ?? ($item->product?->hsn_code ?? '210690');
                                    $product = $item->product;
                                    
                                    $taxRate = (float) ($item->tax_percent ?? ($product?->taxRate?->rate ?? 0));
                                    $gstAmt = (float) ($item->tax_amount ?: (($item->unit_price * $item->quantity * $taxRate) / 100));
                                    $snapshotNetTaxable = data_get($item->item_snapshot, 'net_taxable_value');
                                    $baseLineTaxable = $snapshotNetTaxable !== null
                                        ? (float) $snapshotNetTaxable
                                        : ((float) $item->unit_price * (int) $item->quantity);
                                    $lineTotalWithFullTax = $baseLineTaxable + $gstAmt;

                                    $specs = [];
                                    if ($product) {
                                        if ($product->flavor || $product->flavour) $specs[] = 'Flavor: ' . ($product->flavor ?? $product->flavour);
                                        if ($product->pack_size) $specs[] = 'Pack: ' . $product->pack_size;
                                        if ($product->age_group) $specs[] = 'Age: ' . $product->age_group;
                                    }
                                @endphp
                                <tr>
                                    <td class="c" style="color: var(--muted); font-size: 0.85rem;">{{ $idx + 1 }}</td>
                                    <td>
                                        <div class="inv-prod-name">{{ $item->product_name }}</div>
                                        @if($vName) <div style="font-size: 0.8rem; color: var(--muted);">{{ $vName }}</div> @endif
                                        @if((float) $item->discount_amount > 0.01)
                                            <div style="font-size: 0.78rem; color: #059669; font-weight: 700;">Discount applied: -₹{{ number_format((float) $item->discount_amount, 2) }}</div>
                                        @endif
                                        @foreach($specs as $spec)
                                            <span class="inv-spec-pill">{{ $spec }}</span>
                                        @endforeach
                                    </td>
                                    <td class="c" style="font-family: monospace; font-size: 0.85rem; color: #4b5563;">
                                        {{ $hsn }}
                                    </td>
                                    <td class="c" style="font-weight: 700;">{{ $item->quantity }}</td>
                                    <td class="r">₹{{ number_format($item->unit_price, 2) }}</td>
                                    <td class="r">₹{{ number_format($gstAmt, 2) }}</td>
                                    <td class="r inv-amount">₹{{ number_format($lineTotalWithFullTax, 2) }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>

                {{-- GST TAX BREAKDOWN TABLE --}}
                <div style="margin-top: 24px; margin-bottom: 24px;">
                    <div style="font-size: 0.82rem; font-weight: 700; color: #374151; margin-bottom: 8px; text-transform: uppercase; letter-spacing: 0.5px;">
                        GST Tax Breakdown (Supplier State: {{ $sellerState }} &rarr; Place of Supply: {{ $customerState }})
                    </div>
                    <div class="inv-tax-wrap">
                    <table class="inv-tax-table">
                        <thead>
                            <tr>
                                <th style="width: 15%;">HSN/SAC</th>
                                <th style="width: 17%;">Taxable Value</th>
                                @if($isIntraState)
                                    <th style="width: 17%;">CGST Rate</th>
                                    <th style="width: 17%;">CGST Amt</th>
                                    <th style="width: 17%;">SGST Rate</th>
                                    <th style="width: 17%;">SGST Amt</th>
                                @else
                                    <th style="width: 34%;">IGST Rate</th>
                                    <th style="width: 34%;">IGST Amt</th>
                                @endif
                                <th style="width: 17%;">Total Tax</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($taxSummary as $sum)
                                <tr>
                                    <td style="font-family: monospace;">{{ $sum['hsn'] }}</td>
                                    <td>₹{{ number_format($sum['taxable_value'], 2) }}</td>
                                    @if($isIntraState)
                                        <td>{{ number_format($sum['rate'] / 2, 2) }}%</td>
                                        <td>₹{{ number_format($sum['tax_amount'] / 2, 2) }}</td>
                                        <td>{{ number_format($sum['rate'] / 2, 2) }}%</td>
                                        <td>₹{{ number_format($sum['tax_amount'] / 2, 2) }}</td>
                                    @else
                                        <td>{{ number_format($sum['rate'], 2) }}%</td>
                                        <td>₹{{ number_format($sum['tax_amount'], 2) }}</td>
                                    @endif
                                    <td style="font-weight: 700;">₹{{ number_format($sum['tax_amount'], 2) }}</td>
                                </tr>
                            @endforeach
                            <tr class="total-row">
                                <td>Total</td>
                                <td>₹{{ number_format($totalTaxable, 2) }}</td>
                                @if($isIntraState)
                                    <td>-</td>
                                    <td>₹{{ number_format($totalTax / 2, 2) }}</td>
                                    <td>-</td>
                                    <td>₹{{ number_format($totalTax / 2, 2) }}</td>
                                @else
                                    <td>-</td>
                                    <td>₹{{ number_format($totalTax, 2) }}</td>
                                @endif
                                <td>₹{{ number_format($totalTax, 2) }}</td>
                            </tr>
                        </tbody>
                    </table>
                    </div>
                </div>

                {{-- TOTALS --}}
                <div style="text-align: right; margin-top: 24px;">
                    <div class="inv-totals-box">
                        @php
                            $displayCouponDiscount = (float) $order->discount_total;
                            $displayCoinDiscount = (float) $order->coin_discount;
                            $displayOnlineSwitchDiscount = (float) data_get($order->pricing_snapshot, 'online_switch_discount', 0);
                            $totalSavedInvoice = $displayCouponDiscount + $displayCoinDiscount + $displayOnlineSwitchDiscount;
                            $grossDisplay = (float) data_get($order->pricing_snapshot, 'display_subtotal', (float) $order->subtotal);
                        @endphp

                        @if($isPostDiscountTaxed)
                            @if($totalSavedInvoice > 0.01)
                                <div class="inv-total-line">
                                    <span>Items Total (Pre-Discount)</span>
                                    <strong>₹{{ number_format($grossDisplay, 2) }}</strong>
                                </div>
                                @if($displayCouponDiscount > 0.01)
                                    <div class="inv-total-line" style="color: #ef4444; background: #fff5f5;">
                                        <span>Coupon Discount {{ $order->coupon_code ? '(' . $order->coupon_code . ')' : '' }}</span>
                                        <strong>- ₹{{ number_format($displayCouponDiscount, 2) }}</strong>
                                    </div>
                                @endif
                                @if($displayCoinDiscount > 0.01)
                                    <div class="inv-total-line" style="color: #f97316; background: #fffaf0;">
                                        <span>NB Coins Discount{{ (int) $order->coins_redeemed > 0 ? ' (' . number_format((int) $order->coins_redeemed) . ' coins)' : '' }}</span>
                                        <strong>- ₹{{ number_format($displayCoinDiscount, 2) }}</strong>
                                    </div>
                                @endif
                                @if($displayOnlineSwitchDiscount > 0.01)
                                    <div class="inv-total-line" style="color: #16a34a; background: #f0fdf4;">
                                        <span>Online Payment Discount</span>
                                        <strong>- ₹{{ number_format($displayOnlineSwitchDiscount, 2) }}</strong>
                                    </div>
                                @endif
                            @endif
                            <div class="inv-total-line">
                                <span>{{ $totalSavedInvoice > 0.01 ? 'Taxable Value (After Discounts)' : 'Taxable Subtotal' }}</span>
                                <strong>₹{{ number_format((float) $totalTaxable, 2) }}</strong>
                            </div>
                        @else
                            <div class="inv-total-line">
                                <span>Taxable Subtotal</span>
                                <strong>₹{{ number_format((float) $order->subtotal, 2) }}</strong>
                            </div>

                            @if($displayCouponDiscount > 0.01)
                                <div class="inv-total-line" style="color: #ef4444; background: #fff5f5;">
                                    <span>Coupon Discount {{ $order->coupon_code ? '(' . $order->coupon_code . ')' : '' }}</span>
                                    <strong>- ₹{{ number_format($displayCouponDiscount, 2) }}</strong>
                                </div>
                            @endif

                            @if($displayCoinDiscount > 0.01)
                                <div class="inv-total-line" style="color: #f97316; background: #fffaf0;">
                                    <span>NB Coins Discount{{ (int) $order->coins_redeemed > 0 ? ' (' . number_format((int) $order->coins_redeemed) . ' coins)' : '' }}</span>
                                    <strong>- ₹{{ number_format($displayCoinDiscount, 2) }}</strong>
                                </div>
                            @endif
                        @endif

                        @if($isIntraState)
                            <div class="inv-total-line">
                                <span>CGST (Central Tax)</span>
                                <strong>₹{{ number_format($totalTax / 2, 2) }}</strong>
                            </div>
                            <div class="inv-total-line">
                                <span>SGST (State Tax)</span>
                                <strong>₹{{ number_format($totalTax / 2, 2) }}</strong>
                            </div>
                        @else
                            <div class="inv-total-line">
                                <span>IGST (Integrated Tax)</span>
                                <strong>₹{{ number_format($totalTax, 2) }}</strong>
                            </div>
                        @endif

                        @php
                            $invoiceCodFee = (float) data_get($order->pricing_snapshot, 'cod_fee', 0);
                            $invoiceCodFeeTax = (float) data_get($order->pricing_snapshot, 'cod_fee_tax', 0);
                            $invoiceRoundOff = (float) data_get($order->pricing_snapshot, 'round_off', 0);
                        @endphp

                        @if((float) $order->shipping_total > 0.01 || $invoiceCodFee <= 0.01)
                            <div class="inv-total-line">
                                <span>Shipping</span>
                                <strong>{{ (float) $order->shipping_total > 0.01 ? '₹' . number_format((float) $order->shipping_total, 2) : 'FREE' }}</strong>
                            </div>
                        @endif

                        @if($invoiceCodFee > 0.01)
                            <div class="inv-total-line">
                                <span>COD Fee</span>
                                <strong>₹{{ number_format($invoiceCodFee, 2) }}</strong>
                            </div>
                            @if($invoiceCodFeeTax > 0.01)
                                <div class="inv-total-line">
                                    <span>GST included in COD Fee</span>
                                    <strong>₹{{ number_format($invoiceCodFeeTax, 2) }}</strong>
                                </div>
                            @endif
                        @endif
                        @if(!$isPostDiscountTaxed && (float) data_get($order->pricing_snapshot, 'online_switch_discount', 0) > 0.01)
                            <div class="inv-total-line">
                                <span>Online Payment Discount</span>
                                <strong>- ₹{{ number_format((float) data_get($order->pricing_snapshot, 'online_switch_discount', 0), 2) }}</strong>
                            </div>
                        @endif
                        @if(abs($invoiceRoundOff) >= 0.005)
                            <div class="inv-total-line">
                                <span>Round-off</span>
                                <strong>{{ $invoiceRoundOff > 0 ? '+' : '-' }} ₹{{ number_format(abs($invoiceRoundOff), 2) }}</strong>
                            </div>
                        @endif
                        <div class="inv-total-line grand-tot">
                            <span>Grand Total</span>
                            <strong>₹{{ number_format((float) $order->grand_total, 2) }}</strong>
                        </div>
                    </div>
                </div>

                    {{-- FOOTER --}}
                    <div style="text-align: center; margin-top: 40px; padding-top: 30px; border-top: 1px solid #eee; font-size: 0.8rem; color: var(--muted); line-height: 1.8;">
                        <div style="font-weight: 800; color: var(--dk); font-size: 0.9rem; margin-bottom: 5px;">{{ $companyName }}</div>
                        @php
                            $footerLegals = array_filter([
                                $companyGst ? 'GSTIN: ' . $companyGst : null,
                                $companyPan ? 'PAN: ' . $companyPan : null,
                                $companyCin ? 'CIN: ' . $companyCin : null,
                            ]);
                            $footerContacts = array_filter([
                                $companyEmail ?: null,
                                $companyPhone ?: null,
                                $companyWebsite ?: null,
                            ]);
                        @endphp
                        @if(!empty($footerContacts))
                            <div>{{ implode(' · ', $footerContacts) }}</div>
                        @endif
                        @if(!empty($footerLegals))
                            <div style="margin-top: 6px;">
                                {{ implode(' · ', $footerLegals) }}
                            </div>
                        @endif
                        <div style="margin-top: 10px; font-size: 0.7rem;">This is a computer-generated tax invoice and does not require a physical signature.</div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    @push('scripts')
        <script>
            function toggleSidebar() {
                document.getElementById('sidebar').classList.toggle('open');
                document.getElementById('overlay').classList.toggle('show');
            }
        </script>
    @endpush
@endsection
