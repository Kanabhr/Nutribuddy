<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\CheckoutIntent;
use App\Models\CustomerAddress;
use App\Models\DietSubscription;
use App\Models\Inventory;
use App\Models\Nutrition\Child;
use App\Models\Order;
use App\Models\Payment;
use App\Models\Product;
use App\Models\ProductSubscription;
use App\Models\ProductSubscriptionIntent;
use App\Models\ProductSubscriptionPlan;
use App\Models\ProductVariant;
use App\Models\RefundApiLog;
use App\Models\Subscription;
use App\Models\SubscriptionPlan;
use App\Models\TaxRate;
use App\Models\User;
use App\Services\Nutrition\SubscriptionPlanService;
use App\Services\Payments\CashfreeSubscriptionService;
use App\Services\ProductSubscriptionFulfillmentService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Factory;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Tests\TestCase;

class PaymentSystemAuditAndRecoveryTest extends TestCase
{
    use RefreshDatabase;

    private function createOrderFixture(): array
    {
        $category = Category::factory()->create(['is_active' => true]);
        $taxRate = TaxRate::factory()->create(['rate' => 5, 'code' => 'GST5', 'is_active' => true]);
        $product = Product::factory()->create([
            'category_id' => $category->id,
            'tax_rate_id' => $taxRate->id,
            'product_type' => 'simple',
            'base_price' => 400,
            'is_active' => true,
        ]);
        $variant = ProductVariant::create([
            'product_id' => $product->id,
            'name' => 'Default Pack',
            'sku' => 'AUDIT-'.Str::upper(Str::random(6)),
            'price' => 400,
            'is_active' => true,
        ]);
        Inventory::create([
            'product_id' => $product->id,
            'product_variant_id' => $variant->id,
            'stock_qty' => 10,
            'reserved_qty' => 0,
            'is_in_stock' => true,
        ]);

        $user = User::factory()->create(['is_active' => true]);
        $address = CustomerAddress::create([
            'user_id' => $user->id,
            'full_name' => 'Aarav Parent',
            'phone' => '9876543210',
            'address_line_1' => '101 Health Street',
            'city' => 'Ahmedabad',
            'state' => 'Gujarat',
            'postal_code' => '380009',
            'country' => 'India',
            'is_default_shipping' => true,
            'is_default_billing' => true,
        ]);

        return [$user, $product, $variant, $address];
    }

    public function test_product_subscription_keeps_failed_pending_and_bank_approval_out_of_product_subscriptions_and_promotes_only_on_active(): void
    {
        config([
            'services.cashfree.subscription_app_id' => 'cf-sub-app',
            'services.cashfree.subscription_secret_key' => 'cf-sub-secret',
            'services.cashfree.env' => 'sandbox',
        ]);

        [$user, $product, $variant] = $this->createOrderFixture();
        $plan = ProductSubscriptionPlan::create([
            'product_id' => $product->id,
            'duration_months' => 3,
            'discount_percent' => 10,
            'month_1_price' => 360,
            'recurring_price' => 360,
            'is_active' => true,
        ]);

        Http::fake([
            'https://sandbox.cashfree.com/pg/plans*' => Http::response(['plan_id' => 'CF_PLAN_1', 'plan_status' => 'ACTIVE'], 200),
            'https://sandbox.cashfree.com/pg/subscriptions' => Http::response([
                'subscription_id' => 'PSUB_INTENT_1',
                'cf_subscription_id' => '123456',
                'subscription_status' => 'INITIALIZED',
                'subscription_session_id' => 'sub_sess_1',
            ], 200),
        ]);

        $initRes = $this->actingAs($user)->postJson(route('subscribe.initiate'), [
            'plan_id' => $plan->id,
            'variant_id' => $variant->id,
            'use_new_billing_address' => 1,
            'billing_name' => 'Subscription Buyer',
            'billing_phone' => '9876500001',
            'billing_address_line_1' => '55 SG Highway',
            'billing_city' => 'Ahmedabad',
            'billing_state' => 'Gujarat',
            'billing_postal_code' => '380015',
            'shipping_same_as_billing' => 1,
        ])->assertOk();

        $subRef = $initRes->json('sub_ref');
        $this->assertDatabaseMissing('product_subscriptions', ['cf_sub_reference' => $subRef]);
        $this->assertDatabaseHas('product_subscription_intents', [
            'cf_sub_reference' => $subRef,
            'status' => 'initiated',
        ]);
        // New address must NOT pollute customer_addresses before payment authorization succeeds.
        $this->assertDatabaseMissing('customer_addresses', [
            'user_id' => $user->id,
            'address_line_1' => '55 SG Highway',
        ]);

        // BANK_APPROVAL_PENDING return must render awaiting view WITHOUT creating a ProductSubscription row.
        Http::swap(new Factory);
        Http::fake([
            "https://sandbox.cashfree.com/pg/subscriptions/{$subRef}" => Http::response([
                'subscription_id' => $subRef,
                'cf_subscription_id' => '123456',
                'subscription_status' => 'BANK_APPROVAL_PENDING',
            ], 200),
        ]);

        $this->actingAs($user)
            ->get(route('subscribe.return', ['sub_ref' => $subRef]))
            ->assertOk()
            ->assertSee('Authorizing with Your Bank');

        $this->assertDatabaseMissing('product_subscriptions', ['cf_sub_reference' => $subRef]);
        $this->assertDatabaseHas('product_subscription_intents', [
            'cf_sub_reference' => $subRef,
            'status' => 'bank_approval_pending',
        ]);

        // Payment failure webhook keeps ProductSubscription completely absent.
        $this->postJson(route('webhooks.cashfree.product-subscription'), [
            'type' => 'SUBSCRIPTION_PAYMENT_FAILED',
            'data' => [
                'subscription_details' => ['subscription_id' => $subRef],
                'payment' => ['cf_payment_id' => 'CF_FAIL_1', 'failure_reason' => 'Bank declined'],
            ],
        ])->assertOk();

        $this->assertDatabaseMissing('product_subscriptions', ['cf_sub_reference' => $subRef]);
        $this->assertDatabaseHas('product_subscription_intents', [
            'cf_sub_reference' => $subRef,
            'status' => 'failed',
        ]);

        // If bank ultimately approves & sends SUBSCRIPTION_STATUS_CHANGED -> ACTIVE, intent promotes cleanly + creates address & Cycle 1 order!
        Http::swap(new Factory);
        Http::fake([
            "https://sandbox.cashfree.com/pg/subscriptions/{$subRef}/payments" => Http::response([
                [
                    'cf_payment_id' => 'CF_CYCLE1_OK',
                    'payment_status' => 'SUCCESS',
                    'payment_type' => 'CHARGE',
                    'payment_amount' => 378.00,
                    'cycle' => 1,
                ],
            ], 200),
        ]);

        $this->postJson(route('webhooks.cashfree.product-subscription'), [
            'type' => 'SUBSCRIPTION_STATUS_CHANGED',
            'data' => [
                'subscription_details' => [
                    'subscription_id' => $subRef,
                    'subscription_status' => 'ACTIVE',
                    'next_schedule_date' => now()->addMonth()->toIso8601String(),
                ],
            ],
        ])->assertOk();

        $this->assertDatabaseHas('product_subscriptions', [
            'cf_sub_reference' => $subRef,
            'status' => 'ACTIVE',
            'cycles_completed' => 1,
        ]);
        $this->assertDatabaseHas('customer_addresses', [
            'user_id' => $user->id,
            'address_line_1' => '55 SG Highway',
        ]);
    }

    public function test_cashfree_active_order_with_pending_attempt_sets_processing_and_reconciler_creates_order_once_paid(): void
    {
        config([
            'services.cashfree.app_id' => 'cf-app',
            'services.cashfree.secret_key' => 'cfsk_ma_test_secret',
            'services.cashfree.env' => 'sandbox',
        ]);

        [$user, $product, $variant, $address] = $this->createOrderFixture();

        $intent = CheckoutIntent::create([
            'uuid' => (string) Str::uuid(),
            'user_id' => $user->id,
            'payment_method' => 'cashfree',
            'status' => 'initiated',
            'gateway_order_ref' => 'CHK-PROC-101',
            'amount' => 420.00,
            'currency' => 'INR',
            'created_at' => now()->subMinutes(5),
            'payload_snapshot' => [
                'shipping_address_id' => $address->id,
                'billing_address_id' => $address->id,
                'shipping_same_as_billing' => true,
                'shipping_snapshot' => $address->toArray(),
                'billing_snapshot' => $address->toArray(),
                'pricing' => [
                    'subtotal' => 400.00,
                    'net_taxable_total' => 400.00,
                    'tax_total' => 20.00,
                    'gst_total' => 20.00,
                    'cgst_total' => 10.00,
                    'sgst_total' => 10.00,
                    'igst_total' => 0.00,
                    'discount_total' => 0.00,
                    'shipping_total' => 0.00,
                    'grand_total' => 420.00,
                    'coins_redeemed' => 0,
                    'coin_discount' => 0.00,
                    'online_switch_discount' => 0.00,
                    'total_coins_earned' => 10,
                ],
                'line_items' => [[
                    'product_id' => $product->id,
                    'product_variant_id' => $variant->id,
                    'product_name' => $product->name,
                    'sku' => $variant->sku,
                    'quantity' => 1,
                    'unit_price' => 400.00,
                    'tax_percent' => 5.0,
                    'tax_code' => 'GST5',
                    'tax_amount' => 20.00,
                    'discount_amount' => 0.00,
                    'net_taxable_value' => 400.00,
                    'gross_payable' => 420.00,
                ]],
            ],
            'expires_at' => now()->addHours(2),
        ]);

        // 1. Return redirect during ACTIVE order + PENDING UPI attempt => transitions to 'processing' (NOT 'failed').
        Http::fake([
            'https://sandbox.cashfree.com/pg/orders/CHK-PROC-101' => Http::response([
                'order_id' => 'CHK-PROC-101',
                'order_status' => 'ACTIVE',
                'order_amount' => 420.00,
                'order_currency' => 'INR',
            ], 200),
            'https://sandbox.cashfree.com/pg/orders/CHK-PROC-101/payments' => Http::response([
                ['cf_payment_id' => 'CF_ATTEMPT_PENDING', 'payment_status' => 'PENDING'],
            ], 200),
        ]);

        $this->actingAs($user)
            ->get(route('cashfree.return', ['order_id' => 'CHK-PROC-101']))
            ->assertRedirect(route('user.checkout.processing', ['uuid' => $intent->uuid]));

        $this->assertSame('processing', $intent->fresh()->status);
        $this->assertDatabaseMissing('orders', ['order_number' => 'CHK-PROC-101']);

        // 2. Backdate intent > 90s and simulate bank settlement via scheduled reconciler command => Order created cleanly!
        CheckoutIntent::whereKey($intent->id)->update(['created_at' => now()->subMinutes(10)]);

        Http::swap(new Factory);
        Http::fake([
            'https://sandbox.cashfree.com/pg/orders/CHK-PROC-101' => Http::response([
                'order_id' => 'CHK-PROC-101',
                'cf_order_id' => '998811',
                'order_status' => 'PAID',
                'order_amount' => 420.00,
                'order_currency' => 'INR',
            ], 200),
            'https://sandbox.cashfree.com/pg/orders/CHK-PROC-101/payments' => Http::response([
                ['cf_payment_id' => 'CF_PAY_OK_101', 'payment_status' => 'SUCCESS'],
            ], 200),
        ]);

        $this->artisan('orders:reconcile-pending')->assertExitCode(0);

        $intent->refresh();
        $this->assertSame('completed', $intent->status);
        $this->assertNotNull($intent->order_id);
        $this->assertDatabaseHas('orders', [
            'id' => $intent->order_id,
            'order_number' => 'CHK-PROC-101',
            'payment_status' => 'paid',
            'status' => 'confirmed',
        ]);
    }

    public function test_release_expired_online_orders_verifies_gateway_and_rescues_paid_pending_order(): void
    {
        config([
            'services.cashfree.app_id' => 'cf-app',
            'services.cashfree.secret_key' => 'cfsk_ma_test_secret',
            'services.cashfree.env' => 'sandbox',
        ]);

        [$user] = $this->createOrderFixture();

        $paidPending = Order::factory()->for($user)->create([
            'order_number' => 'ORD-PAID-LATE-1',
            'status' => 'pending',
            'payment_status' => 'pending',
            'payment_method' => 'cashfree',
            'grand_total' => 500.00,
            'created_at' => now()->subMinutes(45),
        ]);

        $trulyExpired = Order::factory()->for($user)->create([
            'order_number' => 'ORD-UNPAID-EXP-2',
            'status' => 'pending',
            'payment_status' => 'pending',
            'payment_method' => 'cashfree',
            'grand_total' => 500.00,
            'created_at' => now()->subMinutes(45),
        ]);

        Http::fake([
            'https://sandbox.cashfree.com/pg/orders/ORD-PAID-LATE-1' => Http::response([
                'order_id' => 'ORD-PAID-LATE-1',
                'order_status' => 'PAID',
                'order_amount' => 500.00,
                'order_currency' => 'INR',
            ], 200),
            'https://sandbox.cashfree.com/pg/orders/ORD-UNPAID-EXP-2' => Http::response([
                'order_id' => 'ORD-UNPAID-EXP-2',
                'order_status' => 'EXPIRED',
                'order_amount' => 500.00,
                'order_currency' => 'INR',
            ], 200),
        ]);

        $this->artisan('orders:release-expired-online --minutes=30')->assertExitCode(0);

        $this->assertSame('paid', $paidPending->fresh()->payment_status);
        $this->assertSame('confirmed', $paidPending->fresh()->status);

        $this->assertSame('cancelled', $trulyExpired->fresh()->status);
        $this->assertSame('failed', $trulyExpired->fresh()->payment_status);
    }

    public function test_razorpay_webhook_handles_payment_failed_and_authorized_and_stock_conflict_auto_refunds(): void
    {
        config([
            'services.razorpay.key_id' => 'rzp_test_key',
            'services.razorpay.key_secret' => 'rzp_test_secret',
            'services.razorpay.webhook_secret' => 'rzp_wh_secret',
        ]);

        [$user, $product, $variant, $address] = $this->createOrderFixture();

        // Force stock to 0 BEFORE finalization so capture triggers stock_conflict auto-refund.
        Inventory::where('product_variant_id', $variant->id)->update(['stock_qty' => 0, 'is_in_stock' => false]);

        $intent = CheckoutIntent::create([
            'uuid' => (string) Str::uuid(),
            'user_id' => $user->id,
            'payment_method' => 'razorpay',
            'status' => 'initiated',
            'gateway_order_ref' => 'CHK-RZP-CONFLICT',
            'razorpay_order_id' => 'order_rzp_conflict_1',
            'amount' => 420.00,
            'currency' => 'INR',
            'payload_snapshot' => [
                'shipping_address_id' => $address->id,
                'billing_address_id' => $address->id,
                'shipping_same_as_billing' => true,
                'shipping_snapshot' => $address->toArray(),
                'billing_snapshot' => $address->toArray(),
                'pricing' => ['subtotal' => 400.00, 'gst_total' => 20.00, 'grand_total' => 420.00],
                'line_items' => [[
                    'product_id' => $product->id,
                    'product_variant_id' => $variant->id,
                    'product_name' => $product->name,
                    'sku' => $variant->sku,
                    'quantity' => 1,
                    'unit_price' => 400.00,
                    'tax_rate' => 5.0,
                    'line_total' => 420.00,
                ]],
            ],
            'expires_at' => now()->addHours(2),
        ]);

        $sendRzpWebhook = function (array $payload) {
            $raw = json_encode($payload);
            $sig = hash_hmac('sha256', $raw, 'rzp_wh_secret');

            return $this->call('POST', route('razorpay.webhook'), [], [], [], [
                'HTTP_X-Razorpay-Signature' => $sig,
                'CONTENT_TYPE' => 'application/json',
            ], $raw);
        };

        // 1. payment.authorized -> processing
        $sendRzpWebhook([
            'event' => 'payment.authorized',
            'payload' => ['payment' => ['entity' => ['id' => 'pay_auth_1', 'order_id' => 'order_rzp_conflict_1', 'status' => 'authorized']]],
        ])->assertOk();
        $this->assertSame('processing', $intent->fresh()->status);

        // 2. order.paid when out of stock -> stock_conflict + automatic refund queued & executed (queue=sync in tests)!
        Http::fake([
            'https://api.razorpay.com/v1/payments/pay_cap_conflict_1/refund' => Http::response([
                'id' => 'rfnd_auto_1',
                'status' => 'processed',
                'amount' => 42000,
                'acquirer_data' => ['arn' => 'ARN999111'],
            ], 200),
        ]);

        $sendRzpWebhook([
            'event' => 'order.paid',
            'payload' => [
                'order' => ['entity' => ['id' => 'order_rzp_conflict_1', 'status' => 'paid', 'currency' => 'INR', 'amount_paid' => 42000]],
                'payment' => ['entity' => ['id' => 'pay_cap_conflict_1', 'order_id' => 'order_rzp_conflict_1', 'status' => 'captured', 'captured' => true, 'currency' => 'INR', 'amount' => 42000]],
            ],
        ])->assertOk();

        $this->assertSame('stock_conflict', $intent->fresh()->status);
        $this->assertDatabaseHas('payments', [
            'checkout_intent_id' => $intent->id,
            'transaction_type' => 'refund',
            'status' => 'refunded',
            'gateway_refund_id' => 'rfnd_auto_1',
        ]);
        $this->assertSame(1, RefundApiLog::where('gateway_refund_id', 'rfnd_auto_1')->count());

        // 3. Stale payment.failed webhook must NOT overwrite stock_conflict / completed status.
        $sendRzpWebhook([
            'event' => 'payment.failed',
            'payload' => ['payment' => ['entity' => ['id' => 'pay_fail_late', 'order_id' => 'order_rzp_conflict_1', 'error_description' => 'Timeout']]],
        ])->assertOk();
        $this->assertSame('stock_conflict', $intent->fresh()->status);
    }

    public function test_diet_subscription_blocks_initialized_free_activation_idor_and_rs1_auth_webhook(): void
    {
        config([
            'services.cashfree.app_id' => 'cf-app',
            'services.cashfree.secret_key' => 'cf-secret',
            'services.cashfree.subscription_app_id' => 'cf-sub-app',
            'services.cashfree.subscription_secret_key' => 'cf-sub-secret',
            'services.cashfree.env' => 'sandbox',
        ]);

        $owner = User::factory()->create(['is_active' => true]);
        $attacker = User::factory()->create(['is_active' => true]);
        $child = Child::create(['user_id' => $owner->id, 'name' => 'Kid', 'sex' => 'boy', 'dob' => now()->subYears(6)]);
        $plan = SubscriptionPlan::create([
            'name' => 'Plus Plan',
            'slug' => 'plus',
            'price' => 999.00,
            'monthly_price' => 999.00,
            'level' => 'plus',
            'is_active' => true,
        ]);

        $subRef = 'sub_usr_'.$owner->id.'_plus_bypass1';
        $dietSub = DietSubscription::create([
            'user_id' => $owner->id,
            'child_id' => $child->id,
            'subscription_plan_id' => $plan->id,
            'model' => 'Plus (Monthly)',
            'status' => 'pending',
            'payment_status' => 'pending',
            'razorpay_order_id' => $subRef,
            'amount_paid' => 999.00,
            'starts_at' => now(),
            'expires_at' => now()->addDays(30),
        ]);

        Subscription::create([
            'user_id' => $owner->id,
            'plan_id' => $plan->id,
            'child_id' => $child->id,
            'cashfree_subscription_id' => $subRef,
            'status' => 'INITIALIZED',
        ]);

        // 1. INITIALIZED status on return must NOT activate paid DietSubscription!
        Http::fake([
            "https://sandbox.cashfree.com/pg/subscriptions/{$subRef}" => Http::response([
                'subscription_id' => $subRef,
                'subscription_status' => 'INITIALIZED',
            ], 200),
        ]);

        $this->actingAs($owner)
            ->get(route('diet.payment.cashfree.return', ['subscription_id' => $dietSub->id, 'order_id' => $subRef]))
            ->assertRedirect(route('diet_chart'));

        $this->assertSame('pending', $dietSub->fresh()->payment_status);
        $this->assertSame('pending', $dietSub->fresh()->status);

        // 2. Cross-user IDOR returns 403.
        $this->actingAs($attacker)
            ->get(route('diet.payment.cashfree.return', ['subscription_id' => $dietSub->id, 'order_id' => $subRef]))
            ->assertForbidden();

        // 3. Cross-site POST converts to 303 GET PRG cleanly.
        $this->post(route('diet.payment.cashfree.return'), ['subscription_id' => $dietSub->id, 'order_id' => $subRef])
            ->assertStatus(303);

        // 4. Rs 1 AUTH token webhook must NOT activate Rs 999 DietSubscription or create Rs 1 Payment row.
        $payload = json_encode([
            'type' => 'SUBSCRIPTION_PAYMENT_SUCCESS',
            'data' => [
                'subscription_details' => ['subscription_id' => $subRef],
                'payment_details' => [
                    'cf_payment_id' => 'CF_DIET_AUTH_1RS',
                    'payment_amount' => 1.00,
                    'payment_type' => 'AUTH',
                ],
                'authorization_details' => ['authorization_amount_refund' => true],
            ],
        ]);
        $ts = (string) time();
        $sig = base64_encode(hash_hmac('sha256', $ts.$payload, 'cf-sub-secret', true));

        $this->call('POST', route('cashfree.subscription.webhook'), [], [], [], [
            'HTTP_x-webhook-signature' => $sig,
            'HTTP_x-webhook-timestamp' => $ts,
            'CONTENT_TYPE' => 'application/json',
        ], $payload)->assertOk();

        $this->assertSame('pending', $dietSub->fresh()->payment_status);
        $this->assertDatabaseMissing('payments', ['gateway_payment_id' => 'CF_DIET_AUTH_1RS']);
    }

    public function test_normal_autopay_starts_next_month_ignores_zero_and_one_rupee_auth_and_fulfills_all_real_cycles(): void
    {
        config([
            'services.cashfree.subscription_app_id' => 'cf-sub-app',
            'services.cashfree.subscription_secret_key' => 'cf-sub-secret',
            'services.cashfree.env' => 'sandbox',
        ]);

        [$user, $product, $variant, $address] = $this->createOrderFixture();
        $plan3M = ProductSubscriptionPlan::create([
            'product_id' => $product->id,
            'duration_months' => 3,
            'month_1_price' => 400,
            'recurring_price' => 380,
            'is_active' => true,
        ]);

        Http::fake([
            'https://sandbox.cashfree.com/pg/plans*' => Http::response(['plan_id' => 'CF_PLAN_3M', 'plan_status' => 'ACTIVE'], 200),
            'https://sandbox.cashfree.com/pg/subscriptions' => Http::response([
                'subscription_id' => 'PSUB_NORM_3M',
                'cf_subscription_id' => 'cf_norm_3m',
                'subscription_session_id' => 'sub_sess_norm_3m',
                'subscription_status' => 'INITIALIZED',
            ], 200),
        ]);

        $initRes = $this->actingAs($user)->postJson(route('subscribe.initiate'), [
            'plan_id' => $plan3M->id,
            'variant_id' => $variant->id,
            'address_id' => $address->id,
            'billing_address_id' => $address->id,
            'shipping_same_as_billing' => 1,
        ])->assertOk();

        $subRef = $initRes->json('sub_ref');

        Http::assertSent(fn ($req) => $req->method() === 'POST'
            && str_ends_with($req->url(), '/pg/subscriptions')
            && (float) ($req['authorization_details']['authorization_amount'] ?? 0) === 1.00
            && ($req['authorization_details']['authorization_amount_refund'] ?? false) === true
            && ! empty($req['subscription_first_charge_time']));

        // Simulate Cashfree return with ACTIVE status AND a Rs 0.00 mandate authorization record (must NOT create a Rs 0 order!).
        $nextCycleDate = now()->addMonth()->toIso8601String();
        Http::swap(new Factory);
        Http::fake([
            "https://sandbox.cashfree.com/pg/subscriptions/{$subRef}" => Http::response([
                'subscription_id' => $subRef,
                'cf_subscription_id' => 'cf_norm_3m',
                'subscription_status' => 'ACTIVE',
                'next_schedule_date' => $nextCycleDate,
            ], 200),
            "https://sandbox.cashfree.com/pg/subscriptions/{$subRef}/payments" => Http::response([
                [
                    'cf_payment_id' => 'CF_ZERO_AUTH_0',
                    'payment_status' => 'SUCCESS',
                    'payment_type' => 'AUTH',
                    'payment_amount' => 0.00,
                ],
                [
                    'cf_payment_id' => 'CF_ONE_AUTH_1',
                    'payment_status' => 'SUCCESS',
                    'payment_type' => 'AUTH',
                    'payment_amount' => 1.00,
                ],
            ], 200),
        ]);

        $this->actingAs($user)
            ->get(route('subscribe.return', ['sub_ref' => $subRef]))
            ->assertOk()
            ->assertSee('Subscription Activated');

        $sub = ProductSubscription::where('cf_sub_reference', $subRef)->firstOrFail();
        $this->assertSame('ACTIVE', $sub->status);
        $this->assertSame(0, $sub->cycles_completed);
        $this->assertSame(3, $sub->max_cycles);
        $this->assertNotNull($sub->next_billing_at);
        $this->assertDatabaseCount('orders', 0);

        // Next month real CHARGE webhook (Cycle 1, 2, 3) fulfills real orders and cancels AutoPay cleanly on Cycle 3 completion!
        Http::swap(new Factory);
        Http::fake([
            "https://sandbox.cashfree.com/pg/subscriptions/{$subRef}/manage" => Http::response([
                'subscription_id' => $subRef,
                'subscription_status' => 'CANCELLED',
            ], 200),
        ]);

        $this->postJson(route('webhooks.cashfree.product-subscription'), [
            'type' => 'SUBSCRIPTION_PAYMENT_SUCCESS',
            'data' => [
                'subscription_details' => ['subscription_id' => $subRef, 'current_cycle' => 1],
                'payment' => ['cf_payment_id' => 'CF_CHARGE_C1', 'payment_type' => 'CHARGE', 'payment_amount' => 420.00],
            ],
        ])->assertOk();

        $this->assertSame(1, $sub->fresh()->cycles_completed);
        $this->assertDatabaseHas('orders', [
            'product_subscription_id' => $sub->id,
            'subscription_cycle' => 1,
            'grand_total' => 420.00,
        ]);

        app(ProductSubscriptionFulfillmentService::class)->fulfillCycle($sub->fresh(), 2, 399.00, 'CF_CHARGE_C2');
        app(ProductSubscriptionFulfillmentService::class)->fulfillCycle($sub->fresh(), 3, 399.00, 'CF_CHARGE_C3');

        $this->assertSame('COMPLETED', $sub->fresh()->status);
        $this->assertSame(3, $sub->fresh()->cycles_completed);
        $this->assertNull($sub->fresh()->next_billing_at);
    }

    public function test_cashfree_plan_sync_auto_bumps_version_on_gateway_price_drift_and_tax_or_diet_plan_updates(): void
    {
        config([
            'services.cashfree.subscription_app_id' => 'cf-sub-app',
            'services.cashfree.subscription_secret_key' => 'cf-sub-secret',
            'services.cashfree.env' => 'sandbox',
        ]);

        [$user, $product] = $this->createOrderFixture(); // GST 5%
        $plan = ProductSubscriptionPlan::create([
            'product_id' => $product->id,
            'duration_months' => 3,
            'month_1_price' => 500,
            'recurring_price' => 500,
            'cashfree_plan_version' => 1,
            'cashfree_plan_id' => "NB_PROD_{$product->id}_PLAN_1_M3_V1",
            'is_active' => true,
        ]);
        $v1Id = "NB_PROD_{$product->id}_PLAN_{$plan->id}_M3_V1";
        $v2Id = "NB_PROD_{$product->id}_PLAN_{$plan->id}_M3_V2";
        $plan->update(['cashfree_plan_id' => $v1Id]);

        // 1. V1 exists on Cashfree with stale recurring amount (400 instead of 525), V2 does not exist -> auto-bumps to V2!
        Http::fake([
            "https://sandbox.cashfree.com/pg/plans/{$v1Id}" => Http::response([
                'plan_id' => $v1Id,
                'plan_recurring_amount' => 400.00,
                'plan_max_amount' => 400.00,
                'plan_max_cycles' => 3,
            ], 200),
            "https://sandbox.cashfree.com/pg/plans/{$v2Id}" => Http::response(['message' => 'Not found'], 404),
            'https://sandbox.cashfree.com/pg/plans' => Http::response([
                'plan_id' => $v2Id,
                'plan_status' => 'ACTIVE',
            ], 200),
        ]);

        $synced = app(CashfreeSubscriptionService::class)->syncProductPlan($plan, $product, true);
        $this->assertSame(2, $synced->cashfree_plan_version);
        $this->assertSame($v2Id, $synced->cashfree_plan_id);
        $this->assertNotNull($synced->cashfree_plan_synced_at);
        Http::assertSent(fn ($req) => $req->method() === 'POST'
            && str_ends_with($req->url(), '/pg/plans')
            && $req['plan_id'] === $v2Id
            && (float) $req['plan_recurring_amount'] === 525.00);

        // 2. Updating Diet Plan price syncs new price-versioned Cashfree plans immediately cleanly.
        $dietPlan = SubscriptionPlan::create([
            'name' => 'Plus Plan',
            'slug' => 'plus',
            'price' => 999.00,
            'monthly_price' => 999.00,
            'level' => 'plus',
            'is_active' => true,
        ]);

        Http::swap(new Factory);
        Http::fake([
            'https://sandbox.cashfree.com/pg/plans/plus_monthly_1299_5' => Http::response(['message' => 'Not found'], 404),
            'https://sandbox.cashfree.com/pg/plans' => Http::response(['plan_id' => 'plus_monthly_1299_5', 'plan_status' => 'ACTIVE'], 200),
        ]);

        app(SubscriptionPlanService::class)->update($dietPlan, [
            'name' => 'Plus Plan Updated',
            'monthly_price' => 1299.50,
        ], true);

        Http::assertSent(fn ($req) => $req->method() === 'POST'
            && str_ends_with($req->url(), '/pg/plans')
            && $req['plan_id'] === 'plus_monthly_1299_5'
            && (float) $req['plan_recurring_amount'] === 1299.50);

        // 3. Product details page accurately displays Month 1 billing starting next month (never "Month 1 (today)").
        $this->get(route('product.show', $product->slug))
            ->assertOk()
            ->assertSee('Month 1 (starts next month)')
            ->assertDontSee('Month 1 (today)');
    }
}
