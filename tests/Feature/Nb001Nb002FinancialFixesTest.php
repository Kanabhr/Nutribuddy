<?php

namespace Tests\Feature;

use App\Models\Cart;
use App\Models\CartItem;
use App\Models\Category;
use App\Models\Coupon;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\OrderReturn;
use App\Models\OrderReturnItem;
use App\Models\Payment;
use App\Models\Product;
use App\Models\Setting;
use App\Models\TaxRate;
use App\Models\User;
use App\Services\Ecommerce\OrderReturnService;
use App\Services\PricingService;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class Nb001Nb002FinancialFixesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutMiddleware(ValidateCsrfToken::class);
    }

    private function createAdminWithOrderPermission(): User
    {
        $permission = Permission::firstOrCreate([
            'name' => 'manage orders',
            'guard_name' => 'admin',
        ]);
        $role = Role::firstOrCreate([
            'name' => 'Operations Admin',
            'guard_name' => 'admin',
        ]);
        $role->givePermissionTo($permission);

        $admin = User::factory()->create([
            'role' => 'admin',
            'is_active' => true,
        ]);
        $admin->assignRole($role);

        return $admin;
    }

    private function createPartialReturnOrderAndReturn(): array
    {
        $customer = User::factory()->create(['role' => 'customer']);
        $category = Category::factory()->create();
        $product = Product::factory()->create(['category_id' => $category->id, 'base_price' => 576.50]);

        $order = Order::create([
            'order_number' => 'CHK20261218OB03RE',
            'invoice_number' => 'INV-NB001-01',
            'user_id' => $customer->id,
            'status' => 'delivered',
            'fulfillment_status' => 'delivered',
            'payment_status' => 'paid',
            'payment_method' => 'cashfree',
            'currency' => 'INR',
            'customer_name' => $customer->name,
            'customer_email' => $customer->email,
            'customer_phone' => '9822201012',
            'shipping_name' => $customer->name,
            'shipping_phone' => '9822201012',
            'shipping_address_line_1' => '123 Wellness St',
            'shipping_city' => 'Mumbai',
            'shipping_state' => 'Maharashtra',
            'shipping_postal_code' => '400001',
            'shipping_country' => 'India',
            'subtotal' => 1098.10,
            'tax_total' => 54.90,
            'grand_total' => 1153.00,
        ]);

        Payment::create([
            'order_id' => $order->id,
            'provider' => 'cashfree',
            'transaction_type' => 'capture',
            'status' => 'paid',
            'currency' => 'INR',
            'amount' => 1153.00,
            'gateway_order_id' => $order->order_number,
        ]);

        $orderItem = OrderItem::create([
            'order_id' => $order->id,
            'product_id' => $product->id,
            'product_name' => 'Multivitamin',
            'sku' => 'NB-MV-01',
            'quantity' => 2,
            'unit_price' => 549.05,
            'line_total' => 1098.10,
            'tax_amount' => 54.90,
        ]);

        $orderReturn = OrderReturn::create([
            'order_id' => $order->id,
            'return_number' => 'RET20261218UZDOS',
            'reason' => 'Wrong flavor',
            'status' => 'pending',
            'refund_amount' => 576.50,
        ]);

        OrderReturnItem::create([
            'order_return_id' => $orderReturn->id,
            'order_item_id' => $orderItem->id,
            'product_name' => 'Multivitamin',
            'sku' => 'NB-MV-01',
            'quantity' => 1,
            'unit_price' => 549.05,
            'line_total' => 576.50,
        ]);

        return [$order, $orderReturn];
    }

    public function test_nb001_partial_return_defaults_to_returned_item_value_and_requires_reason_plus_second_admin_above_cap(): void
    {
        $adminA = $this->createAdminWithOrderPermission();
        $adminB = $this->createAdminWithOrderPermission();
        [$order, $orderReturn] = $this->createPartialReturnOrderAndReturn();

        // 1. Admin show page pre-fills the returned items cap (576.50), not full order total (1153.00)
        $this->actingAs($adminA, 'admin')
            ->get(route('admin.ecommerce.order-returns.show', $orderReturn))
            ->assertOk()
            ->assertSee('value="576.50"', false)
            ->assertSee('Returned items value (default cap):', false);

        // 2. Attempting to refund full order total without override reason fails (422 / session error)
        $this->actingAs($adminA, 'admin')
            ->put(route('admin.ecommerce.order-returns.update', $orderReturn), [
                'status' => 'approved',
                'refund_amount' => 1153.00,
            ])
            ->assertSessionHasErrors('refund_override_reason');

        // 3. Attempting to mark refund_processed immediately above cap fails even with reason
        $this->actingAs($adminA, 'admin')
            ->put(route('admin.ecommerce.order-returns.update', $orderReturn), [
                'status' => 'refund_processed',
                'refund_amount' => 800.00,
                'refund_override_reason' => 'Goodwill partial shipping credit',
            ])
            ->assertSessionHasErrors('status');

        // 4. Admin A can submit override request while keeping status non-refunded; active refund_amount stays capped at 576.50
        $this->actingAs($adminA, 'admin')
            ->put(route('admin.ecommerce.order-returns.update', $orderReturn), [
                'status' => 'approved',
                'refund_amount' => 800.00,
                'refund_override_reason' => 'Goodwill partial shipping credit',
            ])
            ->assertRedirect(route('admin.ecommerce.order-returns.index'));

        $orderReturn->refresh();
        $this->assertEquals(576.50, (float) $orderReturn->refund_amount);
        $this->assertEquals(800.00, (float) $orderReturn->refund_override_amount);
        $this->assertNull($orderReturn->refund_override_approved_by);

        // 5. Same Admin A cannot approve their own override
        $this->actingAs($adminA, 'admin')
            ->post(route('admin.ecommerce.order-returns.approve-override', $orderReturn))
            ->assertSessionHasErrors('refund_override');

        // 6. Second Admin B approves the override -> active refund_amount updates to 800.00
        $this->actingAs($adminB, 'admin')
            ->post(route('admin.ecommerce.order-returns.approve-override', $orderReturn))
            ->assertRedirect();

        $orderReturn->refresh();
        $this->assertEquals(800.00, (float) $orderReturn->refund_amount);
        $this->assertSame($adminB->id, (int) $orderReturn->refund_override_approved_by);

        // 7. Completing partial refund sets order payment_status to partially_refunded
        $this->actingAs($adminB, 'admin')
            ->put(route('admin.ecommerce.order-returns.update', $orderReturn), [
                'status' => 'completed',
                'refund_amount' => 800.00,
            ])
            ->assertRedirect(route('admin.ecommerce.order-returns.index'));

        $this->assertSame('partially_refunded', $order->fresh()->payment_status);
    }

    public function test_nb002_storewide_shipping_charges_once_per_order_and_combos_have_zero_shipping(): void
    {
        $permission = Permission::firstOrCreate([
            'name' => 'manage administration',
            'guard_name' => 'admin',
        ]);
        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        $admin->givePermissionTo($permission);

        // Admin configures threshold = 500, flat_shipping_fee = 60, basis = payable
        $this->actingAs($admin, 'admin')
            ->post(route('admin.ecommerce.settings.payment-gateways.update'), [
                'gateway' => 'cod',
                'free_shipping_threshold' => 500,
                'flat_shipping_fee' => 60,
                'free_shipping_threshold_basis' => 'payable',
            ])
            ->assertRedirect();

        $user = User::factory()->create();
        $category = Category::factory()->create();
        $taxRate = TaxRate::factory()->create(['rate' => 5, 'code' => 'GST5', 'show_in_checkout' => false]);

        $combo = Product::factory()->create([
            'category_id' => $category->id,
            'tax_rate_id' => $taxRate->id,
            'name' => 'Sibling Pack',
            'base_price' => 1189.52,
            'shipping_price' => 1249.00,
            'is_combo' => true,
        ]);

        $cart = Cart::create(['user_id' => $user->id, 'currency' => 'INR']);
        $item5 = CartItem::create(['cart_id' => $cart->id, 'product_id' => $combo->id, 'quantity' => 5]);
        $item5->load(['product.taxRate', 'productVariant']);

        // 5 Sibling Packs -> well above 500 -> shipping_total must be 0, NOT 5 * 1249 = 6245
        $aboveThreshold = app(PricingService::class)->calculate(collect([$item5]));
        $this->assertSame(0.0, (float) $aboveThreshold['shipping_total']);

        // Small single-item order below 500 -> flat 60 once per order (even with quantity = 2)
        $smallProduct = Product::factory()->create([
            'category_id' => $category->id,
            'base_price' => 200,
            'shipping_price' => 150,
        ]);
        $smallItem = CartItem::create(['cart_id' => $cart->id, 'product_id' => $smallProduct->id, 'quantity' => 2]);
        $smallItem->load(['product.taxRate', 'productVariant']);

        $coupon = Coupon::create([
            'code' => 'FLAT50',
            'discount_type' => 'fixed',
            'discount_value' => 50,
            'is_active' => true,
        ]);

        // Pre-discount = 400 (< 500), payable = 350 -> flat 60 once per order
        $belowThreshold = app(PricingService::class)->calculate(collect([$smallItem]), $coupon);
        $this->assertSame(60.0, (float) $belowThreshold['shipping_total']);

        // Verify basis = 'subtotal' vs 'payable' around threshold boundary (520 - 50 = 470)
        $midProduct = Product::factory()->create([
            'category_id' => $category->id,
            'base_price' => 520,
        ]);
        $midItem = CartItem::create(['cart_id' => $cart->id, 'product_id' => $midProduct->id, 'quantity' => 1]);
        $midItem->load(['product.taxRate', 'productVariant']);

        // With basis = payable, 470 < 500 -> charges 60
        $payableResult = app(PricingService::class)->calculate(collect([$midItem]), $coupon);
        $this->assertSame(60.0, (float) $payableResult['shipping_total']);

        // Switch basis = subtotal -> 520 >= 500 -> free shipping (0)
        Setting::set('free_shipping_threshold_basis', 'subtotal');
        $subtotalResult = app(PricingService::class)->calculate(collect([$midItem]), $coupon);
        $this->assertSame(0.0, (float) $subtotalResult['shipping_total']);
    }

    public function test_nb001_rest_of_a_partially_returned_order_cannot_be_refunded_from_the_order_page(): void
    {
        Queue::fake();
        $admin = $this->createAdminWithOrderPermission();
        [$order, $orderReturn] = $this->createPartialReturnOrderAndReturn();
        $refunded = fn (): float => (float) Payment::where('order_id', $order->id)->where('transaction_type', 'refund')->sum('amount');
        $directRefund = fn () => $this->actingAs($admin, 'admin')
            ->post(route('admin.ecommerce.orders.refund', $order), ['refund_amount' => 576.50]);

        $this->actingAs($admin, 'admin')->put(route('admin.ecommerce.order-returns.update', $orderReturn), [
            'status' => 'refund_processed', 'refund_amount' => 576.50,
        ])->assertSessionHasNoErrors();

        $directRefund()->assertSessionHas('error');
        $order->update(['status' => 'returned']);
        $directRefund()->assertSessionHas('error');
        $this->assertSame(576.50, $refunded());

        $this->get(route('admin.ecommerce.orders.show', $order))->assertOk()
            ->assertDontSee(route('admin.ecommerce.orders.refund', $order), false)
            ->assertSee('Only 1 of 2 items were returned');

        // A rejected return does not open a direct refund either.
        $orderReturn->update(['status' => 'rejected']);
        $this->assertNotNull(OrderReturnService::directRefundBlockReason($order->fresh()));
    }

    public function test_nb001_direct_refund_still_works_for_cancelled_and_fully_returned_orders(): void
    {
        Queue::fake();
        $admin = $this->createAdminWithOrderPermission();
        [$order, $orderReturn] = $this->createPartialReturnOrderAndReturn();

        $order->update(['status' => 'returned']);
        $orderReturn->items()->update(['quantity' => 2]);
        $this->assertNull(OrderReturnService::directRefundBlockReason($order->fresh()));

        $orderReturn->items()->delete();
        $orderReturn->delete();
        $order->update(['status' => 'cancelled']);
        $this->actingAs($admin, 'admin')
            ->post(route('admin.ecommerce.orders.refund', $order), ['refund_amount' => 1153])
            ->assertSessionHas('success');
        $this->assertDatabaseHas('payments', ['order_id' => $order->id, 'transaction_type' => 'refund', 'amount' => 1153]);
    }

    public function test_nb001_old_failed_refund_above_the_cap_cannot_be_retried_without_approval(): void
    {
        Queue::fake();
        $admin = $this->createAdminWithOrderPermission();
        $secondAdmin = $this->createAdminWithOrderPermission();
        [$order, $orderReturn] = $this->createPartialReturnOrderAndReturn();
        $orderReturn->update(['status' => 'refund_processed']);
        $payment = Payment::create([
            'order_id' => $order->id, 'order_return_id' => $orderReturn->id, 'provider' => 'cashfree',
            'transaction_type' => 'refund', 'status' => 'failed', 'currency' => 'INR', 'amount' => 1153,
        ]);
        $retry = fn () => $this->actingAs($admin, 'admin')->post(route('admin.ecommerce.refund-logs.retry', $payment));

        $retry();
        $this->assertSame('failed', $payment->fresh()->status);

        $orderReturn->forceFill([
            'refund_amount' => 1153, 'refund_override_amount' => 1153, 'refund_override_reason' => 'Approved goodwill',
            'refund_override_requested_by' => $admin->id, 'refund_override_approved_by' => $secondAdmin->id,
        ])->save();
        $retry();
        $this->assertSame('initiated', $payment->fresh()->status);
    }
}
