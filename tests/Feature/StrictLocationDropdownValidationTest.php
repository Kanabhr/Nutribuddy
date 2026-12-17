<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Product;
use App\Models\ProductSubscriptionPlan;
use App\Models\ProductVariant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class StrictLocationDropdownValidationTest extends TestCase
{
    use RefreshDatabase;

    public function test_address_store_rejects_unverified_city_without_requiring_extra_flag(): void
    {
        $user = User::factory()->create(['role' => 'customer', 'is_active' => true]);

        $this->actingAs($user)
            ->postJson(route('user.addresses.store'), [
                'full_name' => 'Kiran Patel',
                'phone' => '9876543210',
                'address_line_1' => '101 Ring Road',
                'postal_code' => '380009',
                'state' => 'Gujarat',
                'city' => 'NotARealDistrict99',
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['city']);

        $this->actingAs($user)
            ->postJson(route('user.addresses.store'), [
                'full_name' => 'Kiran Patel',
                'phone' => '9876543210',
                'address_line_1' => '101 Ring Road',
                'postal_code' => '380009',
                'state' => 'gujarat',
                'city' => 'ahmedabad',
            ])
            ->assertCreated();

        $this->assertDatabaseHas('customer_addresses', [
            'user_id' => $user->id,
            'state' => 'Gujarat',
            'city' => 'Ahmedabad',
        ]);
    }

    public function test_product_subscription_initiate_enforces_verified_state_and_city(): void
    {
        $user = User::factory()->create(['role' => 'customer', 'is_active' => true]);
        $category = Category::factory()->create(['is_active' => true]);
        $product = Product::factory()->create(['category_id' => $category->id, 'is_active' => true]);
        $variant = ProductVariant::create(['product_id' => $product->id, 'name' => '30s', 'sku' => 'SUB-LOC-1', 'price' => 499, 'is_active' => true]);
        $plan = ProductSubscriptionPlan::create(['product_id' => $product->id, 'duration_months' => 3, 'discount_percent' => 10, 'month_1_price' => 450, 'recurring_price' => 450, 'is_active' => true]);

        $this->actingAs($user)
            ->postJson(route('subscribe.initiate'), [
                'plan_id' => $plan->id,
                'variant_id' => $variant->id,
                'billing_name' => 'Test User',
                'billing_phone' => '9876543210',
                'billing_address_line_1' => '12 Main Rd',
                'billing_state' => 'FakeState',
                'billing_city' => 'Ahmedabad',
                'billing_postal_code' => '380009',
                'shipping_same_as_billing' => '1',
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['billing_state']);

        $this->actingAs($user)
            ->postJson(route('subscribe.initiate'), [
                'plan_id' => $plan->id,
                'variant_id' => $variant->id,
                'billing_name' => 'Test User',
                'billing_phone' => '9876543210',
                'billing_address_line_1' => '12 Main Rd',
                'billing_state' => 'Gujarat',
                'billing_city' => 'InvalidTypedCity',
                'billing_postal_code' => '380009',
                'shipping_same_as_billing' => '1',
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['billing_city']);
    }

    public function test_checkout_and_subscription_views_render_strict_dropdown_location_controls(): void
    {
        $this->withoutVite();

        $user = User::factory()->create(['role' => 'customer', 'is_active' => true]);
        $category = Category::factory()->create(['is_active' => true]);
        $product = Product::factory()->create(['category_id' => $category->id, 'is_active' => true]);
        $variant = ProductVariant::create(['product_id' => $product->id, 'name' => '30s', 'sku' => 'SUB-LOC-2', 'price' => 499, 'is_active' => true]);
        $plan = ProductSubscriptionPlan::create(['product_id' => $product->id, 'duration_months' => 3, 'discount_percent' => 10, 'month_1_price' => 450, 'recurring_price' => 450, 'is_active' => true]);

        // Product subscription checkout renders <select> for billing & shipping city with zero <datalist>
        $this->actingAs($user)
            ->get(route('subscribe.checkout', ['plan_id' => $plan->id, 'variant_id' => $variant->id]))
            ->assertOk()
            ->assertSee('<select name="billing_city"', false)
            ->assertSee('<select name="shipping_city"', false)
            ->assertDontSee('<datalist', false);

        // Cart checkout uses readonly state/city dropdown triggers (never free-text inputs)
        $this->actingAs($user)
            ->postJson(route('user.cart.store'), ['product_id' => $product->id, 'quantity' => 1])
            ->assertOk();

        $this->actingAs($user)
            ->get(route('checkout.index'))
            ->assertOk()
            ->assertSee('id="stateField" placeholder="Select State" readonly', false)
            ->assertSee('id="cityField" placeholder="Select State First" readonly', false)
            ->assertSee('id="shipStateField" placeholder="Select State" readonly', false)
            ->assertSee('id="shipCityField" placeholder="Select State First" readonly', false);
    }
}
