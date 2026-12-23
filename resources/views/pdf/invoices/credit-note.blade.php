<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    @php
        $company = \App\Services\Ecommerce\InvoiceCompanyProfile::resolve();
        $isInterState = (float) $creditNote->igst > 0;
        $placeOfSupply = $order->shipping_state ?: ($order->billing_state ?: $company['sellerState']);
        $tax = (float) $creditNote->cgst + (float) $creditNote->sgst + (float) $creditNote->igst;
    @endphp
    <title>Credit Note {{ $creditNote->credit_note_number }}</title>
    <style>
        @page { margin: 32px 34px; }
        body { font-family: DejaVu Sans, sans-serif; font-size: 10.5px; line-height: 1.5; color: #1f2937; }
        h1 { font-size: 20px; margin: 0; color: #6b21a8; }
        table { width: 100%; border-collapse: collapse; }
        .plain td { vertical-align: top; padding: 0; }
        .boxed { margin-top: 16px; }
        .boxed th, .boxed td { border: 1px solid #e5e7eb; padding: 6px 8px; text-align: left; vertical-align: top; }
        .boxed th { background: #f9fafb; }
        .boxed .num, .right { text-align: right; }
        .name { font-size: 14px; font-weight: bold; }
        .foot { margin-top: 24px; color: #6b7280; font-size: 9px; }
    </style>
</head>
<body>
    <table class="plain">
        <tr>
            <td style="width: 58%;">
                @if ($company['logoBase64'])<img src="{{ $company['logoBase64'] }}" alt="" style="max-height: 56px; max-width: 200px;"><br>@endif
                <span class="name">{{ $company['companyName'] }}</span><br>
                {{ $company['companyAddress'] }}<br>
                State: {{ $company['sellerState'] }}<br>
                GSTIN: <strong>{{ $company['companyGst'] ?: 'Not Set' }}</strong>
                @if ($company['companyPan']) &nbsp;|&nbsp; PAN: <strong>{{ $company['companyPan'] }}</strong>@endif
            </td>
            <td class="right">
                <h1>CREDIT NOTE</h1>
                Credit Note #: <strong>{{ $creditNote->credit_note_number }}</strong><br>
                Date: <strong>{{ $creditNote->issued_at->format('d M Y') }}</strong><br>
                Against Invoice: <strong>{{ $creditNote->invoice_number }}</strong><br>
                Invoice Date: <strong>{{ $order->invoice_date?->format('d M Y') }}</strong><br>
                Order #: {{ $order->order_number }}
            </td>
        </tr>
    </table>

    <table class="boxed">
        <tr>
            <td style="width: 50%;">
                <strong>Issued to</strong><br>
                {{ $order->billing_name ?: $order->customer_name }}<br>
                {{ $order->billing_address_line_1 ?: $order->shipping_address_line_1 }}<br>
                {{ $order->billing_city ?: $order->shipping_city }}, {{ $order->billing_state ?: $order->shipping_state }} {{ $order->billing_postal_code ?: $order->shipping_postal_code }}<br>
                Customer GSTIN: {{ $order->customer_gstin ?: 'URP (Unregistered)' }}
            </td>
            <td>
                <strong>Reason</strong><br>{{ $creditNote->reason }}<br>
                Place of Supply: {{ $placeOfSupply }} ({{ $isInterState ? 'Inter-State' : 'Intra-State' }})
            </td>
        </tr>
    </table>

    <table class="boxed">
        <tr>
            <th>HSN</th><th class="num">GST rate</th><th class="num">Taxable value (₹)</th><th class="num">GST (₹)</th><th class="num">Total (₹)</th>
        </tr>
        @foreach ($creditNote->tax_lines ?? [] as $line)
            <tr>
                <td>{{ $line['hsn'] }}</td>
                <td class="num">{{ (float) $line['rate'] }}%</td>
                <td class="num">{{ number_format($line['taxable'], 2) }}</td>
                <td class="num">{{ number_format($line['tax'], 2) }}</td>
                <td class="num">{{ number_format($line['taxable'] + $line['tax'], 2) }}</td>
            </tr>
        @endforeach
    </table>

    <table class="boxed" style="width: 46%; margin-left: 54%;">
        <tr><td>Taxable value</td><td class="num">₹{{ number_format((float) $creditNote->taxable_value, 2) }}</td></tr>
        @if ($isInterState)
            <tr><td>IGST</td><td class="num">₹{{ number_format((float) $creditNote->igst, 2) }}</td></tr>
        @elseif ($tax > 0)
            <tr><td>CGST</td><td class="num">₹{{ number_format((float) $creditNote->cgst, 2) }}</td></tr>
            <tr><td>SGST</td><td class="num">₹{{ number_format((float) $creditNote->sgst, 2) }}</td></tr>
        @endif
        <tr><th>Total credited</th><th class="num">₹{{ number_format((float) $creditNote->amount, 2) }}</th></tr>
    </table>

    <p class="foot">This is a computer-generated credit note and does not require a signature.</p>
</body>
</html>
