<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\OrderReturn;
use App\Models\OrderReturnItem;
use App\Models\Product;
use App\Models\ProductSubscription;
use App\Models\ProductSubscriptionPlan;
use App\Models\ProductVariant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class AnalyticsReturnDashboardTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->app[PermissionRegistrar::class]->forgetCachedPermissions();

        $permissions = ['view dashboard', 'view analytics', 'manage analytics', 'view orders'];
        $role = Role::findOrCreate('Analytics Reviewer', 'admin');
        foreach ($permissions as $permission) {
            Permission::findOrCreate($permission, 'admin');
        }
        $role->syncPermissions($permissions);

        $this->admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        $this->admin->assignRole($role);
    }

    public function test_return_analytics_includes_returns_for_earlier_orders_groups_reasons_and_excludes_rejected_from_approved_refunds(): void
    {
        $customer = User::factory()->create(['role' => 'customer']);
        $category = Category::factory()->create();
        $productA = Product::factory()->create(['category_id' => $category->id, 'name' => 'Alpha Gummies']);
        $productB = Product::factory()->create(['category_id' => $category->id, 'name' => 'Beta Gummies']);

        // Order placed last month, returned this week inside default analytics range
        $olderOrder = Order::factory()->create([
            'user_id' => $customer->id,
            'status' => 'delivered',
            'payment_status' => 'paid',
            'grand_total' => 1500,
        ]);
        $olderOrder->timestamps = false;
        $olderOrder->created_at = now()->subDays(45);
        $olderOrder->save();

        $itemA = OrderItem::create([
            'order_id' => $olderOrder->id,
            'product_id' => $productA->id,
            'product_name' => 'Alpha Gummies',
            'sku' => 'ALPHA-1',
            'quantity' => 2,
            'unit_price' => 500,
            'line_total' => 1000,
        ]);
        $itemB = OrderItem::create([
            'order_id' => $olderOrder->id,
            'product_id' => $productB->id,
            'product_name' => 'Beta Gummies',
            'sku' => 'BETA-1',
            'quantity' => 1,
            'unit_price' => 500,
            'line_total' => 500,
        ]);

        // Completed return with user comment suffix
        $ret1 = OrderReturn::create([
            'order_id' => $olderOrder->id,
            'return_number' => 'RET-ANALYTICS-1',
            'reason' => 'Damaged product: box crushed on arrival',
            'status' => 'completed',
            'refund_amount' => 500,
        ]);
        OrderReturnItem::create([
            'order_return_id' => $ret1->id,
            'order_item_id' => $itemA->id,
            'product_name' => 'Alpha Gummies',
            'sku' => 'ALPHA-1',
            'quantity' => 1,
            'unit_price' => 500,
            'line_total' => 500,
        ]);

        // Rejected return with same base reason + different comment (must NOT count in approved refunds)
        $ret2 = OrderReturn::create([
            'order_id' => $olderOrder->id,
            'return_number' => 'RET-ANALYTICS-2',
            'reason' => 'Damaged product: customer changed mind',
            'status' => 'rejected',
            'refund_amount' => 500,
        ]);
        OrderReturnItem::create([
            'order_return_id' => $ret2->id,
            'order_item_id' => $itemA->id,
            'product_name' => 'Alpha Gummies',
            'sku' => 'ALPHA-1',
            'quantity' => 1,
            'unit_price' => 500,
            'line_total' => 500,
        ]);

        $response = $this->actingAs($this->admin, 'admin')
            ->get(route('admin.analytics', [
                'start_date' => now()->subDays(3)->toDateString(),
                'end_date' => now()->toDateString(),
            ]));

        $response->assertOk()
            ->assertSee('Return Analytics')
            ->assertSee('Damaged product')
            ->assertSee('Alpha Gummies')
            ->assertSee('Manage Returns');

        $summary = $response->viewData('summary');
        $returnReasonRows = $response->viewData('returnReasonRows');
        $returnedProductRows = $response->viewData('returnedProductRows');

        $this->assertSame(2, $summary['returns']);
        $this->assertSame(500.0, $summary['refunds']);
        $this->assertSame(1000.0, $summary['requested_refunds']);
        $this->assertSame(1, $summary['rejected_returns']);
        $this->assertCount(1, $returnReasonRows);
        $this->assertSame('Damaged product', $returnReasonRows[0]['reason']);
        $this->assertSame(2, $returnReasonRows[0]['returns']);
        $this->assertSame(2, $returnedProductRows[0]['quantity']);

        // Filtering by productB should NOT include returns created exclusively for productA
        $filteredByB = $this->actingAs($this->admin, 'admin')
            ->get(route('admin.analytics', [
                'start_date' => now()->subDays(3)->toDateString(),
                'end_date' => now()->toDateString(),
                'product_id' => $productB->id,
            ]));

        $filteredByB->assertOk();
        $this->assertSame(0, $filteredByB->viewData('summary')['returns']);
    }

    public function test_subscribers_segment_returns_subscriber_orders_and_returns(): void
    {
        $subscriber = User::factory()->create(['role' => 'customer']);
        $category = Category::factory()->create();
        $product = Product::factory()->create(['category_id' => $category->id]);
        $variant = ProductVariant::create([
            'product_id' => $product->id,
            'name' => 'Default Pack',
            'sku' => 'SUB-ANALYTICS-VAR',
            'price' => 499,
            'is_active' => true,
        ]);
        $plan = ProductSubscriptionPlan::create([
            'product_id' => $product->id,
            'duration_months' => 1,
            'month_1_price' => 499,
            'recurring_price' => 449,
            'is_active' => true,
        ]);
        ProductSubscription::create([
            'user_id' => $subscriber->id,
            'plan_id' => $plan->id,
            'product_id' => $product->id,
            'variant_id' => $variant->id,
            'cashfree_subscription_id' => 'CF-SUB-ANA-1',
            'status' => 'ACTIVE',
            'cycles_completed' => 1,
            'max_cycles' => 6,
            'month_1_price' => 499,
            'recurring_price' => 449,
        ]);

        $order = Order::factory()->create([
            'user_id' => $subscriber->id,
            'status' => 'delivered',
            'payment_status' => 'paid',
            'grand_total' => 799,
        ]);
        OrderReturn::create([
            'order_id' => $order->id,
            'return_number' => 'RET-SUB-1',
            'reason' => 'Wrong flavor delivered',
            'status' => 'approved',
            'refund_amount' => 799,
        ]);

        $response = $this->actingAs($this->admin, 'admin')
            ->get(route('admin.analytics', [
                'start_date' => now()->subDays(2)->toDateString(),
                'end_date' => now()->toDateString(),
                'segment' => 'subscribers',
            ]));

        $response->assertOk();
        $summary = $response->viewData('summary');
        $this->assertSame(1, $summary['orders']);
        $this->assertSame(1, $summary['returns']);
        $this->assertSame(799.0, $summary['refunds']);
    }

    public function test_analytics_defaults_to_all_time_and_empty_custom_range_links_to_all_time_returns(): void
    {
        $customer = User::factory()->create(['role' => 'customer']);
        $category = Category::factory()->create();
        $product = Product::factory()->create(['category_id' => $category->id, 'name' => 'Legacy Gummies']);

        $historicalOrder = Order::factory()->create([
            'user_id' => $customer->id,
            'status' => 'delivered',
            'payment_status' => 'paid',
            'grand_total' => 549,
        ]);
        $historicalOrder->timestamps = false;
        $historicalOrder->created_at = now()->subDays(125);
        $historicalOrder->save();

        $historicalItem = OrderItem::create([
            'order_id' => $historicalOrder->id,
            'product_id' => $product->id,
            'product_name' => 'Legacy Gummies',
            'sku' => 'LEGACY-1',
            'quantity' => 1,
            'unit_price' => 549,
            'line_total' => 549,
        ]);

        $historicalReturn = OrderReturn::create([
            'order_id' => $historicalOrder->id,
            'return_number' => 'RET-HIST-1',
            'reason' => 'Damaged product: seal broken',
            'status' => 'completed',
            'refund_amount' => 549,
        ]);
        $historicalReturn->timestamps = false;
        $historicalReturn->created_at = now()->subDays(120);
        $historicalReturn->save();

        OrderReturnItem::create([
            'order_return_id' => $historicalReturn->id,
            'order_item_id' => $historicalItem->id,
            'product_name' => 'Legacy Gummies',
            'sku' => 'LEGACY-1',
            'quantity' => 1,
            'unit_price' => 549,
            'line_total' => 549,
        ]);

        // Initial visit without query parameters must default to All Time and include the 120-day-old return.
        $defaultResponse = $this->actingAs($this->admin, 'admin')
            ->get(route('admin.analytics'));

        $defaultResponse->assertOk()
            ->assertSee('All Time')
            ->assertSee('Damaged product')
            ->assertSee('Legacy Gummies');

        $defaultSummary = $defaultResponse->viewData('summary');
        $defaultFilters = $defaultResponse->viewData('filters');

        $this->assertSame('all', $defaultFilters['preset']);
        $this->assertSame(1, $defaultSummary['returns']);
        $this->assertSame(1, $defaultSummary['all_time_returns']);
        $this->assertSame(549.0, $defaultSummary['refunds']);

        // Filtering to an empty range must show the all-time quick link when historical returns exist.
        $todayOnly = $this->actingAs($this->admin, 'admin')
            ->get(route('admin.analytics', [
                'start_date' => now()->toDateString(),
                'end_date' => now()->toDateString(),
            ]));

        $todayOnly->assertOk()
            ->assertSee('View 1 all-time return(s)');

        $todaySummary = $todayOnly->viewData('summary');
        $this->assertSame(0, $todaySummary['returns']);
        $this->assertSame(1, $todaySummary['all_time_returns']);
    }

    public function test_analytics_sales_and_orders_exclude_cancelled_rto_failed_and_uncollected_cod_and_deduct_refunds(): void
    {
        $customer = User::factory()->create(['role' => 'customer', 'name' => 'Analytics Buyer']);
        $category = Category::factory()->create();
        $product = Product::factory()->create(['category_id' => $category->id, 'name' => 'Immunity Gummies']);

        $createOrderWithItem = function (array $orderData, float $lineTotal) use ($customer, $product): Order {
            $order = Order::factory()->create(array_merge([
                'user_id' => $customer->id,
                'customer_name' => $customer->name,
                'customer_email' => $customer->email,
                'shipping_state' => 'Maharashtra',
                'shipping_city' => 'Mumbai',
            ], $orderData));

            OrderItem::create([
                'order_id' => $order->id,
                'product_id' => $product->id,
                'product_name' => $product->name,
                'sku' => 'IMG-ANA-1',
                'quantity' => 1,
                'unit_price' => $lineTotal,
                'line_total' => $lineTotal,
            ]);

            return $order;
        };

        // 1. Online paid -> counted immediately (1000).
        $createOrderWithItem([
            'payment_method' => 'cashfree',
            'payment_status' => 'paid',
            'status' => 'confirmed',
            'grand_total' => 1000,
        ], 1000);

        // 2. Online partially refunded (800 gross - 300 completed refund = 500 net).
        $partial = $createOrderWithItem([
            'payment_method' => 'upi',
            'payment_status' => 'partially_refunded',
            'status' => 'delivered',
            'grand_total' => 800,
        ], 800);
        OrderReturn::create([
            'order_id' => $partial->id,
            'return_number' => 'RET-ANA-PARTIAL',
            'reason' => 'Partial damage',
            'status' => 'completed',
            'refund_amount' => 300,
        ]);

        // 3. COD delivered + paid -> counted (700).
        $createOrderWithItem([
            'payment_method' => 'cod',
            'payment_status' => 'paid',
            'status' => 'delivered',
            'grand_total' => 700,
        ], 700);

        // 4. COD confirmed + marked paid (NOT delivered yet) -> valid order, NOT collected revenue.
        $createOrderWithItem([
            'payment_method' => 'cod',
            'payment_status' => 'paid',
            'status' => 'confirmed',
            'grand_total' => 900,
        ], 900);

        // 5. Cancelled (even paid), RTO (even paid), Failed, Refunded -> excluded from Revenue & Orders.
        $createOrderWithItem([
            'payment_method' => 'cod',
            'payment_status' => 'paid',
            'status' => 'cancelled',
            'grand_total' => 2399,
        ], 2399);
        $createOrderWithItem([
            'payment_method' => 'cashfree',
            'payment_status' => 'paid',
            'status' => 'shipped',
            'shiprocket_status' => 'RTO INITIATED',
            'grand_total' => 1200,
        ], 1200);
        $createOrderWithItem([
            'payment_method' => 'cashfree',
            'payment_status' => 'failed',
            'status' => 'pending',
            'grand_total' => 1100,
        ], 1100);
        $createOrderWithItem([
            'payment_method' => 'cashfree',
            'payment_status' => 'refunded',
            'status' => 'returned',
            'grand_total' => 1500,
        ], 1500);

        $response = $this->actingAs($this->admin, 'admin')
            ->get(route('admin.analytics'))
            ->assertOk();

        $summary = $response->viewData('summary');
        $productRows = $response->viewData('productRows');

        // Collected Revenue = 1000 + (800 - 300) + 700 = 2200 across 3 collected orders; 4 valid active orders total.
        $this->assertEquals(2200.0, $summary['revenue']);
        $this->assertSame(3, $summary['paid_orders']);
        $this->assertSame(4, $summary['orders']);
        $this->assertEquals(round(2200 / 3, 2), $summary['average_order_value']);
        $this->assertEquals(2200.0, $productRows->first()['revenue']);

        // AJAX tables work cleanly with the updated collected SQL scope.
        $this->actingAs($this->admin, 'admin')
            ->getJson(route('admin.analytics.table', 'users'))
            ->assertOk()
            ->assertJsonPath('data.0.paid_orders', 3);

        $this->actingAs($this->admin, 'admin')
            ->getJson(route('admin.analytics.table', 'shipments'))
            ->assertOk();
    }
}
