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
use Tests\TestCase;

class PricingServiceTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_calculates_totals_with_percentage_coupon_and_tax(): void
    {
        Setting::set('free_shipping_threshold', 500);
        Setting::set('flat_shipping_fee', 20);
        Setting::set('free_shipping_threshold_basis', 'subtotal');

        $user = User::factory()->create();
        $category = Category::factory()->create();
        $taxRate = TaxRate::factory()->create(['rate' => 18, 'code' => 'GST18']);
        $product = Product::factory()->create([
            'category_id' => $category->id,
            'tax_rate_id' => $taxRate->id,
            'base_price' => 100,
            'shipping_price' => 10,
        ]);
        $cart = Cart::create(['user_id' => $user->id, 'currency' => 'INR']);
        $cartItem = CartItem::create([
            'cart_id' => $cart->id,
            'product_id' => $product->id,
            'quantity' => 2,
        ]);
        $cartItem->load(['product.taxRate', 'productVariant']);

        $coupon = Coupon::create([
            'code' => 'SAVE10',
            'discount_type' => 'percentage',
            'discount_value' => 10,
            'is_active' => true,
        ]);

        $result = app(PricingService::class)->calculate(collect([$cartItem]), $coupon);

        // Catalog price is GST-inclusive: Rs 200 product payable, less Rs 20 coupon,
        // plus Rs 20 shipping = Rs 200. GST is extracted from the discounted gross amount.
        $this->assertSame(169.49, $result['subtotal']);
        $this->assertSame(20.0, $result['discount_total']);
        $this->assertSame(152.54, $result['net_taxable_total']);
        $this->assertSame(27.46, $result['tax_total']);
        $this->assertSame(20.0, $result['shipping_total']);
        $this->assertSame(200.0, $result['grand_total']);
    }

    public function test_catalog_price_is_final_gst_inclusive_whole_rupee_amount(): void
    {
        $user = User::factory()->create();
        $category = Category::factory()->create();
        $taxRate = TaxRate::factory()->create(['rate' => 18, 'code' => 'GST18']);
        $product = Product::factory()->create([
            'category_id' => $category->id,
            'tax_rate_id' => $taxRate->id,
            'base_price' => 681,
            'shipping_price' => 0,
        ]);
        $cart = Cart::create(['user_id' => $user->id, 'currency' => 'INR']);
        $item = CartItem::create(['cart_id' => $cart->id, 'product_id' => $product->id, 'quantity' => 1]);
        $item->load(['product.taxRate', 'productVariant']);

        $result = app(PricingService::class)->calculate(collect([$item]));
        $line = $result['line_items'][0];

        $this->assertSame(681.0, $result['grand_total']);
        $this->assertSame(681.0, $line['display_unit_price']);
        $this->assertSame(577.12, $line['net_taxable_value']);
        $this->assertSame(103.88, $line['tax_amount']);
        $this->assertSame(51.94, $line['cgst_amount']);
        $this->assertSame(51.94, $line['sgst_amount']);
        $this->assertSame(103.88, $result['included_gst_total']);

        $variant = ProductVariant::create([
            'product_id' => $product->id,
            'name' => 'Variant at final price',
            'sku' => 'GST-INCLUSIVE-VARIANT',
            'price' => 681,
            'is_active' => true,
            'is_default' => true,
        ]);
        $variantItem = CartItem::create([
            'cart_id' => $cart->id,
            'product_id' => $product->id,
            'product_variant_id' => $variant->id,
            'quantity' => 1,
        ]);
        $variantItem->load(['product.taxRate', 'productVariant']);
        $variantResult = app(PricingService::class)->calculate(collect([$variantItem]));

        $this->assertSame(681.0, $variantResult['grand_total']);
        $this->assertSame(577.12, $variantResult['line_items'][0]['net_taxable_value']);
    }

    public function test_catalog_price_rounds_per_unit_before_multiplying_quantity(): void
    {
        $user = User::factory()->create();
        $category = Category::factory()->create();
        $product = Product::factory()->create([
            'category_id' => $category->id,
            'tax_rate_id' => null,
            'base_price' => 649.5,
            'shipping_price' => 0,
        ]);
        $cart = Cart::create(['user_id' => $user->id, 'currency' => 'INR']);
        $item = CartItem::create(['cart_id' => $cart->id, 'product_id' => $product->id, 'quantity' => 3]);
        $item->load(['product.taxRate', 'productVariant']);

        $result = app(PricingService::class)->calculate(collect([$item]));

        $this->assertSame(650.0, $result['line_items'][0]['display_unit_price']);
        $this->assertSame(1950.0, $result['line_items'][0]['display_line_total']);
        $this->assertSame(1950.0, $result['grand_total']);
        $this->assertSame(0.0, $result['round_off']);
    }

    public function test_it_limits_coin_redemption_to_admin_coin_cap(): void
    {
        Setting::set('loyalty_enabled', 1);
        Setting::set('loyalty_conversion_rate', 10);
        Setting::set('loyalty_max_redemption_percent', 100);
        Setting::set('loyalty_max_redeemable_coins', 50);

        $user = User::factory()->create();
        $category = Category::factory()->create();
        $product = Product::factory()->create([
            'category_id' => $category->id,
            'tax_rate_id' => null,
            'base_price' => 100,
            'shipping_price' => 0,
        ]);
        $cart = Cart::create(['user_id' => $user->id, 'currency' => 'INR']);
        $cartItem = CartItem::create([
            'cart_id' => $cart->id,
            'product_id' => $product->id,
            'quantity' => 1,
        ]);
        $cartItem->load(['product.taxRate', 'productVariant']);

        try {
            $result = app(PricingService::class)->calculate(collect([$cartItem]), null, 90);

            $this->assertSame(50, $result['coins_redeemed']);
            $this->assertSame(5.0, $result['coin_discount']);
            $this->assertSame(95.0, $result['grand_total']);
        } finally {
            Setting::set('loyalty_enabled', 1);
            Setting::set('loyalty_conversion_rate', 10);
            Setting::set('loyalty_max_redemption_percent', 30);
            Setting::set('loyalty_max_redeemable_coins', 0);
        }
    }

    public function test_it_splits_gst_into_cgst_and_sgst_for_same_state_supply(): void
    {
        Setting::set('store_state', 'Gujarat');

        $user = User::factory()->create();
        $category = Category::factory()->create();
        $taxRate = TaxRate::factory()->create(['rate' => 5.0, 'code' => 'GST5']);
        $product = Product::factory()->create([
            'category_id' => $category->id,
            'tax_rate_id' => $taxRate->id,
            'base_price' => 1000,
            'shipping_price' => 0,
        ]);
        $cart = Cart::create(['user_id' => $user->id, 'currency' => 'INR']);
        $cartItem = CartItem::create([
            'cart_id' => $cart->id,
            'product_id' => $product->id,
            'quantity' => 1,
        ]);
        $cartItem->load(['product.taxRate', 'productVariant']);

        $result = app(PricingService::class)->calculate(collect([$cartItem]), null, 0, 'Gujarat');

        $this->assertFalse($result['is_interstate']);
        $this->assertSame('CGST+SGST', $result['tax_type']);
        $this->assertEquals(47.62, $result['tax_total']);
        $this->assertEquals(47.62, $result['gst_total']);
        $this->assertEquals(23.81, $result['cgst_total']);
        $this->assertEquals(23.81, $result['sgst_total']);
        $this->assertEquals(0.0, $result['igst_total']);

        // Check line item breakdown
        $line = $result['line_items'][0];
        $this->assertEquals(2.5, $line['cgst_rate']);
        $this->assertEquals(2.5, $line['sgst_rate']);
        $this->assertEquals(0.0, $line['igst_rate']);
        $this->assertEquals(23.81, $line['cgst_amount']);
        $this->assertEquals(23.81, $line['sgst_amount']);
        $this->assertEquals(0.0, $line['igst_amount']);
    }

    public function test_it_charges_full_igst_for_interstate_supply(): void
    {
        Setting::set('store_state', 'Gujarat');

        $user = User::factory()->create();
        $category = Category::factory()->create();
        $taxRate = TaxRate::factory()->create(['rate' => 5.0, 'code' => 'GST5']);
        $product = Product::factory()->create([
            'category_id' => $category->id,
            'tax_rate_id' => $taxRate->id,
            'base_price' => 1000,
            'shipping_price' => 0,
        ]);
        $cart = Cart::create(['user_id' => $user->id, 'currency' => 'INR']);
        $cartItem = CartItem::create([
            'cart_id' => $cart->id,
            'product_id' => $product->id,
            'quantity' => 1,
        ]);
        $cartItem->load(['product.taxRate', 'productVariant']);

        $result = app(PricingService::class)->calculate(collect([$cartItem]), null, 0, 'Rajasthan');

        $this->assertTrue($result['is_interstate']);
        $this->assertSame('IGST', $result['tax_type']);
        $this->assertEquals(47.62, $result['tax_total']);
        $this->assertEquals(47.62, $result['gst_total']);
        $this->assertEquals(0.0, $result['cgst_total']);
        $this->assertEquals(0.0, $result['sgst_total']);
        $this->assertEquals(47.62, $result['igst_total']);

        // Check line item breakdown
        $line = $result['line_items'][0];
        $this->assertEquals(0.0, $line['cgst_rate']);
        $this->assertEquals(0.0, $line['sgst_rate']);
        $this->assertEquals(5.0, $line['igst_rate']);
        $this->assertEquals(0.0, $line['cgst_amount']);
        $this->assertEquals(0.0, $line['sgst_amount']);
        $this->assertEquals(47.62, $line['igst_amount']);
    }

    public function test_it_normalizes_state_names_and_aliases(): void
    {
        $this->assertTrue(PricingService::isSameState('Gujarat', 'Gujarat'));
        $this->assertTrue(PricingService::isSameState('GJ', 'Gujarat'));
        $this->assertTrue(PricingService::isSameState('gujarat ', 'Gujarat'));
        $this->assertFalse(PricingService::isSameState('Maharashtra', 'Gujarat'));
        $this->assertFalse(PricingService::isSameState('MH', 'Gujarat'));
        $this->assertFalse(PricingService::isSameState('Rajasthan', 'Gujarat'));
    }
}
