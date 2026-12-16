<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\CustomerAddress;
use App\Models\Inventory;
use App\Models\Order;
use App\Models\Payment;
use App\Models\Product;
use App\Models\ProductCashfreeSubscriptionPlan;
use App\Models\ProductSubscription;
use App\Models\ProductSubscriptionIntent;
use App\Models\ProductSubscriptionPlan;
use App\Models\ProductVariant;
use App\Models\Setting;
use App\Models\TaxRate;
use App\Models\User;
use App\Services\InventoryBatchService;
use App\Services\PricingService;
use App\Services\ProductSubscriptionFulfillmentService;
use App\Services\Subscriptions\ProductSubscriptionService;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Factory;
use Illuminate\Support\Facades\Http;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class ProductSubscriptionLifecycleTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_product_creation_pre_registers_and_stores_cashfree_plan_id_and_bumps_version_on_price_change(): void
    {
        $this->withoutMiddleware(ValidateCsrfToken::class);
        $this->app[PermissionRegistrar::class]->forgetCachedPermissions();
        Permission::findOrCreate('manage products', 'admin');
        $role = Role::findOrCreate('Catalog Manager', 'admin');
        $role->givePermissionTo('manage products');
        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        $admin->assignRole($role);

        $category = Category::factory()->create(['is_active' => true]);
        $taxRate = TaxRate::factory()->create(['rate' => 18, 'code' => 'GST18']);

        config([
            'services.cashfree.subscription_app_id' => 'cf-sub-app',
            'services.cashfree.subscription_secret_key' => 'cf-sub-secret',
            'services.cashfree.env' => 'sandbox',
        ]);

        Http::fake([
            'https://sandbox.cashfree.com/pg/plans/*' => Http::response(['message' => 'Not found'], 404),
            'https://sandbox.cashfree.com/pg/plans' => Http::response([
                'plan_id' => 'SYNCED',
                'plan_status' => 'ACTIVE',
            ], 200),
        ]);

        $this->actingAs($admin, 'admin')
            ->post(route('admin.ecommerce.products.store'), [
                'name' => 'Gummy Daily',
                'product_type' => 'simple',
                'category_id' => $category->id,
                'tax_rate_id' => $taxRate->id,
                'base_price' => 649,
                'sku' => 'SUB-PLAN-GUMMY',
                'stock_qty' => 25,
                'track_stock' => 1,
                'is_active' => 1,
                'has_custom_subscriptions' => 1,
                'subscription_plans' => [
                    [
                        'duration_months' => 3,
                        'month_1_price' => 649,
                        'recurring_price' => 549,
                        'badge_text' => 'Popular',
                        'is_active' => 1,
                    ],
                ],
            ])
            ->assertRedirect();

        $plan = ProductSubscriptionPlan::query()->firstOrFail();
        $this->assertNotNull($plan->cashfree_plan_id);
        $this->assertStringEndsWith('_M3_V1', $plan->cashfree_plan_id);
        $this->assertNotNull($plan->cashfree_plan_synced_at);

        Http::assertSent(fn ($request) => $request->method() === 'POST'
            && $request->url() === 'https://sandbox.cashfree.com/pg/plans'
            && $request['plan_id'] === $plan->cashfree_plan_id
            && $request['plan_interval_type'] === 'MONTH'
            && $request['plan_intervals'] === 1
            && $request['plan_max_cycles'] === 3
            && (float) $request['plan_recurring_amount'] === round(549 * 1.18, 2));

        // Updating price bumps version V1 -> V2 and registers a new Cashfree plan ID without overwriting V1.
        $product = $plan->product;
        $this->actingAs($admin, 'admin')
            ->put(route('admin.ecommerce.products.update', $product), [
                'name' => 'Gummy Daily',
                'product_type' => 'simple',
                'category_id' => $category->id,
                'tax_rate_id' => $taxRate->id,
                'base_price' => 649,
                'sku' => 'SUB-PLAN-GUMMY',
                'stock_qty' => 25,
                'track_stock' => 1,
                'is_active' => 1,
                'has_custom_subscriptions' => 1,
                'subscription_plans' => [
                    [
                        'id' => $plan->id,
                        'duration_months' => 3,
                        'month_1_price' => 649,
                        'recurring_price' => 519,
                        'badge_text' => 'Popular',
                        'is_active' => 1,
                    ],
                ],
            ])
            ->assertRedirect();

        $plan->refresh();
        $this->assertSame(2, $plan->cashfree_plan_version);
        $this->assertStringEndsWith('_M3_V2', $plan->cashfree_plan_id);
    }

    public function test_subscription_gst_and_fulfillment_compute_indian_gst_when_tax_rate_exists_and_inclusive_when_unset(): void
    {
        Setting::set('store_state', 'Gujarat');
        $pricing = app(PricingService::class);

        $category = Category::factory()->create();
        $gst18 = TaxRate::factory()->create(['rate' => 18, 'code' => 'GST18']);

        $taxableProduct = Product::factory()->create([
            'category_id' => $category->id,
            'tax_rate_id' => $gst18->id,
            'hsn_code' => '21069099',
        ]);
        $inclusiveProduct = Product::factory()->create([
            'category_id' => $category->id,
            'tax_rate_id' => null,
            'hsn_code' => '21069099',
        ]);

        // Intra-state (Gujarat -> Gujarat): 9% CGST + 9% SGST on top at checkout
        $intraCheckout = $pricing->calculateSubscriptionCharge($taxableProduct, 500.00, 'Gujarat', false);
        $this->assertSame(500.00, $intraCheckout['subtotal']);
        $this->assertSame(90.00, $intraCheckout['tax_amount']);
        $this->assertSame(45.00, $intraCheckout['cgst_total']);
        $this->assertSame(45.00, $intraCheckout['sgst_total']);
        $this->assertSame(0.0, $intraCheckout['igst_total']);
        $this->assertSame(590.00, $intraCheckout['grand_total']);

        // Inter-state (Gujarat -> Maharashtra): 18% IGST
        $interCheckout = $pricing->calculateSubscriptionCharge($taxableProduct, 500.00, 'Maharashtra', false);
        $this->assertSame(90.00, $interCheckout['igst_total']);
        $this->assertSame(0.0, $interCheckout['cgst_total']);

        // No TaxRate configured: inclusive of GST (0 extra tax)
        $noTaxCheckout = $pricing->calculateSubscriptionCharge($inclusiveProduct, 649.00, 'Maharashtra', false);
        $this->assertSame(649.00, $noTaxCheckout['subtotal']);
        $this->assertSame(0.0, $noTaxCheckout['tax_amount']);
        $this->assertSame(649.00, $noTaxCheckout['grand_total']);

        // Full cycle fulfillment creates Order, OrderItem, Payment with backed-out GST invoice fields
        $user = User::factory()->create();
        $variant = ProductVariant::create([
            'product_id' => $taxableProduct->id,
            'name' => '30 Pack',
            'sku' => 'SUB-TAX-30',
            'price' => 500.00,
            'is_active' => true,
            'is_default' => true,
        ]);
        Inventory::create([
            'product_id' => $taxableProduct->id,
            'product_variant_id' => $variant->id,
            'stock_qty' => 10,
            'track_stock' => true,
            'is_in_stock' => true,
        ]);
        $plan = ProductSubscriptionPlan::create([
            'product_id' => $taxableProduct->id,
            'duration_months' => 3,
            'month_1_price' => 500.00,
            'recurring_price' => 450.00,
            'is_active' => true,
        ]);
        $sub = ProductSubscription::create([
            'user_id' => $user->id,
            'plan_id' => $plan->id,
            'product_id' => $taxableProduct->id,
            'variant_id' => $variant->id,
            'shipping_address' => [
                'name' => $user->name,
                'phone' => '9876543210',
                'address_line_1' => '10 Ring Rd',
                'city' => 'Mumbai',
                'state' => 'Maharashtra',
                'postal_code' => '400001',
                'country' => 'India',
            ],
            'cf_sub_reference' => 'PSUB_TAX_1',
            'cashfree_subscription_id' => 'PSUB_TAX_1',
            'status' => 'PENDING',
            'cycles_completed' => 0,
            'max_cycles' => 3,
            'month_1_price' => 500.00,
            'recurring_price' => 450.00,
        ]);

        $order = app(ProductSubscriptionFulfillmentService::class)
            ->fulfillCycle($sub, 1, 590.00, 'CF_PAY_GST_1');

        $this->assertNotNull($order);
        $this->assertSame(1, $order->subscription_cycle);
        $this->assertSame(500.00, (float) $order->subtotal);
        $this->assertSame(90.00, (float) $order->tax_total);
        $this->assertSame(90.00, (float) $order->igst_total);
        $this->assertSame(0.0, (float) $order->cgst_total);
        $this->assertSame(590.00, (float) $order->grand_total);
        $this->assertNotNull($order->invoice_number);

        $item = $order->items()->firstOrFail();
        $this->assertSame(500.00, (float) $item->unit_price);
        $this->assertSame(90.00, (float) $item->tax_amount);
        $this->assertSame(18.0, (float) $item->tax_percent);
        $this->assertSame('21069099', $item->item_snapshot['hsn_code'] ?? null);

        $payment = Payment::where('order_id', $order->id)->firstOrFail();
        $this->assertSame('cashfree_subscription', $payment->provider);
        $this->assertSame('success', $payment->status);
        $this->assertSame('CF_PAY_GST_1', $payment->gateway_payment_id);
        $this->assertSame(590.00, (float) $payment->amount);
    }

    public function test_initiate_reuses_pre_synced_cashfree_plan_id_without_plan_api_call_and_enforces_stock(): void
    {
        $this->withoutMiddleware(ValidateCsrfToken::class);
        Setting::set('store_state', 'Gujarat');

        config([
            'services.cashfree.subscription_app_id' => 'cf-sub-app',
            'services.cashfree.subscription_secret_key' => 'cf-sub-secret',
            'services.cashfree.env' => 'sandbox',
        ]);

        $category = Category::factory()->create();
        $gst18 = TaxRate::factory()->create(['rate' => 18, 'code' => 'GST18']);
        $product = Product::factory()->create([
            'category_id' => $category->id,
            'tax_rate_id' => $gst18->id,
        ]);
        $variant = ProductVariant::create([
            'product_id' => $product->id,
            'name' => '30 Gummies',
            'sku' => 'SUB-INIT-30',
            'price' => 500.00,
            'is_active' => true,
            'is_default' => true,
        ]);
        $inventory = Inventory::create([
            'product_id' => $product->id,
            'product_variant_id' => $variant->id,
            'stock_qty' => 0,
            'track_stock' => true,
            'is_in_stock' => false,
        ]);
        $plan = ProductSubscriptionPlan::create([
            'product_id' => $product->id,
            'duration_months' => 3,
            'month_1_price' => 500.00,
            'recurring_price' => 450.00,
            'cashfree_plan_id' => 'NB_PRE_SYNCED_PLAN_V1',
            'cashfree_plan_synced_at' => now(),
            'is_active' => true,
        ]);

        $user = User::factory()->create(['email' => null, 'phone' => '9876543210']);
        $address = CustomerAddress::create([
            'user_id' => $user->id,
            'full_name' => 'Asha Parent',
            'phone' => '9876543210',
            'address_line_1' => '11 MG Road',
            'city' => 'Pune',
            'state' => 'Maharashtra',
            'postal_code' => '411001',
            'country' => 'India',
        ]);

        // Out-of-stock variant is rejected before gateway call.
        $this->actingAs($user)
            ->postJson(route('subscribe.initiate'), [
                'plan_id' => $plan->id,
                'variant_id' => $variant->id,
                'address_id' => $address->id,
            ])
            ->assertStatus(422);

        // Restore stock and initiate Cashfree AutoPay subscription.
        $inventory->update(['stock_qty' => 5, 'is_in_stock' => true]);

        Http::fake([
            'https://sandbox.cashfree.com/pg/subscriptions' => Http::response([
                'cf_subscription_id' => 'CF_AUTOPAY_001',
                'subscription_session_id' => 'sub_sess_abc123',
                'authorisation_details' => [
                    'authorization_url' => 'https://sandbox.cashfree.com/auth/abc123',
                ],
            ], 200),
        ]);

        $response = $this->actingAs($user)
            ->postJson(route('subscribe.initiate'), [
                'plan_id' => $plan->id,
                'variant_id' => $variant->id,
                'address_id' => $address->id,
            ])
            ->assertOk()
            ->assertJson([
                'status' => 'success',
                'cashfree_plan_id' => 'NB_PRE_SYNCED_PLAN_V1',
                'subscription_session_id' => 'sub_sess_abc123',
            ]);

        $intent = ProductSubscriptionIntent::where('uuid', $response->json('intent_uuid'))->firstOrFail();
        $this->assertSame('NB_PRE_SYNCED_PLAN_V1', $intent->cashfree_plan_id);
        $this->assertSame('sub_sess_abc123', $intent->subscription_session_id);
        $this->assertDatabaseMissing('product_subscriptions', ['cf_sub_reference' => $intent->cf_sub_reference]);

        // Only POST /pg/subscriptions should be called — NO /pg/plans calls, and NO synthetic email sent!
        Http::assertSentCount(1);
        Http::assertSent(fn ($request) => $request->url() === 'https://sandbox.cashfree.com/pg/subscriptions'
            && ($request['plan_details']['plan_id'] ?? null) === 'NB_PRE_SYNCED_PLAN_V1'
            && (float) ($request['authorization_details']['authorization_amount'] ?? 0) === 1.00
            && ($request['authorization_details']['authorization_amount_refund'] ?? null) === true
            && ! empty($request['subscription_first_charge_time'])
            && ! array_key_exists('customer_email', $request['customer_details'] ?? []));
    }

    public function test_staging_webhook_enforces_hmac_signature_replay_window_and_lifecycle_events(): void
    {
        $category = Category::factory()->create();
        $product = Product::factory()->create(['category_id' => $category->id, 'tax_rate_id' => null]);
        $variant = ProductVariant::create([
            'product_id' => $product->id,
            'name' => '60 Gummies',
            'sku' => 'SUB-WH-60',
            'price' => 600.00,
            'is_active' => true,
            'is_default' => true,
        ]);
        $plan = ProductSubscriptionPlan::create([
            'product_id' => $product->id,
            'duration_months' => 4,
            'month_1_price' => 600.00,
            'recurring_price' => 550.00,
            'is_active' => true,
        ]);
        $user = User::factory()->create();
        $sub = ProductSubscription::create([
            'user_id' => $user->id,
            'plan_id' => $plan->id,
            'product_id' => $product->id,
            'variant_id' => $variant->id,
            'cf_sub_reference' => 'PSUB_STG_1',
            'cashfree_subscription_id' => 'CF_STG_1',
            'status' => 'ACTIVE',
            'cycles_completed' => 1,
            'max_cycles' => 4,
            'month_1_price' => 600.00,
            'recurring_price' => 550.00,
        ]);

        config([
            'services.cashfree.subscription_app_id' => 'cf-sub-app',
            'services.cashfree.subscription_secret_key' => 'test-webhook-secret',
            'services.cashfree.env' => 'sandbox',
        ]);

        // Simulate staging environment -> unsigned payload MUST be rejected (HTTP 400).
        $this->app->detectEnvironment(fn () => 'staging');

        $payload = [
            'type' => 'SUBSCRIPTION_PAYMENT_FAILED',
            'data' => [
                'subscription_details' => ['subscription_id' => 'CF_STG_1'],
                'payment' => [
                    'cf_payment_id' => 'CF_FAIL_1',
                    'failure_reason' => 'Insufficient balance',
                ],
            ],
        ];
        $raw = json_encode($payload);

        $this->postJson(route('webhooks.cashfree.product-subscription'), $payload)->assertStatus(400);

        // Stale timestamp (> 300s) with valid signature MUST also be rejected.
        $staleTs = (string) (time() - 600);
        $staleSig = base64_encode(hash_hmac('sha256', $staleTs.$raw, 'test-webhook-secret', true));
        $this->call(
            'POST',
            route('webhooks.cashfree.product-subscription'),
            [],
            [],
            [],
            [
                'CONTENT_TYPE' => 'application/json',
                'HTTP_X_WEBHOOK_SIGNATURE' => $staleSig,
                'HTTP_X_WEBHOOK_TIMESTAMP' => $staleTs,
            ],
            $raw
        )->assertStatus(400);

        // Valid signature + fresh timestamp records payment failure cleanly.
        $ts = (string) time();
        $sig = base64_encode(hash_hmac('sha256', $ts.$raw, 'test-webhook-secret', true));
        $this->call(
            'POST',
            route('webhooks.cashfree.product-subscription'),
            [],
            [],
            [],
            [
                'CONTENT_TYPE' => 'application/json',
                'HTTP_X_WEBHOOK_SIGNATURE' => $sig,
                'HTTP_X_WEBHOOK_TIMESTAMP' => $ts,
            ],
            $raw
        )->assertOk()->assertJson(['status' => 'payment_failed_recorded']);

        $this->assertSame('FAILED', $sub->fresh()->last_payment_status);
        $this->assertSame('Insufficient balance', $sub->fresh()->last_payment_failure_reason);

        // Pause, Resume, Cancel & Renew transitions via ProductSubscriptionService + ownership check.
        Http::fake([
            'https://sandbox.cashfree.com/pg/subscriptions/CF_STG_1/manage' => Http::response([
                'subscription_id' => 'CF_STG_1',
                'subscription_status' => 'OK',
            ], 200),
        ]);

        $service = app(ProductSubscriptionService::class);
        $otherUser = User::factory()->create();

        try {
            $service->pause($otherUser, $sub->fresh());
            $this->fail('Other user must receive 403.');
        } catch (HttpException $e) {
            $this->assertSame(403, $e->getStatusCode());
        }

        $service->pause($user, $sub->fresh(), 'Travelling this month');
        $this->assertSame('PAUSED', $sub->fresh()->status);
        $this->assertSame('Travelling this month', $sub->fresh()->pause_reason);

        $service->resume($user, $sub->fresh());
        $this->assertSame('ACTIVE', $sub->fresh()->status);
        $this->assertNotNull($sub->fresh()->resumed_at);

        $service->cancel($user, $sub->fresh(), 'Switched pack');
        $this->assertSame('CANCELLED', $sub->fresh()->status);
        $this->assertNull($sub->fresh()->next_billing_at);

        Http::assertSent(fn ($req) => $req['action'] === 'PAUSE');
        Http::assertSent(fn ($req) => $req['action'] === 'ACTIVATE');
        Http::assertSent(fn ($req) => $req['action'] === 'CANCEL');

        $renewParams = $service->prepareRenewParams($user, $sub->fresh());
        $this->assertSame($plan->id, $renewParams['plan_id']);
        $this->assertSame($variant->id, $renewParams['variant_id']);
    }

    public function test_customer_portal_pause_resume_cancel_renew_invoices_statement_and_admin_views(): void
    {
        $this->withoutMiddleware(ValidateCsrfToken::class);
        Setting::set('store_state', 'Gujarat');

        $category = Category::factory()->create();
        $gst18 = TaxRate::factory()->create(['rate' => 18, 'code' => 'GST18']);
        $product = Product::factory()->create([
            'category_id' => $category->id,
            'tax_rate_id' => $gst18->id,
            'name' => 'Smart Kids Gummies',
            'hsn_code' => '21069099',
        ]);
        $variant = ProductVariant::create([
            'product_id' => $product->id,
            'name' => '30 Gummies',
            'sku' => 'SUB-PORTAL-30',
            'price' => 500.00,
            'is_active' => true,
            'is_default' => true,
        ]);
        Inventory::create([
            'product_id' => $product->id,
            'product_variant_id' => $variant->id,
            'stock_qty' => 20,
            'track_stock' => true,
            'is_in_stock' => true,
        ]);
        $plan = ProductSubscriptionPlan::create([
            'product_id' => $product->id,
            'duration_months' => 3,
            'month_1_price' => 500.00,
            'recurring_price' => 450.00,
            'cashfree_plan_id' => 'NB_PORTAL_PLAN_V1',
            'cashfree_plan_synced_at' => now(),
            'is_active' => true,
        ]);

        $owner = User::factory()->create();
        $stranger = User::factory()->create();
        $address = CustomerAddress::create([
            'user_id' => $owner->id,
            'full_name' => 'Riya Verma',
            'phone' => '9876543210',
            'address_line_1' => '22 Hill View',
            'city' => 'Surat',
            'state' => 'Gujarat',
            'postal_code' => '395001',
            'country' => 'India',
        ]);

        $sub = ProductSubscription::create([
            'user_id' => $owner->id,
            'plan_id' => $plan->id,
            'product_id' => $product->id,
            'variant_id' => $variant->id,
            'address_id' => $address->id,
            'shipping_address' => [
                'name' => $address->full_name,
                'phone' => $address->phone,
                'address_line_1' => $address->address_line_1,
                'city' => $address->city,
                'state' => $address->state,
                'postal_code' => $address->postal_code,
                'country' => 'India',
            ],
            'cf_sub_reference' => 'PSUB_PORTAL_1',
            'cashfree_subscription_id' => 'CF_PORTAL_1',
            'cashfree_plan_id' => 'NB_PORTAL_PLAN_V1',
            'status' => 'PENDING',
            'cycles_completed' => 0,
            'max_cycles' => 3,
            'month_1_price' => 500.00,
            'recurring_price' => 450.00,
        ]);

        $order = app(ProductSubscriptionFulfillmentService::class)
            ->fulfillCycle($sub, 1, 590.00, 'CF_PAY_PORTAL_1');
        $sub->refresh();

        // Owner views Product Subscriptions list, details, invoices filter, cycle invoice, and statement PDF.
        $this->actingAs($owner)
            ->get(route('user.product-subscriptions.index'))
            ->assertOk()
            ->assertSee('PSUB_PORTAL_1')
            ->assertSee('Smart Kids Gummies');

        $this->actingAs($owner)
            ->get(route('user.product-subscriptions.show', $sub))
            ->assertOk()
            ->assertSee('NB_PORTAL_PLAN_V1')
            ->assertSee($order->invoice_number);

        $this->actingAs($owner)
            ->get(route('user.invoices.index', ['type' => 'subscription']))
            ->assertOk()
            ->assertSee($order->invoice_number)
            ->assertSee('AutoPay Cycle #1/3');

        $this->actingAs($owner)
            ->get(route('user.orders.invoice-page', $order))
            ->assertOk()
            ->assertSee('Cycle #1 of 3')
            ->assertSee('CGST + SGST');

        $this->actingAs($owner)
            ->get(route('user.product-subscriptions.statement', $sub))
            ->assertOk()
            ->assertHeader('content-type', 'application/pdf');

        // Ownership guard (OWASP A01): stranger receives 403 across all endpoints.
        $this->actingAs($stranger)->get(route('user.product-subscriptions.show', $sub))->assertForbidden();
        $this->actingAs($stranger)->post(route('user.product-subscriptions.pause', $sub))->assertForbidden();
        $this->actingAs($stranger)->post(route('user.product-subscriptions.cancel', $sub))->assertForbidden();
        $this->actingAs($stranger)->get(route('user.product-subscriptions.renew', $sub))->assertForbidden();
        $this->actingAs($stranger)->get(route('user.product-subscriptions.statement', $sub))->assertForbidden();

        // Owner Pause -> Resume -> Cancel -> Renew HTTP flow (with Cashfree AutoPay manage endpoint mocked).
        config([
            'services.cashfree.subscription_app_id' => 'cf-sub-app',
            'services.cashfree.subscription_secret_key' => 'cf-sub-secret',
            'services.cashfree.env' => 'sandbox',
        ]);
        Http::fake([
            'https://sandbox.cashfree.com/pg/subscriptions/CF_PORTAL_1/manage' => Http::response([
                'subscription_id' => 'CF_PORTAL_1',
                'subscription_status' => 'OK',
            ], 200),
        ]);

        $this->actingAs($owner)
            ->post(route('user.product-subscriptions.pause', $sub), ['reason' => 'Vacation'])
            ->assertRedirect()
            ->assertSessionHas('success');
        $this->assertSame('PAUSED', $sub->fresh()->status);

        $this->actingAs($owner)
            ->post(route('user.product-subscriptions.resume', $sub))
            ->assertRedirect()
            ->assertSessionHas('success');
        $this->assertSame('ACTIVE', $sub->fresh()->status);

        $this->actingAs($owner)
            ->post(route('user.product-subscriptions.cancel', $sub), ['reason' => 'Done'])
            ->assertRedirect()
            ->assertSessionHas('success');
        $this->assertSame('CANCELLED', $sub->fresh()->status);

        $this->actingAs($owner)
            ->get(route('user.product-subscriptions.renew', $sub))
            ->assertRedirect(route('subscribe.checkout', [
                'plan_id' => $plan->id,
                'variant_id' => $variant->id,
                'address_id' => $address->id,
            ]));

        // Admin monitoring views obey view orders permission.
        $this->app[PermissionRegistrar::class]->forgetCachedPermissions();
        Permission::findOrCreate('view orders', 'admin');
        $role = Role::findOrCreate('Order Viewer Sub', 'admin');
        $role->givePermissionTo('view orders');
        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        $admin->assignRole($role);

        $this->actingAs($admin, 'admin')
            ->get(route('admin.ecommerce.product-subscriptions.index'))
            ->assertOk()
            ->assertSee('PSUB_PORTAL_1');

        $this->actingAs($admin, 'admin')
            ->get(route('admin.ecommerce.product-subscriptions.show', $sub))
            ->assertOk()
            ->assertSee($order->invoice_number);
    }

    public function test_storewide_plan_and_empty_plan_id_fallback_checkout(): void
    {
        $this->withoutMiddleware(ValidateCsrfToken::class);
        $user = User::factory()->create(['is_active' => true]);
        $category = Category::factory()->create();
        $product = Product::factory()->create([
            'category_id' => $category->id,
            'name' => 'Tasty Kadha',
            'is_active' => true,
        ]);
        $variant = ProductVariant::create([
            'product_id' => $product->id,
            'name' => 'Lemon Ginger / 15pcs',
            'sku' => 'TASTY-KADHA-15',
            'price' => 349.00,
            'is_active' => true,
            'is_default' => true,
        ]);
        Inventory::create([
            'product_id' => $product->id,
            'product_variant_id' => $variant->id,
            'stock_qty' => 15,
            'track_stock' => true,
            'is_in_stock' => true,
        ]);

        // When no plans exist in DB at all, empty plan_id redirects cleanly to PDP instead of 404.
        $this->actingAs($user)
            ->get(route('subscribe.checkout', [
                'plan_id' => '',
                'variant_id' => $variant->id,
                'months' => 3,
            ]))
            ->assertRedirect(route('product.show', $product->slug))
            ->assertSessionHas('error');

        // Storewide default plan (product_id = null) resolves both empty plan_id (?months=3) and initiate().
        $globalPlan = ProductSubscriptionPlan::create([
            'product_id' => null,
            'duration_months' => 3,
            'month_1_price' => 649,
            'recurring_price' => 579,
            'is_active' => true,
            'sort_order' => 2,
        ]);

        $this->actingAs($user)
            ->get(route('subscribe.checkout', [
                'plan_id' => '',
                'variant_id' => $variant->id,
                'months' => 3,
            ]))
            ->assertOk()
            ->assertSee('Tasty Kadha');

        config([
            'services.cashfree.subscription_app_id' => 'cf-sub-app',
            'services.cashfree.subscription_secret_key' => 'cf-sub-secret',
            'services.cashfree.env' => 'sandbox',
        ]);

        Http::fake([
            'https://sandbox.cashfree.com/pg/plans' => Http::response(['plan_id' => $globalPlan->expectedCashfreePlanId($product)], 200),
            'https://sandbox.cashfree.com/pg/subscriptions' => Http::response([
                'cf_subscription_id' => 'CF_GLOBAL_SUB_1',
                'subscription_session_id' => 'sub_sess_global_1',
                'subscription_status' => 'INITIALIZED',
            ], 200),
        ]);

        $this->actingAs($user)
            ->postJson(route('subscribe.initiate'), [
                'plan_id' => $globalPlan->id,
                'variant_id' => $variant->id,
                'use_new_address' => 1,
                'shipping_name' => 'Global Plan Buyer',
                'shipping_phone' => '9876543210',
                'shipping_address_line_1' => '100 Main Road',
                'shipping_city' => 'Ahmedabad',
                'shipping_state' => 'Gujarat',
                'shipping_postal_code' => '380015',
            ])
            ->assertOk()
            ->assertJsonPath('subscription_session_id', 'sub_sess_global_1');

        $created = ProductSubscriptionIntent::latest('id')->firstOrFail();
        $this->assertSame($globalPlan->expectedCashfreePlanId($product), $created->cashfree_plan_id);
        $this->assertDatabaseMissing('product_subscriptions', ['user_id' => $user->id]);
        $this->assertNull($globalPlan->fresh()->cashfree_plan_id);
        $this->assertDatabaseHas('product_cashfree_subscription_plans', [
            'product_id' => $product->id,
            'plan_id' => $globalPlan->id,
            'cashfree_plan_id' => $globalPlan->expectedCashfreePlanId($product),
        ]);
    }

    public function test_new_product_creation_pre_syncs_storewide_default_cashfree_plan_ids_and_reuses_at_checkout(): void
    {
        $this->withoutMiddleware(ValidateCsrfToken::class);
        $this->app[PermissionRegistrar::class]->forgetCachedPermissions();
        Permission::findOrCreate('manage products', 'admin');
        $role = Role::findOrCreate('Catalog Manager Default Plans', 'admin');
        $role->givePermissionTo('manage products');
        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        $admin->assignRole($role);

        $category = Category::factory()->create(['is_active' => true]);
        $taxRate5 = TaxRate::factory()->create(['rate' => 5, 'code' => 'GST5']);
        $taxRate12 = TaxRate::factory()->create(['rate' => 12, 'code' => 'GST12']);

        $defaultPlan = ProductSubscriptionPlan::create([
            'product_id' => null,
            'duration_months' => 2,
            'month_1_price' => 649,
            'recurring_price' => 599,
            'is_active' => true,
            'sort_order' => 1,
        ]);

        config([
            'services.cashfree.subscription_app_id' => 'cf-sub-app',
            'services.cashfree.subscription_secret_key' => 'cf-sub-secret',
            'services.cashfree.env' => 'sandbox',
        ]);

        Http::fake([
            'https://sandbox.cashfree.com/pg/plans/*' => Http::response(['message' => 'Not found'], 404),
            'https://sandbox.cashfree.com/pg/plans' => Http::response(['plan_id' => 'SYNCED', 'plan_status' => 'ACTIVE'], 200),
        ]);

        // 1. Admin creates product with default plans enabled (has_custom_subscriptions = 0) -> Cashfree plan pre-synced & stored.
        $this->actingAs($admin, 'admin')
            ->post(route('admin.ecommerce.products.store'), [
                'name' => 'Default Sync Product',
                'category_id' => $category->id,
                'tax_rate_id' => $taxRate5->id,
                'base_price' => 649.00,
                'product_type' => 'simple',
                'stock_qty' => 12,
                'is_active' => 1,
                'has_custom_subscriptions' => 0,
            ])
            ->assertRedirect(route('admin.ecommerce.products.index'));

        $product = Product::where('name', 'Default Sync Product')->with('variants')->firstOrFail();
        $variant = $product->variants()->firstOrFail();

        // Inward stock via Inventory Batch (since manual stock_qty on product creation is disabled).
        app(InventoryBatchService::class)->createBatch([
            'product_id' => $product->id,
            'product_variant_id' => $variant->id,
            'batch_no' => 'SUB-BATCH-01',
            'mfg_date' => now()->subDays(5)->toDateString(),
            'expiry_date' => now()->addMonths(12)->toDateString(),
            'manufacturer_name' => 'NutriLabs',
            'qty_received' => 12,
        ], $admin->id);

        $mapping = ProductCashfreeSubscriptionPlan::where('product_id', $product->id)
            ->where('plan_id', $defaultPlan->id)
            ->firstOrFail();

        $this->assertSame(1, $mapping->cashfree_plan_version);
        $this->assertSame($defaultPlan->expectedCashfreePlanId($product, 1), $mapping->cashfree_plan_id);
        $this->assertNotNull($mapping->cashfree_plan_synced_at);

        // 2. Customer checkout with storewide default plan reuses cached cashfree_plan_id without calling POST /pg/plans again.
        Http::swap(new Factory);
        Http::fake([
            'https://sandbox.cashfree.com/pg/subscriptions' => Http::response([
                'cf_subscription_id' => 'CF_DEFAULT_REUSE_1',
                'subscription_session_id' => 'sub_sess_default_reuse_1',
                'subscription_status' => 'INITIALIZED',
            ], 200),
        ]);

        $buyer = User::factory()->create(['is_active' => true]);
        $this->actingAs($buyer)
            ->postJson(route('subscribe.initiate'), [
                'plan_id' => $defaultPlan->id,
                'variant_id' => $variant->id,
                'use_new_address' => 1,
                'shipping_name' => 'Default Reuse Buyer',
                'shipping_phone' => '9876543211',
                'shipping_address_line_1' => '22 CG Road',
                'shipping_city' => 'Ahmedabad',
                'shipping_state' => 'Gujarat',
                'shipping_postal_code' => '380009',
            ])
            ->assertOk()
            ->assertJsonPath('subscription_session_id', 'sub_sess_default_reuse_1');

        Http::assertNotSent(fn ($request) => str_contains($request->url(), '/pg/plans'));

        // 3. Updating product tax rate bumps cashfree_plan_version for cached default plans cleanly.
        Http::swap(new Factory);
        Http::fake([
            'https://sandbox.cashfree.com/pg/plans/*' => Http::response(['message' => 'Not found'], 404),
            'https://sandbox.cashfree.com/pg/plans' => Http::response(['plan_id' => 'SYNCED_V2', 'plan_status' => 'ACTIVE'], 200),
        ]);

        $this->actingAs($admin, 'admin')
            ->put(route('admin.ecommerce.products.update', $product), [
                'name' => 'Default Sync Product',
                'category_id' => $category->id,
                'tax_rate_id' => $taxRate12->id,
                'base_price' => 649.00,
                'product_type' => 'simple',
                'stock_qty' => 12,
                'is_active' => 1,
                'has_custom_subscriptions' => 0,
            ])
            ->assertRedirect(route('admin.ecommerce.products.index'));

        $mapping->refresh();
        $this->assertSame(2, $mapping->cashfree_plan_version);
        $this->assertSame($defaultPlan->expectedCashfreePlanId($product, 2), $mapping->cashfree_plan_id);
        $this->assertNotNull($mapping->cashfree_plan_synced_at);

        // 4. Create form enables Custom Product Plans by default; Edit on storewide-default product keeps toggle off.
        $this->actingAs($admin, 'admin')
            ->get(route('admin.ecommerce.products.create'))
            ->assertOk()
            ->assertSee('id="hasCustomSubToggle" checked', false);

        $this->actingAs($admin, 'admin')
            ->get(route('admin.ecommerce.products.edit', $product))
            ->assertOk()
            ->assertDontSee('id="hasCustomSubToggle" checked', false)
            ->assertSee($mapping->cashfree_plan_id);
    }

    public function test_plan_name_sanitizes_special_characters_and_manual_sync_recovers_pending_plans(): void
    {
        $this->withoutMiddleware(ValidateCsrfToken::class);
        $this->app[PermissionRegistrar::class]->forgetCachedPermissions();
        $managePerm = Permission::findOrCreate('manage products', 'admin');
        $role = Role::findOrCreate('Catalog Manager', 'admin');
        $role->givePermissionTo($managePerm);
        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        $admin->assignRole($role);

        $category = Category::factory()->create(['is_active' => true]);

        config([
            'services.cashfree.subscription_app_id' => 'cf-sub-app',
            'services.cashfree.subscription_secret_key' => 'cf-sub-secret',
            'services.cashfree.env' => 'sandbox',
        ]);

        // First attempt fails on gateway -> plan saved with cashfree_plan_synced_at = null & warning flashed;
        // second attempt succeeds cleanly via the manual Sync Pending Plans route.
        Http::fake([
            'https://sandbox.cashfree.com/pg/plans/*' => Http::response(['message' => 'Plan does not exist.'], 400),
            'https://sandbox.cashfree.com/pg/plans' => Http::sequence()
                ->push(['message' => 'Temporary gateway error'], 400)
                ->push(['plan_id' => 'NB_PROD_SYNCED', 'plan_status' => 'ACTIVE'], 200),
        ]);

        $this->actingAs($admin, 'admin')
            ->post(route('admin.ecommerce.products.store'), [
                'name' => 'Brain & Immunity Gummies (Kids 30+)',
                'product_type' => 'simple',
                'category_id' => $category->id,
                'base_price' => 599,
                'sku' => 'SUB-SPECIAL-1',
                'is_active' => 1,
                'has_custom_subscriptions' => 1,
                'subscription_plans' => [
                    [
                        'duration_months' => 3,
                        'month_1_price' => 549,
                        'recurring_price' => 499,
                        'is_active' => 1,
                    ],
                ],
            ])
            ->assertRedirect()
            ->assertSessionHas('warning');

        $product = Product::where('sku', 'SUB-SPECIAL-1')->firstOrFail();
        $plan = $product->subscriptionPlans()->firstOrFail();
        $this->assertNotNull($plan->cashfree_plan_id);
        $this->assertNull($plan->cashfree_plan_synced_at);

        // Edit page shows the manual Sync Pending Plans button.
        $this->actingAs($admin, 'admin')
            ->get(route('admin.ecommerce.products.edit', $product))
            ->assertOk()
            ->assertSee('Sync Pending Plans');

        $this->actingAs($admin, 'admin')
            ->post(route('admin.ecommerce.products.subscription-plans.sync', $product))
            ->assertRedirect()
            ->assertSessionHas('success');

        $plan->refresh();
        $this->assertNotNull($plan->cashfree_plan_synced_at);

        Http::assertSent(function ($request) {
            if ($request->method() !== 'POST' || $request->url() !== 'https://sandbox.cashfree.com/pg/plans') {
                return false;
            }
            $planName = (string) ($request['plan_name'] ?? '');

            return $planName !== ''
                && mb_strlen($planName) <= 40
                && preg_match('/^[A-Za-z0-9 \-]+$/', $planName) === 1
                && str_ends_with($planName, '3 Months');
        });
    }

    public function test_product_subscription_checkout_renders_gstin_state_dropdown_validates_gstin_and_propagates_to_cycle_orders(): void
    {
        $this->withoutMiddleware(ValidateCsrfToken::class);
        config([
            'services.cashfree.subscription_app_id' => 'cf-sub-app',
            'services.cashfree.subscription_secret_key' => 'cf-sub-secret',
            'services.cashfree.env' => 'sandbox',
        ]);

        $taxRate = TaxRate::factory()->create(['rate' => 18, 'code' => 'GST18']);
        $category = Category::factory()->create(['is_active' => true]);
        $product = Product::factory()->create([
            'category_id' => $category->id,
            'tax_rate_id' => $taxRate->id,
            'name' => 'B2B Gummy Pack',
            'sku' => 'SUB-GSTIN-1',
            'is_active' => true,
        ]);
        $variant = ProductVariant::create([
            'product_id' => $product->id,
            'name' => '60 Count',
            'sku' => 'SUB-GSTIN-1-60',
            'price' => 649,
            'is_active' => true,
        ]);
        Inventory::create([
            'product_id' => $product->id,
            'product_variant_id' => $variant->id,
            'track_stock' => true,
            'stock_qty' => 25,
            'reserved_qty' => 0,
            'is_in_stock' => true,
        ]);
        $plan = ProductSubscriptionPlan::create([
            'product_id' => $product->id,
            'duration_months' => 3,
            'month_1_price' => 500,
            'recurring_price' => 450,
            'cashfree_plan_id' => 'NB_GSTIN_TEST_V1',
            'cashfree_plan_synced_at' => now(),
            'is_active' => true,
        ]);

        $user = User::factory()->create(['role' => 'customer', 'phone' => '9876543210', 'email' => 'b2b@example.com']);

        // 1. Checkout page renders GSTIN input, email box, canonical states dropdown, and 10-digit +91 mobile input.
        $checkoutHtml = $this->actingAs($user)
            ->get(route('subscribe.checkout', [
                'product_id' => $product->id,
                'plan_id' => $plan->id,
                'variant_id' => $variant->id,
            ]))
            ->assertOk()
            ->getContent();

        $this->assertStringContainsString('name="customer_gstin"', $checkoutHtml);
        $this->assertStringContainsString('id="subCustomerGstin"', $checkoutHtml);
        $this->assertStringContainsString('name="customer_email"', $checkoutHtml);
        $this->assertStringContainsString('<select name="billing_state"', $checkoutHtml);
        $this->assertStringContainsString('Chandigarh</option>', $checkoutHtml);
        $this->assertStringContainsString('>+91<', $checkoutHtml);

        // 2. Invalid GSTIN is rejected with 422.
        $basePayload = [
            'plan_id' => $plan->id,
            'variant_id' => $variant->id,
            'use_new_billing_address' => 1,
            'billing_name' => 'Acme Wellness Pvt Ltd',
            'billing_phone' => '9876543210',
            'billing_address_line_1' => '101 Business Hub',
            'billing_city' => 'Ahmedabad',
            'billing_state' => 'Gujarat',
            'billing_postal_code' => '380009',
            'shipping_same_as_billing' => 1,
        ];

        $this->actingAs($user)
            ->postJson(route('subscribe.initiate'), array_merge($basePayload, [
                'customer_gstin' => 'INVALID_GSTIN',
            ]))
            ->assertStatus(422)
            ->assertJsonValidationErrors(['customer_gstin']);

        // 3. Valid lowercase GSTIN normalizes uppercase, saves on ProductSubscription, and propagates to Cycle Orders & PDFs.
        Http::fake([
            'https://sandbox.cashfree.com/pg/subscriptions' => Http::response([
                'subscription_id' => 'PSUB_B2B_OK',
                'cf_subscription_id' => '9988776655',
                'subscription_session_id' => 'sub_sess_gstin_1',
            ], 200),
        ]);

        $res = $this->actingAs($user)
            ->postJson(route('subscribe.initiate'), array_merge($basePayload, [
                'customer_gstin' => ' 24aaaaa0000a1z5 ',
            ]))
            ->assertOk();

        $intent = ProductSubscriptionIntent::where('uuid', $res->json('intent_uuid'))->firstOrFail();
        $this->assertSame('24AAAAA0000A1Z5', data_get($intent->payload_snapshot, 'customer_gstin'));
        $this->assertDatabaseMissing('product_subscriptions', ['cf_sub_reference' => $intent->cf_sub_reference]);

        $sub = app(ProductSubscriptionService::class)->finalizeAuthorizedIntent($intent, 'ACTIVE');
        $this->assertSame('24AAAAA0000A1Z5', $sub->customer_gstin);

        $order = app(ProductSubscriptionFulfillmentService::class)
            ->fulfillCycle($sub, 1, 590.00, 'CF_PAY_GSTIN_1');

        $this->assertNotNull($order);
        $this->assertSame('24AAAAA0000A1Z5', $order->customer_gstin);

        $this->actingAs($user)
            ->get(route('user.product-subscriptions.show', $sub))
            ->assertOk()
            ->assertSee('24AAAAA0000A1Z5');

        $invoiceHtml = view('pdf.invoices.order', [
            'order' => $order->fresh(['items.product', 'items.productVariant', 'payments']),
        ])->render();
        $this->assertStringContainsString('24AAAAA0000A1Z5', $invoiceHtml);
    }
}
