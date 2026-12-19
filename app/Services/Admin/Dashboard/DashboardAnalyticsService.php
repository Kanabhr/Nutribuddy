<?php

namespace App\Services\Admin\Dashboard;

use App\Models\Order;
use App\Models\OrderItem;
use App\Models\OrderReturn;
use App\Models\Product;
use App\Models\User;
use App\Services\Checkout\StateCityService;
use App\Support\OrderFlow;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class DashboardAnalyticsService
{
    /** Zone => states, using the same names as storage/app/india_states_districts.json. */
    private const ZONE_STATES = [
        'North' => ['Delhi', 'Haryana', 'Punjab', 'Uttar Pradesh', 'Uttarakhand', 'Himachal Pradesh', 'Jammu And Kashmir', 'Ladakh', 'Chandigarh'],
        'South' => ['Karnataka', 'Tamil Nadu', 'Telangana', 'Kerala', 'Andhra Pradesh', 'Puducherry', 'Lakshadweep'],
        'West' => ['Maharashtra', 'Gujarat', 'Rajasthan', 'Goa', 'Madhya Pradesh', 'Chhattisgarh', 'The Dadra And Nagar Haveli And Daman And Diu'],
        'East' => ['West Bengal', 'Odisha', 'Assam', 'Bihar', 'Jharkhand', 'Sikkim', 'Arunachal Pradesh', 'Nagaland', 'Manipur', 'Meghalaya', 'Mizoram', 'Tripura', 'Andaman And Nicobar Islands'],
    ];

    public function build(): array
    {
        [$startDate, $endDate, $preset, $productId, $segment] = $this->resolveFilters();

        $ordersQuery = $this->analyticsOrdersQuery($startDate, $endDate, $productId, $segment, 'collected');
        $validOrdersQuery = $this->analyticsOrdersQuery($startDate, $endDate, $productId, $segment, 'valid');
        $allOrdersQuery = $this->analyticsOrdersQuery($startDate, $endDate, $productId, $segment, 'all');

        $validOrderStats = (clone $validOrdersQuery)->selectRaw('COUNT(*) as orders, COUNT(DISTINCT user_id) as customers, SUM(CASE WHEN user_id IS NULL THEN 1 ELSE 0 END) as guest_orders, SUM(discount_total) as discount, SUM(shipping_total) as shipping')->first();
        $collectedOrders = $this->collectedOrdersCollection($ordersQuery);
        $collectedNetById = $collectedOrders->keyBy('id');

        $stateRows = $collectedOrders
            ->groupBy(fn (array $row) => $this->canonicalState($row['shipping_state']))
            ->map(function ($rows, $state) {
                $revenue = round((float) $rows->sum('net_total'), 2);
                $count = $rows->count();

                return ['state' => $state, 'zone' => $this->zoneForState($state), 'revenue' => $revenue, 'orders' => $count, 'aov' => $count ? round($revenue / $count, 2) : 0];
            })->values();

        // Every state and union territory is listed, including those with no sales yet.
        $seenStates = $stateRows->pluck('state')->all();
        foreach (self::ZONE_STATES as $zoneName => $zoneStates) {
            foreach ($zoneStates as $stateName) {
                if (! in_array($stateName, $seenStates, true)) {
                    $stateRows->push(['state' => $stateName, 'zone' => $zoneName, 'revenue' => 0.0, 'orders' => 0, 'aov' => 0]);
                }
            }
        }
        $stateRows = $stateRows->sort(fn ($a, $b) => [$b['revenue'], $a['state']] <=> [$a['revenue'], $b['state']])->values();

        $zoneTotals = collect(array_map(fn () => ['total' => 0.0, 'orders' => 0], self::ZONE_STATES));
        foreach ($stateRows as $row) {
            if (! $zoneTotals->has($row['zone'])) {
                continue; // "Unknown" or unmatched state: not part of any zone total
            }
            $totals = $zoneTotals->get($row['zone']);
            $totals['total'] += $row['revenue'];
            $totals['orders'] += $row['orders'];
            $zoneTotals->put($row['zone'], $totals);
        }
        $zoneGrandTotal = (float) $stateRows->sum('revenue');
        $zones = $zoneTotals->map(fn ($totals, $zone) => [
            'zone' => $zone, 'key' => strtolower($zone), 'total' => round($totals['total'], 2),
            'percent' => $zoneGrandTotal > 0 ? round(($totals['total'] / $zoneGrandTotal) * 100, 1) : 0,
            'orders' => $totals['orders'],
            'state_count' => count(self::ZONE_STATES[$zone]),
            'states' => implode(', ', self::ZONE_STATES[$zone]),
        ])->values();

        $cityRows = $collectedOrders
            ->groupBy(fn (array $row) => trim((string) ($row['shipping_city'] ?? '')) !== '' ? trim((string) $row['shipping_city']) : 'Unknown')
            ->map(fn ($rows, $city) => [
                'city' => $city,
                'revenue' => round((float) $rows->sum('net_total'), 2),
                'orders' => $rows->count(),
            ])
            ->sortByDesc('revenue')
            ->take(8)
            ->values();

        $customerIds = $collectedOrders->pluck('user_id')->filter()->unique()->values();
        $genderRows = $customerIds->isNotEmpty()
            ? User::whereIn('id', $customerIds)
                ->selectRaw("COALESCE(NULLIF(gender, ''), 'Not set') as label, COUNT(*) as total")
                ->groupBy('label')
                ->orderByDesc('total')
                ->get()
                ->map(fn ($row) => ['label' => ucfirst((string) $row->label), 'total' => (int) $row->total])
                ->values()
            : collect();

        $ageBuckets = collect([
            'Under 18' => 0,
            '18-24' => 0,
            '25-34' => 0,
            '35-44' => 0,
            '45+' => 0,
            'Not set' => 0,
        ]);
        if ($customerIds->isNotEmpty()) {
            User::whereIn('id', $customerIds)->get(['dob'])->each(function ($user) use (&$ageBuckets) {
                if (! $user->dob) {
                    $ageBuckets->put('Not set', $ageBuckets->get('Not set', 0) + 1);

                    return;
                }
                $age = Carbon::parse($user->dob)->age;
                $bucket = $age < 18 ? 'Under 18' : ($age <= 24 ? '18-24' : ($age <= 34 ? '25-34' : ($age <= 44 ? '35-44' : '45+')));
                $ageBuckets->put($bucket, $ageBuckets->get($bucket, 0) + 1);
            });
        }

        $channelRows = $collectedOrders
            ->groupBy(function (array $row): string {
                $method = strtoupper(trim((string) ($row['payment_method'] ?? '')));

                return $method !== '' ? $method : 'UNKNOWN';
            })
            ->map(fn ($rows, $label) => [
                'label' => $label,
                'total' => round((float) $rows->sum('net_total'), 2),
            ])
            ->sortByDesc('total')
            ->values();

        $paidRevenue = round((float) $collectedOrders->sum('net_total'), 2);
        $allOrderCount = (int) ($validOrderStats->orders ?? 0);
        $paidOrderCount = $collectedOrders->count();
        $uniqueCustomerCount = (int) ($validOrderStats->customers ?? 0);
        $guestOrderCount = (int) ($validOrderStats->guest_orders ?? 0);
        $totalDiscount = (float) ($validOrderStats->discount ?? 0);
        $totalShipping = (float) ($validOrderStats->shipping ?? 0);
        $averageOrderValue = $paidOrderCount > 0 ? round($paidRevenue / $paidOrderCount, 2) : 0;

        $productRows = OrderItem::select('order_id', 'product_id', 'product_name', 'quantity', 'line_total')
            ->whereHas('order', function ($query) use ($startDate, $endDate, $productId, $segment) {
                $this->applyAnalyticsOrderFilters($query, $startDate, $endDate, $productId, $segment, 'collected');
            })
            ->when($productId, fn ($query) => $query->where('product_id', $productId))
            ->get()
            ->groupBy(fn (OrderItem $item) => ($item->product_id ?? '0').'::'.$item->product_name)
            ->map(function ($items) use ($collectedNetById) {
                $first = $items->first();
                $revenue = $items->sum(function (OrderItem $item) use ($collectedNetById): float {
                    $orderInfo = $collectedNetById->get($item->order_id);
                    if (! $orderInfo || $orderInfo['gross_total'] <= 0) {
                        return (float) $item->line_total;
                    }

                    return (float) $item->line_total * ($orderInfo['net_total'] / $orderInfo['gross_total']);
                });
                $orderCount = $items->pluck('order_id')->unique()->count();

                return [
                    'product' => $first->product_name,
                    'orders' => $orderCount,
                    'quantity' => (int) $items->sum('quantity'),
                    'revenue' => round((float) $revenue, 2),
                    'aov' => $orderCount > 0 ? round((float) $revenue / $orderCount, 2) : 0,
                ];
            })
            ->sortByDesc('revenue')
            ->take(12)
            ->values();

        $orderStatusRows = (clone $allOrdersQuery)
            ->get(['id', 'status'])
            ->groupBy(fn (Order $row) => trim((string) ($row->status ?? '')) !== '' ? trim((string) $row->status) : 'unknown')
            ->map(function ($rows, $status) use ($collectedNetById) {
                $rev = $rows->sum(fn (Order $row) => (float) ($collectedNetById->get($row->id)['net_total'] ?? 0));

                return [
                    'status' => ucfirst(str_replace('_', ' ', (string) $status)),
                    'orders' => $rows->count(),
                    'revenue' => round((float) $rev, 2),
                ];
            })
            ->sortByDesc('orders')
            ->values();

        $paymentStatusRows = (clone $allOrdersQuery)->selectRaw("COALESCE(NULLIF(payment_status, ''), 'unknown') as payment_label, COUNT(*) as orders, SUM(grand_total) as amount")
            ->groupBy('payment_status')->orderByDesc('orders')->get()->map(fn ($row) => [
                'status' => ucfirst(str_replace('_', ' ', (string) $row->payment_label)), 'orders' => (int) $row->orders, 'amount' => (float) $row->amount,
            ])->values();

        $returnQuery = OrderReturn::with(['order', 'items.orderItem'])
            ->whereBetween('created_at', [$startDate, $endDate]);

        if ($productId) {
            $returnQuery->where(function (Builder $query) use ($productId) {
                $query->whereHas('items.orderItem', fn (Builder $itemQuery) => $itemQuery->where('product_id', $productId))
                    ->orWhere(function (Builder $legacyQuery) use ($productId) {
                        $legacyQuery->whereDoesntHave('items')
                            ->whereHas('order.items', fn (Builder $orderItemQuery) => $orderItemQuery->where('product_id', $productId));
                    });
            });
        }

        if ($segment !== 'all') {
            $returnQuery->whereHas('order', function (Builder $query) use ($startDate, $segment) {
                $this->applyAnalyticsOrderSegmentFilter($query, $startDate, $segment);
            });
        }

        $returns = $returnQuery->get();
        $approvedRefunds = (float) $returns->whereIn('status', OrderFlow::APPROVED_REFUND_RETURN_STATUSES)->sum('refund_amount');
        $requestedRefunds = (float) $returns->sum('refund_amount');
        $pendingReturnCount = $returns->where('status', 'pending')->count();
        $rejectedReturnCount = $returns->where('status', 'rejected')->count();

        $returnRows = $returns->groupBy(fn ($return) => strtolower((string) ($return->status ?: 'unknown')))
            ->map(fn ($rows, $status) => [
                'key' => $status,
                'status' => OrderFlow::returnStatusLabel($status),
                'returns' => $rows->count(),
                'refund' => (float) $rows->sum('refund_amount'),
            ])
            ->sortByDesc('returns')
            ->values();

        $returnReasonRows = $returns->groupBy(function ($return): string {
            $raw = trim((string) $return->reason);
            if ($raw === '') {
                return 'Not specified';
            }

            $base = trim(explode(':', $raw, 2)[0]);

            return $base !== '' ? $base : $raw;
        })
            ->map(fn ($rows, $reason) => [
                'reason' => $reason,
                'returns' => $rows->count(),
                'refund' => (float) $rows->whereIn('status', OrderFlow::APPROVED_REFUND_RETURN_STATUSES)->sum('refund_amount'),
                'requested' => (float) $rows->sum('refund_amount'),
            ])
            ->sortByDesc('returns')
            ->take(8)
            ->values();

        $returnedProductRows = $returns->flatMap(function (OrderReturn $return) use ($productId) {
            return $return->items
                ->filter(fn ($item) => ! $productId || (int) ($item->orderItem?->product_id ?? 0) === $productId)
                ->map(fn ($item) => [
                    'product' => $item->product_name ?: ($item->orderItem?->product_name ?? 'Unknown Product'),
                    'quantity' => (int) $item->quantity,
                    'value' => (float) $item->line_total,
                    'return_id' => $return->id,
                ]);
        })
            ->groupBy('product')
            ->map(fn ($rows, $product) => [
                'product' => $product,
                'returns' => $rows->pluck('return_id')->unique()->count(),
                'quantity' => (int) $rows->sum('quantity'),
                'value' => (float) $rows->sum('value'),
            ])
            ->sortByDesc('quantity')
            ->take(5)
            ->values();

        return [
            'filters' => [
                'start_date' => $startDate->toDateString(),
                'end_date' => $endDate->toDateString(),
                'preset' => $preset,
                'product_id' => $productId,
                'segment' => $segment,
            ],
            'products' => Product::orderBy('name')->get(['id', 'name']),
            'zones' => $zones,
            'states' => $stateRows,
            'cities' => $cityRows,
            'gender' => $genderRows,
            'ages' => $ageBuckets->map(fn ($total, $label) => ['label' => $label, 'total' => $total])->values(),
            'channels' => $channelRows,
            'cohorts' => [],
            'summary' => [
                'orders' => $allOrderCount,
                'paid_orders' => $paidOrderCount,
                'revenue' => $paidRevenue,
                'average_order_value' => $averageOrderValue,
                'customers' => $uniqueCustomerCount,
                'guest_orders' => $guestOrderCount,
                'discount' => $totalDiscount,
                'shipping' => $totalShipping,
                'returns' => $returns->count(),
                'all_time_returns' => OrderReturn::count(),
                'refunds' => $approvedRefunds,
                'requested_refunds' => $requestedRefunds,
                'pending_returns' => $pendingReturnCount,
                'rejected_returns' => $rejectedReturnCount,
                'return_rate' => $allOrderCount > 0 ? round(($returns->count() / $allOrderCount) * 100, 2) : 0,
            ],
            'productRows' => $productRows,
            'userRows' => [],
            'orderStatusRows' => $orderStatusRows,
            'paymentStatusRows' => $paymentStatusRows,
            'shipmentRows' => [],
            'returnRows' => $returnRows,
            'returnReasonRows' => $returnReasonRows,
            'returnedProductRows' => $returnedProductRows,
        ];
    }

    /** Return one analytics table page using database aggregates and bounded results. */
    public function table(string $table): array
    {
        [$startDate, $endDate, , $productId, $segment] = $this->resolveFilters();
        $request = request();
        $start = max(0, (int) $request->get('start', 0));
        $length = min(100, max(1, (int) $request->get('length', 10)));
        $search = trim((string) data_get($request->all(), 'search.value', ''));
        $orderIndex = (int) data_get($request->all(), 'order.0.column', -1);
        $orderDirection = data_get($request->all(), 'order.0.dir') === 'asc' ? 'asc' : 'desc';

        $collectedSql = $this->collectedRevenueSqlExpression();

        if ($table === 'users') {
            $query = $this->analyticsOrdersQuery($startDate, $endDate, $productId, $segment, 'valid')
                ->selectRaw("COALESCE(NULLIF(customer_name, ''), 'Guest') as customer, COALESCE(NULLIF(customer_email, ''), '-') as email, COUNT(*) as orders, SUM(CASE WHEN {$collectedSql} THEN 1 ELSE 0 END) as paid_orders, SUM(CASE WHEN {$collectedSql} THEN grand_total ELSE 0 END) as revenue, MAX(created_at) as last_order")
                ->groupBy('user_id', 'customer_name', 'customer_email');
            if ($search !== '') {
                $query->havingRaw('customer LIKE ? OR email LIKE ?', ['%'.$search.'%', '%'.$search.'%']);
            }
            $filtered = DB::query()->fromSub(clone $query, 'analytics_users')->count();
            $total = DB::query()->fromSub($this->analyticsOrdersQuery($startDate, $endDate, $productId, $segment, 'valid')
                ->select('user_id', 'customer_name', 'customer_email')->groupBy('user_id', 'customer_name', 'customer_email'), 'analytics_users')->count();
            $userOrderColumns = ['customer', 'email', 'orders', 'paid_orders', 'revenue', 'last_order'];
            $userOrderColumn = $userOrderColumns[$orderIndex] ?? null;
            $rows = $query->orderBy($userOrderColumn ?? 'revenue', $userOrderColumn ? $orderDirection : 'desc')->offset($start)->limit($length)->get()->map(fn ($row) => [
                'customer' => $row->customer, 'email' => $row->email, 'orders' => (int) $row->orders,
                'paid_orders' => (int) $row->paid_orders, 'revenue' => (float) $row->revenue,
                'last_order' => $row->last_order ? Carbon::parse($row->last_order)->format('d M Y') : '-',
            ])->all();
        } elseif ($table === 'shipments') {
            $query = $this->analyticsOrdersQuery($startDate, $endDate, $productId, $segment, 'all')
                ->selectRaw("COALESCE(NULLIF(fulfillment_status, ''), NULLIF(status, ''), 'unknown') as status, COUNT(*) as orders, SUM(shipping_total) as shipping, SUM(CASE WHEN {$collectedSql} THEN grand_total ELSE 0 END) as revenue")
                ->groupBy('fulfillment_status', 'status');
            if ($search !== '') {
                $query->havingRaw('status LIKE ?', ['%'.$search.'%']);
            }
            $filtered = DB::query()->fromSub(clone $query, 'analytics_shipments')->count();
            $total = DB::query()->fromSub($this->analyticsOrdersQuery($startDate, $endDate, $productId, $segment, 'all')
                ->select('fulfillment_status', 'status')->groupBy('fulfillment_status', 'status'), 'analytics_shipments')->count();
            $shipmentOrderColumns = ['status', 'orders', 'shipping', 'revenue'];
            $shipmentOrderColumn = $shipmentOrderColumns[$orderIndex] ?? null;
            $rows = $query->orderBy($shipmentOrderColumn ?? 'orders', $shipmentOrderColumn ? $orderDirection : 'desc')->offset($start)->limit($length)->get()->map(fn ($row) => [
                'status' => ucfirst(str_replace('_', ' ', (string) $row->status)), 'orders' => (int) $row->orders,
                'shipping' => (float) $row->shipping, 'revenue' => (float) $row->revenue,
            ])->all();
        } elseif ($table === 'cohorts') {
            $cohorts = $this->cohortRetention($startDate, $endDate, $productId);
            $total = count($cohorts);
            $filteredRows = $search === '' ? $cohorts : array_values(array_filter($cohorts, fn ($row) => stripos($row['cohort'], $search) !== false));
            $filtered = count($filteredRows);
            $rows = array_slice($filteredRows, $start, $length);
        } else {
            abort(404);
        }

        return ['draw' => (int) $request->get('draw', 1), 'recordsTotal' => $total, 'recordsFiltered' => $filtered, 'data' => $rows];
    }

    /**
     * Resolve analytics date range and filter parameters consistently across cards and AJAX tables.
     *
     * @return array{0: Carbon, 1: Carbon, 2: string, 3: int|null, 4: string}
     */
    private function resolveFilters(): array
    {
        $request = request();
        $preset = (string) $request->get('preset', '');
        $hasExplicitDates = $request->filled('start_date') || $request->filled('end_date');

        if (! $hasExplicitDates && $preset === '') {
            $preset = 'all';
        }

        if ($preset !== '' && in_array($preset, ['all', 'this_month', '30d', '90d', '1y'], true) && ! $hasExplicitDates) {
            $endDate = now()->endOfDay();
            $startDate = match ($preset) {
                'this_month' => now()->startOfMonth(),
                '30d' => now()->subDays(29)->startOfDay(),
                '90d' => now()->subDays(89)->startOfDay(),
                '1y' => now()->subDays(364)->startOfDay(),
                default => $this->earliestRecordDate(),
            };
        } else {
            $preset = $hasExplicitDates ? 'custom' : 'all';
            $startDate = $request->filled('start_date')
                ? Carbon::parse($request->get('start_date'))->startOfDay()
                : $this->earliestRecordDate();
            $endDate = $request->filled('end_date')
                ? Carbon::parse($request->get('end_date'))->endOfDay()
                : now()->endOfDay();
        }

        if ($startDate->gt($endDate)) {
            [$startDate, $endDate] = [$endDate->copy()->startOfDay(), $startDate->copy()->endOfDay()];
        }

        $productId = $request->filled('product_id') ? (int) $request->get('product_id') : null;
        $segment = (string) $request->get('segment', 'all');
        if (! in_array($segment, ['all', 'new', 'returning', 'subscribers'], true)) {
            $segment = 'all';
        }

        return [$startDate, $endDate, $preset, $productId, $segment];
    }

    private function earliestRecordDate(): Carbon
    {
        $dates = array_filter([
            Order::min('created_at'),
            OrderReturn::min('created_at'),
        ]);

        if ($dates === []) {
            return now()->startOfMonth();
        }

        return Carbon::parse(min($dates))->startOfDay();
    }

    private function analyticsOrdersQuery(Carbon $startDate, Carbon $endDate, ?int $productId, string $segment, string|bool $mode = 'collected'): Builder
    {
        $query = Order::query();

        $this->applyAnalyticsOrderFilters($query, $startDate, $endDate, $productId, $segment, $mode);

        return $query;
    }

    private function applyAnalyticsOrderFilters(Builder $query, Carbon $startDate, Carbon $endDate, ?int $productId, string $segment, string|bool $mode = 'collected'): void
    {
        $query->whereBetween('created_at', [$startDate, $endDate]);

        if ($mode === true || $mode === 'collected') {
            $this->applyCollectedRevenueScope($query);
        } elseif ($mode === 'valid') {
            $this->applyValidOrdersScope($query);
        }

        if ($productId) {
            $query->whereHas('items', fn ($itemQuery) => $itemQuery->where('product_id', $productId));
        }

        $this->applyAnalyticsOrderSegmentFilter($query, $startDate, $segment);
    }

    private function applyValidOrdersScope(Builder $query): Builder
    {
        return $query
            ->whereNotIn('status', ['cancelled', 'returned'])
            ->whereNotIn('payment_status', ['failed', 'refunded'])
            ->whereRaw("UPPER(COALESCE(shiprocket_status, '')) NOT LIKE '%RTO%'")
            ->where(function ($paymentQuery): void {
                $paymentQuery->whereIn('payment_status', ['paid', 'partially_refunded'])
                    ->orWhereRaw("LOWER(COALESCE(payment_method, '')) IN ('cod', 'cash_on_delivery')");
            });
    }

    private function applyCollectedRevenueScope(Builder $query): Builder
    {
        return $query
            ->whereNotIn('status', ['cancelled', 'returned'])
            ->whereIn('payment_status', ['paid', 'partially_refunded'])
            ->whereRaw("UPPER(COALESCE(shiprocket_status, '')) NOT LIKE '%RTO%'")
            ->where(function ($paymentQuery): void {
                $paymentQuery->whereRaw("LOWER(COALESCE(payment_method, '')) NOT IN ('cod', 'cash_on_delivery')")
                    ->orWhere('status', 'delivered');
            });
    }

    private function collectedRevenueSqlExpression(): string
    {
        return "status NOT IN ('cancelled', 'returned') AND payment_status IN ('paid', 'partially_refunded') AND UPPER(COALESCE(shiprocket_status, '')) NOT LIKE '%RTO%' AND (LOWER(COALESCE(payment_method, '')) NOT IN ('cod', 'cash_on_delivery') OR status = 'delivered')";
    }

    /**
     * Load collected orders with net_total after deducting settled/completed refunds without double subtraction.
     *
     * @return Collection<int, array{id: int, user_id: ?int, shipping_state: ?string, shipping_city: ?string, payment_method: ?string, gross_total: float, net_total: float}>
     */
    private function collectedOrdersCollection(Builder $ordersQuery)
    {
        $orders = (clone $ordersQuery)->get([
            'id',
            'user_id',
            'shipping_state',
            'shipping_city',
            'payment_method',
            'grand_total',
        ]);

        if ($orders->isEmpty()) {
            return collect();
        }

        $orderIds = $orders->pluck('id')->all();

        $paymentRefunds = DB::table('payments')
            ->whereIn('order_id', $orderIds)
            ->where('transaction_type', 'refund')
            ->whereIn('status', ['refunded', 'success', 'paid'])
            ->selectRaw('order_id, COALESCE(SUM(amount), 0) as refunded')
            ->groupBy('order_id')
            ->pluck('refunded', 'order_id');

        $returnRefunds = OrderReturn::query()
            ->whereIn('order_id', $orderIds)
            ->whereIn('status', OrderFlow::REFUND_PHASE_RETURN_STATUSES)
            ->selectRaw('order_id, COALESCE(SUM(refund_amount), 0) as refunded')
            ->groupBy('order_id')
            ->pluck('refunded', 'order_id');

        return $orders->map(function (Order $order) use ($paymentRefunds, $returnRefunds): array {
            $gross = max(0.0, (float) $order->grand_total);
            $refunded = max(
                (float) ($paymentRefunds->get($order->id) ?? 0),
                (float) ($returnRefunds->get($order->id) ?? 0)
            );

            return [
                'id' => (int) $order->id,
                'user_id' => $order->user_id ? (int) $order->user_id : null,
                'shipping_state' => $order->shipping_state,
                'shipping_city' => $order->shipping_city,
                'payment_method' => $order->payment_method,
                'gross_total' => $gross,
                'net_total' => round(max(0.0, $gross - min($gross, $refunded)), 2),
            ];
        })->values();
    }

    private function applyAnalyticsOrderSegmentFilter(Builder $query, Carbon $startDate, string $segment): void
    {
        if ($segment === 'new') {
            $query->whereDoesntHave('user.orders', fn ($orderQuery) => $orderQuery->where('created_at', '<', $startDate));
        } elseif ($segment === 'returning') {
            $query->whereHas('user.orders', fn ($orderQuery) => $orderQuery->where('created_at', '<', $startDate));
        } elseif ($segment === 'subscribers') {
            $query->whereHas('user', function (Builder $userQuery) {
                $userQuery->whereHas('productSubscriptions')
                    ->orWhereHas('dietSubscriptions');
            });
        }
    }

    /** Accepts a state name, a state code (e.g. "7") or a slightly different spelling and returns the canonical name. */
    private function canonicalState(?string $state): string
    {
        $state = trim((string) $state);
        if ($state === '' || strtolower($state) === 'unknown') {
            return 'Unknown';
        }

        if (ctype_digit($state)) {
            $byCode = app(StateCityService::class)->getStateCityData()[$state]['name'] ?? null;
            if ($byCode) {
                $state = $byCode;
            }
        }

        $normalize = fn (string $value) => preg_replace('/\s+/', ' ', str_replace(['&', '-'], [' and ', ' '], strtolower(trim($value))));
        $aliases = ['orissa' => 'Odisha', 'uttaranchal' => 'Uttarakhand', 'jammu and kashmir' => 'Jammu And Kashmir', 'nct of delhi' => 'Delhi', 'new delhi' => 'Delhi'];
        $key = $normalize($state);
        if (isset($aliases[$key])) {
            return $aliases[$key];
        }
        foreach (self::ZONE_STATES as $states) {
            foreach ($states as $name) {
                if ($normalize($name) === $key) {
                    return $name;
                }
            }
        }

        return $state;
    }

    private function zoneForState(?string $state): string
    {
        foreach (self::ZONE_STATES as $zone => $states) {
            if (in_array($state, $states, true)) {
                return $zone;
            }
        }

        return 'Unassigned';
    }

    private function cohortRetention(Carbon $startDate, Carbon $endDate, ?int $productId): array
    {
        $baseQuery = $this->applyCollectedRevenueScope(Order::query());
        if ($productId) {
            $baseQuery->whereHas('items', fn ($itemQuery) => $itemQuery->where('product_id', $productId));
        }

        return (clone $baseQuery)
            ->whereNotNull('user_id')
            ->whereBetween('created_at', [$startDate->copy()->subMonths(4), $endDate])
            ->select('user_id', DB::raw('MIN(created_at) as first_order_at'))
            ->groupBy('user_id')
            ->get()
            ->groupBy(fn ($row) => Carbon::parse($row->first_order_at)->format('M Y'))
            ->take(5)
            ->map(function ($rows, $cohort) use ($baseQuery) {
                $userIds = $rows->pluck('user_id');
                $start = Carbon::parse('01 '.$cohort)->startOfMonth();

                $months = collect(range(0, 4))->map(function ($offset) use ($baseQuery, $userIds, $start) {
                    $monthStart = $start->copy()->addMonths($offset)->startOfMonth();
                    $monthEnd = $start->copy()->addMonths($offset)->endOfMonth();
                    $active = (clone $baseQuery)->whereIn('user_id', $userIds)->whereBetween('created_at', [$monthStart, $monthEnd])->distinct('user_id')->count('user_id');

                    return $userIds->count() > 0 ? round(($active / $userIds->count()) * 100) : null;
                })->all();

                return ['cohort' => $cohort, 'months' => $months];
            })->values()->all();
    }
}
