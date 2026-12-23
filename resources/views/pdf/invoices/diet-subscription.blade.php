<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    @php
        $resolvedInvoiceNo = $invoiceNumber ?? \App\Services\Ecommerce\InvoiceNumberService::formatDietSubscriptionNumber($subscription->id);
        $company = \App\Services\Ecommerce\InvoiceCompanyProfile::resolve();
        $logoBase64 = $company['logoBase64'];
        $companyName = $company['companyName'];
        $companyAddress = $company['companyAddress'];
        $companyPhone = $company['companyPhone'];
        $companyEmail = $company['companyEmail'];
        $companyWebsite = $company['companyWebsite'];
        $companyGst = $company['companyGst'];
        $companyPan = $company['companyPan'];
        $companyCin = $company['companyCin'];
        $sellerState = $company['sellerState'];

        $paymentStatus = strtolower((string) ($subscription->payment_status ?? 'pending'));
        $subStatus = strtolower((string) ($subscription->status ?? 'pending'));
        $badgeClass = match ($paymentStatus) {
            'paid' => 'status-paid',
            'free' => 'status-free',
            default => 'status-unpaid',
        };
        $planTitle = $subscription->subscriptionPlan?->name ?? $subscription->model ?? 'Diet Subscription';
        $issuedDate = ($subscription->starts_at ?? $subscription->created_at)?->format('d M Y') ?? '—';
        $validRange = $subscription->starts_at
            ? $subscription->starts_at->format('d M Y') . ' – ' . ($subscription->expires_at?->format('d M Y') ?? 'Ongoing')
            : ($subscription->expires_at?->format('d M Y') ?? 'Ongoing');
        $gst = \App\Services\Nutrition\DietGstService::breakdown($subscription, $sellerState);
        $gatewayRef = $subscription->razorpay_payment_id ?: $subscription->razorpay_order_id;
    @endphp
    <title>Subscription Receipt {{ $resolvedInvoiceNo }}</title>
    <style>
        * { box-sizing: border-box; margin: 0; padding: 0; }

        body {
            font-family: DejaVu Sans, Helvetica, Arial, sans-serif;
            color: #1f2937;
            background: #ffffff;
            padding: 28px;
            line-height: 1.45;
            font-size: 11px;
        }

        .invoice-box {
            width: 100%;
            max-width: 780px;
            margin: 0 auto;
        }

        .header-table {
            width: 100%;
            border-collapse: collapse;
            border-bottom: 2.5px solid #ec4899;
            margin-bottom: 20px;
        }

        .header-table td {
            padding: 0 0 16px 0;
            vertical-align: top;
        }

        .company-logo {
            max-height: 64px;
            max-width: 220px;
            height: auto;
            width: auto;
            display: block;
            margin-bottom: 8px;
        }

        .company-name {
            font-size: 15px;
            font-weight: bold;
            color: #111827;
            margin-bottom: 3px;
        }

        .company-meta {
            font-size: 10px;
            color: #4b5563;
            line-height: 1.5;
        }

        .legal-tags {
            margin-top: 7px;
        }

        .legal-tag {
            display: inline-block;
            background: #f3e8ff;
            color: #6b21a8;
            font-size: 9px;
            font-weight: bold;
            padding: 2px 7px;
            border-radius: 4px;
            margin-right: 5px;
            border: 1px solid #e9d5ff;
        }

        .invoice-title-block {
            text-align: right;
        }

        .inv-heading {
            font-size: 24px;
            font-weight: bold;
            color: #ec4899;
            letter-spacing: -0.4px;
            line-height: 1.05;
            margin-bottom: 3px;
        }

        .inv-sub {
            font-size: 9px;
            color: #6b7280;
            text-transform: uppercase;
            letter-spacing: 0.7px;
            margin-bottom: 8px;
        }

        .inv-meta-line {
            font-size: 10px;
            color: #374151;
            margin: 2px 0;
        }

        .inv-meta-line strong {
            color: #111827;
        }

        .status-badge {
            display: inline-block;
            margin-top: 7px;
            padding: 3px 10px;
            border-radius: 12px;
            font-size: 9px;
            font-weight: bold;
            letter-spacing: 0.4px;
            text-transform: uppercase;
        }

        .status-paid   { background: #d1fae5; color: #065f46; }
        .status-free   { background: #f3e8ff; color: #6b21a8; }
        .status-unpaid { background: #fef3c7; color: #92400e; }

        .info-grid-table {
            width: 100%;
            border-collapse: collapse;
            background: #f9fafb;
            border: 1px solid #e5e7eb;
            margin-bottom: 22px;
        }

        .info-grid-table td {
            width: 50%;
            padding: 13px 15px;
            vertical-align: top;
            border-right: 1px solid #e5e7eb;
            font-size: 10.5px;
            line-height: 1.55;
        }

        .info-grid-table td:last-child {
            border-right: none;
        }

        .col-label {
            font-size: 9px;
            text-transform: uppercase;
            letter-spacing: 0.9px;
            color: #ec4899;
            font-weight: bold;
            margin-bottom: 6px;
            display: block;
        }

        .muted { color: #6b7280; }
        .fw-bold { font-weight: bold; color: #111827; }
        .text-center { text-align: center; }
        .text-right { text-align: right; }

        .items-table {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 22px;
        }

        .items-table th {
            background: #f8fafc;
            border-top: 1.5px solid #e5e7eb;
            border-bottom: 1.5px solid #e5e7eb;
            padding: 9px 10px;
            font-size: 9.5px;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            color: #475569;
            text-align: left;
            font-weight: bold;
        }

        .items-table th.text-center { text-align: center; }
        .items-table th.text-right { text-align: right; }

        .items-table td {
            padding: 12px 10px;
            border-bottom: 1px solid #e5e7eb;
            vertical-align: top;
            font-size: 10.5px;
        }

        .item-name {
            font-weight: bold;
            color: #111827;
            margin-bottom: 2px;
        }

        .item-sub {
            font-size: 9.5px;
            color: #6b7280;
        }

        .totals-container {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 24px;
        }

        .totals-container > tbody > tr > td {
            vertical-align: top;
            padding: 0;
        }

        .note-box {
            font-size: 10px;
            color: #4b5563;
            background: #f9fafb;
            border: 1px solid #e5e7eb;
            border-radius: 6px;
            padding: 11px 13px;
            line-height: 1.5;
        }

        .totals-table {
            width: 260px;
            border-collapse: collapse;
            margin-left: auto;
        }

        .totals-table td {
            padding: 6px 0;
            font-size: 10.5px;
            border-bottom: 1px solid #f3f4f6;
        }

        .totals-table td.label-col {
            color: #4b5563;
        }

        .totals-table td.val-col {
            text-align: right;
            font-weight: bold;
            color: #111827;
        }

        .totals-table tr.grand-row td {
            padding: 10px 0;
            border-top: 2px solid #111827;
            border-bottom: 2px solid #111827;
            font-size: 13.5px;
            font-weight: bold;
            color: #7c3aed;
        }

        .totals-table tr.grand-row td.val-col {
            color: #7c3aed;
        }

        .footer {
            margin-top: 26px;
            text-align: center;
            border-top: 1px solid #e5e7eb;
            padding-top: 14px;
            font-size: 9.5px;
            color: #6b7280;
            line-height: 1.6;
        }

        .footer strong {
            color: #111827;
        }
    </style>
</head>
<body>
    <div class="invoice-box">
        <table class="header-table">
            <tr>
                <td style="width: 58%;">
                    @if($logoBase64 && extension_loaded('gd'))
                        <img class="company-logo" src="{{ $logoBase64 }}" alt="{{ $companyName }}">
                    @else
                        <div class="company-name" style="font-size: 20px; color: #ec4899; margin-bottom: 6px;">{{ $companyName }}</div>
                    @endif
                    <div class="company-name">{{ $companyName }}</div>
                    <div class="company-meta">
                        @if($companyAddress)
                            {{ $companyAddress }}<br>
                        @endif
                        @if($sellerState)
                            State: <strong>{{ $sellerState }}</strong> &nbsp;|&nbsp; Country: India<br>
                        @endif
                        @if($companyPhone)
                            Phone: <strong>{{ $companyPhone }}</strong>
                        @endif
                        @if($companyPhone && $companyEmail)
                            &nbsp;|&nbsp;
                        @endif
                        @if($companyEmail)
                            Email: <strong>{{ $companyEmail }}</strong>
                        @endif
                        @if($companyWebsite)
                            <br>Web: {{ $companyWebsite }}
                        @endif
                    </div>
                    <div class="legal-tags">
                        <span class="legal-tag">GSTIN: {{ $companyGst ?: 'Not Set' }}</span>
                        @if($companyPan)
                            <span class="legal-tag">PAN: {{ $companyPan }}</span>
                        @endif
                        @if($companyCin)
                            <span class="legal-tag">CIN: {{ $companyCin }}</span>
                        @endif
                    </div>
                </td>
                <td style="width: 42%;" class="invoice-title-block">
                    <div class="inv-heading">INVOICE</div>
                    <div class="inv-sub">Diet Chart Subscription Receipt</div>
                    <div class="inv-meta-line">Invoice #: <strong>{{ $resolvedInvoiceNo }}</strong></div>
                    <div class="inv-meta-line">Issued Date: <strong>{{ $issuedDate }}</strong></div>
                    <div class="inv-meta-line">Plan Status: <strong>{{ strtoupper($subStatus) }}</strong></div>
                    <span class="status-badge {{ $badgeClass }}">{{ strtoupper($paymentStatus) }}</span>
                </td>
            </tr>
        </table>

        <table class="info-grid-table">
            <tr>
                <td>
                    <span class="col-label">Billed To (Customer)</span>
                    <div class="fw-bold">{{ $subscription->user?->name ?? 'Customer' }}</div>
                    @if(!empty($subscription->user?->email))
                        <div class="muted">{{ $subscription->user->email }}</div>
                    @endif
                    @if(!empty($subscription->user?->phone))
                        <div class="muted">Phone: {{ $subscription->user->phone }}</div>
                    @endif
                    <div class="muted" style="margin-top: 4px;">
                        Customer GSTIN: <strong style="color: #111827;">{{ $subscription->user?->gstin ?: 'URP (Unregistered)' }}</strong>
                    </div>
                </td>
                <td>
                    <span class="col-label">Subscription Details</span>
                    <div>Child: <strong style="color: #111827;">{{ $subscription->child?->name ?: 'Pending profile' }}</strong></div>
                    <div>Plan: <strong style="color: #111827;">{{ $planTitle }}</strong></div>
                    <div>Valid Period: <strong style="color: #111827;">{{ $validRange }}</strong></div>
                    @if($gst)
                        <div>Place of Supply: <strong style="color: #111827;">{{ $gst['state'] }}</strong></div>
                    @endif
                    @if(!empty($gatewayRef))
                        <div class="muted" style="margin-top: 4px; font-size: 9.5px;">Ref: {{ $gatewayRef }}</div>
                    @endif
                </td>
            </tr>
        </table>

        <table class="items-table">
            <thead>
                <tr>
                    <th class="text-center" style="width: 6%;">#</th>
                    <th style="width: 42%;">Description</th>
                    <th style="width: 24%;">Billing Period</th>
                    <th class="text-center" style="width: 12%;">Payment</th>
                    <th class="text-right" style="width: 16%;">Amount (₹)</th>
                </tr>
            </thead>
            <tbody>
                <tr>
                    <td class="text-center muted">1</td>
                    <td>
                        <div class="item-name">{{ $planTitle }}</div>
                        <div class="item-sub">
                            Personalized Diet Chart Subscription
                            @if($subscription->child?->name)
                                for {{ $subscription->child->name }}
                            @endif
                        </div>
                    </td>
                    <td>{{ $validRange }}</td>
                    <td class="text-center fw-bold">{{ strtoupper($paymentStatus) }}</td>
                    <td class="text-right fw-bold">₹{{ number_format((float) $subscription->amount_paid, 2) }}</td>
                </tr>
            </tbody>
        </table>

        <table class="totals-container">
            <tr>
                <td style="width: 55%; padding-right: 18px;">
                    <div class="note-box">
                        <strong>Receipt Summary:</strong><br>
                        @if($subStatus === 'cancelled' && $subscription->expires_at && $subscription->expires_at->isFuture())
                            Auto-renewal is cancelled. Your paid diet chart access remains active until {{ $subscription->expires_at->format('d M Y') }}.
                        @elseif($paymentStatus === 'paid')
                            Payment received for {{ $planTitle }}. Your personalized nutrition schedule is covered for the validity period shown above.
                        @else
                            Current subscription payment status: {{ strtoupper($paymentStatus) }}.
                        @endif
                    </div>
                </td>
                <td style="width: 45%;">
                    <table class="totals-table">
                        <tr>
                            <td class="label-col">{{ $gst ? 'Taxable Value' : 'Subscription Charge' }}</td>
                            <td class="val-col">₹{{ number_format($gst ? $gst['taxable'] : (float) $subscription->amount_paid, 2) }}</td>
                        </tr>
                        @foreach ($gst['lines'] ?? [] as $taxLabel => $taxAmount)
                            <tr>
                                <td class="label-col">{{ $taxLabel }}</td>
                                <td class="val-col">₹{{ number_format($taxAmount, 2) }}</td>
                            </tr>
                        @endforeach
                        <tr>
                            <td class="label-col">Payment Status</td>
                            <td class="val-col">{{ strtoupper($paymentStatus) }}</td>
                        </tr>
                        <tr class="grand-row">
                            <td class="label-col">Total Paid</td>
                            <td class="val-col">₹{{ number_format((float) $subscription->amount_paid, 2) }}</td>
                        </tr>
                    </table>
                </td>
            </tr>
        </table>

        <div class="footer">
            <strong>Thank you for choosing {{ $companyName }}!</strong><br>
            @if($companyEmail || $companyPhone)
                Need help? Contact us{{ $companyEmail ? ' at ' . $companyEmail : '' }}{{ $companyPhone ? ' or ' . $companyPhone : '' }}.<br>
            @endif
            This is a computer-generated invoice and does not require a signature.
        </div>
    </div>
</body>
</html>
