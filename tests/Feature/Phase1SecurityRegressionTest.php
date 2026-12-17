<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Order;
use App\Models\OrderReturn;
use App\Models\Product;
use App\Models\ProductSubscription;
use App\Models\ProductSubscriptionPlan;
use App\Models\ProductVariant;
use App\Models\Setting;
use App\Models\TaxRate;
use App\Models\User;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class Phase1SecurityRegressionTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->app[PermissionRegistrar::class]->forgetCachedPermissions();
        $this->withoutMiddleware(ValidateCsrfToken::class);
    }

    public function test_guest_cannot_access_product_subscription_checkout_initiate_or_return(): void
    {
        $this->get(route('subscribe.checkout'))->assertRedirect(route('frontend.login'));
        $this->postJson(route('subscribe.initiate'), [])->assertUnauthorized();
        $this->get(route('subscribe.return', ['sub_ref' => 'PSUB_TEST']))->assertRedirect(route('frontend.login'));
    }

    public function test_simulated_return_cannot_activate_product_subscription_in_production_and_blocks_idor(): void
    {
        $taxRate = TaxRate::create(['name' => 'GST 18%', 'code' => 'GST18', 'rate' => 18, 'is_active' => true]);
        $category = Category::create(['name' => 'Wellness', 'slug' => 'wellness', 'is_active' => true]);
        $product = Product::create([
            'category_id' => $category->id,
            'tax_rate_id' => $taxRate->id,
            'name' => 'Gummy Pack',
            'slug' => 'gummy-pack',
            'sku' => 'GP-01',
            'base_price' => 599,
            'is_active' => true,
        ]);
        $variant = ProductVariant::create([
            'product_id' => $product->id,
            'name' => '30 Count',
            'sku' => 'GP-01-30',
            'price' => 599,
            'is_active' => true,
        ]);
        $plan = ProductSubscriptionPlan::create([
            'product_id' => $product->id,
            'duration_months' => 3,
            'discount_percent' => 15,
            'month_1_price' => 499,
            'recurring_price' => 499,
            'is_active' => true,
        ]);

        $owner = User::factory()->create();
        $otherUser = User::factory()->create();

        $subscription = ProductSubscription::create([
            'user_id' => $owner->id,
            'plan_id' => $plan->id,
            'product_id' => $product->id,
            'variant_id' => $variant->id,
            'cf_sub_reference' => 'PSUB_BYPASS_TEST',
            'cashfree_subscription_id' => 'PSUB_BYPASS_TEST',
            'status' => 'PENDING',
            'cycles_completed' => 0,
            'max_cycles' => 3,
            'month_1_price' => 499,
            'recurring_price' => 499,
            'shipping_address' => ['name' => 'Owner', 'address_line_1' => '123 Road', 'city' => 'Mumbai', 'state' => 'MH', 'postal_code' => '400001'],
        ]);

        // Another user cannot view or activate owner's subscription.
        $this->actingAs($otherUser)
            ->get(route('subscribe.return', ['sub_ref' => 'PSUB_BYPASS_TEST', 'simulated' => '1']))
            ->assertRedirect(route('order'));

        $this->assertSame('PENDING', $subscription->fresh()->status);
        $this->assertDatabaseCount('orders', 0);

        // Even the owner cannot bypass payment with simulated=1 in production.
        $this->app->detectEnvironment(fn () => 'production');
        config([
            'services.cashfree.app_id' => 'CF_PROD_TEST',
            'services.cashfree.secret_key' => 'cfsk_ma_prod_test',
            'services.cashfree.env' => 'production',
        ]);
        Http::fake([
            'https://api.cashfree.com/pg/subscriptions/PSUB_BYPASS_TEST' => Http::response([
                'subscription_id' => 'PSUB_BYPASS_TEST',
                'subscription_status' => 'INITIALIZED',
            ], 200),
        ]);

        $this->actingAs($owner)
            ->get(route('subscribe.return', ['sub_ref' => 'PSUB_BYPASS_TEST', 'simulated' => '1']))
            ->assertRedirect(route('order'));

        $this->assertSame('PENDING', $subscription->fresh()->status);
        $this->assertDatabaseCount('orders', 0);
    }

    public function test_product_subscription_initiate_does_not_fallback_to_simulated_in_production(): void
    {
        $this->app->detectEnvironment(fn () => 'production');
        config([
            'services.cashfree.app_id' => 'CF_PROD_TEST',
            'services.cashfree.secret_key' => 'cfsk_ma_prod_test',
            'services.cashfree.env' => 'production',
        ]);

        $taxRate = TaxRate::create(['name' => 'GST 18%', 'code' => 'GST18', 'rate' => 18, 'is_active' => true]);
        $category = Category::create(['name' => 'Wellness', 'slug' => 'wellness', 'is_active' => true]);
        $product = Product::create([
            'category_id' => $category->id,
            'tax_rate_id' => $taxRate->id,
            'name' => 'Gummy Pack',
            'slug' => 'gummy-pack',
            'sku' => 'GP-01',
            'base_price' => 599,
            'is_active' => true,
        ]);
        $variant = ProductVariant::create([
            'product_id' => $product->id,
            'name' => '30 Count',
            'sku' => 'GP-01-30',
            'price' => 599,
            'is_active' => true,
        ]);
        $plan = ProductSubscriptionPlan::create([
            'product_id' => $product->id,
            'duration_months' => 3,
            'discount_percent' => 15,
            'month_1_price' => 499,
            'recurring_price' => 499,
            'is_active' => true,
        ]);

        Http::fake(['*' => Http::response(['message' => 'Gateway error'], 500)]);

        $user = User::factory()->create();

        $this->actingAs($user)
            ->postJson(route('subscribe.initiate'), [
                'plan_id' => $plan->id,
                'variant_id' => $variant->id,
                'shipping_name' => 'Parent',
                'shipping_phone' => '9876543210',
                'shipping_address_line_1' => '123 Road',
                'shipping_city' => 'Mumbai City',
                'shipping_state' => 'Maharashtra',
                'shipping_postal_code' => '400001',
            ])
            ->assertStatus(502)
            ->assertJsonPath('status', 'error');

        $this->assertDatabaseMissing('product_subscriptions', [
            'user_id' => $user->id,
        ]);
        $this->assertDatabaseHas('product_subscription_intents', [
            'user_id' => $user->id,
            'status' => 'failed',
        ]);
    }

    public function test_admin_can_update_general_settings_without_form_request_parse_error(): void
    {
        Permission::findOrCreate('manage administration', 'admin');
        $role = Role::create(['name' => 'Settings Admin', 'guard_name' => 'admin']);
        $role->givePermissionTo('manage administration');
        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        $admin->assignRole($role);

        $this->actingAs($admin, 'admin')
            ->post(route('admin.ecommerce.settings.general.update'), [
                'site_name' => 'NutriBuddy Updated',
                'contact_email' => 'care@nutribuddy.com',
            ])
            ->assertSessionHas('success');

        $this->assertSame('NutriBuddy Updated', Setting::get('site_name'));
    }

    public function test_customer_cannot_mutate_order_return_status(): void
    {
        $user = User::factory()->create();
        $order = Order::factory()->for($user)->create(['status' => 'delivered']);
        $orderReturn = OrderReturn::create([
            'order_id' => $order->id,
            'user_id' => $user->id,
            'return_number' => 'RET-SEC-001',
            'reason' => 'Damaged box',
            'status' => 'pending',
            'refund_amount' => 100,
        ]);

        $response = $this->actingAs($user)->patchJson("/user/orders/returns/{$orderReturn->id}/status", [
            'status' => 'completed',
        ]);

        $this->assertContains($response->status(), [403, 404, 405]);
        $this->assertSame('pending', $orderReturn->fresh()->status);
    }
}
