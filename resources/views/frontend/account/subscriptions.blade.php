@extends('layouts.user-panel')
@section('title', 'Subscription — NutriBuddy Kids')
@section('panel-page-class', 'panel-subscription')

@push('styles')
<style>
    .panel-subscription .sub-manage-meta {
        display: flex;
        align-items: center;
        flex-wrap: wrap;
        gap: 8px;
        margin-bottom: 8px;
    }

    .panel-subscription .sub-status-pill {
        display: inline-flex;
        align-items: center;
        gap: 5px;
        padding: 4px 11px;
        border-radius: 999px;
        font-size: 0.74rem;
        font-weight: 800;
        background: #ecfdf5;
        color: #065f46;
        border: 1px solid #a7f3d0;
    }

    .panel-subscription .sub-status-pill.is-paused {
        background: #fef3c7;
        color: #92400e;
        border-color: #fde68a;
    }

    .panel-subscription .sub-renew-pill {
        display: inline-flex;
        align-items: center;
        gap: 5px;
        padding: 4px 11px;
        border-radius: 999px;
        font-size: 0.74rem;
        font-weight: 800;
        background: #fdf2f8;
        color: #9d174d;
        border: 1px solid #fbcfe8;
    }

    .panel-subscription .sub-manage-actions {
        display: flex;
        align-items: center;
        gap: 10px;
        flex-wrap: wrap;
    }

    .panel-subscription .sub-pause-btn {
        padding: 10px 18px;
        border-radius: 11px;
        border: 2px solid #fcd34d;
        background: #fffbeb;
        color: #b45309;
        font-size: 0.82rem;
        font-weight: 800;
        cursor: pointer;
        transition: 0.2s;
        font-family: "Plus Jakarta Sans", sans-serif;
        white-space: nowrap;
    }

    .panel-subscription .sub-pause-btn:hover {
        background: #fef3c7;
    }

    .panel-subscription .sub-resume-btn {
        padding: 10px 18px;
        border-radius: 11px;
        border: 2px solid #6ee7b7;
        background: #ecfdf5;
        color: #047857;
        font-size: 0.82rem;
        font-weight: 800;
        cursor: pointer;
        transition: 0.2s;
        font-family: "Plus Jakarta Sans", sans-serif;
        white-space: nowrap;
    }

    .panel-subscription .sub-resume-btn:hover {
        background: #d1fae5;
    }

    .panel-subscription .sub-upi-note {
        font-size: 0.78rem;
        font-weight: 800;
        color: #92400e;
        background: #fef3c7;
        border: 1px solid #fde68a;
        padding: 8px 12px;
        border-radius: 10px;
    }

    .panel-subscription .history-pagination {
        display: flex;
        justify-content: space-between;
        align-items: center;
        gap: 10px;
        flex-wrap: wrap;
        padding: 14px 22px;
        border-top: 1.5px solid var(--border);
    }

    .panel-subscription .pag-info {
        color: var(--muted);
        font-size: 0.78rem;
        font-weight: 600;
    }

    .panel-subscription .pag-btns {
        display: inline-flex;
        align-items: center;
        gap: 8px;
        flex-wrap: wrap;
    }

    .panel-subscription .pag-btn {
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

    .panel-subscription .pag-btn.active {
        background: var(--pkl);
        border-color: var(--pk);
        color: var(--pkd);
    }

    .panel-subscription .pag-btn.is-disabled {
        opacity: 0.45;
        cursor: not-allowed;
    }

    @media (max-width: 640px) {
        .panel-subscription .sub-manage-actions {
            width: 100%;
        }

        .panel-subscription .sub-pause-btn,
        .panel-subscription .sub-resume-btn,
        .panel-subscription .sub-upi-note {
            width: 100%;
            text-align: center;
        }

        .panel-subscription .history-pagination {
            padding: 12px 14px;
            justify-content: space-between;
            align-items: center;
        }

        .panel-subscription .pag-btn {
            width: 32px;
            height: 32px;
        }
    }
</style>
@endpush

@section('panel-content')
        <div class="page">

            {{-- Rule 5: pending questionnaire banners --}}
            @if (!empty($pendingQuestionnaires) && $pendingQuestionnaires->isNotEmpty())
                @foreach ($pendingQuestionnaires as $pq)
                <div class="season-alert" style="background:var(--pul,#fef3c7);border-left:4px solid var(--pk,#f59e0b);margin-bottom:1rem;">
                    <div class="alert-icon">📋</div>
                    <div>
                        <div class="alert-title">Complete your questionnaire — {{ $pq['subscription']->subscriptionPlan?->name ?? 'Paid' }} Plan</div>
                        <div class="alert-body">
                            Your payment for {{ $pq['subscription']->child?->name }} was successful!
                            Answer a few more questions to unlock the personalised diet chart.
                            <a href="{{ $pq['url'] }}" class="fw-bold ms-2">Continue →</a>
                        </div>
                    </div>
                </div>
                @endforeach
            @endif


            @php
                $manageableSubs = $subscriptions->filter(fn ($s) => in_array($s->status, ['active', 'paused'], true))->values();
                $gatewayStatuses = $gatewayStatuses ?? [];
                $activeSub = $manageableSubs->first();
            @endphp

            @php
                $children = $children ?? collect();
                $plans = $plans ?? \App\Models\SubscriptionPlan::where('is_active', true)->get()->sortBy(fn ($p) => [\App\Support\PlanAccess::rank($p->slug), (float) $p->monthly_price, $p->id])->values();
                $defaultPlanFeatures = [
                    'basic' => ['12 Questions analyzed', '7-day personalized diet chart', 'Child nutrition profile'],
                    'plus' => ['21 Questions (cumulative)', 'Everything in Basic, plus:', 'Lifestyle tracking', 'Actual eating habits'],
                    'pro' => ['29 Questions (cumulative)', 'Everything in Plus, plus:', 'Health goals & clinical screening', 'Gut & deficiency screening'],
                    'premium' => ['37 Questions (cumulative)', 'Everything in Pro, plus:', 'Medical history & labs', 'Puberty & monthly tracking'],
                ];
                $tierMeta = [
                    'basic' => ['icon' => '🥉', 'bg' => 'var(--skl)', 'tagline' => 'Essential 7-day nutrition chart'],
                    'plus' => ['icon' => '🥈', 'bg' => 'var(--pkl)', 'tagline' => 'Most popular for growing kids'],
                    'pro' => ['icon' => '🥇', 'bg' => 'var(--pul)', 'tagline' => 'Clinical & deficiency focus'],
                    'premium' => ['icon' => '🏆', 'bg' => 'var(--yel)', 'tagline' => 'Complete health & lab care'],
                ];
                $childActivePlans = [];
                foreach ($manageableSubs as $ms) {
                    $cid = $ms->child_id;
                    if (! $cid) continue;
                    $msSlug = strtolower((string) ($ms->subscriptionPlan?->slug ?: $ms->model));
                    $msRank = \App\Support\PlanAccess::rank($msSlug);
                    $msName = $ms->subscriptionPlan?->name ?: ucfirst($msSlug);
                    if (! isset($childActivePlans[$cid]) || $msRank > $childActivePlans[$cid]['rank']) {
                        $childActivePlans[$cid] = ['slug' => $msSlug, 'rank' => $msRank, 'name' => $msName];
                    }
                }
                $requestedChildId = $selectedChildId ?? null;
                if ($requestedChildId === 'new') {
                    $initialChildTarget = 'new';
                } elseif ($requestedChildId && $children->contains('id', $requestedChildId)) {
                    $initialChildTarget = (string) $requestedChildId;
                } else {
                    $unsubscribedChild = $children->first(fn ($c) => ! isset($childActivePlans[$c->id]));
                    $initialChildTarget = $unsubscribedChild
                        ? (string) $unsubscribedChild->id
                        : ($children->isNotEmpty() ? (string) $children->first()->id : 'new');
                }
                $initialActiveInfo = $initialChildTarget !== 'new' ? ($childActivePlans[(int) $initialChildTarget] ?? null) : null;
                $initialActiveSlug = $initialActiveInfo['slug'] ?? '';
                $initialActiveRank = (int) ($initialActiveInfo['rank'] ?? 0);
                $initialActiveName = $initialActiveInfo['name'] ?? '';
            @endphp

            @if ($children->isNotEmpty())
                <div class="child-target-bar" id="childTargetBar">
                    <span class="child-target-label">Select child:</span>
                    @foreach ($children as $chOpt)
                        @php $chInfo = $childActivePlans[$chOpt->id] ?? null; @endphp
                        <button type="button"
                                class="child-target-pill {{ (string) $initialChildTarget === (string) $chOpt->id ? 'active' : '' }}"
                                data-child-target="{{ $chOpt->id }}"
                                data-active-slug="{{ $chInfo['slug'] ?? '' }}"
                                data-active-rank="{{ $chInfo['rank'] ?? 0 }}"
                                data-active-name="{{ $chInfo['name'] ?? '' }}"
                                onclick="selectChildTarget(this)">
                            {{ $chOpt->name }}
                            <span class="child-plan-mini">({{ $chInfo ? $chInfo['name'] : 'No Plan' }})</span>
                        </button>
                    @endforeach
                    <button type="button"
                            class="child-target-pill is-new {{ $initialChildTarget === 'new' ? 'active' : '' }}"
                            data-child-target="new"
                            data-active-slug=""
                            data-active-rank="0"
                            data-active-name=""
                            onclick="selectChildTarget(this)">
                        + New Child
                    </button>
                </div>
            @endif

            <!-- BILLING TOGGLE -->
            <div class="billing-toggle">
                <div class="cycle-switch" role="group" aria-label="Billing cycle">
                    <button type="button" class="cycle-btn active" data-cycle="monthly" onclick="switchBilling('monthly', this)">Monthly</button>
                    <button type="button" class="cycle-btn" data-cycle="quarterly" onclick="switchBilling('quarterly', this)">Quarterly</button>
                    <button type="button" class="cycle-btn" data-cycle="annually" onclick="switchBilling('annually', this)">Annually</button>
                </div>
            </div>

            <!-- PLANS GRID (synced with main website Diet Chart plans) -->
            <div class="plans-grid">
                @forelse ($plans as $plan)
                    @php
                        $slug = strtolower((string) $plan->slug);
                        $planRank = \App\Support\PlanAccess::rank($slug);
                        $meta = $tierMeta[$slug] ?? ['icon' => '🥗', 'bg' => 'var(--skl)', 'tagline' => 'Personalized child diet chart'];
                        $isCurrent = $initialActiveSlug !== '' && $initialActiveSlug === $slug;
                        $isIncluded = ! $isCurrent && $initialActiveRank > 0 && $planRank > 0 && $planRank <= $initialActiveRank;
                        $isPopular = $slug === 'plus' && ! $isCurrent && ! $isIncluded;
                        $rawFeatures = is_array($plan->features) && count($plan->features) > 0
                            ? $plan->features
                            : ($defaultPlanFeatures[$slug] ?? []);
                        $monthlyPrice = (float) ($plan->monthly_price ?? $plan->price ?? 0);
                        $quarterlyPrice = $plan->quarterly_price !== null ? (float) $plan->quarterly_price : null;
                        $annualPrice = $plan->annual_price !== null ? (float) $plan->annual_price : null;
                    @endphp
                    <div class="plan-card {{ $isPopular ? 'popular' : '' }} {{ $isCurrent ? 'current-active' : '' }}"
                         data-plan-slug="{{ $plan->slug }}"
                         data-plan-name="{{ $plan->name }}"
                         data-plan-rank="{{ $planRank }}"
                         data-monthly="{{ $monthlyPrice }}"
                         data-quarterly="{{ $quarterlyPrice ?? '' }}"
                         data-annually="{{ $annualPrice ?? '' }}">
                        <div class="current-tag" data-current-tag style="{{ $isCurrent ? '' : 'display:none;' }}">✓ Current</div>
                        <div class="popular-tag" data-popular-tag style="{{ $isPopular ? '' : 'display:none;' }}">⭐ Popular</div>
                        <div class="plan-icon" style="background:{{ $meta['bg'] }}">{{ $meta['icon'] }}</div>
                        <div class="plan-name">{{ $plan->name }}</div>
                        <div class="plan-tagline">{{ $meta['tagline'] }}</div>
                        <div class="plan-price">
                            <span class="currency" data-plan-currency>{{ $monthlyPrice > 0 ? '₹' : '' }}</span>
                            <span class="amount" data-plan-amount>{{ $monthlyPrice > 0 ? number_format($monthlyPrice, 0) : 'Free' }}</span>
                            <span class="period" data-plan-period>{{ $monthlyPrice > 0 ? '/month' : '' }}</span>
                        </div>
                        <div class="plan-yearly-note" data-plan-note></div>
                        <div class="plan-divider"></div>
                        <div class="feature-list" style="flex:1;">
                            @foreach ($rawFeatures as $feat)
                                @php $featText = is_array($feat) ? ($feat['name'] ?? $feat['title'] ?? '') : (string) $feat; @endphp
                                @if (trim($featText) !== '')
                                    <div class="feature-item">
                                        <div class="fi-dot" style="background:var(--mnl);color:#059669">✓</div> {{ $featText }}
                                    </div>
                                @endif
                            @endforeach
                        </div>
                        @if ($isCurrent)
                            <button type="button" class="plan-btn ghost" data-plan-cta disabled>✓ Active Plan</button>
                        @elseif ($isIncluded)
                            <button type="button" class="plan-btn ghost" data-plan-cta disabled>✓ Included in {{ $initialActiveName }}</button>
                        @else
                            <button type="button"
                                    class="plan-btn {{ ($slug === 'plus' || $slug === 'premium') ? 'solid' : 'outline' }}"
                                    data-plan-cta
                                    onclick="startDietPlanFlow('{{ $plan->slug }}')">
                                {{ $initialActiveRank > 0 ? 'Upgrade to ' . $plan->name : 'Start ' . $plan->name }}
                            </button>
                        @endif
                    </div>
                @empty
                    <div style="grid-column: 1 / -1; text-align:center; padding: 28px; color: var(--muted);">
                        Diet chart plans are currently unavailable.
                    </div>
                @endforelse
            </div>

            <!-- BILLING HISTORY -->
            <div class="history-section">
                <div class="history-head">
                    <div class="h-icon">🧾</div>
                    <h3>Billing History</h3>
                </div>
                <div style="overflow-x:auto">
                    <table class="history-table">
                        <thead>
                            <tr>
                                <th>Invoice</th>
                                <th>Plan</th>
                                <th>Date</th>
                                <th>Amount</th>
                                <th>Status</th>
                                <th>Action</th>
                            </tr>
                        </thead>
                        <tbody>
                            @php $historyRows = $billingHistory ?? $subscriptions; @endphp
                            @forelse ($historyRows as $histSub)
                                @php
                                    $invoiceNo = \App\Services\Ecommerce\InvoiceNumberService::formatDietSubscriptionNumber($histSub->id);
                                    $histPlanName = $histSub->subscriptionPlan?->name ?? ucfirst((string) ($histSub->model ?: 'Diet Plan'));
                                    $histDate = ($histSub->starts_at ?? $histSub->created_at)?->format('M d, Y') ?? '—';
                                    $isFreePlan = $histSub->payment_status === 'free' || (float) $histSub->amount_paid <= 0;
                                    $hasDownloadableInvoice = in_array($histSub->payment_status, ['paid', 'free'], true);
                                    if ($histSub->status === 'cancelled' || $histSub->payment_status === 'failed') {
                                        $chipClass = 's-failed';
                                        $chipLabel = $histSub->status === 'cancelled' ? '✖ Cancelled' : '✖ Failed';
                                    } elseif ($histSub->status === 'paused') {
                                        $chipClass = 's-pending';
                                        $chipLabel = '⏸ Paused';
                                    } elseif ($hasDownloadableInvoice && $histSub->status === 'active') {
                                        $chipClass = 's-paid';
                                        $chipLabel = $isFreePlan ? '✓ Free' : '✓ Paid';
                                    } elseif ($histSub->status === 'expired') {
                                        $chipClass = 's-pending';
                                        $chipLabel = 'Expired';
                                    } else {
                                        $chipClass = 's-pending';
                                        $chipLabel = ucfirst((string) ($histSub->payment_status ?: $histSub->status ?: 'Pending'));
                                    }
                                @endphp
                                <tr>
                                    <td style="font-weight:700">#{{ $invoiceNo }}</td>
                                    <td>
                                        {{ $histPlanName }}
                                        @if ($histSub->child)
                                            <div style="font-size:0.74rem; color:var(--muted);">{{ $histSub->child->name }}</div>
                                        @endif
                                    </td>
                                    <td style="color:var(--muted)">{{ $histDate }}</td>
                                    <td style="font-weight:700">{{ $isFreePlan ? 'Free' : '₹' . number_format((float) $histSub->amount_paid, 0) }}</td>
                                    <td><span class="status-chip {{ $chipClass }}">{{ $chipLabel }}</span></td>
                                    <td>
                                        @if ($hasDownloadableInvoice)
                                            <a class="inv-btn" href="{{ route('diet-subscriptions.invoice-download', $histSub->id) }}">Download</a>
                                        @else
                                            <span style="color:var(--muted); font-size:0.75rem;">—</span>
                                        @endif
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="6" style="text-align:center; color:var(--muted); padding:24px;">
                                        No diet chart billing history yet.
                                    </td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
                @if(isset($billingHistory) && method_exists($billingHistory, 'hasPages') && $billingHistory->hasPages())
                    <div class="history-pagination">
                        <span class="pag-info">
                            Showing {{ $billingHistory->firstItem() }} to {{ $billingHistory->lastItem() }} of {{ $billingHistory->total() }} entries
                        </span>
                        <div class="pag-btns">
                            @if ($billingHistory->onFirstPage())
                                <span class="pag-btn is-disabled">‹</span>
                            @else
                                <a href="{{ $billingHistory->previousPageUrl() }}" class="pag-btn">‹</a>
                            @endif

                            @php
                                $start = max($billingHistory->currentPage() - 2, 1);
                                $end = min($start + 4, $billingHistory->lastPage());
                                if ($end - $start < 4) {
                                    $start = max($end - 4, 1);
                                }
                            @endphp

                            @for ($i = $start; $i <= $end; $i++)
                                @if ($i == $billingHistory->currentPage())
                                    <span class="pag-btn active">{{ $i }}</span>
                                @else
                                    <a href="{{ $billingHistory->url($i) }}" class="pag-btn">{{ $i }}</a>
                                @endif
                            @endfor

                            @if ($billingHistory->hasMorePages())
                                <a href="{{ $billingHistory->nextPageUrl() }}" class="pag-btn">›</a>
                            @else
                                <span class="pag-btn is-disabled">›</span>
                            @endif
                        </div>
                    </div>
                @endif
            </div>

            @foreach ($manageableSubs as $subItem)
                @php
                    $gwStatus = strtoupper(str_replace(' ', '_', (string) ($gatewayStatuses[$subItem->razorpay_order_id] ?? '')));
                    $isCustomerUpiPaused = $subItem->status === 'paused' && $gwStatus === 'CUSTOMER_PAUSED';
                    $isFreeBasicPlan = strtolower((string) ($subItem->subscriptionPlan?->slug ?? $subItem->model ?? '')) === 'basic'
                        && (float) $subItem->amount_paid <= 0
                        && ! str_starts_with((string) $subItem->razorpay_order_id, 'sub_');
                    $showZoneInitially = $children->isEmpty()
                        ? $loop->first
                        : ((string) ($subItem->child_id ?? '') === (string) $initialChildTarget);
                    $planLabel = $subItem->subscriptionPlan?->name ?? 'Diet Plan';
                    $priceLabel = (float) $subItem->amount_paid > 0
                        ? '₹' . number_format((float) $subItem->amount_paid, 0) . '/cycle'
                        : 'Free';
                    if ($isCustomerUpiPaused) {
                        $statusBadgeText = '⏸️ Paused via UPI App';
                        $renewText = '⏸️ Paused in UPI App (Valid till ' . ($subItem->expires_at ? $subItem->expires_at->format('M d, Y') : 'N/A') . ')';
                    } elseif ($subItem->status === 'paused') {
                        $statusBadgeText = '⏸️ Paused Plan';
                        $renewText = '⏸️ AutoPay Paused (Valid till ' . ($subItem->expires_at ? $subItem->expires_at->format('M d, Y') : 'N/A') . ')';
                    } elseif ($subItem->expires_at) {
                        $statusBadgeText = '⚡ Active Plan';
                        $renewText = '🔄 Renews on ' . $subItem->expires_at->format('M d, Y');
                    } else {
                        $statusBadgeText = '⚡ Active Plan';
                        $renewText = '🔄 Active';
                    }
                @endphp
                <!-- MANAGE / CANCEL ZONE -->
                <div class="cancel-zone"
                     data-manage-sub="{{ $subItem->id }}"
                     data-sub-child-id="{{ $subItem->child_id ?? '' }}"
                     style="{{ $showZoneInitially ? '' : 'display:none;' }}">
                    <div class="cancel-head">
                        <div class="c-icon">⚙️</div>
                        <h3>
                            Manage Subscription — {{ $planLabel }}
                            @if($subItem->child)
                                ({{ $subItem->child->name }})
                            @endif
                        </h3>
                    </div>
                    <div class="cancel-body">
                        <div class="cancel-info">
                            <div class="sub-manage-meta">
                                <span class="sub-status-pill {{ $subItem->status === 'paused' ? 'is-paused' : '' }}">
                                    {{ $statusBadgeText }} · {{ $priceLabel }}
                                </span>
                                <span class="sub-renew-pill">
                                    {{ $renewText }}
                                </span>
                            </div>
                            <p>Cancelling <strong>{{ $planLabel }}</strong>@if($subItem->child) ({{ $subItem->child->name }})@endif will stop AutoPay recurring charges immediately. You will retain full access until <strong>{{ $subItem->expires_at ? $subItem->expires_at->format('M d, Y') : 'the end of your billing cycle' }}</strong>.</p>
                        </div>
                        <div class="sub-manage-actions">
                            @if ($subItem->status === 'active' && ! $isFreeBasicPlan)
                                <button type="button" class="sub-pause-btn" onclick="handleSubAction('pause', {{ $subItem->id }})">
                                    ⏸️ Pause Plan
                                </button>
                            @elseif ($subItem->status === 'paused')
                                @if ($isCustomerUpiPaused)
                                    <span class="sub-upi-note">Resume inside your UPI app</span>
                                @else
                                    <button type="button" class="sub-resume-btn" onclick="handleSubAction('resume', {{ $subItem->id }})">
                                        ▶️ Resume Plan
                                    </button>
                                @endif
                            @endif
                            <button type="button" class="cancel-btn" onclick="handleSubAction('cancel', {{ $subItem->id }})">Cancel Subscription</button>
                        </div>
                    </div>
                </div>
            @endforeach

        </div><!-- /page -->
    </div><!-- /main -->

    @push('scripts')
        <script>
            let activeBillingCycle = 'monthly';
            const cycleSuffix = {
                monthly: '/month',
                quarterly: '/quarter',
                annually: '/year'
            };

            function switchBilling(cycle, btn) {
                activeBillingCycle = cycle || 'monthly';
                document.querySelectorAll('.cycle-btn').forEach(b => b.classList.remove('active'));
                if (btn) btn.classList.add('active');

                document.querySelectorAll('.plan-card[data-plan-slug]').forEach(card => {
                    const raw = card.dataset[activeBillingCycle];
                    const currencyEl = card.querySelector('[data-plan-currency]');
                    const amountEl = card.querySelector('[data-plan-amount]');
                    const periodEl = card.querySelector('[data-plan-period]');
                    const noteEl = card.querySelector('[data-plan-note]');
                    const priceNum = raw !== '' && raw !== undefined ? parseFloat(raw) : null;

                    if (priceNum === null || Number.isNaN(priceNum)) {
                        if (currencyEl) currencyEl.textContent = '';
                        if (amountEl) amountEl.textContent = 'N/A';
                        if (periodEl) periodEl.textContent = '';
                        if (noteEl) noteEl.textContent = '';
                    } else if (priceNum <= 0) {
                        if (currencyEl) currencyEl.textContent = '';
                        if (amountEl) amountEl.textContent = 'Free';
                        if (periodEl) periodEl.textContent = '';
                        if (noteEl) noteEl.textContent = '';
                    } else {
                        if (currencyEl) currencyEl.textContent = '₹';
                        if (amountEl) amountEl.textContent = Math.round(priceNum).toLocaleString('en-IN');
                        if (periodEl) periodEl.textContent = cycleSuffix[activeBillingCycle] || '/cycle';
                        if (noteEl) noteEl.textContent = '';
                    }
                });
            }

            let selectedChildTarget = @json($initialChildTarget ?? 'new');
            let selectedChildActiveSlug = @json($initialActiveSlug ?? '');
            let selectedChildActiveRank = @json($initialActiveRank ?? 0);
            let selectedChildActiveName = @json($initialActiveName ?? '');

            function selectChildTarget(btn) {
                document.querySelectorAll('.child-target-pill').forEach(p => p.classList.remove('active'));
                if (btn) btn.classList.add('active');

                selectedChildTarget = btn?.dataset.childTarget || 'new';
                selectedChildActiveSlug = (btn?.dataset.activeSlug || '').toLowerCase();
                selectedChildActiveRank = parseInt(btn?.dataset.activeRank || '0', 10) || 0;
                selectedChildActiveName = btn?.dataset.activeName || '';

                document.querySelectorAll('.plan-card[data-plan-slug]').forEach(card => {
                    const slug = (card.dataset.planSlug || '').toLowerCase();
                    const name = card.dataset.planName || slug;
                    const rank = parseInt(card.dataset.planRank || '0', 10) || 0;
                    const isCurrent = selectedChildActiveSlug !== '' && selectedChildActiveSlug === slug;
                    const isIncluded = !isCurrent && selectedChildActiveRank > 0 && rank > 0 && rank <= selectedChildActiveRank;
                    const isPopular = slug === 'plus' && !isCurrent && !isIncluded;

                    card.classList.toggle('current-active', isCurrent);
                    card.classList.toggle('popular', isPopular);

                    const curTag = card.querySelector('[data-current-tag]');
                    const popTag = card.querySelector('[data-popular-tag]');
                    if (curTag) curTag.style.display = isCurrent ? '' : 'none';
                    if (popTag) popTag.style.display = isPopular ? '' : 'none';

                    const cta = card.querySelector('[data-plan-cta]');
                    if (!cta) return;

                    if (isCurrent) {
                        cta.className = 'plan-btn ghost';
                        cta.disabled = true;
                        cta.removeAttribute('onclick');
                        cta.textContent = '✓ Active Plan';
                    } else if (isIncluded) {
                        cta.className = 'plan-btn ghost';
                        cta.disabled = true;
                        cta.removeAttribute('onclick');
                        cta.textContent = '✓ Included in ' + (selectedChildActiveName || 'Current Plan');
                    } else {
                        cta.className = 'plan-btn ' + ((slug === 'plus' || slug === 'premium') ? 'solid' : 'outline');
                        cta.disabled = false;
                        cta.onclick = () => startDietPlanFlow(card.dataset.planSlug);
                        cta.textContent = (selectedChildActiveRank > 0 ? 'Upgrade to ' : 'Start ') + name;
                    }
                });

                const hasChildButtons = document.querySelectorAll('.child-target-pill[data-child-target]:not([data-child-target="new"])').length > 0;
                document.querySelectorAll('.cancel-zone[data-manage-sub]').forEach(zone => {
                    const zoneChildId = zone.dataset.subChildId || '';
                    const matches = hasChildButtons
                        ? (selectedChildTarget !== 'new' && zoneChildId === String(selectedChildTarget))
                        : true;
                    zone.style.display = matches ? '' : 'none';
                });
            }

            function startDietPlanFlow(planSlug) {
                let raw = `plan=${planSlug}&cycle=${activeBillingCycle}`;
                if (selectedChildTarget === 'new') {
                    raw += '&new_child=1';
                } else if (selectedChildTarget) {
                    raw += `&child_id=${encodeURIComponent(selectedChildTarget)}`;
                }
                const payload = btoa(raw);
                const targetUrl = `{{ route('frontend.nutrition.questionnaire') }}?payload=${encodeURIComponent(payload)}`;

                if (selectedChildTarget && selectedChildTarget !== 'new' && selectedChildActiveRank > 0 && selectedChildActiveSlug !== 'basic') {
                    const card = document.querySelector(`.plan-card[data-plan-slug="${planSlug}"]`);
                    const newPlanName = card?.dataset.planName || planSlug;
                    const curPlanName = selectedChildActiveName || 'Current Plan';
                    const msg = `Upgrading from ${curPlanName} to ${newPlanName} will immediately cancel your existing ${curPlanName} subscription and AutoPay once the new payment succeeds (no refund or carry-over for remaining days). Continue?`;

                    if (typeof nbConfirm === 'function') {
                        nbConfirm(msg, () => {
                            window.location.href = targetUrl;
                        }, {
                            title: 'Confirm Plan Upgrade',
                            tone: 'primary',
                            okText: 'Continue to Upgrade',
                        });
                    } else if (window.confirm(msg)) {
                        window.location.href = targetUrl;
                    }
                    return;
                }

                window.location.href = targetUrl;
            }

            /* Subscriptions Actions (Pause, Resume, Cancel) */
            function handleSubAction(action, subId) {
                const actionLabels = {
                    pause: 'pause your subscription? Your AutoPay recurring charge will be paused.',
                    resume: 'resume your subscription? AutoPay recurring charges will be reactivated.',
                    cancel: 'cancel your subscription immediately? Your AutoPay recurring mandate will be cancelled permanently and diet plan access will stop.'
                };
                const modalTitles = {
                    pause: 'Pause Subscription?',
                    resume: 'Resume Subscription?',
                    cancel: 'Cancel Subscription?'
                };

                nbConfirm('Are you sure you want to ' + (actionLabels[action] || action + ' this subscription?'), async () => {
                    try {
                        const response = await fetch('/api/subscriptions/' + action, {
                            method: 'POST',
                            headers: {
                                'Content-Type': 'application/json',
                                'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content || '{{ csrf_token() }}'
                            },
                            body: JSON.stringify({ subscription_id: subId })
                        });
                        const data = await response.json();
                        if (data.success) {
                            if (typeof nbToast === 'function') {
                                nbToast(data.message, 'success');
                            } else {
                                showToast(data.message);
                            }
                            setTimeout(() => window.location.reload(), 1200);
                        } else {
                            if (typeof nbToast === 'function') {
                                nbToast(data.message || 'Operation failed', 'error');
                            } else {
                                showToast(data.message || 'Operation failed');
                            }
                        }
                    } catch (err) {
                        console.error(err);
                        if (typeof nbToast === 'function') {
                            nbToast('An unexpected error occurred.', 'error');
                        } else {
                            showToast('An unexpected error occurred.');
                        }
                    }
                }, {
                    title: modalTitles[action] || 'Confirm Action',
                    tone: action === 'cancel' ? 'danger' : 'primary',
                    okText: action === 'cancel' ? 'Yes, Cancel' : 'Confirm'
                });
            }

            /* Toast */
            function showToast(msg) {
                const t = document.getElementById('toast');
                if (t) {
                    document.getElementById('toastMsg').textContent = msg;
                    t.classList.add('show');
                    setTimeout(() => t.classList.remove('show'), 3000);
                } else if (typeof nbToast === 'function') {
                    nbToast(msg, 'info');
                } else if (typeof nbAlert === 'function') {
                    nbAlert(msg, { title: 'Notice', type: 'info' });
                }
            }
        </script>
    @endpush
@endsection
