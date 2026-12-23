<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Health Data - {{ $child->name }}</title>
    <style>
        @page { margin: 32px 34px 46px; }
        body { font-family: DejaVu Sans, sans-serif; font-size: 10px; line-height: 1.45; color: #1f2937; }
        h1 { font-size: 18px; color: #6b21a8; margin: 0 0 2px; }
        h2 { font-size: 13px; color: #6b21a8; margin: 20px 0 6px; padding-bottom: 3px; border-bottom: 1px solid #e9d5ff; page-break-after: avoid; }
        h3 { font-size: 10.5px; margin: 12px 0 4px; page-break-after: avoid; }
        .muted { color: #6b7280; }
        table { width: 100%; border-collapse: collapse; }
        th, td { border: 1px solid #e5e7eb; padding: 5px 7px; text-align: left; vertical-align: top; word-wrap: break-word; }
        th { background: #f9fafb; }
        tr { page-break-inside: avoid; }
        .label { width: 38%; font-weight: bold; }
        .footer { position: fixed; bottom: -28px; left: 0; right: 0; font-size: 8px; color: #6b7280; }
    </style>
</head>
<body>
    <div class="footer">Confidential: contains a child's health information. Share only with people you trust.</div>

    <h1>Child Health Data</h1>
    <div class="muted">NutriBuddy &middot; Generated on {{ now()->timezone('Asia/Kolkata')->format('d M Y, h:i A') }} IST</div>

    <h2>Profile</h2>
    <table>
        <tr><td class="label">Child</td><td>{{ $child->name }}</td></tr>
        <tr><td class="label">Date of birth</td><td>{{ $child->dob?->format('d M Y') ?? 'Not provided' }}</td></tr>
        <tr><td class="label">Sex</td><td>{{ $child->sex ? ucfirst($child->sex) : 'Not provided' }}</td></tr>
        <tr><td class="label">Parent</td><td>{{ $parent?->name }}</td></tr>
        @if ($parent?->email)<tr><td class="label">Email</td><td>{{ $parent->email }}</td></tr>@endif
        @if ($parent?->phone)<tr><td class="label">Phone</td><td>{{ $parent->phone }}</td></tr>@endif
        <tr><td class="label">Parental consent</td><td>{{ $consent ? 'Version '.$consent->consent_version.', '.$consent->consented_at?->format('d M Y') : 'No active record' }}</td></tr>
    </table>

    @forelse ($assessments as $assessment)
        <h2>Assessment, {{ $assessment['date']?->format('d M Y') }}</h2>
        @if ($assessment['details'])
            <table>
                @foreach ($assessment['details'] as $label => $value)
                    <tr><td class="label">{{ $label }}</td><td>{{ $value }}</td></tr>
                @endforeach
            </table>
        @endif

        @foreach ($assessment['sections'] as $section => $answers)
            <h3>{{ $section }}</h3>
            <table>
                @foreach ($answers as $row)
                    <tr><td class="label">{{ $row['question'] }}</td><td>{{ $row['answer'] }}</td></tr>
                @endforeach
            </table>
        @endforeach

        @if ($assessment['approved_plans']->isNotEmpty())
            <h3>Approved diet charts</h3>
            <table>
                @foreach ($assessment['approved_plans'] as $plan)
                    <tr><td class="label">Version {{ $plan->version }}, {{ $plan->created_at?->format('d M Y') }}</td><td>{{ ucfirst((string) $plan->status) }}. Meals are in the separate diet chart PDF.</td></tr>
                @endforeach
            </table>
        @endif
    @empty
        <h2>Assessments</h2>
        <p class="muted">No assessment has been filled in yet.</p>
    @endforelse

    @if ($checkIns->isNotEmpty())
        <h2>Check-ins</h2>
        <table>
            <tr><th>Date</th><th>Weight</th><th>Height</th></tr>
            @foreach ($checkIns as $checkIn)
                <tr>
                    <td>{{ $checkIn->created_at?->format('d M Y') }}</td>
                    <td>{{ $checkIn->weight_kg ? $checkIn->weight_kg.' kg' : '-' }}</td>
                    <td>{{ $checkIn->height_cm ? $checkIn->height_cm.' cm' : '-' }}</td>
                </tr>
            @endforeach
        </table>
    @endif

    @if ($subscriptions->isNotEmpty())
        <h2>Diet plan subscriptions</h2>
        <table>
            <tr><th>Plan</th><th>Status</th><th>Amount</th><th>Period</th></tr>
            @foreach ($subscriptions as $subscription)
                <tr>
                    <td>{{ $subscription->subscriptionPlan?->name ?? $subscription->model }}</td>
                    <td>{{ ucfirst((string) $subscription->status) }}</td>
                    <td>{{ (float) $subscription->amount_paid > 0 ? '₹'.number_format((float) $subscription->amount_paid, 2) : 'Free' }}</td>
                    <td>{{ $subscription->starts_at?->format('d M Y') ?? '-' }} to {{ $subscription->expires_at?->format('d M Y') ?? 'ongoing' }}</td>
                </tr>
            @endforeach
        </table>
    @endif
</body>
</html>
