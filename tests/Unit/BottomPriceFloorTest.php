<?php

namespace Tests\Unit;

use App\Models\Cart;
use App\Models\CartItem;
use App\Models\Category;
use App\Models\Coupon;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\Setting;
use App\Models\TaxRate;
use App\Models\User;
use App\Services\PricingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use ReflectionProperty;
use Tests\TestCase;

class BottomPriceFloorTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->clearSettingCache();
        Setting::set('loyalty_enabled', 1);
        Setting::set('loyalty_conversion_rate', 10);
        Setting::set('loyalty_max_redemption_percent', 50);
        Setting::set('loyalty_max_redeemable_coins', 0);
        Setting::set('loyalty_earn_percent', 0.5);
        Setting::set('cod_fee', 0);
        Setting::set('online_switch_discount_enabled', '1');
        Setting::set('online_switch_discount_type', 'flat');
        Setting::set('online_switch_discount_amount', 50);
    }

    protected function tearDown(): void
    {
        $this->clearSettingCache();
        parent::tearDown();
    }

    private function clearSettingCache(): void
    {
        $property = new ReflectionProperty(Setting::class, 'cachedValues');
        $property->setAccessible(true);
        $property->setValue(null, []);
    }

    public function test_post_gst_bottom_price_caps_stacked_coins_coupon_and_online_switch_discounts(): void
    {
        $user = User::factory()->create();
        $category = Category::factory()->create();
        $taxRate = TaxRate::factory()->create(['rate' => 18, 'code' => 'GST18']);

        // 1 unit x 500 base + 18% GST (90) = 590 payable before discounts; shipping = 0; bottom_price = 450 (max discount = 140)
        $product = Product::factory()->create([
            'category_id' => $category->id,
            'tax_rate_id' => $taxRate->id,
            'base_price' => 500,
            'bottom_price' => 450,
            'shipping_price' => 0,
        ]);

        $cart = Cart::create(['user_id' => $user->id, 'currency' => 'INR']);
        $cartItem = CartItem::create(['cart_id' => $cart->id, 'product_id' => $product->id, 'quantity' => 1]);
        $cartItem->load(['product.taxRate', 'productVariant']);

        $coupon = Coupon::create([
            'code' => 'SAVE200',
            'discount_type' => 'fixed_amount',
            'discount_value' => 200,
            'is_active' => true,
        ]);

        $pricingService = app(PricingService::class);

        // 1000 coins = Rs 100 coin discount -> remaining discount room is 40 before hitting Rs 450 bottom price.
        $pricing = $pricingService->calculate(collect([$cartItem]), $coupon, 1000, 'Gujarat');
        $pricing = $pricingService->applyPaymentMethodAdjustments($pricing, 'cashfree', true);

        $this->assertTrue($pricing['bottom_price_cap_applied']);
        $this->assertEquals(100.0, (float) $pricing['coin_discount']);
        $this->assertEquals(40.0, (float) $pricing['discount_total']);
        $this->assertEquals(0.0, (float) $pricing['online_switch_discount']);
        $this->assertEquals(450.0, (float) $pricing['grand_total']);
    }

    public function test_variant_bottom_price_overrides_product_bottom_price_and_prevents_over_burning_coins(): void
    {
        Setting::set('free_shipping_threshold', 0);
        Setting::set('flat_shipping_fee', 40);

        $user = User::factory()->create();
        $category = Category::factory()->create();

        // Product floor = 300, Variant floor = 480 on Rs 500 price (0% GST) => max discount = Rs 20 (= 200 coins max).
        $product = Product::factory()->create([
            'category_id' => $category->id,
            'tax_rate_id' => null,
            'base_price' => 500,
            'bottom_price' => 300,
            'shipping_price' => 40,
        ]);
        $variant = ProductVariant::create([
            'product_id' => $product->id,
            'name' => '60 Gummies',
            'sku' => 'VAR-FLOOR-60',
            'price' => 500,
            'bottom_price' => 480,
            'is_active' => true,
            'is_default' => true,
        ]);

        $cart = Cart::create(['user_id' => $user->id, 'currency' => 'INR']);
        $cartItem = CartItem::create([
            'cart_id' => $cart->id,
            'product_id' => $product->id,
            'product_variant_id' => $variant->id,
            'quantity' => 1,
        ]);
        $cartItem->load(['product.taxRate', 'productVariant']);

        $pricing = app(PricingService::class)->calculate(collect([$cartItem]), null, 2000, 'Gujarat');

        $this->assertTrue($pricing['bottom_price_cap_applied']);
        $this->assertSame(200, (int) $pricing['coins_redeemed']);
        $this->assertEquals(20.0, (float) $pricing['coin_discount']);
        // 480 product floor + 40 shipping = 520 total.
        $this->assertEquals(520.0, (float) $pricing['grand_total']);
    }
}
