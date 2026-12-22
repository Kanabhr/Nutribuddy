<?php

namespace Tests\Feature;

use App\Exports\Invoices\InvoicesRegisterSheet;
use App\Models\BlogPost;
use App\Models\Cart;
use App\Models\CartItem;
use App\Models\Category;
use App\Models\CheckoutIntent;
use App\Models\Coupon;
use App\Models\CustomerAddress;
use App\Models\Inventory;
use App\Models\Order;
use App\Models\Product;
use App\Models\ProductSubscription;
use App\Models\ProductSubscriptionIntent;
use App\Models\ProductSubscriptionPlan;
use App\Models\ProductVariant;
use App\Models\Setting;
use App\Models\TaxRate;
use App\Models\User;
use App\Services\Checkout\CheckoutSummaryService;
use App\Services\Checkout\OrderPlacementService;
use App\Services\PricingService;
use App\Services\ProductSubscriptionFulfillmentService;
use App\Services\Subscriptions\ProductSubscriptionService;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use ReflectionProperty;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class CheckoutBillingCodSettingsTaxTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->clearSettingCache();
        $this->withoutMiddleware(ValidateCsrfToken::class);
        $this->app[PermissionRegistrar::class]->forgetCachedPermissions();

        foreach (['view orders', 'manage orders', 'view customers', 'manage customers', 'view content', 'manage content', 'view administration', 'manage administration', 'view products', 'manage products'] as $perm) {
            Permission::findOrCreate($perm, 'admin');
        }

        $role = Role::findOrCreate('Super Admin', 'admin');
        $role->syncPermissions(Permission::where('guard_name', 'admin')->get());

        $this->admin = User::factory()->create([
            'role' => 'admin',
            'is_active' => true,
        ]);
        $this->admin->assignRole($role);
    }

    protected function tearDown(): void
    {
        $this->clearSettingCache();
        parent::tearDown();
    }

    private function clearSettingCache(): void
    {
        $prop = new ReflectionProperty(Setting::class, 'cachedValues');
        $prop->setAccessible(true);
        $prop->setValue(null, []);
    }

    private function createProductWithStock(array $attributes = []): array
    {
        $category = Category::factory()->create();
        $product = Product::factory()->create(array_merge([
            'category_id' => $category->id,
            'is_active' => true,
            'base_price' => 500,
            'shipping_price' => 0,
        ], $attributes));

        Inventory::factory()->create([
            'product_id' => $product->id,
            'product_variant_id' => null,
            'track_stock' => true,
            'stock_qty' => 50,
            'reserved_qty' => 0,
        ]);

        return [$category, $product];
    }

    public function test_checkout_stores_distinct_billing_and_shipping_addresses_and_syncs_placeholder_customer_name(): void
    {
        Setting::set('cod_enabled', '1');
        Setting::set('cod_otp_enabled', '0');
        Setting::set('store_state', 'Gujarat');

        $customer = User::factory()->create([
            'name' => 'Customer 9876',
            'phone' => '919876549876',
            'email' => null,
        ]);

        [, $product] = $this->createProductWithStock();

        // Adding a saved address replaces "Customer 9876" immediately.
        $billingRes = $this->actingAs($customer)
            ->postJson(route('user.addresses.store'), [
                'full_name' => 'Priya Sharma',
                'phone' => '9876549876',
                'address_line_1' => '101 CG Road',
                'city' => 'Ahmedabad',
                'state' => 'Gujarat',
                'postal_code' => '380009',
            ])
            ->assertCreated();

        $billingId = (int) $billingRes->json('data.id');
        $this->assertSame('Priya Sharma', $customer->fresh()->name);

        $shippingAddr = CustomerAddress::create([
            'user_id' => $customer->id,
            'full_name' => 'Aarav Sharma',
            'phone' => '9876500000',
            'address_line_1' => '22 MG Road',
            'city' => 'Mumbai',
            'state' => 'Maharashtra',
            'postal_code' => '400001',
            'country' => 'India',
        ]);

        $this->actingAs($customer)
            ->postJson(route('user.cart.store'), ['product_id' => $product->id, 'quantity' => 1])
            ->assertOk();

        $summary = app(CheckoutSummaryService::class)->forUser($customer, [
            'billing_address_id' => $billingId,
            'shipping_same_as_billing' => false,
            'address_id' => $shippingAddr->id,
            'payment_method' => 'cod',
        ]);

        $this->actingAs($customer)
            ->postJson(route('user.checkout.place-order'), [
                'billing_address_id' => $billingId,
                'shipping_same_as_billing' => false,
                'address_id' => $shippingAddr->id,
                'payment_method' => 'cod',
                'checkout_token' => $summary['checkout_token'],
            ])
            ->assertOk();

        $order = Order::query()->firstOrFail();
        $this->assertSame($billingId, (int) $order->billing_address_id);
        $this->assertFalse((bool) $order->billing_same_as_shipping);
        $this->assertSame('Priya Sharma', $order->billing_name);
        $this->assertSame('101 CG Road', $order->billing_address_line_1);
        $this->assertSame('Gujarat', $order->billing_state);
        $this->assertSame('Aarav Sharma', $order->shipping_name);
        $this->assertSame('22 MG Road', $order->shipping_address_line_1);
        $this->assertSame('Maharashtra', $order->shipping_state);

        // Invoice PDF renders distinct Billed To & Shipped To addresses.
        $pdfHtml = view('pdf.invoices.order', [
            'order' => $order->fresh(['items.product', 'items.productVariant', 'payments']),
            'invoiceNumber' => $order->display_invoice_number,
        ])->render();
        $this->assertStringContainsString('101 CG Road', $pdfHtml);
        $this->assertStringContainsString('22 MG Road', $pdfHtml);

        // Real customer name is NOT overwritten when ordering for a different recipient later.
        $this->assertSame('Priya Sharma', $customer->fresh()->name);
    }

    public function test_subscription_checkout_and_fulfillment_preserve_billing_and_shipping_addresses(): void
    {
        Setting::set('store_state', 'Gujarat');
        config()->set('services.cashfree.env', 'testing');

        $customer = User::factory()->create(['name' => 'Customer 4321']);
        $tax12 = TaxRate::factory()->create(['rate' => 12, 'code' => 'GST12']);
        [, $product] = $this->createProductWithStock(['tax_rate_id' => null, 'is_variant_enabled' => true]);
        Setting::set('default_tax_rate_id', (string) $tax12->id);

        $variant = ProductVariant::create([
            'product_id' => $product->id,
            'name' => '60 Gummies',
            'sku' => 'SUB-VAR-60',
            'price' => 1120,
            'is_active' => true,
            'is_default' => true,
        ]);

        Inventory::where('product_id', $product->id)->delete();
        Inventory::factory()->create([
            'product_id' => $product->id,
            'product_variant_id' => $variant->id,
            'track_stock' => true,
            'stock_qty' => 25,
            'reserved_qty' => 0,
        ]);

        $plan = ProductSubscriptionPlan::create([
            'product_id' => $product->id,
            'name' => '3 Month Immunity Plan',
            'duration_months' => 3,
            'month_1_price' => 1120,
            'recurring_price' => 896,
            'is_active' => true,
        ]);

        $this->actingAs($customer)
            ->postJson(route('subscribe.initiate'), [
                'plan_id' => $plan->id,
                'variant_id' => $variant->id,
                'use_new_billing_address' => true,
                'billing_name' => 'Neha Kulkarni',
                'billing_phone' => '9876511111',
                'billing_address_line_1' => '15 FC Road',
                'billing_city' => 'Pune',
                'billing_state' => 'Maharashtra',
                'billing_postal_code' => '411004',
                'shipping_same_as_billing' => false,
                'use_new_address' => true,
                'shipping_name' => 'Riya Kulkarni',
                'shipping_phone' => '9876522222',
                'shipping_address_line_1' => '88 Ashram Road',
                'shipping_city' => 'Ahmedabad',
                'shipping_state' => 'Gujarat',
                'shipping_postal_code' => '380009',
            ])
            ->assertOk();

        $intent = ProductSubscriptionIntent::query()->firstOrFail();
        $sub = app(ProductSubscriptionService::class)->finalizeAuthorizedIntent($intent, 'ACTIVE');
        $this->assertFalse((bool) $sub->billing_same_as_shipping);
        $this->assertSame('Neha Kulkarni', data_get($sub->billing_address, 'name'));
        $this->assertSame('15 FC Road', data_get($sub->billing_address, 'address_line_1'));
        $this->assertSame('Riya Kulkarni', data_get($sub->shipping_address, 'name'));
        $this->assertSame('88 Ashram Road', data_get($sub->shipping_address, 'address_line_1'));
        $this->assertSame('Neha Kulkarni', $customer->fresh()->name);

        // Fulfill Cycle 1 and verify both addresses + inclusive default GST extraction (1120 @ 12% = 1000 taxable + 120 GST)
        $order = app(ProductSubscriptionFulfillmentService::class)->fulfillCycle($sub, 1, 1120.0, 'CF_TXN_1');
        $this->assertNotNull($order);
        $this->assertSame('Neha Kulkarni', $order->billing_name);
        $this->assertSame('15 FC Road', $order->billing_address_line_1);
        $this->assertSame('Riya Kulkarni', $order->shipping_name);
        $this->assertSame('88 Ashram Road', $order->shipping_address_line_1);
        $this->assertEquals(1000.0, (float) $order->subtotal);
        $this->assertEquals(120.0, (float) $order->gst_total);
        $this->assertEquals(1120.0, (float) $order->grand_total);
    }

    public function test_online_switch_offer_metadata_and_post_discount_gst_recalculation(): void
    {
        Setting::set('store_state', 'Gujarat');
        Setting::set('cod_enabled', '1');
        Setting::set('cod_fee', 40);
        Setting::set('online_switch_discount_enabled', '1');
        Setting::set('online_switch_discount_type', 'flat');
        Setting::set('online_switch_discount_amount', 60);

        $customer = User::factory()->create();
        $tax18 = TaxRate::factory()->create(['rate' => 18, 'code' => 'GST18']);
        $tax5 = TaxRate::factory()->create(['rate' => 5, 'code' => 'GST5']);
        Setting::set('default_tax_rate_id', (string) $tax5->id);

        // Both catalog amounts are GST-inclusive selling prices.
        [, $exclusiveProd] = $this->createProductWithStock(['base_price' => 500, 'tax_rate_id' => $tax18->id]);
        // The default-tax product remains GST-inclusive as before.
        [, $inclusiveProd] = $this->createProductWithStock(['base_price' => 420, 'tax_rate_id' => null]);

        $coupon = Coupon::create([
            'code' => 'FLAT50',
            'discount_type' => 'fixed_amount',
            'discount_value' => 50,
            'is_active' => true,
        ]);

        $cart = Cart::create(['user_id' => $customer->id, 'currency' => 'INR']);
        $i1 = CartItem::create(['cart_id' => $cart->id, 'product_id' => $exclusiveProd->id, 'quantity' => 1]);
        $i2 = CartItem::create(['cart_id' => $cart->id, 'product_id' => $inclusiveProd->id, 'quantity' => 1]);

        $pricingService = app(PricingService::class);
        $codSummary = app(CheckoutSummaryService::class)->forUser($customer, [
            'coupon_code' => 'FLAT50',
            'payment_method' => 'cod',
            'shipping_state' => 'Gujarat',
        ])['pricing'];

        // Pre-discount payable = 500 + 420 = 920. Minus coupon 50 = 870. COD adds 40 = 910.
        $this->assertEquals(910.0, (float) $codSummary['grand_total']);
        $this->assertTrue($codSummary['online_switch_offer']['enabled']);
        $this->assertEquals(60.0, (float) $codSummary['online_switch_offer']['estimated_discount']);
        $this->assertEquals(40.0, (float) $codSummary['online_switch_offer']['cod_fee_saved']);
        $this->assertEquals(100.0, (float) $codSummary['online_switch_offer']['total_savings']);
        $this->assertEquals(810.0, (float) $codSummary['online_switch_offer']['prepaid_total']);

        // Visiting checkout resets any prior switch state; selecting cashfree directly without
        // accepting the switch popup must NOT apply online_switch_discount.
        $directOnline = app(CheckoutSummaryService::class)->forUser($customer, [
            'coupon_code' => 'FLAT50',
            'payment_method' => 'cashfree',
            'switched_from_cod' => false,
            'shipping_state' => 'Gujarat',
        ])['pricing'];
        $this->assertEquals(0.0, (float) $directOnline['online_switch_discount']);
        $this->assertEquals(870.0, (float) $directOnline['grand_total']);

        // Now select COD again and explicitly accept the switch popup -> 870 - 60 = 810 total payable.
        app(CheckoutSummaryService::class)->forUser($customer, [
            'coupon_code' => 'FLAT50',
            'payment_method' => 'cod',
            'shipping_state' => 'Gujarat',
        ]);
        $onlineSummary = app(CheckoutSummaryService::class)->forUser($customer, [
            'coupon_code' => 'FLAT50',
            'payment_method' => 'cashfree',
            'switched_from_cod' => true,
            'shipping_state' => 'Gujarat',
        ])['pricing'];

        $this->assertEquals(810.0, (float) $onlineSummary['grand_total']);
        $this->assertEquals(60.0, (float) $onlineSummary['online_switch_discount']);
        // Post-discount net_taxable_total + gst_total MUST equal the payable amount.
        $this->assertEqualsWithDelta(
            810.0,
            (float) $onlineSummary['net_taxable_total'] + (float) $onlineSummary['gst_total'],
            0.02
        );
        $this->assertEqualsWithDelta(
            (float) $onlineSummary['cgst_total'] + (float) $onlineSummary['sgst_total'],
            (float) $onlineSummary['gst_total'],
            0.01
        );

        // Place order & verify GSTR Invoice Register sheet balances Taxable + CGST + SGST == Total Value
        $address = CustomerAddress::create([
            'user_id' => $customer->id,
            'full_name' => 'Rohan Shah',
            'phone' => '9876543210',
            'address_line_1' => '10 Drive In Road',
            'city' => 'Ahmedabad',
            'state' => 'Gujarat',
            'postal_code' => '380054',
            'country' => 'India',
        ]);

        $orderRes = $this->actingAs($customer)
            ->postJson(route('user.checkout.place-order'), [
                'billing_address_id' => $address->id,
                'shipping_same_as_billing' => true,
                'coupon_code' => 'FLAT50',
                'payment_method' => 'cashfree',
            ])
            ->assertOk();

        // Deferred until online payment confirms: no order yet, cart still intact.
        $this->assertDatabaseCount('orders', 0);
        $intent = CheckoutIntent::where('uuid', $orderRes->json('intent_uuid'))->firstOrFail();
        $finalized = app(OrderPlacementService::class)->finalizePaidIntent($intent, 'cashfree', [
            'gateway_payment_id' => 'cf-test-pay',
        ]);
        $order = $finalized['order'];
        $this->assertEquals(810.0, (float) $order->grand_total);
        $this->assertEqualsWithDelta(810.0, (float) $order->subtotal + (float) $order->gst_total, 0.02);

        $sheet = new InvoicesRegisterSheet(collect([$order->fresh(['items.product', 'items.productVariant'])]));
        $rows = $sheet->array();
        $row1Taxable = (float) $rows[1][9];
        $row1Tax = (float) $rows[1][11] + (float) $rows[1][12];
        $row2Taxable = (float) $rows[2][9];
        $row2Tax = (float) $rows[2][11] + (float) $rows[2][12];
        $this->assertEqualsWithDelta(810.0, $row1Taxable + $row1Tax + $row2Taxable + $row2Tax, 0.02);
    }

    public function test_site_settings_custom_scripts_and_styles_render_only_on_storefront(): void
    {
        $this->actingAs($this->admin, 'admin')
            ->post(route('admin.ecommerce.settings.general.update'), [
                'site_name' => 'NutriBuddy',
                'custom_head_css' => '.nb-custom-marker { color: #123456; }',
                'custom_head_scripts' => '<meta name="nb-verify-token" content="abc987">',
                'custom_body_scripts' => '<script>window.__nbCustomFooterLoaded = true;</script>',
            ])
            ->assertSessionHas('success');

        $homeResponse = $this->get(route('home'))->assertOk();
        $homeContent = $homeResponse->getContent();
        $this->assertStringContainsString('<style data-nb-custom="css">', $homeContent);
        $this->assertStringContainsString('.nb-custom-marker { color: #123456; }', $homeContent);
        $this->assertStringContainsString('<meta name="nb-verify-token" content="abc987">', $homeContent);
        $this->assertStringContainsString('window.__nbCustomFooterLoaded = true;', $homeContent);

        // Must NOT inject unescaped custom storefront scripts into Admin Panel routes.
        $adminResponse = $this->actingAs($this->admin, 'admin')
            ->get(route('admin.ecommerce.settings.general'))
            ->assertOk();
        $adminResponse->assertDontSee('<script>window.__nbCustomFooterLoaded = true;</script>', false);
        $adminResponse->assertDontSee('<meta name="nb-verify-token" content="abc987">', false);
    }

    public function test_blog_create_prefills_previous_author_and_copies_image_safely(): void
    {
        Storage::fake('public');
        Storage::disk('public')->put('blog-authors/original-doc.jpg', 'fake-image-bytes');

        BlogPost::create([
            'title' => 'First Post',
            'slug' => 'first-post',
            'content' => '<p>Body</p>',
            'status' => 'published',
            'author_name' => 'Dr. Meera Nair',
            'author_bio' => 'Pediatric Dietitian, 12 years exp',
            'author_image' => 'blog-authors/original-doc.jpg',
        ]);

        $this->actingAs($this->admin, 'admin')
            ->get(route('admin.ecommerce.blog-posts.create'))
            ->assertOk()
            ->assertSee('Dr. Meera Nair')
            ->assertSee('Pediatric Dietitian, 12 years exp')
            ->assertSee('blog-authors/original-doc.jpg');

        $this->actingAs($this->admin, 'admin')
            ->post(route('admin.ecommerce.blog-posts.store'), [
                'title' => 'Second Post',
                'content' => '<p>Second body</p>',
                'status' => 'published',
                'author_name' => 'Dr. Meera Nair',
                'author_bio' => 'Pediatric Dietitian, 12 years exp',
                'inherited_author_image' => 'blog-authors/original-doc.jpg',
            ])
            ->assertRedirect(route('admin.ecommerce.blog-posts.index'));

        $second = BlogPost::where('title', 'Second Post')->firstOrFail();
        $this->assertNotNull($second->author_image);
        $this->assertNotSame('blog-authors/original-doc.jpg', $second->author_image);
        Storage::disk('public')->assertExists($second->author_image);
    }

    public function test_admin_customer_details_displays_product_subscriptions(): void
    {
        $customer = User::factory()->create(['name' => 'Kiran Verma']);
        [, $product] = $this->createProductWithStock();
        $variant = ProductVariant::create([
            'product_id' => $product->id,
            'name' => '30 Gummies',
            'sku' => 'CUST-VAR-30',
            'price' => 499,
            'is_active' => true,
            'is_default' => true,
        ]);
        $plan = ProductSubscriptionPlan::create([
            'product_id' => $product->id,
            'duration_months' => 6,
            'month_1_price' => 449,
            'recurring_price' => 399,
            'badge_text' => 'Monthly Wellness Box',
            'is_active' => true,
        ]);

        ProductSubscription::create([
            'user_id' => $customer->id,
            'plan_id' => $plan->id,
            'product_id' => $product->id,
            'variant_id' => $variant->id,
            'cf_sub_reference' => 'PSUB_TEST9988',
            'status' => 'ACTIVE',
            'cycles_completed' => 2,
            'max_cycles' => 6,
            'month_1_price' => 449,
            'recurring_price' => 399,
            'next_billing_at' => now()->addDays(14),
        ]);

        $this->actingAs($this->admin, 'admin')
            ->get(route('admin.ecommerce.customers.show', $customer))
            ->assertOk()
            ->assertSee('Product Subscriptions (AutoPay)')
            ->assertSee('PSUB_TEST9988')
            ->assertSee('Monthly Wellness Box')
            ->assertSee('2 / 6');
    }

    public function test_admin_can_update_existing_tax_rate_keeping_its_same_code(): void
    {
        $rate = TaxRate::factory()->create([
            'name' => 'GST 18%',
            'code' => 'GST18',
            'rate' => 18,
        ]);
        $otherRate = TaxRate::factory()->create([
            'name' => 'GST 5%',
            'code' => 'GST5',
            'rate' => 5,
        ]);

        // Keeping its own code must succeed
        $this->actingAs($this->admin, 'admin')
            ->put(route('admin.ecommerce.tax-rates.update', $rate), [
                'name' => 'GST Standard 18%',
                'code' => 'gst18',
                'rate' => 18,
                'is_active' => 1,
                'show_in_checkout' => 1,
            ])
            ->assertSessionHasNoErrors()
            ->assertSessionHas('success');

        $this->assertSame('GST Standard 18%', $rate->fresh()->name);
        $this->assertSame('GST18', $rate->fresh()->code);

        // Colliding with another rate's code must still fail validation cleanly
        $this->actingAs($this->admin, 'admin')
            ->put(route('admin.ecommerce.tax-rates.update', $rate), [
                'name' => 'GST Standard 18%',
                'code' => $otherRate->code,
                'rate' => 18,
            ])
            ->assertSessionHasErrors('code');
    }

    public function test_user_order_detail_and_invoices_show_cod_fee_and_exact_item_totals_without_double_tax(): void
    {
        Setting::set('cod_enabled', '1');
        Setting::set('cod_otp_enabled', '0');
        Setting::set('cod_fee', 500);
        Setting::set('store_state', 'Gujarat');
        Setting::set('company_email', 'hello@nutribuddy.in');
        Setting::set('company_phone', '9213507981');
        Setting::set('company_website', 'www.nutribuddy.in');
        Setting::set('company_gst_number', '24AAACN0000A1Z5');

        $tax5 = TaxRate::factory()->create(['rate' => 5, 'code' => 'GST5']);
        Setting::set('default_tax_rate_id', (string) $tax5->id);

        $customer = User::factory()->create(['name' => 'Ritik Patel']);
        [, $product] = $this->createProductWithStock([
            'base_price' => 649,
            'tax_rate_id' => null,
            'shipping_price' => 0,
        ]);

        $address = CustomerAddress::create([
            'user_id' => $customer->id,
            'full_name' => 'Ritik Patel',
            'phone' => '9876543210',
            'address_line_1' => '1803 Rajiv Nagar',
            'city' => 'Bhainsdehi',
            'state' => 'Madhya Pradesh',
            'postal_code' => '482002',
            'country' => 'India',
        ]);

        $this->actingAs($customer)
            ->postJson(route('user.cart.store'), ['product_id' => $product->id, 'quantity' => 1])
            ->assertOk();

        $res = $this->actingAs($customer)
            ->postJson(route('user.checkout.place-order'), [
                'billing_address_id' => $address->id,
                'shipping_same_as_billing' => true,
                'payment_method' => 'cod',
            ])
            ->assertOk();

        $order = Order::findOrFail($res->json('order.id'));
        $this->assertEquals(618.10, (float) $order->subtotal);
        $this->assertEquals(30.90, (float) $order->tax_total);
        $this->assertEquals(1149.00, (float) $order->grand_total);
        $this->assertEquals(618.10, (float) $order->items()->first()->line_total);

        $detail = $this->actingAs($customer)
            ->get(route('user.orders.detail-page', $order))
            ->assertOk()
            ->assertSee('618.10')
            ->assertSee('30.90')
            ->assertSee('COD Fee:')
            ->assertSee('+ ₹500.00')
            ->assertSee('1,149.00')
            ->assertSee('649.00')
            ->assertDontSee('679.90')
            ->assertSee('Billing Address');

        $this->actingAs($customer)
            ->get(route('user.orders.invoice-page', $order))
            ->assertOk()
            ->assertSee('649.00')
            ->assertSee('500.00')
            ->assertSee('Taxable Subtotal')
            ->assertDontSee('Taxable Value (After Discounts)')
            ->assertDontSee('FREE')
            ->assertDontSee('&amp;nbsp;', false)
            ->assertSee('hello@nutribuddy.in')
            ->assertSee('9213507981')
            ->assertSee('www.nutribuddy.in')
            ->assertDontSee('>5%<', false);

        $this->actingAs($this->admin, 'admin')
            ->get(route('admin.ecommerce.invoices.show', $order))
            ->assertOk()
            ->assertSee('649.00')
            ->assertSee('500.00')
            ->assertSee('Taxable Subtotal')
            ->assertDontSee('Taxable Value (After Discounts)')
            ->assertDontSee('FREE')
            ->assertDontSee('&amp;nbsp;', false)
            ->assertSee('hello@nutribuddy.in')
            ->assertSee('9213507981')
            ->assertSee('www.nutribuddy.in')
            ->assertDontSee('<span class="inv-gst-rate">', false);

        $pdfHtml = view('pdf.invoices.order', ['order' => $order->fresh(['items.product', 'user'])])->render();
        $this->assertStringContainsString('Taxable Subtotal', $pdfHtml);
        $this->assertStringNotContainsString('Taxable Value (After Discounts)', $pdfHtml);
        $this->assertStringNotContainsString('FREE', $pdfHtml);
        $this->assertStringNotContainsString('&amp;nbsp;', $pdfHtml);
        $this->assertStringContainsString('hello@nutribuddy.in | 9213507981 | www.nutribuddy.in', $pdfHtml);
        $this->assertStringNotContainsString('5%<br>', $pdfHtml);
    }
}
