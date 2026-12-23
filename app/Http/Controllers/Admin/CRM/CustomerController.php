<?php

namespace App\Http\Controllers\Admin\CRM;

use App\Http\Controllers\Admin\ResourceIndexFallbacks;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\CRM\CustomerRequest;
use App\Models\CustomerAddress;
use App\Models\Order;
use App\Models\OrderReturn;
use App\Models\ProductReview;
use App\Models\User;
use App\Services\Checkout\StateCityService;
use App\Services\Loyalty\CoinLedgerService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;

class CustomerController extends Controller
{
    use ResourceIndexFallbacks;

    public function index(Request $request, StateCityService $stateCityService)
    {
        $search = trim((string) $request->input('search', ''));
        $rawState = trim((string) $request->input('state', ''));
        $rawCity = trim((string) $request->input('city', ''));
        $status = trim((string) $request->input('status', ''));

        $stateInfo = $rawState !== '' ? $stateCityService->resolveStateInfo($rawState) : null;
        $selectedState = $stateInfo ? (string) $stateInfo['code'] : $rawState;

        $query = User::where('role', 'customer')
            ->withCount('orders')
            ->withSum([
                'coinTransactions as pending_coins_balance' => fn ($q) => $q->where('type', 'earned')->where('status', 'pending'),
            ], 'amount')
            ->with([
                'customerAddresses' => fn ($q) => $q->orderByDesc('is_default_shipping')->latest('id'),
                'orders' => fn ($q) => $q->latest('id')->select(['id', 'user_id', 'shipping_city', 'shipping_state']),
            ]);

        if ($search !== '') {
            $numericId = ltrim($search, '#');
            $query->where(function ($q) use ($search, $numericId) {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('email', 'like', "%{$search}%")
                    ->orWhere('phone', 'like', "%{$search}%")
                    ->orWhereHas('customerAddresses', function ($addrQ) use ($search) {
                        $addrQ->where('full_name', 'like', "%{$search}%")
                            ->orWhere('phone', 'like', "%{$search}%")
                            ->orWhere('city', 'like', "%{$search}%")
                            ->orWhere('state', 'like', "%{$search}%")
                            ->orWhere('postal_code', 'like', "%{$search}%");
                    });

                if ($numericId !== '' && ctype_digit($numericId)) {
                    $q->orWhere('id', (int) $numericId);
                }
            });
        }

        if ($rawState !== '' || $rawCity !== '') {
            $query->where(function ($outer) use ($rawState, $stateInfo, $rawCity) {
                $outer->whereHas('customerAddresses', function ($addrQ) use ($rawState, $stateInfo, $rawCity) {
                    $this->applyLocationConditions($addrQ, 'state', 'city', $rawState, $stateInfo, $rawCity);
                })->orWhereHas('orders', function ($orderQ) use ($rawState, $stateInfo, $rawCity) {
                    $this->applyLocationConditions($orderQ, 'shipping_state', 'shipping_city', $rawState, $stateInfo, $rawCity);
                });
            });
        }

        if ($status === 'active') {
            $query->where('is_active', true);
        } elseif ($status === 'inactive') {
            $query->where('is_active', false);
        }

        $customers = $query->orderBy('created_at', 'desc')->paginate(25)->withQueryString();

        $states = $stateCityService->checkoutStates();
        $cities = $this->districtOptionsForState($stateCityService, $rawState, $stateInfo, $rawCity);

        $statusCounts = [
            'all' => User::where('role', 'customer')->count(),
            'active' => User::where('role', 'customer')->where('is_active', true)->count(),
            'inactive' => User::where('role', 'customer')->where('is_active', false)->count(),
        ];

        return view('admin.crm.customers.index', compact(
            'customers',
            'states',
            'cities',
            'selectedState',
            'rawCity',
            'status',
            'search',
            'statusCounts'
        ));
    }

    /** Full customer profile: contact details, addresses, order history, spend, coins, subscriptions, reviews. */
    public function show(User $customer)
    {
        abort_unless($customer->role === 'customer', 404);

        $customer->load('customerAddresses');

        $orderAggregate = $customer->orders()
            ->selectRaw("
                COUNT(*) as orders_placed,
                SUM(CASE WHEN status = 'cancelled' THEN 1 ELSE 0 END) as orders_cancelled,
                COALESCE(SUM(CASE WHEN status != 'cancelled' AND payment_status = 'paid' THEN grand_total ELSE 0 END), 0) as lifetime_spend,
                COALESCE(AVG(CASE WHEN status != 'cancelled' AND payment_status = 'paid' THEN grand_total ELSE NULL END), 0) as average_order,
                MIN(CASE WHEN status != 'cancelled' THEN COALESCE(placed_at, created_at) ELSE NULL END) as first_order_at,
                MAX(CASE WHEN status != 'cancelled' THEN COALESCE(placed_at, created_at) ELSE NULL END) as last_order_at
            ")
            ->first();

        $stats = [
            'orders_placed' => (int) ($orderAggregate->orders_placed ?? 0),
            'orders_cancelled' => (int) ($orderAggregate->orders_cancelled ?? 0),
            // Lifetime spend = paid orders that are not cancelled. Refunds are not subtracted.
            'lifetime_spend' => (float) ($orderAggregate->lifetime_spend ?? 0),
            'average_order' => (float) ($orderAggregate->average_order ?? 0),
            'first_order_at' => $orderAggregate?->first_order_at ? Carbon::parse($orderAggregate->first_order_at) : null,
            'last_order_at' => $orderAggregate?->last_order_at ? Carbon::parse($orderAggregate->last_order_at) : null,
            'returns' => OrderReturn::whereHas('order', fn ($q) => $q->where('user_id', $customer->id))->count(),
            'support_tickets' => $customer->supportTickets()->count(),
            'reviews' => ProductReview::where('user_id', $customer->id)->count(),
            'coins_earned' => (int) $customer->coinTransactions()->where('type', 'earned')->where('status', '!=', 'cancelled')->sum('amount'),
            'pending_coins' => (int) $customer->coinTransactions()->where('type', 'earned')->where('status', 'pending')->sum('amount'),
        ];

        $orders = $customer->orders()
            ->withCount('items')
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->limit(50)
            ->get();

        $coinTransactions = $customer->coinTransactions()
            ->with('order:id,order_number')
            ->orderByDesc('id')
            ->limit(25)
            ->get();

        $subscriptions = $customer->dietSubscriptions()
            ->with('subscriptionPlan:id,name')
            ->orderByDesc('id')
            ->get()
            ->each(function ($subscription) {
                // Same rule as DietSubscription::scopeUsable.
                $subscription->setAttribute('is_currently_active',
                    $subscription->status === 'active'
                    && in_array($subscription->payment_status, ['paid', 'free'], true)
                    && ($subscription->expires_at === null || $subscription->expires_at->isFuture())
                );
            });

        $productSubscriptions = $customer->productSubscriptions()
            ->with(['plan:id,duration_months,badge_text', 'product:id,name', 'variant:id,name'])
            ->withCount('orders')
            ->orderByDesc('id')
            ->get();

        $reviews = ProductReview::where('user_id', $customer->id)
            ->with('product:id,name')
            ->orderByDesc('id')
            ->limit(10)
            ->get();

        // Addresses that were actually used for shipping, newest first, de-duplicated.
        $orderAddresses = $customer->orders()
            ->whereNotNull('shipping_address_line_1')
            ->orderByDesc('id')
            ->limit(25)
            ->get(['shipping_name', 'shipping_phone', 'shipping_address_line_1', 'shipping_address_line_2', 'shipping_city', 'shipping_state', 'shipping_postal_code'])
            ->unique(fn ($o) => strtolower(trim($o->shipping_address_line_1.'|'.$o->shipping_postal_code)))
            ->take(5);

        return view('admin.crm.customers.show', compact(
            'customer', 'stats', 'orders', 'coinTransactions', 'subscriptions', 'productSubscriptions', 'reviews', 'orderAddresses'
        ));
    }

    public function store(CustomerRequest $request)
    {
        $validated = $request->validated();

        User::create([
            'name' => $validated['name'],
            'email' => $validated['email'],
            'phone' => $validated['phone'] ?? null,
            'password' => Hash::make($validated['password']),
            'role' => 'customer',
            'is_active' => $request->boolean('is_active'),
        ]);

        return redirect()->back()->with('success', 'Customer created successfully.');
    }

    public function update(CustomerRequest $request, User $customer)
    {
        $validated = $request->validated();

        $data = [
            'name' => $validated['name'],
            'email' => $validated['email'],
            'phone' => $validated['phone'] ?? null,
            'is_active' => $request->boolean('is_active'),
        ];

        if ($request->filled('password')) {
            $data['password'] = Hash::make($request->password);
        }

        $customer->update($data);

        return redirect()->back()->with('success', 'Customer updated successfully.');
    }

    public function destroy(User $customer)
    {
        if ($customer->role !== 'customer') {
            return redirect()->back()->with('error', 'Cannot delete admin users.');
        }

        $customer->delete();

        return redirect()->back()->with('success', 'Customer deleted successfully.');
    }

    public function getCities(Request $request, StateCityService $stateCityService)
    {
        $rawState = trim((string) $request->query('state', ''));
        $stateInfo = $rawState !== '' ? $stateCityService->resolveStateInfo($rawState) : null;

        return response()->json([
            'cities' => $this->districtOptionsForState($stateCityService, $rawState, $stateInfo),
        ]);
    }

    private function applyLocationConditions($query, string $stateColumn, string $cityColumn, string $rawState, ?array $stateInfo, string $rawCity): void
    {
        if ($rawState !== '') {
            $this->applyStateCondition($query, $stateColumn, $rawState, $stateInfo);
        }

        if ($rawCity !== '') {
            $query->where($cityColumn, 'like', '%'.$rawCity.'%');
        }
    }

    private function applyStateCondition($query, string $column, string $rawState, ?array $stateInfo): void
    {
        if ($stateInfo) {
            $code = (string) $stateInfo['code'];
            $name = trim((string) $stateInfo['name']);

            $query->where(function ($q) use ($column, $code, $name) {
                $q->whereRaw('LOWER(TRIM('.$column.')) = ?', [strtolower($code)]);
                if ($name !== '') {
                    $q->orWhere($column, 'like', '%'.$name.'%');
                }
            });

            return;
        }

        $query->where($column, 'like', '%'.$rawState.'%');
    }

    /**
     * Combine StateCityService districts with any saved customer/order cities so the
     * district dropdown works both with a chosen state and under "All States".
     */
    private function districtOptionsForState(StateCityService $stateCityService, string $rawState, ?array $stateInfo, string $selectedCity = ''): array
    {
        $catalogCities = $rawState !== ''
            ? ($stateCityService->checkoutCitiesForState($rawState) ?? [])
            : [];

        $addressCitiesQuery = CustomerAddress::query()
            ->whereHas('user', fn ($q) => $q->where('role', 'customer'))
            ->whereNotNull('city')
            ->where('city', '!=', '');

        $orderCitiesQuery = Order::query()
            ->whereHas('user', fn ($q) => $q->where('role', 'customer'))
            ->whereNotNull('shipping_city')
            ->where('shipping_city', '!=', '');

        if ($rawState !== '') {
            $this->applyStateCondition($addressCitiesQuery, 'state', $rawState, $stateInfo);
            $this->applyStateCondition($orderCitiesQuery, 'shipping_state', $rawState, $stateInfo);
        }

        $savedAddressCities = $addressCitiesQuery->distinct()->pluck('city')->all();
        $savedOrderCities = $orderCitiesQuery->distinct()->pluck('shipping_city')->all();

        $merged = collect(array_merge($catalogCities, $savedAddressCities, $savedOrderCities))
            ->map(fn ($city) => trim((string) $city))
            ->filter(fn ($city) => $city !== '')
            ->unique(fn ($city) => strtolower($city));

        if ($selectedCity !== '' && ! $merged->contains(fn ($c) => strcasecmp($c, $selectedCity) === 0)) {
            $merged->push($selectedCity);
        }

        return $merged
            ->sort(SORT_NATURAL | SORT_FLAG_CASE)
            ->values()
            ->all();
    }

    public function adjustCoins(Request $request, User $customer, CoinLedgerService $ledger)
    {
        abort_unless($customer->role === 'customer', 404);

        $validated = $request->validate([
            'direction' => 'required|in:credit,debit',
            'amount' => 'required|integer|min:1|max:1000000',
            'reason' => 'required|string|min:3|max:255',
        ]);

        try {
            $ledger->adjustManually(
                $customer,
                $validated['direction'],
                (int) $validated['amount'],
                $validated['reason'],
                auth('admin')->user()
            );
        } catch (\InvalidArgumentException $e) {
            return back()->with('error', $e->getMessage())->withInput();
        }

        return back()->with('success', ucfirst($validated['direction'])."ed {$validated['amount']} NB Coins for {$customer->name}.");
    }
}
