<?php

namespace App\Services\Admin\Dashboard;

use App\Models\Cart;
use App\Models\DietSubscription;
use App\Models\InventoryBatch;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\OrderReturn;
use App\Models\Product;
use App\Models\ProductReview;
use App\Models\ProductSubscription;
use App\Models\StorefrontTrafficDaily;
use App\Models\User;
use App\Services\Checkout\StateCityService;
use App\Services\InventoryBatchService;
use App\Services\Shipping\ShipmentService;
use App\Support\OrderFlow;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class DashboardOverviewService
{
    private const DELAYED_SHIPMENT_HOURS = 72;

    private const ABANDONED_CART_MINUTES = 60;

    private const RENEWAL_LOOKAHEAD_DAYS = 7;

    /** Zone => states matching storage/app/india_states_districts.json. */
    private const ZONE_STATES = [
        'North' => ['Delhi', 'Haryana', 'Punjab', 'Uttar Pradesh', 'Uttarakhand', 'Himachal Pradesh', 'Jammu And Kashmir', 'Ladakh', 'Chandigarh'],
        'South' => ['Karnataka', 'Tamil Nadu', 'Telangana', 'Kerala', 'Andhra Pradesh', 'Puducherry', 'Lakshadweep'],
        'West' => ['Maharashtra', 'Gujarat', 'Rajasthan', 'Goa', 'Madhya Pradesh', 'Chhattisgarh', 'The Dadra And Nagar Haveli And Daman And Diu'],
        'East' => ['West Bengal', 'Odisha', 'Assam', 'Bihar', 'Jharkhand', 'Sikkim', 'Arunachal Pradesh', 'Nagaland', 'Manipur', 'Meghalaya', 'Mizoram', 'Tripura', 'Andaman And Nicobar Islands'],
    ];

    public function dateRange(): array
    {
        $request = request();
        $compare = $request->get('compare', 'previous');
        if (! in_array($compare, ['previous', 'last_year'], true)) {
            $compare = 'previous';
        }

        $hasCustomRange = $request->filled('start_date') && $request->filled('end_date');
        $rawPeriod = strtolower(trim((string) $request->get('period', '7')));

        if ($hasCustomRange) {
            $startDate = Carbon::parse($request->get('start_date'))->startOfDay();
            $endDate = Carbon::parse($request->get('end_date'))->endOfDay();

            if ($startDate->gt($endDate)) {
                [$startDate, $endDate] = [$endDate->copy()->startOfDay(), $startDate->copy()->endOfDay()];
            }

            $period = max(1, (int) $startDate->diffInDays($endDate) + 1);
            $preset = 'custom';
        } elseif ($rawPeriod === 'all') {
            $startDate = $this->earliestRecordDate();
            $endDate = now()->endOfDay();
            $period = max(1, (int) $startDate->diffInDays($endDate) + 1);
            $preset = 'all';
        } else {
            $period = (int) $rawPeriod;
            if (! in_array($period, [7, 30, 90, 365], true)) {
                $period = 7;
            }

            $endDate = now()->endOfDay();
            $startDate = now()->subDays($period - 1)->startOfDay();
            $preset = (string) $period;
        }

        return [$startDate, $endDate, $period, $compare, $hasCustomRange, $preset];
    }

    public function stats(): array
    {
        $range = $this->dateRange();
        [$startDate, $endDate, $period, $compare, $hasCustomRange] = $range;
        $preset = $range[5] ?? ($hasCustomRange ? 'custom' : (string) $period);

        $isAllTime = $preset === 'all';
        $previousStartDate = $compare === 'last_year'
            ? $startDate->copy()->subYear()
            : $startDate->copy()->subDays($period);
        $previousEndDate = $compare === 'last_year'
            ? $endDate->copy()->subYear()
            : $startDate->copy()->subSecond();

        $weekStart = now()->startOfWeek();
        $customerScope = fn ($query) => $query->where(function ($userQuery) {
            $userQuery->whereNull('role')->orWhere('role', '!=', 'admin');
        });

        // Basic Stats
        $totalProducts = Product::count();
        $productsThisWeek = Product::where('created_at', '>=', $weekStart)->count();

        $totalCustomers = User::where($customerScope)->count();
        $customersThisWeek = User::where($customerScope)->where('created_at', '>=', $weekStart)->count();

        $validOrdersScope = fn (Builder $query) => $this->applyValidOrdersScope($query);
        $collectedRevenueScope = fn (Builder $query) => $this->applyCollectedRevenueScope($query);

        $totalOrders = Order::where($validOrdersScope)->count();
        $ordersInPeriod = Order::where($validOrdersScope)->whereBetween('created_at', [$startDate, $endDate])->count();
        $ordersThisWeek = Order::where($validOrdersScope)->where('created_at', '>=', $weekStart)->count();

        $allCollected = $this->collectedOrdersCollection(null, null);
        $periodCollected = $this->collectedOrdersCollection($startDate, $endDate);
        $weekCollected = $this->collectedOrdersCollection($weekStart, now()->endOfDay());
        $previousCollected = $isAllTime ? collect() : $this->collectedOrdersCollection($previousStartDate, $previousEndDate);

        $totalSales = round((float) $allCollected->sum('net_total'), 2);
        $salesInPeriod = round((float) $periodCollected->sum('net_total'), 2);
        $salesThisWeek = round((float) $weekCollected->sum('net_total'), 2);
        $previousSales = round((float) $previousCollected->sum('net_total'), 2);
        $previousOrders = $isAllTime ? 0 : Order::where($validOrdersScope)->whereBetween('created_at', [$previousStartDate, $previousEndDate])->count();

        $collectedOrdersInPeriod = $periodCollected->count();
        $previousCollectedOrders = $previousCollected->count();
        $averageOrderValue = $collectedOrdersInPeriod > 0 ? round($salesInPeriod / $collectedOrdersInPeriod, 2) : 0.0;
        $previousAverageOrderValue = $previousCollectedOrders > 0 ? round($previousSales / $previousCollectedOrders, 2) : 0.0;

        $totalExpense = (float) OrderReturn::whereIn('status', ['approved', 'refund_processed', 'completed'])->sum('refund_amount');
        $expenseInPeriod = (float) OrderReturn::whereIn('status', ['approved', 'refund_processed', 'completed'])->whereBetween('created_at', [$startDate, $endDate])->sum('refund_amount');
        $expenseThisWeek = (float) OrderReturn::whereIn('status', ['approved', 'refund_processed', 'completed'])->where('created_at', '>=', $weekStart)->sum('refund_amount');

        // Top Selling Products (based on actual collected orders, excluding cancelled/failed/refunded/RTO/uncollected COD)
        $topSellingProducts = OrderItem::select('product_id', 'product_name', DB::raw('SUM(quantity) as total_qty'), DB::raw('SUM(line_total) as total_revenue'))
            ->whereHas('order', function ($q) use ($startDate, $endDate, $collectedRevenueScope) {
                $collectedRevenueScope($q->whereBetween('created_at', [$startDate, $endDate]));
            })
            ->groupBy('product_id', 'product_name')
            ->orderBy('total_qty', 'desc')
            ->take(5)
            ->get();

        // Return Analysis
        $returnCount = OrderReturn::whereBetween('created_at', [$startDate, $endDate])->count();
        $returnRate = $ordersInPeriod > 0 ? ($returnCount / $ordersInPeriod) * 100 : 0;

        $bucketByMonth = $period > 120;
        $periodBuckets = $bucketByMonth
            ? collect()->range(0, $startDate->copy()->startOfMonth()->diffInMonths($endDate->copy()->startOfMonth()))
                ->map(fn ($offset) => $startDate->copy()->startOfMonth()->addMonths($offset))
            : collect()->range(0, $period - 1)
                ->map(fn ($offset) => $startDate->copy()->addDays($offset)->startOfDay());

        $revenueLabels = $periodBuckets->map(fn (Carbon $bucket) => $bucketByMonth ? $bucket->format('M Y') : $bucket->format('d M'))->values()->all();
        $bucketExpression = $this->bucketExpression($bucketByMonth);
        $orderBuckets = Order::query()
            ->where($validOrdersScope)
            ->whereBetween('created_at', [$startDate, $endDate])
            ->selectRaw("{$bucketExpression} as bucket, COUNT(*) as order_count")
            ->groupBy('bucket')
            ->get()
            ->keyBy('bucket');
        $collectedByBucket = $periodCollected->groupBy(function (array $row) use ($bucketByMonth): string {
            return $bucketByMonth ? $row['created_at']->format('Y-m') : $row['created_at']->toDateString();
        });
        $returnBuckets = OrderReturn::query()
            ->whereIn('status', ['approved', 'refund_processed', 'completed'])
            ->whereBetween('created_at', [$startDate, $endDate])
            ->selectRaw("{$bucketExpression} as bucket, SUM(refund_amount) as expense")
            ->groupBy('bucket')
            ->get()
            ->keyBy('bucket');

        $bucketKeys = $periodBuckets->map(fn (Carbon $bucket) => $bucketByMonth ? $bucket->format('Y-m') : $bucket->toDateString());
        $revenueSeries = $bucketKeys->map(fn ($key) => round((float) ($collectedByBucket->get($key)?->sum('net_total') ?? 0), 2))->all();
        $orderCountSeries = $bucketKeys->map(fn ($key) => (int) ($orderBuckets->get($key)->order_count ?? 0))->all();
        $collectedOrderCountSeries = $bucketKeys->map(fn ($key) => (int) ($collectedByBucket->get($key)?->count() ?? 0))->all();
        $expenseSeries = $bucketKeys->map(fn ($key) => (float) ($returnBuckets->get($key)->expense ?? 0))->all();

        $todayStart = now()->startOfDay();
        $todayEnd = now()->endOfDay();
        $ordersToday = Order::where($validOrdersScope)->whereBetween('created_at', [$todayStart, $todayEnd])->count();
        $revenueToday = round((float) $this->collectedOrdersCollection($todayStart, $todayEnd)->sum('net_total'), 2);
        $pendingFulfillment = Order::whereIn('status', ['pending', 'confirmed', 'processing', 'packed'])->count();
        $inTransit = Order::whereIn('status', ['shipped', 'out_for_delivery'])->count();
        $reviewsAwaitingReply = ProductReview::where('is_active', false)->count();
        $returnsToProcess = OrderReturn::where('status', 'pending')->count();

        $batchService = app(InventoryBatchService::class);
        $expiringBatchIds = $batchService->expiringBatchIds(true);
        $lowStockSkus = $batchService->lowStockSkus();
        $expiringBatches = count($expiringBatchIds);
        $expiredBlockedUnits = (int) InventoryBatch::expired()->where('qty_available', '>', 0)->sum('qty_available');
        $lowStockItems = $lowStockSkus->count();

        $activeProductSubscriptions = ProductSubscription::where('status', 'ACTIVE')->count();
        $activeDietSubscriptions = DietSubscription::usable()->count();
        $activeSubscriptions = $activeProductSubscriptions + $activeDietSubscriptions;
        $subscriptionsInPeriod = ProductSubscription::whereBetween('created_at', [$startDate, $endDate])->count()
            + DietSubscription::whereIn('payment_status', ['paid', 'free'])->whereBetween('created_at', [$startDate, $endDate])->count();
        $previousSubscriptions = $isAllTime
            ? 0
            : (ProductSubscription::whereBetween('created_at', [$previousStartDate, $previousEndDate])->count()
                + DietSubscription::whereIn('payment_status', ['paid', 'free'])->whereBetween('created_at', [$previousStartDate, $previousEndDate])->count());
        $subscriptionsThisWeek = ProductSubscription::where('created_at', '>=', $weekStart)->count()
            + DietSubscription::whereIn('payment_status', ['paid', 'free'])->where('created_at', '>=', $weekStart)->count();

        $productSubBuckets = ProductSubscription::query()
            ->whereBetween('created_at', [$startDate, $endDate])
            ->selectRaw("{$bucketExpression} as bucket, COUNT(*) as total")
            ->groupBy('bucket')
            ->pluck('total', 'bucket');
        $dietSubBuckets = DietSubscription::query()
            ->whereIn('payment_status', ['paid', 'free'])
            ->whereBetween('created_at', [$startDate, $endDate])
            ->selectRaw("{$bucketExpression} as bucket, COUNT(*) as total")
            ->groupBy('bucket')
            ->pluck('total', 'bucket');
        $subscriptionSeries = $bucketKeys->map(fn ($key) => (int) ($productSubBuckets->get($key, 0) + $dietSubBuckets->get($key, 0)))->all();

        $zoneSales = $this->zoneSales($periodCollected);
        $recentOrders = Order::with(['items', 'user'])
            ->where($validOrdersScope)
            ->latest()
            ->take(8)
            ->get();

        $commercial = $this->buildCommercialMetrics($startDate, $endDate, $lowStockSkus, $periodCollected);
        $needsAttention = $this->buildNeedsAttention($lowStockSkus, $expiringBatchIds);
        $retention = $this->buildRetention();

        return [
            'stats' => [
                'total_products' => $totalProducts,
                'products_this_week' => $productsThisWeek,
                'total_customers' => $totalCustomers,
                'customers_this_week' => $customersThisWeek,
                'total_orders' => $totalOrders,
                'orders_in_period' => $ordersInPeriod,
                'collected_orders_in_period' => $collectedOrdersInPeriod,
                'orders_this_week' => $ordersThisWeek,
                'total_sales' => $totalSales,
                'sales_in_period' => $salesInPeriod,
                'sales_this_week' => $salesThisWeek,
                'average_order_value' => $averageOrderValue,
                'total_expense' => $totalExpense,
                'expense_in_period' => $expenseInPeriod,
                'expense_this_week' => $expenseThisWeek,
                'return_count' => $returnCount,
                'return_rate' => $returnRate,
                'active_subscriptions' => $activeSubscriptions,
                'active_product_subscriptions' => $activeProductSubscriptions,
                'active_diet_subscriptions' => $activeDietSubscriptions,
                'subscriptions_in_period' => $subscriptionsInPeriod,
                'subscriptions_this_week' => $subscriptionsThisWeek,
            ],
            'commercial' => $commercial,
            'needsAttention' => $needsAttention,
            'retention' => $retention,
            'deltas' => [
                'sales' => $this->percentChange($salesInPeriod, $previousSales),
                'orders' => $this->percentChange($ordersInPeriod, $previousOrders),
                'average_order_value' => $this->percentChange($averageOrderValue, $previousAverageOrderValue),
                'subscriptions' => $this->percentChange($subscriptionsInPeriod, $previousSubscriptions),
            ],
            'abs_deltas' => [
                'sales' => round($salesInPeriod - $previousSales, 2),
                'orders' => $ordersInPeriod - $previousOrders,
                'average_order_value' => round($averageOrderValue - $previousAverageOrderValue, 2),
                'subscriptions' => $subscriptionsInPeriod - $previousSubscriptions,
            ],
            'previous' => [
                'sales' => round($previousSales, 2),
                'orders' => $previousOrders,
                'average_order_value' => round($previousAverageOrderValue, 2),
                'subscriptions' => $previousSubscriptions,
            ],
            'snapshot' => [
                'orders_today' => $ordersToday,
                'revenue_today' => $revenueToday,
                'pending_fulfillment' => $pendingFulfillment,
                'in_transit' => $inTransit,
                'returns_to_process' => $returnsToProcess,
                'reviews_awaiting_reply' => $reviewsAwaitingReply,
                'expiring_batches' => $expiringBatches,
                'expired_blocked_units' => $expiredBlockedUnits,
                'low_stock_items' => $lowStockItems,
            ],
            'revenueChart' => [
                'labels' => $revenueLabels,
                'revenue' => $revenueSeries,
                'expense' => $expenseSeries,
                'orders' => $orderCountSeries,
                'subscriptions' => $subscriptionSeries,
                'aov' => collect($revenueSeries)->map(function ($revenue, $index) use ($collectedOrderCountSeries) {
                    $orders = (int) ($collectedOrderCountSeries[$index] ?? 0);

                    return $orders > 0 ? round((float) $revenue / $orders, 2) : 0;
                })->values()->all(),
            ],
            'zoneSales' => $zoneSales,
            'topSellingProducts' => $topSellingProducts,
            'recentOrders' => $recentOrders,
            'filters' => [
                'period' => $period,
                'preset' => $preset,
                'compare' => $compare,
                'is_custom_range' => $hasCustomRange,
                'start_date' => $startDate->toDateString(),
                'end_date' => $endDate->toDateString(),
            ],
        ];
    }

    private function percentChange(float|int $current, float|int $previous): float
    {
        if ((float) $previous === 0.0) {
            return (float) $current > 0 ? 100.0 : 0.0;
        }

        return round((($current - $previous) / $previous) * 100, 1);
    }

    private function bucketExpression(bool $byMonth): string
    {
        $driver = DB::connection()->getDriverName();

        if (! $byMonth) {
            return 'DATE(created_at)';
        }

        return match ($driver) {
            'sqlite' => "strftime('%Y-%m', created_at)",
            'pgsql' => "TO_CHAR(DATE_TRUNC('month', created_at), 'YYYY-MM')",
            default => "DATE_FORMAT(created_at, '%Y-%m')",
        };
    }

    private function earliestRecordDate(): Carbon
    {
        $dates = array_filter([
            Order::min('created_at'),
            OrderReturn::min('created_at'),
            ProductSubscription::min('created_at'),
            DietSubscription::min('created_at'),
        ]);

        if ($dates === []) {
            return now()->startOfMonth();
        }

        return Carbon::parse(min($dates))->startOfDay();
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

    /**
     * Realized cash-collected orders only:
     * - Online payments once paid (or partially refunded), excluding cancelled/returned/RTO.
     * - COD orders only once delivered AND cash collected (paid/partially refunded), excluding RTO/cancelled/returned.
     */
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

    /**
     * Load collected orders with net_total after deducting settled/completed refunds without double subtraction.
     *
     * @return Collection<int, array{id: int, is_cod: bool, shipping_state: ?string, net_total: float, created_at: Carbon}>
     */
    private function collectedOrdersCollection(?Carbon $startDate, ?Carbon $endDate): Collection
    {
        $query = $this->applyCollectedRevenueScope(Order::query());

        if ($startDate !== null && $endDate !== null) {
            $query->whereBetween('created_at', [$startDate, $endDate]);
        }

        $orders = $query->get(['id', 'payment_method', 'shipping_state', 'grand_total', 'created_at']);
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
            $netTotal = round(max(0.0, $gross - min($gross, $refunded)), 2);
            $method = strtolower(trim((string) $order->payment_method));

            return [
                'id' => (int) $order->id,
                'is_cod' => in_array($method, ['cod', 'cash_on_delivery'], true),
                'shipping_state' => $order->shipping_state,
                'net_total' => $netTotal,
                'created_at' => $order->created_at ? Carbon::parse($order->created_at) : now(),
            ];
        })->values();
    }

    private function zoneSales(Collection $periodCollected): array
    {
        $totals = ['North' => 0.0, 'South' => 0.0, 'West' => 0.0, 'East' => 0.0];
        $otherTotal = 0.0;

        foreach ($periodCollected as $row) {
            $state = $this->canonicalState($row['shipping_state']);
            $zone = $this->zoneForState($state);
            if ($zone === null) {
                $otherTotal += (float) $row['net_total'];
            } else {
                $totals[$zone] += (float) $row['net_total'];
            }
        }

        if ($otherTotal > 0) {
            $totals['Other'] = round($otherTotal, 2);
        }

        $grandTotal = array_sum($totals);

        return collect($totals)->map(fn ($value, $zone) => [
            'zone' => $zone,
            'total' => round($value, 2),
            'percent' => $grandTotal > 0 ? round(($value / $grandTotal) * 100, 1) : 0,
        ])->values()->all();
    }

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

    private function zoneForState(?string $state): ?string
    {
        foreach (self::ZONE_STATES as $zone => $states) {
            if (in_array($state, $states, true)) {
                return $zone;
            }
        }

        return null;
    }

    /** Builds period commercial metrics: Prepaid/COD split, RTO%, Repeat Customer%, Conversion & Abandoned Carts, Low Stock. */
    private function buildCommercialMetrics(Carbon $startDate, Carbon $endDate, Collection $lowStockSkus, Collection $periodCollected): array
    {
        $split = $this->applyValidOrdersScope(Order::query())
            ->whereBetween('created_at', [$startDate, $endDate])
            ->selectRaw("
                SUM(CASE WHEN LOWER(COALESCE(payment_method, '')) IN ('cod', 'cash_on_delivery') THEN 1 ELSE 0 END) as cod_orders,
                SUM(CASE WHEN LOWER(COALESCE(payment_method, '')) NOT IN ('cod', 'cash_on_delivery') THEN 1 ELSE 0 END) as prepaid_orders
            ")
            ->first();

        $prepaidOrders = (int) ($split->prepaid_orders ?? 0);
        $codOrders = (int) ($split->cod_orders ?? 0);
        $prepaidRevenue = round((float) $periodCollected->where('is_cod', false)->sum('net_total'), 2);
        $codRevenue = round((float) $periodCollected->where('is_cod', true)->sum('net_total'), 2);
        $totalActiveOrders = $prepaidOrders + $codOrders;
        $totalSplitRevenue = $prepaidRevenue + $codRevenue;

        $dispatchedOrders = Order::query()
            ->whereBetween('created_at', [$startDate, $endDate])
            ->where(function ($q) {
                $q->whereIn('status', ['shipped', 'delivered', 'returned'])
                    ->orWhereNotNull('awb_code');
            })
            ->get(['id', 'status', 'shiprocket_status']);

        $rtoCount = $dispatchedOrders->filter(function (Order $order) {
            return $order->status === 'returned'
                || ShipmentService::classify($order->shiprocket_status) === 'rto';
        })->count();
        $dispatchedCount = $dispatchedOrders->count();
        $rtoRate = $dispatchedCount > 0 ? round(($rtoCount / $dispatchedCount) * 100, 1) : 0.0;

        $periodCustomerIds = $this->applyValidOrdersScope(Order::query())
            ->whereBetween('created_at', [$startDate, $endDate])
            ->whereNotNull('user_id')
            ->distinct()
            ->pluck('user_id');

        $activeCustomerCount = $periodCustomerIds->count();
        $repeatCustomerCount = $activeCustomerCount > 0
            ? $this->applyValidOrdersScope(Order::query())
                ->whereIn('user_id', $periodCustomerIds)
                ->select('user_id')
                ->groupBy('user_id')
                ->havingRaw('COUNT(*) >= 2')
                ->pluck('user_id')
                ->count()
            : 0;
        $repeatCustomerRate = $activeCustomerCount > 0
            ? round(($repeatCustomerCount / $activeCustomerCount) * 100, 1)
            : 0.0;

        $abandonedCutoff = now()->subMinutes(self::ABANDONED_CART_MINUTES);
        $abandonedCarts = Cart::query()
            ->has('items')
            ->where('updated_at', '<=', $abandonedCutoff)
            ->with([
                'user:id,name,email',
                'items.product:id,name,base_price',
                'items.productVariant:id,price',
            ])
            ->latest('updated_at')
            ->get();

        $abandonedCartsCount = $abandonedCarts->count();
        $abandonedCartsValue = (float) $abandonedCarts->sum(function (Cart $cart) {
            return $cart->items->sum(function ($item) {
                $unit = (float) ($item->productVariant?->price ?? $item->product?->base_price ?? 0);

                return $unit * (int) $item->quantity;
            });
        });

        $periodAbandonedCount = Cart::query()
            ->has('items')
            ->whereBetween('updated_at', [$startDate, $endDate])
            ->where('updated_at', '<=', $abandonedCutoff)
            ->count();

        $sessionsCount = Schema::hasTable('storefront_traffic_daily')
            ? (int) StorefrontTrafficDaily::query()
                ->whereBetween('traffic_date', [$startDate->toDateString(), $endDate->toDateString()])
                ->sum('sessions_count')
            : 0;

        $cartConversionRate = ($totalActiveOrders + $periodAbandonedCount) > 0
            ? round(($totalActiveOrders / ($totalActiveOrders + $periodAbandonedCount)) * 100, 1)
            : 0.0;
        $sessionConversionRate = $sessionsCount > 0
            ? round(($totalActiveOrders / $sessionsCount) * 100, 2)
            : null;

        return [
            'prepaid_orders' => $prepaidOrders,
            'cod_orders' => $codOrders,
            'prepaid_revenue' => $prepaidRevenue,
            'cod_revenue' => $codRevenue,
            'prepaid_order_pct' => $totalActiveOrders > 0 ? round(($prepaidOrders / $totalActiveOrders) * 100, 1) : 0.0,
            'cod_order_pct' => $totalActiveOrders > 0 ? round(($codOrders / $totalActiveOrders) * 100, 1) : 0.0,
            'prepaid_revenue_pct' => $totalSplitRevenue > 0 ? round(($prepaidRevenue / $totalSplitRevenue) * 100, 1) : 0.0,
            'cod_revenue_pct' => $totalSplitRevenue > 0 ? round(($codRevenue / $totalSplitRevenue) * 100, 1) : 0.0,
            'dispatched_orders' => $dispatchedCount,
            'rto_orders' => $rtoCount,
            'rto_rate' => $rtoRate,
            'active_customers' => $activeCustomerCount,
            'repeat_customers' => $repeatCustomerCount,
            'repeat_customer_rate' => $repeatCustomerRate,
            'abandoned_carts_count' => $abandonedCartsCount,
            'abandoned_carts_value' => $abandonedCartsValue,
            'abandoned_carts_in_period' => $periodAbandonedCount,
            'storefront_sessions' => $sessionsCount,
            'conversion_rate' => $sessionConversionRate ?? $cartConversionRate,
            'conversion_basis' => $sessionConversionRate !== null ? 'sessions' : 'cart_checkout',
            'cart_conversion_rate' => $cartConversionRate,
            'low_stock_count' => $lowStockSkus->count(),
            'out_of_stock_count' => $lowStockSkus->where('stock', 0)->count(),
        ];
    }

    /** Builds Needs Immediate Attention actionable queues. */
    private function buildNeedsAttention(Collection $lowStockSkus, array $expiringBatchIds): array
    {
        $paidAwaitingBase = Order::query()
            ->where('payment_status', 'paid')
            ->whereIn('status', ['pending', 'confirmed', 'processing', 'packed']);
        $paidAwaitingCount = (clone $paidAwaitingBase)->count();
        $paidAwaitingItems = (clone $paidAwaitingBase)
            ->orderBy('created_at')
            ->take(6)
            ->get(['id', 'order_number', 'customer_name', 'status', 'grand_total', 'created_at']);

        $failedPaymentsBase = Order::query()->where('payment_status', 'failed');
        $failedPaymentsCount = (clone $failedPaymentsBase)->count();
        $failedPaymentsItems = (clone $failedPaymentsBase)
            ->with('latestPayment')
            ->latest('id')
            ->take(6)
            ->get(['id', 'order_number', 'customer_name', 'payment_method', 'grand_total', 'created_at']);

        $delayCutoff = now()->subHours(self::DELAYED_SHIPMENT_HOURS);
        $inFlightOrders = Order::query()
            ->whereNotIn('status', ['delivered', 'cancelled', 'returned'])
            ->where(function ($q) {
                $q->where('status', 'shipped')->orWhereNotNull('awb_code');
            })
            ->orderByRaw('COALESCE(shiprocket_status_at, placed_at, created_at) ASC')
            ->get(['id', 'order_number', 'customer_name', 'awb_code', 'courier_name', 'shiprocket_status', 'shiprocket_status_at', 'placed_at', 'created_at', 'updated_at']);

        $delayedCollection = $inFlightOrders->filter(function (Order $order) use ($delayCutoff) {
            $bucket = ShipmentService::classify($order->shiprocket_status);
            if (in_array($bucket, ['delivered', 'cancelled', 'rto', 'ndr'], true)) {
                return false;
            }
            $lastTouch = $order->shiprocket_status_at ?? $order->updated_at ?? $order->placed_at ?? $order->created_at;

            return $lastTouch && Carbon::parse($lastTouch)->lte($delayCutoff);
        })->values();

        $deliveryFailuresCollection = Order::query()
            ->whereNotIn('status', ['cancelled', 'delivered'])
            ->whereNotNull('shiprocket_status')
            ->latest('shiprocket_status_at')
            ->get(['id', 'order_number', 'customer_name', 'awb_code', 'courier_name', 'shiprocket_status', 'shiprocket_status_at'])
            ->filter(fn (Order $order) => in_array(ShipmentService::classify($order->shiprocket_status), ['ndr', 'rto'], true))
            ->values();

        $openReturnStatuses = array_values(array_diff(OrderFlow::ACTIVE_RETURN_STATUSES, ['completed']));
        $openReturnsBase = OrderReturn::query()->whereIn('status', $openReturnStatuses);
        $openReturnsCount = (clone $openReturnsBase)->count();
        $openReturnItems = (clone $openReturnsBase)
            ->with('order:id,order_number,customer_name')
            ->latest('id')
            ->take(6)
            ->get();

        $cancelledPaidOrdersBase = Order::query()
            ->where('status', 'cancelled')
            ->where('payment_status', 'paid');
        $cancelledPaidCount = (clone $cancelledPaidOrdersBase)->count();
        $cancelledPaidItems = (clone $cancelledPaidOrdersBase)
            ->latest('id')
            ->take(6)
            ->get(['id', 'order_number', 'customer_name', 'grand_total', 'updated_at']);

        $pendingRefundItems = collect();
        foreach ($openReturnItems as $return) {
            $pendingRefundItems->push([
                'type' => 'return',
                'ref' => '#'.$return->return_number,
                'customer' => $return->order?->customer_name ?? 'Customer',
                'amount' => (float) $return->refund_amount,
                'status_label' => OrderFlow::returnStatusLabel($return->status),
                'url' => route('admin.ecommerce.order-returns.show', $return),
            ]);
        }
        foreach ($cancelledPaidItems as $order) {
            $pendingRefundItems->push([
                'type' => 'cancelled_order',
                'ref' => '#'.$order->order_number,
                'customer' => $order->customer_name ?? 'Customer',
                'amount' => (float) $order->grand_total,
                'status_label' => 'Cancelled · Paid',
                'url' => route('admin.ecommerce.orders.show', $order),
            ]);
        }

        $expiringBatchRows = InventoryBatch::query()
            ->with(['product:id,name,expiry_alert_days', 'productVariant:id,name'])
            ->whereIn('id', $expiringBatchIds === [] ? [0] : $expiringBatchIds)
            ->orderBy('expiry_date')
            ->take(6)
            ->get();

        return [
            'counts' => [
                'paid_awaiting_dispatch' => $paidAwaitingCount,
                'failed_payments' => $failedPaymentsCount,
                'delayed_shipments' => $delayedCollection->count(),
                'delivery_failures' => $deliveryFailuresCollection->count(),
                'pending_refunds' => $openReturnsCount + $cancelledPaidCount,
                'low_stock' => $lowStockSkus->count(),
                'expiring_batches' => count($expiringBatchIds),
            ],
            'total_issues' => $paidAwaitingCount
                + $failedPaymentsCount
                + $delayedCollection->count()
                + $deliveryFailuresCollection->count()
                + ($openReturnsCount + $cancelledPaidCount)
                + $lowStockSkus->count()
                + count($expiringBatchIds),
            'items' => [
                'paid_awaiting_dispatch' => $paidAwaitingItems,
                'failed_payments' => $failedPaymentsItems,
                'delayed_shipments' => $delayedCollection->take(6),
                'delivery_failures' => $deliveryFailuresCollection->take(6),
                'pending_refunds' => $pendingRefundItems->take(6),
                'low_stock' => $lowStockSkus->take(6),
                'expiring_batches' => $expiringBatchRows,
            ],
        ];
    }

    /** Builds Retention queues: reorder due customers, renewals due, and failed autopay collections. */
    private function buildRetention(): array
    {
        $now = now();
        $renewalUntil = $now->copy()->addDays(self::RENEWAL_LOOKAHEAD_DAYS)->endOfDay();

        $recentDeliveredOrders = Order::query()
            ->where('status', 'delivered')
            ->whereNotNull('user_id')
            ->whereBetween('created_at', [$now->copy()->subDays(180), $now])
            ->with([
                'user:id,name,email,phone',
                'items.product:id,name,reorder_cycle_days',
            ])
            ->orderByDesc('created_at')
            ->get(['id', 'order_number', 'user_id', 'customer_name', 'customer_email', 'placed_at', 'created_at']);

        $deliveredUserIds = $recentDeliveredOrders->pluck('user_id')->unique()->values();
        $latestNonCancelledByUser = $deliveredUserIds->isNotEmpty()
            ? Order::query()
                ->whereIn('user_id', $deliveredUserIds)
                ->where('status', '!=', 'cancelled')
                ->selectRaw('user_id, MAX(created_at) as last_ordered_at')
                ->groupBy('user_id')
                ->pluck('last_ordered_at', 'user_id')
            : collect();

        $activeSubPairs = $deliveredUserIds->isNotEmpty()
            ? ProductSubscription::query()
                ->whereIn('user_id', $deliveredUserIds)
                ->whereIn('status', ['ACTIVE', 'INITIALIZED', 'PAUSED', 'CUSTOMER_PAUSED'])
                ->get(['user_id', 'product_id'])
                ->map(fn ($sub) => $sub->user_id.':'.$sub->product_id)
                ->flip()
            : collect();

        $reorderDue = collect();
        $seenUsers = [];
        foreach ($recentDeliveredOrders as $order) {
            if (isset($seenUsers[$order->user_id])) {
                continue;
            }
            $seenUsers[$order->user_id] = true;

            $latestOrderAt = $latestNonCancelledByUser->get($order->user_id);
            if ($latestOrderAt && Carbon::parse($latestOrderAt)->gt($order->created_at)) {
                continue;
            }

            $deliveredAt = $order->placed_at ?? $order->created_at;
            if (! $deliveredAt) {
                continue;
            }
            $daysElapsed = (int) Carbon::parse($deliveredAt)->diffInDays($now);

            foreach ($order->items as $item) {
                $cycleDays = (int) ($item->product?->reorder_cycle_days ?? 0);
                if ($cycleDays <= 0 || $daysElapsed < $cycleDays) {
                    continue;
                }
                if ($item->product_id && $activeSubPairs->has($order->user_id.':'.$item->product_id)) {
                    continue;
                }

                $reorderDue->push([
                    'user_id' => $order->user_id,
                    'customer_name' => $order->user?->name ?? $order->customer_name ?? 'Customer',
                    'customer_email' => $order->user?->email ?? $order->customer_email,
                    'product_name' => $item->product?->name ?? $item->product_name,
                    'order_number' => $order->order_number,
                    'days_since' => $daysElapsed,
                    'cycle_days' => $cycleDays,
                    'overdue_days' => $daysElapsed - $cycleDays,
                ]);
                break;
            }
        }
        $reorderDue = $reorderDue->sortByDesc('overdue_days')->values();

        $productRenewals = ProductSubscription::query()
            ->with(['user:id,name,email', 'product:id,name', 'plan:id,duration_months'])
            ->where('status', 'ACTIVE')
            ->whereColumn('cycles_completed', '<', 'max_cycles')
            ->whereNotNull('next_billing_at')
            ->whereBetween('next_billing_at', [$now->copy()->startOfDay(), $renewalUntil])
            ->orderBy('next_billing_at')
            ->get();

        $dietRenewals = DietSubscription::query()
            ->with(['user:id,name,email', 'subscriptionPlan:id,name'])
            ->where('status', 'active')
            ->whereIn('payment_status', ['paid', 'free'])
            ->whereNotNull('expires_at')
            ->whereBetween('expires_at', [$now->copy()->startOfDay(), $renewalUntil])
            ->orderBy('expires_at')
            ->get();

        $renewalsDue = collect();
        foreach ($productRenewals as $sub) {
            $renewalsDue->push([
                'kind' => 'Product',
                'customer_name' => $sub->user?->name ?? 'Customer',
                'customer_email' => $sub->user?->email,
                'title' => ($sub->product?->name ?? 'Subscription').' · Cycle '.($sub->cycles_completed + 1).'/'.$sub->max_cycles,
                'amount' => (float) $sub->nextCycleAmount(),
                'due_at' => $sub->next_billing_at,
                'url' => route('admin.ecommerce.product-subscriptions.show', $sub),
            ]);
        }
        foreach ($dietRenewals as $diet) {
            $renewalsDue->push([
                'kind' => 'Diet',
                'customer_name' => $diet->user?->name ?? 'Customer',
                'customer_email' => $diet->user?->email,
                'title' => $diet->subscriptionPlan?->name ?? 'Diet Plan',
                'amount' => null,
                'due_at' => $diet->expires_at,
                'url' => route('admin.nutrition.diet-subscriptions.index'),
            ]);
        }
        $renewalsDue = $renewalsDue->sortBy(fn ($r) => optional($r['due_at'])->timestamp ?? PHP_INT_MAX)->values();

        $failedAutopayBase = ProductSubscription::query()
            ->with(['user:id,name,email,phone', 'product:id,name'])
            ->where(function ($q) {
                $q->where('last_payment_status', 'FAILED')
                    ->orWhereIn('status', ['ON_HOLD', 'FAILED']);
            })
            ->latest('updated_at');
        $failedAutopayCount = (clone $failedAutopayBase)->count();
        $failedAutopayItems = (clone $failedAutopayBase)->take(6)->get();

        return [
            'counts' => [
                'due_reorder' => $reorderDue->count(),
                'renewals_due' => $renewalsDue->count(),
                'failed_autopay' => $failedAutopayCount,
            ],
            'items' => [
                'due_reorder' => $reorderDue->take(6),
                'renewals_due' => $renewalsDue->take(6),
                'failed_autopay' => $failedAutopayItems,
            ],
        ];
    }
}
