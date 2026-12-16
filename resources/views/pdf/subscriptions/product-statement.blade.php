<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Subscription Statement {{ $subscription->cf_sub_reference }}</title>
    <style>
        @page { margin: 20px 24px; }
        body { font-family: DejaVu Sans, Helvetica, Arial, sans-serif; font-size: 10.5px; color: #1e293b; margin: 0; padding: 0; }
        @media screen { body { padding: 24px; } }
        h1 { font-size: 19px; margin: 0 0 4px; color: #6b21a8; }
        .muted { color: #64748b; }
        .meta { width: 100%; table-layout: fixed; border-collapse: collapse; margin: 16px 0 20px; }
        .meta td { width: 50%; vertical-align: top; padding: 10px; border: 1px solid #e2e8f0; word-wrap: break-word; overflow-wrap: break-word; }
        table.cycles { width: 100%; table-layout: fixed; border-collapse: collapse; margin-top: 10px; }
        table.cycles th, table.cycles td { border: 1px solid #cbd5e1; padding: 7px 6px; text-align: left; font-size: 9.5px; word-wrap: break-word; overflow-wrap: break-word; }
        table.cycles th { background: #f8fafc; font-size: 9px; text-transform: uppercase; }
        .num { text-align: right; }
    </style>
</head>
<body>
@php
    $companyName = \App\Models\Setting::get('company_name') ?: \App\Models\Setting::get('site_name', 'NutriBuddy');
    $companyGst = \App\Models\Setting::get('gst_number', '');
    $sellerState = \App\Models\Setting::get('store_state', 'Gujarat');
    $addr = $subscription->shipping_address ?: [];
    $totalTaxable = (float) $subscription->orders->sum('subtotal');
    $totalGst = (float) $subscription->orders->sum('tax_total');
    $totalPaid = (float) $subscription->orders->sum('grand_total');
@endphp

<h1>Subscription Statement</h1>
<div class="muted">{{ $companyName }} @if($companyGst)| GSTIN: {{ $companyGst }}@endif | Seller State: {{ $sellerState }}</div>

<table class="meta">
    <tr>
        <td>
            <strong>Subscription Reference</strong><br>
            Ref: {{ $subscription->cf_sub_reference }}<br>
            Cashfree Plan: {{ $subscription->cashfree_plan_id ?: 'N/A' }}<br>
            Status: {{ strtoupper((string) $subscription->status) }}<br>
            @if ($subscription->customer_gstin)
                Buyer GSTIN: {{ $subscription->customer_gstin }}<br>
            @endif
            Progress: {{ $subscription->cycles_completed }} / {{ $subscription->max_cycles }} Monthly Cycles
        </td>
        <td>
            <strong>Subscriber &amp; Shipping Address</strong><br>
            {{ $addr['name'] ?? $subscription->user?->name }}<br>
            {{ $addr['phone'] ?? $subscription->user?->phone }}<br>
            {{ $addr['address_line_1'] ?? '' }}<br>
            {{ $addr['city'] ?? '' }}, {{ $addr['state'] ?? '' }} {{ $addr['postal_code'] ?? '' }}
        </td>
    </tr>
</table>

<strong>Product:</strong> {{ $subscription->product?->name }} ({{ $subscription->variant?->name ?: 'Standard' }})

<table class="cycles">
    <thead>
        <tr>
            <th style="width: 10%;">Cycle</th>
            <th style="width: 13%;">Date</th>
            <th style="width: 20%;">Order #</th>
            <th style="width: 19%;">Invoice #</th>
            <th class="num" style="width: 13%;">Taxable (INR)</th>
            <th class="num" style="width: 12%;">GST (INR)</th>
            <th class="num" style="width: 13%;">Total Paid</th>
        </tr>
    </thead>
    <tbody>
        @forelse ($subscription->orders as $cycleOrder)
            <tr>
                <td>Cycle #{{ $cycleOrder->subscription_cycle ?: $loop->iteration }}</td>
                <td>{{ optional($cycleOrder->placed_at ?? $cycleOrder->created_at)->format('d M Y') }}</td>
                <td>{{ $cycleOrder->order_number }}</td>
                <td>{{ $cycleOrder->invoice_number ?: ('INV-' . $cycleOrder->order_number) }}</td>
                <td class="num">{{ number_format((float) $cycleOrder->subtotal, 2) }}</td>
                <td class="num">{{ number_format((float) $cycleOrder->tax_total, 2) }}</td>
                <td class="num"><strong>{{ number_format((float) $cycleOrder->grand_total, 2) }}</strong></td>
            </tr>
        @empty
            <tr>
                <td colspan="7">No paid billing cycles recorded yet.</td>
            </tr>
        @endforelse
    </tbody>
    @if ($subscription->orders->isNotEmpty())
        <tfoot>
            <tr>
                <th colspan="4">Total Billed Across Cycles</th>
                <th class="num">{{ number_format($totalTaxable, 2) }}</th>
                <th class="num">{{ number_format($totalGst, 2) }}</th>
                <th class="num">{{ number_format($totalPaid, 2) }}</th>
            </tr>
        </tfoot>
    @endif
</table>
</body>
</html>
