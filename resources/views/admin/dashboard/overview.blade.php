@extends('layouts.admin')

@php
    $title = 'Nutribuddy Admin Analytics';
    $subTitle = 'Performance Dashboard';

    $period = (int) ($filters['period'] ?? 7);
    $preset = $filters['preset'] ?? ((bool) ($filters['is_custom_range'] ?? false) ? 'custom' : (string) $period);
    $isAllTime = $preset === 'all';
    $compare = $filters['compare'] ?? 'previous';
    $isCustomRange = (bool) ($filters['is_custom_range'] ?? false);

    $chartPayload = [
        'labels' => $revenueChart['labels'] ?? [],
        'revenue' => $revenueChart['revenue'] ?? [],
        'orders' => $revenueChart['orders'] ?? [],
        'aov' => $revenueChart['aov'] ?? [],
        'subscriptions' => $revenueChart['subscriptions'] ?? [],
        'zones' => $zoneSales ?? [],
    ];

    $formatDelta = function ($value) {
        $value = (float) $value;
        $arrow = $value >= 0 ? 'ri-arrow-up-line' : 'ri-arrow-down-line';
        $class = $value >= 0 ? 'text-success-main bg-success-focus' : 'text-danger-main bg-danger-focus';
        return ['value' => abs($value), 'arrow' => $arrow, 'class' => $class];
    };

    $salesDelta = $formatDelta($deltas['sales'] ?? 0);
    $ordersDelta = $formatDelta($deltas['orders'] ?? 0);
    $aovDelta = $formatDelta($deltas['average_order_value'] ?? 0);
    $subscriptionDelta = $formatDelta($deltas['subscriptions'] ?? 0);

    $topProducts = collect($topSellingProducts ?? [])->take(5);
    $zoneColors = ['#2f5d3a', '#d6a32e', '#c1452b', '#3a6e8f'];
    $commercial = $commercial ?? [];
    $needsAttention = $needsAttention ?? ['counts' => [], 'total_issues' => 0, 'items' => []];
    $retention = $retention ?? ['counts' => [], 'items' => []];
    $adminUser = auth('admin')->user();
    $canViewCustomers = $adminUser?->canAny(['view customers', 'manage customers']) ?? false;

    $script = '<script>window.nbAdminDashboard = ' . json_encode($chartPayload) . ';</script>';
    $script .= <<<'SCRIPT'
<script>
document.addEventListener('DOMContentLoaded', function () {
  const data = window.nbAdminDashboard || {};
  const labels = data.labels || [];
  const revenue = data.revenue || [];
  const orders = data.orders || [];
  const aov = data.aov || [];
  const zones = data.zones || [];

  function money(value) {
    return '₹' + Number(value || 0).toLocaleString('en-IN', { maximumFractionDigits: 0 });
  }

  function renderSpark(selector, series, color) {
    const el = document.querySelector(selector);
    if (!el || typeof ApexCharts === 'undefined') return;
    new ApexCharts(el, {
      series: [{ data: series.length ? series : [0] }],
      chart: { type: 'line', height: 48, sparkline: { enabled: true }, animations: { enabled: true } },
      colors: [color],
      stroke: { curve: 'smooth', width: 2 },
      tooltip: { enabled: false }
    }).render();
  }

  const trendEl = document.querySelector('#trendChart');
  let trendChart = null;
  const metricSeries = {
    revenue: { name: 'Revenue', data: revenue, color: '#2f5d3a', formatter: money },
    orders: { name: 'Orders', data: orders, color: '#3a6e8f', formatter: value => Number(value || 0).toLocaleString('en-IN') },
    aov: { name: 'AOV', data: aov, color: '#d6a32e', formatter: money }
  };

  function renderTrend(metric) {
    if (!trendEl || typeof ApexCharts === 'undefined') return;
    const cfg = metricSeries[metric] || metricSeries.revenue;
    const options = {
      series: [{ name: cfg.name, data: cfg.data }],
      chart: { type: metric === 'orders' ? 'bar' : 'area', height: 310, toolbar: { show: false }, zoom: { enabled: false } },
      colors: [cfg.color],
      dataLabels: { enabled: false },
      stroke: { curve: 'smooth', width: 3 },
      fill: { type: 'gradient', gradient: { opacityFrom: .28, opacityTo: .04 } },
      grid: { borderColor: '#eef1e9', strokeDashArray: 3 },
      plotOptions: { bar: { borderRadius: 6, columnWidth: '42%' } },
      xaxis: { categories: labels, labels: { style: { fontSize: '11px' } } },
      yaxis: { labels: { formatter: cfg.formatter } },
      tooltip: { y: { formatter: cfg.formatter } }
    };

    if (trendChart) {
      trendChart.updateOptions(options, true, true);
      return;
    }

    trendChart = new ApexCharts(trendEl, options);
    trendChart.render();
  }

  const zoneEl = document.querySelector('#zoneDoughnut');
  if (zoneEl && typeof ApexCharts !== 'undefined') {
    const zonePercents = zones.map(item => Number(item.percent || 0));
    new ApexCharts(zoneEl, {
      series: zonePercents.some(Boolean) ? zonePercents : [0, 0, 0, 0],
      chart: { type: 'donut', height: 250 },
      labels: zones.map(item => item.zone),
      colors: ['#2f5d3a', '#d6a32e', '#c1452b', '#3a6e8f'],
      legend: { show: false },
      dataLabels: { enabled: false },
      stroke: { width: 0 },
      plotOptions: { pie: { donut: { size: '68%' } } },
      tooltip: { y: { formatter: value => Number(value || 0).toFixed(1) + '%' } }
    }).render();
  }

  document.querySelectorAll('[data-dashboard-metric]').forEach(button => {
    button.addEventListener('click', function () {
      document.querySelectorAll('[data-dashboard-metric]').forEach(btn => btn.classList.remove('active'));
      this.classList.add('active');
      renderTrend(this.dataset.dashboardMetric);
    });
  });

  renderSpark('#sparkRevenue', revenue, '#2f5d3a');
  renderSpark('#sparkOrders', orders, '#3a6e8f');
  renderSpark('#sparkAov', aov, '#d6a32e');
  renderSpark('#sparkSubscriptions', data.subscriptions || [0], '#c1452b');
  renderTrend('revenue');
});
</script>
SCRIPT;
@endphp

@section('content')
    <style>
        .nb-dashboard .card { border: 1px solid #eef1e9; border-radius: 14px; box-shadow: 0 6px 20px rgba(18, 26, 21, .035); }
        .nb-dashboard .nb-filter-bar { align-items: center; background: #fff; border: 1px solid #eef1e9; border-radius: 14px; display: flex; flex-wrap: wrap; gap: 12px; padding: 12px 16px; }
        .nb-dashboard .nb-seg { background: #f6f8f3; border: 1px solid #e6ecdf; border-radius: 10px; display: inline-flex; gap: 4px; padding: 4px; }
        .nb-dashboard .nb-seg a, .nb-dashboard .nb-seg button { border: 0; border-radius: 8px; color: #5f6a61; display: inline-flex; font-size: 12px; font-weight: 800; min-height: 34px; min-width: 48px; padding: 8px 12px; text-decoration: none; }
        .nb-dashboard .nb-seg .active { background: #fff; box-shadow: 0 5px 18px rgba(18, 26, 21, .08); color: #2f5d3a; }
        .nb-dashboard .nb-kpi-accent { border-radius: 14px 14px 0 0; height: 4px; left: 0; position: absolute; right: 0; top: 0; }
        .nb-dashboard .nb-kpi-card { min-height: 142px; overflow: hidden; position: relative; }
        .nb-dashboard .nb-kpi-spark { flex-shrink: 0; height: 44px; width: 88px; }
        .nb-dashboard .nb-date-input { flex: 0 0 auto; max-width: 162px; min-width: 140px; width: auto !important; }
        .nb-dashboard .nb-compare-select { flex: 0 0 auto; min-width: 132px; width: auto !important; }
        .nb-dashboard .nb-mini-grid { display: grid; gap: 16px; grid-template-columns: repeat(5, minmax(0, 1fr)); }
        .nb-dashboard .nb-mini-card { background: #fff; border: 1px solid #eef1e9; border-radius: 14px; box-shadow: 0 6px 20px rgba(18, 26, 21, .035); display: flex; flex-direction: column; height: 100%; justify-content: space-between; padding: 16px 18px; transition: border-color .16s ease, transform .16s ease; }
        .nb-dashboard .nb-mini-card:hover { border-color: #d6e2d0; transform: translateY(-1px); }
        .nb-dashboard .nb-mini-label { color: #67766c; font-size: 11px; font-weight: 800; letter-spacing: .04em; text-transform: uppercase; }
        .nb-dashboard .nb-mini-value { color: #16221b; font-size: 22px; font-weight: 800; letter-spacing: -.01em; line-height: 1.2; }
        .nb-dashboard .nb-mini-sub { color: #738278; font-size: 12px; line-height: 1.35; }
        .nb-dashboard .nb-pill-bar { background: #f6f8f3; border: 1px solid #e6ecdf; border-radius: 12px; display: flex; flex-wrap: wrap; gap: 6px; padding: 6px; }
        .nb-dashboard .nb-pill-btn { align-items: center; background: transparent; border: 0; border-radius: 8px; color: #536157; display: inline-flex; font-size: 12px; font-weight: 700; gap: 6px; padding: 6px 10px; transition: all .15s ease; }
        .nb-dashboard .nb-pill-btn:hover { background: rgba(255, 255, 255, .65); color: #1f3d28; }
        .nb-dashboard .nb-pill-btn.active { background: #fff; box-shadow: 0 3px 12px rgba(18, 26, 21, .08); color: #2f5d3a; }
        .nb-dashboard .nb-pill-count { border-radius: 999px; font-size: 11px; font-weight: 800; line-height: 1; padding: 3px 7px; }
        .nb-dashboard .nb-queue-list { max-height: 295px; min-height: 190px; overflow-y: auto; padding-right: 2px; }
        .nb-dashboard .nb-queue-row { align-items: center; border-bottom: 1px solid #f1f4ee; border-radius: 10px; display: flex; gap: 12px; justify-content: space-between; padding: 10px 12px; transition: background-color .14s ease; }
        .nb-dashboard .nb-queue-row:hover { background: #f8faf6; }
        .nb-dashboard .nb-queue-row:last-child { border-bottom: 0; }
        .nb-dashboard .nb-empty-box { align-items: center; background: #fafcf8; border: 1px dashed #dfe6d9; border-radius: 12px; color: #6c7b71; display: flex; flex-direction: column; gap: 6px; justify-content: center; min-height: 180px; padding: 24px; text-align: center; }
        .nb-dashboard .nb-chart-box { min-height: 310px; }
        .nb-dashboard .nb-zone-swatch { border-radius: 3px; display: inline-block; height: 10px; margin-right: 8px; width: 10px; }
        .nb-dashboard .nb-product-icon { align-items: center; background: linear-gradient(135deg, #e8f3e5, #fff4d8); border-radius: 10px; color: #2f5d3a; display: inline-flex; font-size: 12px; font-weight: 900; height: 42px; justify-content: center; width: 42px; }
        .nb-dashboard .nb-activity { border-left: 2px solid #e6ecdf; padding-left: 12px; }
        .nb-dashboard .nb-activity.is-done { border-left-color: #2f5d3a; }
        .nb-dashboard .nb-muted { color: #718076; }
        @media (max-width: 1399.98px) {
            .nb-dashboard .nb-mini-grid { grid-template-columns: repeat(3, minmax(0, 1fr)); }
        }
        @media (max-width: 767.98px) {
            .nb-dashboard .nb-mini-grid { grid-template-columns: 1fr; }
            .nb-dashboard .nb-date-input,
            .nb-dashboard .nb-compare-select { max-width: none; width: 100% !important; }
        }
    </style>

    <div class="nb-dashboard">
        <form method="GET" action="{{ request()->url() }}" class="nb-filter-bar mb-24">
            <span class="text-sm fw-bold nb-muted">Period</span>
            <div class="nb-seg">
                @foreach (['7' => '7D', '30' => '30D', '90' => '90D', '365' => '12M', 'all' => 'All'] as $value => $label)
                    <a href="{{ request()->fullUrlWithQuery(['period' => $value, 'compare' => $compare, 'start_date' => null, 'end_date' => null]) }}"
                       class="{{ !$isCustomRange && (string) $preset === (string) $value ? 'active' : '' }}">{{ $label }}</a>
                @endforeach
            </div>

            <div class="d-flex flex-wrap align-items-center gap-2 ms-lg-2">
                <label class="text-sm fw-bold nb-muted mb-0" for="start_date">Date range</label>
                <input type="date" name="start_date" id="start_date" class="form-control form-control-sm nb-date-input" value="{{ $filters['start_date'] }}">
                <span class="text-xs nb-muted">to</span>
                <input type="date" name="end_date" id="end_date" class="form-control form-control-sm nb-date-input" value="{{ $filters['end_date'] }}">
                <select name="compare" class="form-select form-select-sm nb-compare-select" aria-label="Compare against">
                    <option value="previous" @selected($compare === 'previous')>vs Prev Period</option>
                    <option value="last_year" @selected($compare === 'last_year')>vs Last Year</option>
                </select>
            </div>

            <div class="ms-auto d-flex flex-wrap align-items-center gap-2">
                <span class="text-xs nb-muted">{{ \Carbon\Carbon::parse($filters['start_date'])->format('d M Y') }} - {{ \Carbon\Carbon::parse($filters['end_date'])->format('d M Y') }}</span>
                <button type="submit" class="btn btn-primary-600 btn-sm d-inline-flex align-items-center gap-1">
                    <iconify-icon icon="solar:calendar-search-bold"></iconify-icon>
                    Apply
                </button>
                <a href="{{ route('admin.dashboard.export', request()->query()) }}" id="nbDashboardExport" class="btn btn-outline-secondary btn-sm d-inline-flex align-items-center gap-1">
                    <iconify-icon icon="solar:download-minimalistic-bold"></iconify-icon>
                    Export
                </a>
            </div>
        </form>

        @if (($stats['orders_in_period'] ?? 0) === 0 && ($stats['total_orders'] ?? 0) > 0 && !$isAllTime)
            <div class="alert alert-info d-flex flex-wrap align-items-center justify-content-between gap-2 radius-12 mb-24 py-12 px-16 border-0 bg-info-focus text-info-main">
                <div class="text-sm fw-medium">
                    No active orders placed between <strong>{{ \Carbon\Carbon::parse($filters['start_date'])->format('d M Y') }}</strong> and <strong>{{ \Carbon\Carbon::parse($filters['end_date'])->format('d M Y') }}</strong>.
                    You have <strong>{{ number_format($stats['total_orders']) }}</strong> valid orders and <strong>₹{{ number_format($stats['total_sales'], 0) }}</strong> net collected revenue all-time.
                </div>
                <a href="{{ request()->fullUrlWithQuery(['period' => 'all', 'start_date' => null, 'end_date' => null]) }}" class="btn btn-sm btn-primary-600 flex-shrink-0">
                    View All Time
                </a>
            </div>
        @endif

        <div class="row gy-4">
            <div class="col-xxl-3 col-sm-6">
                <div class="card nb-kpi-card h-100">
                    <div class="nb-kpi-accent bg-success-main"></div>
                    <div class="card-body p-20 d-flex flex-column justify-content-between gap-2">
                        <div>
                            <p class="text-sm nb-muted fw-bold mb-6">Revenue</p>
                            <h5 id="kpiRevenue" class="mb-0 fw-bold">₹{{ number_format($stats['sales_in_period'], 0) }}</h5>
                        </div>
                        @php
                            $salesAbs = (float) ($abs_deltas['sales'] ?? 0);
                            $salesPrev = (float) ($previous['sales'] ?? 0);
                        @endphp
                        <div class="d-flex align-items-end justify-content-between gap-2">
                            <div class="d-flex flex-wrap align-items-center gap-2 min-w-0">
                                @if ($isAllTime)
                                    <span class="text-xs nb-muted">Net collected · {{ number_format($stats['collected_orders_in_period'] ?? 0) }} orders</span>
                                @else
                                    <span class="badge {{ $salesDelta['class'] }} rounded-pill fw-bold">
                                        <i class="{{ $salesDelta['arrow'] }}"></i>
                                        {{ $salesAbs >= 0 ? '+' : '-' }}₹{{ number_format(abs($salesAbs), 0) }} ({{ number_format($salesDelta['value'], 1) }}%)
                                    </span>
                                    <span class="text-xs nb-muted">vs ₹{{ number_format($salesPrev, 0) }} prev</span>
                                @endif
                            </div>
                            <div class="nb-kpi-spark" id="sparkRevenue"></div>
                        </div>
                    </div>
                </div>
            </div>

            <div class="col-xxl-3 col-sm-6">
                <div class="card nb-kpi-card h-100">
                    <div class="nb-kpi-accent bg-info-main"></div>
                    <div class="card-body p-20 d-flex flex-column justify-content-between gap-2">
                        <div>
                            <p class="text-sm nb-muted fw-bold mb-6">Orders</p>
                            <h5 id="kpiOrders" class="mb-0 fw-bold">{{ number_format($stats['orders_in_period']) }}</h5>
                        </div>
                        @php
                            $ordersAbs = (int) ($abs_deltas['orders'] ?? 0);
                            $ordersPrev = (int) ($previous['orders'] ?? 0);
                        @endphp
                        <div class="d-flex align-items-end justify-content-between gap-2">
                            <div class="d-flex flex-wrap align-items-center gap-2 min-w-0">
                                @if ($isAllTime)
                                    <span class="text-xs nb-muted">{{ number_format($stats['collected_orders_in_period'] ?? 0) }} collected</span>
                                @else
                                    <span class="badge {{ $ordersDelta['class'] }} rounded-pill fw-bold">
                                        <i class="{{ $ordersDelta['arrow'] }}"></i>
                                        {{ $ordersAbs >= 0 ? '+' : '-' }}{{ number_format(abs($ordersAbs)) }} ({{ number_format($ordersDelta['value'], 1) }}%)
                                    </span>
                                    <span class="text-xs nb-muted">vs {{ number_format($ordersPrev) }} prev</span>
                                @endif
                            </div>
                            <div class="nb-kpi-spark" id="sparkOrders"></div>
                        </div>
                    </div>
                </div>
            </div>

            <div class="col-xxl-3 col-sm-6">
                <div class="card nb-kpi-card h-100">
                    <div class="nb-kpi-accent bg-warning-main"></div>
                    <div class="card-body p-20 d-flex flex-column justify-content-between gap-2">
                        <div>
                            <p class="text-sm nb-muted fw-bold mb-6">Avg. Order Value</p>
                            <h5 id="kpiAov" class="mb-0 fw-bold">₹{{ number_format($stats['average_order_value'], 0) }}</h5>
                        </div>
                        @php
                            $aovAbs = (float) ($abs_deltas['average_order_value'] ?? 0);
                            $aovPrev = (float) ($previous['average_order_value'] ?? 0);
                        @endphp
                        <div class="d-flex align-items-end justify-content-between gap-2">
                            <div class="d-flex flex-wrap align-items-center gap-2 min-w-0">
                                @if ($isAllTime)
                                    <span class="text-xs nb-muted">Per collected order</span>
                                @else
                                    <span class="badge {{ $aovDelta['class'] }} rounded-pill fw-bold">
                                        <i class="{{ $aovDelta['arrow'] }}"></i>
                                        {{ $aovAbs >= 0 ? '+' : '-' }}₹{{ number_format(abs($aovAbs), 0) }} ({{ number_format($aovDelta['value'], 1) }}%)
                                    </span>
                                    <span class="text-xs nb-muted">vs ₹{{ number_format($aovPrev, 0) }} prev</span>
                                @endif
                            </div>
                            <div class="nb-kpi-spark" id="sparkAov"></div>
                        </div>
                    </div>
                </div>
            </div>

            <div class="col-xxl-3 col-sm-6">
                <div class="card nb-kpi-card h-100">
                    <div class="nb-kpi-accent bg-danger-main"></div>
                    <div class="card-body p-20 d-flex flex-column justify-content-between gap-2">
                        <div>
                            <p class="text-sm nb-muted fw-bold mb-6">Active Subscriptions</p>
                            <h5 id="kpiSubscriptions" class="mb-0 fw-bold">{{ number_format($stats['active_subscriptions']) }}</h5>
                        </div>
                        @php
                            $subAbs = (int) ($abs_deltas['subscriptions'] ?? 0);
                        @endphp
                        <div class="d-flex align-items-end justify-content-between gap-2">
                            <div class="d-flex flex-wrap align-items-center gap-2 min-w-0">
                                @if (!$isAllTime)
                                    <span class="badge {{ $subscriptionDelta['class'] }} rounded-pill fw-bold">
                                        <i class="{{ $subscriptionDelta['arrow'] }}"></i>
                                        {{ $subAbs >= 0 ? '+' : '-' }}{{ number_format(abs($subAbs)) }} ({{ number_format($subscriptionDelta['value'], 1) }}%)
                                    </span>
                                @endif
                                <span class="text-xs nb-muted">
                                    {{ number_format($stats['active_product_subscriptions'] ?? 0) }} Product · {{ number_format($stats['active_diet_subscriptions'] ?? 0) }} Diet
                                </span>
                            </div>
                            <div class="nb-kpi-spark" id="sparkSubscriptions"></div>
                        </div>
                    </div>
                </div>
            </div>

            {{-- Commercial, Conversion, RTO, Repeat & Stock Health Strip --}}
            <div class="col-12">
                <div class="nb-mini-grid">
                    @php
                        $splitOrderTotal = (int) ($commercial['prepaid_orders'] ?? 0) + (int) ($commercial['cod_orders'] ?? 0);
                    @endphp
                    <div class="nb-mini-card">
                        <div class="d-flex justify-content-between align-items-center gap-2 mb-8">
                            <span class="nb-mini-label">Prepaid vs COD Split</span>
                            <span class="badge bg-success-focus text-success-main rounded-pill">{{ number_format($commercial['prepaid_order_pct'] ?? 0, 0) }}% Prepaid</span>
                        </div>
                        <div class="progress mb-10" style="height: 8px; border-radius: 999px; background: {{ $splitOrderTotal > 0 ? '#fde68a' : '#eef1e9' }};">
                            <div class="progress-bar bg-success" role="progressbar" style="width: {{ min(100, (float) ($commercial['prepaid_order_pct'] ?? 0)) }}%"></div>
                        </div>
                        <div class="d-flex justify-content-between gap-2 nb-mini-sub fw-semibold">
                            <span class="text-success-main">Prepaid {{ number_format($commercial['prepaid_orders'] ?? 0) }} · ₹{{ number_format($commercial['prepaid_revenue'] ?? 0, 0) }}</span>
                            <span class="text-warning-main text-end">COD {{ number_format($commercial['cod_orders'] ?? 0) }} · ₹{{ number_format($commercial['cod_revenue'] ?? 0, 0) }}</span>
                        </div>
                    </div>

                    <div class="nb-mini-card">
                        <div class="d-flex justify-content-between align-items-center gap-2 mb-8">
                            <span class="nb-mini-label">RTO Rate</span>
                            <span class="badge {{ ($commercial['rto_rate'] ?? 0) > 10 ? 'bg-danger-focus text-danger-main' : 'bg-light text-secondary' }} rounded-pill">
                                {{ number_format($commercial['rto_orders'] ?? 0) }} / {{ number_format($commercial['dispatched_orders'] ?? 0) }}
                            </span>
                        </div>
                        <div class="nb-mini-value mb-6 {{ ($commercial['rto_rate'] ?? 0) > 10 ? 'text-danger-main' : '' }}">
                            {{ number_format($commercial['rto_rate'] ?? 0, 1) }}%
                        </div>
                        <div class="nb-mini-sub">RTO &amp; returned out of shipped orders</div>
                    </div>

                    <div class="nb-mini-card">
                        <div class="d-flex justify-content-between align-items-center gap-2 mb-8">
                            <span class="nb-mini-label">Repeat Customer %</span>
                            <span class="badge bg-primary-50 text-primary-600 rounded-pill">
                                {{ number_format($commercial['repeat_customers'] ?? 0) }} / {{ number_format($commercial['active_customers'] ?? 0) }}
                            </span>
                        </div>
                        <div class="nb-mini-value mb-6 text-primary-600">
                            {{ number_format($commercial['repeat_customer_rate'] ?? 0, 1) }}%
                        </div>
                        <div class="nb-mini-sub">Customers with 2+ active orders</div>
                    </div>

                    <div class="nb-mini-card">
                        <div class="d-flex justify-content-between align-items-center gap-2 mb-8">
                            <span class="nb-mini-label">Conversion &amp; Carts</span>
                            <span class="badge bg-info-focus text-info-main rounded-pill">
                                {{ ($commercial['conversion_basis'] ?? 'cart_checkout') === 'sessions' ? 'Sessions' : 'Carts' }}
                            </span>
                        </div>
                        <div class="d-flex align-items-baseline justify-content-between gap-2 mb-6">
                            <span class="nb-mini-value text-info-main">{{ number_format($commercial['conversion_rate'] ?? 0, 2) }}%</span>
                            <span class="badge bg-warning-focus text-warning-main">{{ number_format($commercial['abandoned_carts_count'] ?? 0) }} abandoned</span>
                        </div>
                        <div class="nb-mini-sub">
                            ₹{{ number_format($commercial['abandoned_carts_value'] ?? 0, 0) }} idle carts · {{ number_format($commercial['storefront_sessions'] ?? 0) }} visits
                        </div>
                    </div>

                    <a href="{{ route('admin.ecommerce.inventory.index') }}" class="text-decoration-none">
                        <div class="nb-mini-card {{ ($commercial['low_stock_count'] ?? 0) > 0 ? 'border-warning' : '' }}">
                            <div class="d-flex justify-content-between align-items-center gap-2 mb-8">
                                <span class="nb-mini-label">Low Stock Warning</span>
                                <span class="badge {{ ($commercial['low_stock_count'] ?? 0) > 0 ? 'bg-danger-focus text-danger-main' : 'bg-success-focus text-success-main' }} rounded-pill">
                                    {{ ($commercial['low_stock_count'] ?? 0) > 0 ? 'Action' : 'Healthy' }}
                                </span>
                            </div>
                            <div class="nb-mini-value mb-6 {{ ($commercial['low_stock_count'] ?? 0) > 0 ? 'text-danger-main' : 'text-success-main' }}">
                                {{ number_format($commercial['low_stock_count'] ?? 0) }} SKUs
                            </div>
                            <div class="nb-mini-sub">{{ number_format($commercial['out_of_stock_count'] ?? 0) }} out of stock · per-product alert</div>
                        </div>
                    </a>
                </div>
            </div>

            {{-- Needs Immediate Attention --}}
            <div class="col-xl-7">
                <div class="card h-100">
                    <div class="card-body p-24 d-flex flex-column">
                        <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-14">
                            <div>
                                <h6 class="mb-1 fw-bold d-flex align-items-center gap-2">
                                    Needs Immediate Attention
                                    <span class="badge {{ ($needsAttention['total_issues'] ?? 0) > 0 ? 'bg-danger-main text-white' : 'bg-success-focus text-success-main' }} rounded-pill">
                                        {{ number_format($needsAttention['total_issues'] ?? 0) }}
                                    </span>
                                </h6>
                                <p class="text-xs nb-muted mb-0">High-priority operational items awaiting action</p>
                            </div>
                            <a href="{{ route('admin.ecommerce.orders.index') }}" class="btn btn-sm btn-outline-secondary">Open Orders</a>
                        </div>

                        @php
                            $attCounts = $needsAttention['counts'] ?? [];
                            $attItems = $needsAttention['items'] ?? [];
                            $attTabs = [
                                ['key' => 'paid_awaiting_dispatch', 'label' => 'Awaiting Dispatch', 'count' => $attCounts['paid_awaiting_dispatch'] ?? 0, 'tone' => 'warning'],
                                ['key' => 'failed_payments', 'label' => 'Failed Payments', 'count' => $attCounts['failed_payments'] ?? 0, 'tone' => 'danger'],
                                ['key' => 'delayed_shipments', 'label' => 'Delayed (>72h)', 'count' => $attCounts['delayed_shipments'] ?? 0, 'tone' => 'warning'],
                                ['key' => 'delivery_failures', 'label' => 'NDR / Delivery Failed', 'count' => $attCounts['delivery_failures'] ?? 0, 'tone' => 'danger'],
                                ['key' => 'pending_refunds', 'label' => 'Pending Refunds', 'count' => $attCounts['pending_refunds'] ?? 0, 'tone' => 'info'],
                                ['key' => 'low_stock', 'label' => 'Low Stock', 'count' => $attCounts['low_stock'] ?? 0, 'tone' => 'danger'],
                                ['key' => 'expiring_batches', 'label' => 'Expiring Batches', 'count' => $attCounts['expiring_batches'] ?? 0, 'tone' => 'warning'],
                            ];
                            $defaultAttTab = collect($attTabs)->first(fn ($t) => $t['count'] > 0)['key'] ?? 'paid_awaiting_dispatch';
                        @endphp

                        <ul class="nav nb-pill-bar mb-14" id="attentionTabs" role="tablist">
                            @foreach ($attTabs as $tab)
                                <li class="nav-item" role="presentation">
                                    <button class="nb-pill-btn {{ $defaultAttTab === $tab['key'] ? 'active' : '' }}"
                                            data-bs-toggle="pill"
                                            data-bs-target="#att-{{ $tab['key'] }}"
                                            type="button" role="tab">
                                        <span>{{ $tab['label'] }}</span>
                                        <span class="nb-pill-count {{ $tab['count'] > 0 ? 'bg-'.$tab['tone'].'-focus text-'.$tab['tone'].'-main' : 'bg-light text-secondary' }}">{{ $tab['count'] }}</span>
                                    </button>
                                </li>
                            @endforeach
                        </ul>

                        <div class="tab-content nb-queue-list flex-grow-1">
                            {{-- 1. Paid awaiting dispatch --}}
                            <div class="tab-pane fade {{ $defaultAttTab === 'paid_awaiting_dispatch' ? 'show active' : '' }}" id="att-paid_awaiting_dispatch" role="tabpanel">
                                @forelse ($attItems['paid_awaiting_dispatch'] ?? [] as $order)
                                    <div class="nb-queue-row">
                                        <div class="min-w-0">
                                            <a href="{{ route('admin.ecommerce.orders.show', $order) }}" class="fw-bold text-sm text-primary-600 text-decoration-none">#{{ $order->order_number }}</a>
                                            <div class="text-xs nb-muted text-truncate">{{ $order->customer_name ?: 'Customer' }} · {{ ucfirst($order->status) }}</div>
                                        </div>
                                        <div class="text-end flex-shrink-0">
                                            <div class="fw-bold text-sm">₹{{ number_format((float) $order->grand_total, 0) }}</div>
                                            <div class="text-xs nb-muted">{{ optional($order->created_at)->diffForHumans() }}</div>
                                        </div>
                                    </div>
                                @empty
                                    <div class="nb-empty-box">
                                        <iconify-icon icon="lucide:check-circle-2" class="text-success-main text-2xl"></iconify-icon>
                                        <span class="text-sm fw-semibold">All paid orders have been dispatched.</span>
                                    </div>
                                @endforelse
                            </div>

                            {{-- 2. Failed payments --}}
                            <div class="tab-pane fade {{ $defaultAttTab === 'failed_payments' ? 'show active' : '' }}" id="att-failed_payments" role="tabpanel">
                                @forelse ($attItems['failed_payments'] ?? [] as $order)
                                    <div class="nb-queue-row">
                                        <div class="min-w-0">
                                            <a href="{{ route('admin.ecommerce.orders.show', $order) }}" class="fw-bold text-sm text-danger-main text-decoration-none">#{{ $order->order_number }}</a>
                                            <div class="text-xs nb-muted text-truncate">
                                                {{ $order->customer_name ?: 'Customer' }}
                                                @if ($order->latestPayment?->failure_reason)
                                                    · <span class="text-danger-main">{{ \Illuminate\Support\Str::limit($order->latestPayment->failure_reason, 55) }}</span>
                                                @endif
                                            </div>
                                        </div>
                                        <div class="text-end flex-shrink-0">
                                            <div class="fw-bold text-sm">₹{{ number_format((float) $order->grand_total, 0) }}</div>
                                            <div class="text-xs nb-muted">{{ strtoupper((string) $order->payment_method) }}</div>
                                        </div>
                                    </div>
                                @empty
                                    <div class="nb-empty-box">
                                        <iconify-icon icon="lucide:shield-check" class="text-success-main text-2xl"></iconify-icon>
                                        <span class="text-sm fw-semibold">No failed payments recorded.</span>
                                    </div>
                                @endforelse
                            </div>

                            {{-- 3. Delayed shipments --}}
                            <div class="tab-pane fade {{ $defaultAttTab === 'delayed_shipments' ? 'show active' : '' }}" id="att-delayed_shipments" role="tabpanel">
                                @forelse ($attItems['delayed_shipments'] ?? [] as $order)
                                    <div class="nb-queue-row">
                                        <div class="min-w-0">
                                            <a href="{{ route('admin.ecommerce.orders.show', $order) }}" class="fw-bold text-sm text-warning-main text-decoration-none">#{{ $order->order_number }}</a>
                                            <div class="text-xs nb-muted text-truncate">{{ $order->courier_name ?: 'Courier' }} {{ $order->awb_code ? '· AWB '.$order->awb_code : '' }}</div>
                                        </div>
                                        <div class="text-end flex-shrink-0">
                                            <span class="badge bg-warning-focus text-warning-main">{{ $order->shiprocket_status ?: ucfirst($order->status) }}</span>
                                            <div class="text-xs nb-muted mt-1">{{ optional($order->shiprocket_status_at ?? $order->updated_at ?? $order->created_at)->diffForHumans() }}</div>
                                        </div>
                                    </div>
                                @empty
                                    <div class="nb-empty-box">
                                        <iconify-icon icon="lucide:truck" class="text-success-main text-2xl"></iconify-icon>
                                        <span class="text-sm fw-semibold">No shipments stalled beyond 72 hours.</span>
                                    </div>
                                @endforelse
                            </div>

                            {{-- 4. Delivery failures --}}
                            <div class="tab-pane fade {{ $defaultAttTab === 'delivery_failures' ? 'show active' : '' }}" id="att-delivery_failures" role="tabpanel">
                                @forelse ($attItems['delivery_failures'] ?? [] as $order)
                                    <div class="nb-queue-row">
                                        <div class="min-w-0">
                                            <a href="{{ route('admin.ecommerce.orders.show', $order) }}" class="fw-bold text-sm text-danger-main text-decoration-none">#{{ $order->order_number }}</a>
                                            <div class="text-xs nb-muted text-truncate">{{ $order->customer_name ?: 'Customer' }} {{ $order->awb_code ? '· '.$order->awb_code : '' }}</div>
                                        </div>
                                        <span class="badge bg-danger-focus text-danger-main flex-shrink-0">{{ $order->shiprocket_status }}</span>
                                    </div>
                                @empty
                                    <div class="nb-empty-box">
                                        <iconify-icon icon="lucide:package-check" class="text-success-main text-2xl"></iconify-icon>
                                        <span class="text-sm fw-semibold">No NDR or RTO delivery failures pending.</span>
                                    </div>
                                @endforelse
                            </div>

                            {{-- 5. Pending refunds --}}
                            <div class="tab-pane fade {{ $defaultAttTab === 'pending_refunds' ? 'show active' : '' }}" id="att-pending_refunds" role="tabpanel">
                                @forelse ($attItems['pending_refunds'] ?? [] as $refundItem)
                                    <div class="nb-queue-row">
                                        <div class="min-w-0">
                                            <a href="{{ $refundItem['url'] }}" class="fw-bold text-sm text-primary-600 text-decoration-none">{{ $refundItem['ref'] }}</a>
                                            <div class="text-xs nb-muted text-truncate">{{ $refundItem['customer'] }} · {{ $refundItem['status_label'] }}</div>
                                        </div>
                                        <span class="fw-bold text-sm flex-shrink-0">₹{{ number_format((float) $refundItem['amount'], 0) }}</span>
                                    </div>
                                @empty
                                    <div class="nb-empty-box">
                                        <iconify-icon icon="lucide:rotate-ccw" class="text-success-main text-2xl"></iconify-icon>
                                        <span class="text-sm fw-semibold">No pending refunds waiting.</span>
                                    </div>
                                @endforelse
                            </div>

                            {{-- 6. Low stock SKUs --}}
                            <div class="tab-pane fade {{ $defaultAttTab === 'low_stock' ? 'show active' : '' }}" id="att-low_stock" role="tabpanel">
                                @forelse ($attItems['low_stock'] ?? [] as $skuRow)
                                    <div class="nb-queue-row">
                                        <div class="min-w-0">
                                            <a href="{{ route('admin.ecommerce.inventory.index', ['product_id' => $skuRow['product_id']]) }}" class="fw-bold text-sm text-dark text-decoration-none">
                                                {{ $skuRow['product_name'] }}
                                            </a>
                                            <div class="text-xs nb-muted text-truncate">
                                                {{ !empty($skuRow['variant_name']) ? $skuRow['variant_name'].' · ' : '' }}<code>{{ $skuRow['sku'] }}</code>
                                            </div>
                                        </div>
                                        <span class="badge flex-shrink-0 {{ $skuRow['stock'] === 0 ? 'bg-danger-focus text-danger-main' : 'bg-warning-focus text-warning-main' }}">
                                            {{ $skuRow['stock'] }} left (≤ {{ $skuRow['threshold'] }})
                                        </span>
                                    </div>
                                @empty
                                    <div class="nb-empty-box">
                                        <iconify-icon icon="lucide:boxes" class="text-success-main text-2xl"></iconify-icon>
                                        <span class="text-sm fw-semibold">All tracked SKUs are above alert thresholds.</span>
                                    </div>
                                @endforelse
                            </div>

                            {{-- 7. Expiring batches --}}
                            <div class="tab-pane fade {{ $defaultAttTab === 'expiring_batches' ? 'show active' : '' }}" id="att-expiring_batches" role="tabpanel">
                                @forelse ($attItems['expiring_batches'] ?? [] as $batch)
                                    <div class="nb-queue-row">
                                        <div class="min-w-0">
                                            <a href="{{ route('admin.ecommerce.inventory.batches.show', $batch) }}" class="fw-bold text-sm text-primary-600 text-decoration-none">{{ $batch->batch_no }}</a>
                                            <div class="text-xs nb-muted text-truncate">
                                                {{ $batch->product?->name }} {{ $batch->productVariant ? '· '.$batch->productVariant->name : '' }}
                                            </div>
                                        </div>
                                        <div class="text-end flex-shrink-0">
                                            <span class="badge bg-warning-focus text-warning-main">Exp {{ optional($batch->expiry_date)->format('d M Y') }}</span>
                                            <div class="text-xs nb-muted mt-1">{{ number_format($batch->qty_available) }} units (≤ {{ $batch->product?->effectiveExpiryAlertDays() ?? 30 }}d)</div>
                                        </div>
                                    </div>
                                @empty
                                    <div class="nb-empty-box">
                                        <iconify-icon icon="lucide:calendar-check" class="text-success-main text-2xl"></iconify-icon>
                                        <span class="text-sm fw-semibold">No batches approaching expiry alert windows.</span>
                                    </div>
                                @endforelse
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            {{-- Retention Section --}}
            <div class="col-xl-5">
                <div class="card h-100">
                    <div class="card-body p-24 d-flex flex-column">
                        <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-14">
                            <div>
                                <h6 class="mb-1 fw-bold">Retention &amp; Renewals</h6>
                                <p class="text-xs nb-muted mb-0">Reorder reminders, subscription renewals &amp; autopay recovery</p>
                            </div>
                            <a href="{{ route('admin.ecommerce.product-subscriptions.index') }}" class="btn btn-sm btn-outline-secondary">Subscriptions</a>
                        </div>

                        @php
                            $retCounts = $retention['counts'] ?? [];
                            $retItems = $retention['items'] ?? [];
                            $retTabs = [
                                ['key' => 'due_reorder', 'label' => 'Due to Reorder', 'count' => $retCounts['due_reorder'] ?? 0, 'tone' => 'primary'],
                                ['key' => 'renewals_due', 'label' => 'Renewals (7d)', 'count' => $retCounts['renewals_due'] ?? 0, 'tone' => 'info'],
                                ['key' => 'failed_autopay', 'label' => 'Failed Autopay', 'count' => $retCounts['failed_autopay'] ?? 0, 'tone' => 'danger'],
                            ];
                            $defaultRetTab = collect($retTabs)->first(fn ($t) => $t['count'] > 0)['key'] ?? 'due_reorder';
                        @endphp

                        <ul class="nav nb-pill-bar mb-14" id="retentionTabs" role="tablist">
                            @foreach ($retTabs as $tab)
                                <li class="nav-item" role="presentation">
                                    <button class="nb-pill-btn {{ $defaultRetTab === $tab['key'] ? 'active' : '' }}"
                                            data-bs-toggle="pill"
                                            data-bs-target="#ret-{{ $tab['key'] }}"
                                            type="button" role="tab">
                                        <span>{{ $tab['label'] }}</span>
                                        <span class="nb-pill-count {{ $tab['count'] > 0 ? 'bg-'.$tab['tone'].'-focus text-'.$tab['tone'].'-main' : 'bg-light text-secondary' }}">{{ $tab['count'] }}</span>
                                    </button>
                                </li>
                            @endforeach
                        </ul>

                        <div class="tab-content nb-queue-list flex-grow-1">
                            {{-- Customers due to reorder --}}
                            <div class="tab-pane fade {{ $defaultRetTab === 'due_reorder' ? 'show active' : '' }}" id="ret-due_reorder" role="tabpanel">
                                @forelse ($retItems['due_reorder'] ?? [] as $cust)
                                    <div class="nb-queue-row">
                                        <div class="min-w-0">
                                            @if ($canViewCustomers)
                                                <a href="{{ route('admin.ecommerce.customers.show', $cust['user_id']) }}" class="fw-bold text-sm text-primary-600 text-decoration-none">{{ $cust['customer_name'] }}</a>
                                            @else
                                                <span class="fw-bold text-sm text-dark">{{ $cust['customer_name'] }}</span>
                                            @endif
                                            <div class="text-xs nb-muted text-truncate">{{ $cust['product_name'] }} · #{{ $cust['order_number'] }}</div>
                                        </div>
                                        <span class="badge bg-primary-50 text-primary-600 flex-shrink-0">{{ $cust['days_since'] }}d / {{ $cust['cycle_days'] }}d</span>
                                    </div>
                                @empty
                                    <div class="nb-empty-box">
                                        <iconify-icon icon="lucide:sparkles" class="text-primary-600 text-2xl"></iconify-icon>
                                        <span class="text-sm fw-semibold">No delivered customers overdue for reorder.</span>
                                    </div>
                                @endforelse
                            </div>

                            {{-- Subscription renewals due --}}
                            <div class="tab-pane fade {{ $defaultRetTab === 'renewals_due' ? 'show active' : '' }}" id="ret-renewals_due" role="tabpanel">
                                @forelse ($retItems['renewals_due'] ?? [] as $renewal)
                                    <div class="nb-queue-row">
                                        <div class="min-w-0">
                                            <a href="{{ $renewal['url'] }}" class="fw-bold text-sm text-primary-600 text-decoration-none">{{ $renewal['customer_name'] }}</a>
                                            <div class="text-xs nb-muted text-truncate">
                                                <span class="badge bg-light text-dark me-1">{{ $renewal['kind'] }}</span>
                                                {{ $renewal['title'] }}
                                            </div>
                                        </div>
                                        <div class="text-end flex-shrink-0">
                                            @if ($renewal['amount'] !== null)
                                                <div class="fw-bold text-sm">₹{{ number_format((float) $renewal['amount'], 0) }}</div>
                                            @endif
                                            <div class="text-xs nb-muted">{{ optional($renewal['due_at'])->format('d M') }}</div>
                                        </div>
                                    </div>
                                @empty
                                    <div class="nb-empty-box">
                                        <iconify-icon icon="lucide:calendar" class="text-info-main text-2xl"></iconify-icon>
                                        <span class="text-sm fw-semibold">No subscription renewals in the next 7 days.</span>
                                    </div>
                                @endforelse
                            </div>

                            {{-- Failed autopay collections --}}
                            <div class="tab-pane fade {{ $defaultRetTab === 'failed_autopay' ? 'show active' : '' }}" id="ret-failed_autopay" role="tabpanel">
                                @forelse ($retItems['failed_autopay'] ?? [] as $sub)
                                    <div class="nb-queue-row">
                                        <div class="min-w-0">
                                            <a href="{{ route('admin.ecommerce.product-subscriptions.show', $sub) }}" class="fw-bold text-sm text-danger-main text-decoration-none">
                                                {{ $sub->user?->name ?? 'Customer' }}
                                            </a>
                                            <div class="text-xs nb-muted text-truncate">{{ $sub->product?->name ?? 'Subscription' }} · {{ $sub->last_payment_failure_reason ?: $sub->status }}</div>
                                        </div>
                                        <span class="badge bg-danger-focus text-danger-main flex-shrink-0">₹{{ number_format($sub->nextCycleAmount(), 0) }}</span>
                                    </div>
                                @empty
                                    <div class="nb-empty-box">
                                        <iconify-icon icon="lucide:check-circle-2" class="text-success-main text-2xl"></iconify-icon>
                                        <span class="text-sm fw-semibold">No failed autopay collections.</span>
                                    </div>
                                @endforelse
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <div class="col-xl-8">
                <div class="card h-100">
                    <div class="card-body p-24">
                        <div class="d-flex align-items-start justify-content-between gap-3 flex-wrap mb-20">
                            <div>
                                <h6 class="mb-2 fw-bold">Sales &amp; Orders Trend</h6>
                                <p class="text-sm nb-muted mb-0">Real order and revenue data for selected period</p>
                            </div>
                            <div class="nb-seg">
                                <button type="button" class="active" data-dashboard-metric="revenue">Revenue</button>
                                <button type="button" data-dashboard-metric="orders">Orders</button>
                                <button type="button" data-dashboard-metric="aov">AOV</button>
                            </div>
                        </div>
                        <div id="trendChart" class="nb-chart-box"></div>
                    </div>
                </div>
            </div>

            <div class="col-xl-4">
                <div class="card h-100">
                    <div class="card-body p-24">
                        <div class="d-flex align-items-center justify-content-between mb-20">
                            <h6 class="mb-0 fw-bold">Today's Snapshot</h6>
                            <span class="badge bg-success-focus text-success-main rounded-pill">Live</span>
                        </div>
                        @foreach ([
                            ['label' => 'Orders today', 'value' => number_format($snapshot['orders_today']), 'url' => route('admin.ecommerce.orders.index'), 'badge' => null],
                            ['label' => 'Revenue today', 'value' => '₹' . number_format($snapshot['revenue_today'], 0), 'url' => null, 'badge' => null],
                            ['label' => 'Pending fulfillment', 'value' => number_format($snapshot['pending_fulfillment']), 'url' => route('admin.ecommerce.orders.index'), 'badge' => $snapshot['pending_fulfillment'] > 0 ? 'text-warning-600' : null],
                            ['label' => 'In transit', 'value' => number_format($snapshot['in_transit']), 'url' => route('admin.ecommerce.orders.index'), 'badge' => null],
                            ['label' => 'Returns to process', 'value' => number_format($snapshot['returns_to_process']), 'url' => route('admin.ecommerce.order-returns.index'), 'badge' => $snapshot['returns_to_process'] > 0 ? 'text-danger-600' : null],
                            ['label' => 'Batches expiring (Alert Window)', 'value' => number_format($snapshot['expiring_batches'] ?? 0), 'url' => route('admin.ecommerce.inventory.index', ['expiry_status' => 'expiring_soon']), 'badge' => ($snapshot['expiring_batches'] ?? 0) > 0 ? 'text-warning-600' : null],
                            ['label' => 'Low stock SKUs (Threshold)', 'value' => number_format($snapshot['low_stock_items'] ?? 0), 'url' => route('admin.ecommerce.inventory.index'), 'badge' => ($snapshot['low_stock_items'] ?? 0) > 0 ? 'text-danger-600' : null],
                            ['label' => 'Reviews awaiting reply', 'value' => number_format($snapshot['reviews_awaiting_reply']), 'url' => route('admin.ecommerce.reviews.index'), 'badge' => null],
                        ] as $row)
                            <div class="d-flex align-items-center justify-content-between py-10 border-bottom">
                                @if ($row['url'])
                                    <a href="{{ $row['url'] }}" class="text-sm nb-muted text-decoration-none hover-text-primary">{{ $row['label'] }}</a>
                                @else
                                    <span class="text-sm nb-muted">{{ $row['label'] }}</span>
                                @endif
                                <span class="fw-bold {{ $row['badge'] ?? '' }}">{{ $row['value'] }}</span>
                            </div>
                        @endforeach
                    </div>
                </div>
            </div>

            <div class="col-xl-4 col-lg-6">
                <div class="card h-100">
                    <div class="card-body p-24">
                        <div class="d-flex align-items-center justify-content-between mb-20">
                            <h6 class="mb-0 fw-bold">Top Products</h6>
                            <a href="{{ route('admin.ecommerce.products.index') }}" class="btn btn-sm btn-primary-light">View all</a>
                        </div>

                        @forelse ($topProducts as $product)
                            @php $initials = strtoupper(substr(preg_replace('/[^A-Za-z0-9]/', '', $product->product_name), 0, 2)); @endphp
                            <div class="d-flex align-items-center justify-content-between gap-3 py-10 border-bottom">
                                <div class="d-flex align-items-center gap-3">
                                    <span class="nb-product-icon">{{ $initials ?: 'PR' }}</span>
                                    <div>
                                        <div class="fw-bold text-sm">{{ $product->product_name }}</div>
                                        <div class="text-xs nb-muted">{{ number_format($product->total_qty) }} sold</div>
                                    </div>
                                </div>
                                <div class="text-end">
                                    <div class="fw-bold text-sm">₹{{ number_format((float) $product->total_revenue, 0) }}</div>
                                </div>
                            </div>
                        @empty
                            <div class="text-sm nb-muted">No paid product sales found for this period.</div>
                        @endforelse
                    </div>
                </div>
            </div>

            <div class="col-xl-4 col-lg-6">
                <div class="card h-100">
                    <div class="card-body p-24">
                        <div class="d-flex align-items-center justify-content-between mb-20">
                            <h6 class="mb-0 fw-bold">Sales by Zone</h6>
                            <span class="text-xs nb-muted">Selected period</span>
                        </div>
                        <div id="zoneDoughnut"></div>
                        <div class="row gy-2 mt-12">
                            @foreach (($zoneSales ?? []) as $index => $zone)
                                <div class="col-6 text-sm">
                                    <span class="nb-zone-swatch" style="background: {{ $zoneColors[$index] ?? '#2f5d3a' }}"></span>
                                    {{ $zone['zone'] }} {{ number_format($zone['percent'], 1) }}%
                                </div>
                            @endforeach
                        </div>
                    </div>
                </div>
            </div>

            <div class="col-xl-4">
                <div class="card h-100">
                    <div class="card-body p-24">
                        <div class="d-flex align-items-center justify-content-between mb-20">
                            <h6 class="mb-0 fw-bold">Recent Activity</h6>
                            <span class="text-xs nb-muted">Live feed</span>
                        </div>
                        <div class="d-flex flex-column gap-3">
                            @forelse (($recentOrders ?? collect())->take(5) as $order)
                                <div class="nb-activity is-done">
                                    <div class="text-xs nb-muted">{{ optional($order->created_at)->diffForHumans() }}</div>
                                    <div class="text-sm"><b>{{ $order->customer_name ?: ($order->user?->name ?? 'Customer') }}</b> placed an order - ₹{{ number_format((float) $order->grand_total, 0) }}</div>
                                </div>
                            @empty
                                <div class="text-sm nb-muted">No recent order activity yet.</div>
                            @endforelse

                            @if (($snapshot['returns_to_process'] ?? 0) > 0)
                                <div class="nb-activity">
                                    <div class="text-xs nb-muted">Now</div>
                                    <div class="text-sm">{{ number_format($snapshot['returns_to_process']) }} return request(s) waiting to process</div>
                                </div>
                            @endif

                            @if (($snapshot['reviews_awaiting_reply'] ?? 0) > 0)
                                <div class="nb-activity">
                                    <div class="text-xs nb-muted">Now</div>
                                    <div class="text-sm">{{ number_format($snapshot['reviews_awaiting_reply']) }} review(s) awaiting moderation</div>
                                </div>
                            @endif
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
@endsection
