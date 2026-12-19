<?php

namespace Tests\Feature;

use App\Models\Cart;
use App\Models\CartItem;
use App\Models\Category;
use App\Models\DietSubscription;
use App\Models\Inventory;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\OrderReturn;
use App\Models\Payment;
use App\Models\Product;
use App\Models\ProductSubscription;
use App\Models\ProductSubscriptionPlan;
use App\Models\ProductVariant;
use App\Models\StorefrontTrafficDaily;
use App\Models\SubscriptionPlan;
use App\Models\User;
use App\Services\Admin\Dashboard\DashboardOverviewService;
use App\Services\InventoryBatchService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class AdminDashboardIntelligenceTest extends TestCase
{
    use RefreshDatabase;

    private function dashboardAdmin(): User
    {
        $this->app[PermissionRegistrar::class]->forgetCachedPermissions();
        $perms = [
            Permission::findOrCreate('view dashboard', 'admin'),
            Permission::findOrCreate('view orders', 'admin'),
            Permission::findOrCreate('view customers', 'admin'),
        ];

        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        $admin->givePermissionTo($perms);

        return $admin;
    }

    public function test_storefront_traffic_middleware_tracks_unique_daily_sessions_and_skips_admin(): void
    {
        $admin = $this->dashboardAdmin();

        // Real storefront GET counts once per session per day.
        $this->get('/')->assertOk();
        $this->get('/')->assertOk();

        $todayRow = StorefrontTrafficDaily::whereDate('traffic_date', now()->toDateString())->first();
        $this->assertNotNull($todayRow);
        $this->assertSame(1, (int) $todayRow->sessions_count);
        $this->assertSame(2, (int) $todayRow->page_views_count);

        // Admin traffic does not inflate storefront sessions.
        $this->actingAs($admin, 'admin')->get(route('admin.index'))->assertOk();
        $this->assertSame(1, (int) $todayRow->fresh()->sessions_count);
    }

    public function test_dashboard_metrics_attention_queues_and_retention_sections_compute_accurately(): void
    {
        $admin = $this->dashboardAdmin();
        $category = Category::factory()->create(['is_active' => true]);

        // Product with low_stock_threshold = 5, expiry_alert_days = 40, reorder_cycle_days = 25.
        $product = Product::factory()->create([
            'category_id' => $category->id,
            'name' => 'Immunity Gummies',
            'sku' => 'IMG-01',
            'base_price' => 500,
            'low_stock_threshold' => 5,
            'expiry_alert_days' => 40,
            'reorder_cycle_days' => 25,
            'is_active' => true,
        ]);
        $variant = ProductVariant::create([
            'product_id' => $product->id,
            'name' => '30 Gummies',
            'sku' => 'IMG-01-V1',
            'price' => 500,
            'is_active' => true,
            'is_default' => true,
        ]);
        Inventory::create([
            'product_id' => $product->id,
            'product_variant_id' => $variant->id,
            'track_stock' => true,
            'is_batch_tracked' => true,
            'stock_qty' => 0,
            'low_stock_threshold' => 5,
            'is_in_stock' => false,
        ]);

        // Batch with 4 available units (<= threshold 5 -> Low stock) & expiring in 35 days (<= 40d -> Expiring).
        app(InventoryBatchService::class)->createBatch([
            'product_id' => $product->id,
            'product_variant_id' => $variant->id,
            'batch_no' => 'EXP-35-LOT',
            'mfg_date' => now()->subMonth()->toDateString(),
            'expiry_date' => now()->addDays(35)->toDateString(),
            'manufacturer_name' => 'NutriLabs',
            'qty_received' => 4,
        ], $admin->id);

        $repeatCustomer = User::factory()->create(['role' => 'customer', 'name' => 'Repeat Priya']);
        $reorderCustomer = User::factory()->create(['role' => 'customer', 'name' => 'Reorder Rahul']);
        $cartCustomer = User::factory()->create(['role' => 'customer', 'name' => 'Cart Kabir']);

        // 1. Paid awaiting dispatch (Prepaid).
        Order::factory()->create([
            'user_id' => $repeatCustomer->id,
            'order_number' => 'ORD-PREPAID-1',
            'customer_name' => $repeatCustomer->name,
            'payment_method' => 'cashfree',
            'payment_status' => 'paid',
            'status' => 'confirmed',
            'grand_total' => 1000,
            'created_at' => now()->subHours(2),
        ]);

        // 2. COD RTO order on same repeat customer (makes Repeat Customer = 1/1 in period or 1/2).
        Order::factory()->create([
            'user_id' => $repeatCustomer->id,
            'order_number' => 'ORD-COD-RTO',
            'customer_name' => $repeatCustomer->name,
            'payment_method' => 'cod',
            'payment_status' => 'pending',
            'status' => 'shipped',
            'awb_code' => 'AWB-RTO-1',
            'shiprocket_status' => 'RTO INITIATED',
            'shiprocket_status_at' => now()->subHours(4),
            'grand_total' => 500,
            'created_at' => now()->subHours(4),
        ]);

        // 3. Failed payment order.
        $failedOrder = Order::factory()->create([
            'user_id' => $cartCustomer->id,
            'order_number' => 'ORD-PAY-FAIL',
            'customer_name' => $cartCustomer->name,
            'payment_method' => 'cashfree',
            'payment_status' => 'failed',
            'status' => 'pending',
            'grand_total' => 750,
            'created_at' => now()->subHour(),
        ]);
        Payment::create([
            'order_id' => $failedOrder->id,
            'provider' => 'cashfree',
            'status' => 'failed',
            'currency' => 'INR',
            'amount' => 750,
            'failure_reason' => 'Insufficient funds',
        ]);

        // 4. Delayed shipment (> 72 hours old, still shipped, not delivered/NDR/RTO).
        Order::factory()->create([
            'user_id' => $repeatCustomer->id,
            'order_number' => 'ORD-DELAY-72',
            'customer_name' => $repeatCustomer->name,
            'payment_method' => 'cashfree',
            'payment_status' => 'paid',
            'status' => 'shipped',
            'awb_code' => 'AWB-DELAY-72',
            'shiprocket_status' => 'IN TRANSIT',
            'shiprocket_status_at' => now()->subHours(80),
            'grand_total' => 600,
            'created_at' => now()->subHours(80),
        ]);

        // 5. Pending return refund.
        OrderReturn::create([
            'order_id' => $failedOrder->id,
            'return_number' => 'RET-PEND-01',
            'reason' => 'Seal torn',
            'status' => 'pickup_scheduled',
            'refund_amount' => 500,
        ]);

        // 6. Abandoned cart (> 60 minutes old, worth 1000).
        $abandonedCart = Cart::create([
            'user_id' => $cartCustomer->id,
            'currency' => 'INR',
            'updated_at' => now()->subHours(3),
            'created_at' => now()->subHours(3),
        ]);
        CartItem::create([
            'cart_id' => $abandonedCart->id,
            'product_id' => $product->id,
            'product_variant_id' => $variant->id,
            'quantity' => 2,
        ]);
        \DB::table('carts')->where('id', $abandonedCart->id)->update(['updated_at' => now()->subHours(3)]);

        // 7. Customer due to reorder (delivered 32 days ago > 25d reorder_cycle_days, no newer order or subscription).
        $oldDelivered = Order::factory()->create([
            'user_id' => $reorderCustomer->id,
            'order_number' => 'ORD-OLD-REORDER',
            'customer_name' => $reorderCustomer->name,
            'customer_email' => $reorderCustomer->email,
            'payment_method' => 'cashfree',
            'payment_status' => 'paid',
            'status' => 'delivered',
            'grand_total' => 500,
            'placed_at' => now()->subDays(32),
            'created_at' => now()->subDays(32),
        ]);
        \DB::table('orders')->where('id', $oldDelivered->id)->update(['created_at' => now()->subDays(32)]);
        OrderItem::factory()->create([
            'order_id' => $oldDelivered->id,
            'product_id' => $product->id,
            'product_variant_id' => $variant->id,
            'product_name' => $product->name,
            'sku' => $variant->sku,
            'quantity' => 1,
            'unit_price' => 500,
            'line_total' => 500,
        ]);

        // 8. Subscription renewal due in 3 days + 1 failed autopay collection.
        $plan = ProductSubscriptionPlan::create([
            'product_id' => $product->id,
            'duration_months' => 3,
            'month_1_price' => 450,
            'recurring_price' => 420,
            'is_active' => true,
        ]);
        ProductSubscription::create([
            'user_id' => $repeatCustomer->id,
            'plan_id' => $plan->id,
            'product_id' => $product->id,
            'variant_id' => $variant->id,
            'cashfree_subscription_id' => 'CF-RENEW-1',
            'status' => 'ACTIVE',
            'cycles_completed' => 1,
            'max_cycles' => 3,
            'month_1_price' => 450,
            'recurring_price' => 420,
            'next_billing_at' => now()->addDays(3),
        ]);
        ProductSubscription::create([
            'user_id' => $cartCustomer->id,
            'plan_id' => $plan->id,
            'product_id' => $product->id,
            'variant_id' => $variant->id,
            'cashfree_subscription_id' => 'CF-FAIL-1',
            'status' => 'ON_HOLD',
            'cycles_completed' => 1,
            'max_cycles' => 3,
            'month_1_price' => 450,
            'recurring_price' => 420,
            'last_payment_status' => 'FAILED',
            'last_payment_failure_reason' => 'Mandate debit declined',
        ]);

        $dietPlan = SubscriptionPlan::create([
            'name' => 'Plus Care Plan',
            'slug' => 'plus-care-plan',
            'price' => 999,
            'monthly_price' => 999,
            'is_active' => true,
        ]);
        DietSubscription::create([
            'user_id' => $repeatCustomer->id,
            'subscription_plan_id' => $dietPlan->id,
            'model' => 'Plus Care',
            'status' => 'active',
            'payment_status' => 'paid',
            'amount_paid' => 999,
            'starts_at' => now()->subDays(26),
            'expires_at' => now()->addDays(4),
        ]);

        StorefrontTrafficDaily::recordHit(true);
        StorefrontTrafficDaily::recordHit(true);

        $data = app(DashboardOverviewService::class)->stats();

        // Only valid active orders (excludes failed & RTO): ORD-PREPAID-1 (1000) + ORD-DELAY-72 (600).
        $this->assertSame(2, $data['commercial']['prepaid_orders']);
        $this->assertSame(0, $data['commercial']['cod_orders']);
        $this->assertEquals(100.0, $data['commercial']['prepaid_order_pct']);
        $this->assertEquals(1600.0, $data['stats']['sales_in_period']);
        $this->assertSame(2, $data['stats']['orders_in_period']);
        $this->assertEquals(800.0, $data['stats']['average_order_value']);
        $this->assertEquals(50.0, $data['commercial']['rto_rate']); // 1 RTO / 2 dispatched in 7d period
        $this->assertEquals(1000.0, $data['commercial']['abandoned_carts_value']);
        $this->assertSame(1, $data['commercial']['abandoned_carts_count']);
        $this->assertSame(1, $data['commercial']['low_stock_count']);

        $this->assertSame(1, $data['needsAttention']['counts']['paid_awaiting_dispatch']);
        $this->assertSame(1, $data['needsAttention']['counts']['failed_payments']);
        $this->assertSame(1, $data['needsAttention']['counts']['delayed_shipments']);
        $this->assertSame(1, $data['needsAttention']['counts']['delivery_failures']);
        $this->assertSame(1, $data['needsAttention']['counts']['pending_refunds']);
        $this->assertSame(1, $data['needsAttention']['counts']['low_stock']);
        $this->assertSame(1, $data['needsAttention']['counts']['expiring_batches']);

        $this->assertSame(1, $data['retention']['counts']['due_reorder']);
        $this->assertSame(2, $data['retention']['counts']['renewals_due']);
        $this->assertSame(1, $data['retention']['counts']['failed_autopay']);

        $this->actingAs($admin, 'admin')
            ->get(route('admin.index'))
            ->assertOk()
            ->assertSee('Prepaid vs COD Split')
            ->assertSee('RTO Rate')
            ->assertSee('Repeat Customer %')
            ->assertSee('Needs Immediate Attention')
            ->assertSee('Retention &amp; Renewals', false)
            ->assertSee(route('admin.nutrition.diet-subscriptions.index'), false)
            ->assertSee('ORD-PREPAID-1')
            ->assertSee('EXP-35-LOT')
            ->assertSee('Reorder Rahul')
            ->assertSee('Mandate debit declined');
    }

    public function test_revenue_counts_only_collected_online_and_delivered_paid_cod_minus_refunds_and_supports_all_period(): void
    {
        $admin = $this->dashboardAdmin();
        $customer = User::factory()->create(['role' => 'customer', 'name' => 'Revenue Tester']);

        // 1. Online paid -> counted in Revenue immediately (1000).
        Order::factory()->create([
            'user_id' => $customer->id,
            'order_number' => 'ORD-REV-ONLINE',
            'payment_method' => 'cashfree',
            'payment_status' => 'paid',
            'status' => 'confirmed',
            'shipping_state' => 'Maharashtra',
            'grand_total' => 1000,
            'created_at' => now()->subDays(1),
        ]);

        // 2. Online partially refunded (800 gross - 300 completed refund = 500 net collected).
        $partialOrder = Order::factory()->create([
            'user_id' => $customer->id,
            'order_number' => 'ORD-REV-PARTIAL',
            'payment_method' => 'upi',
            'payment_status' => 'partially_refunded',
            'status' => 'delivered',
            'shipping_state' => 'Karnataka',
            'grand_total' => 800,
            'created_at' => now()->subDays(1),
        ]);
        OrderReturn::create([
            'order_id' => $partialOrder->id,
            'return_number' => 'RET-PARTIAL-1',
            'reason' => 'One item damaged',
            'status' => 'completed',
            'refund_amount' => 300,
        ]);
        Payment::create([
            'order_id' => $partialOrder->id,
            'provider' => 'cashfree',
            'transaction_type' => 'refund',
            'status' => 'refunded',
            'currency' => 'INR',
            'amount' => 300,
        ]);

        // 3. COD delivered + paid -> counted in Revenue (700).
        Order::factory()->create([
            'user_id' => $customer->id,
            'order_number' => 'ORD-REV-COD-DELIVERED',
            'payment_method' => 'cod',
            'payment_status' => 'paid',
            'status' => 'delivered',
            'shipping_state' => 'Delhi',
            'grand_total' => 700,
            'created_at' => now()->subDays(1),
        ]);

        // 4. COD shipped but NOT delivered (even if pending) -> NOT counted in Revenue, counted as active COD order.
        Order::factory()->create([
            'user_id' => $customer->id,
            'order_number' => 'ORD-COD-PENDING',
            'payment_method' => 'cod',
            'payment_status' => 'pending',
            'status' => 'shipped',
            'shipping_state' => 'Delhi',
            'grand_total' => 900,
            'created_at' => now()->subDays(1),
        ]);

        // 5. Cancelled (even paid), Failed, Refunded, Returned, and RTO -> ALL excluded from Revenue & Orders.
        Order::factory()->create([
            'user_id' => $customer->id,
            'order_number' => 'ORD-CANCELLED-PAID',
            'payment_method' => 'cashfree',
            'payment_status' => 'paid',
            'status' => 'cancelled',
            'grand_total' => 1500,
            'created_at' => now()->subDays(1),
        ]);
        Order::factory()->create([
            'user_id' => $customer->id,
            'order_number' => 'ORD-REFUNDED',
            'payment_method' => 'cashfree',
            'payment_status' => 'refunded',
            'status' => 'returned',
            'grand_total' => 1200,
            'created_at' => now()->subDays(1),
        ]);
        Order::factory()->create([
            'user_id' => $customer->id,
            'order_number' => 'ORD-RTO-PAID',
            'payment_method' => 'cashfree',
            'payment_status' => 'paid',
            'status' => 'shipped',
            'shiprocket_status' => 'RTO DELIVERED',
            'grand_total' => 1100,
            'created_at' => now()->subDays(1),
        ]);

        // 6. Older collected order (45 days ago) for `period=all`.
        $older = Order::factory()->create([
            'user_id' => $customer->id,
            'order_number' => 'ORD-OLD-PAID',
            'payment_method' => 'cashfree',
            'payment_status' => 'paid',
            'status' => 'delivered',
            'shipping_state' => 'Maharashtra',
            'grand_total' => 600,
            'created_at' => now()->subDays(45),
        ]);
        \DB::table('orders')->where('id', $older->id)->update(['created_at' => now()->subDays(45)]);

        // 7D window: 1000 + (800 - 300) + 700 = 2200 net collected across 3 collected orders; 4 valid orders total.
        $sevenDayResp = $this->actingAs($admin, 'admin')->get(route('admin.index'))->assertOk();
        $sevenDayData = app(DashboardOverviewService::class)->stats();

        $this->assertEquals(2200.0, $sevenDayData['stats']['sales_in_period']);
        $this->assertSame(3, $sevenDayData['stats']['collected_orders_in_period']);
        $this->assertSame(4, $sevenDayData['stats']['orders_in_period']);
        $this->assertSame(2, $sevenDayData['commercial']['prepaid_orders']);
        $this->assertSame(2, $sevenDayData['commercial']['cod_orders']);
        $this->assertEquals(1500.0, $sevenDayData['commercial']['prepaid_revenue']);
        $this->assertEquals(700.0, $sevenDayData['commercial']['cod_revenue']);
        $this->assertEquals(2800.0, $sevenDayData['stats']['total_sales']);
        $sevenDayResp->assertSee('>All</a>', false);

        // Empty date window shows contextual "View All Time" shortcut when historical orders exist.
        $emptyWindowResp = $this->actingAs($admin, 'admin')->get(route('admin.index', [
            'start_date' => now()->subDays(120)->toDateString(),
            'end_date' => now()->subDays(110)->toDateString(),
        ]))->assertOk();
        $emptyWindowResp->assertSee('View All Time');

        // `period=all` includes the 45-day-old order -> 2200 + 600 = 2800 net collected.
        $allResp = $this->actingAs($admin, 'admin')->get(route('admin.index', ['period' => 'all']))->assertOk();
        $allResp->assertSee('₹2,800');
        $allResp->assertSee('Net collected');
    }
}
