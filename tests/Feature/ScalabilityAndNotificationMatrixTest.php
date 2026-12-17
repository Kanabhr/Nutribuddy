<?php

namespace Tests\Feature;

use App\Jobs\SendLifecycleWhatsAppJob;
use App\Listeners\ActivateDietSubscription;
use App\Mail\DietSubscriptionCancelledCustomerMail;
use App\Mail\DietSubscriptionExpiringCustomerMail;
use App\Mail\LowStockAlertMail;
use App\Mail\OrderNotificationMail;
use App\Mail\OrderPlacedAdminMail;
use App\Mail\OrderPlacedCustomerMail;
use App\Mail\OrderStockConflictRefundMail;
use App\Mail\ProductSubscriptionActivatedMail;
use App\Mail\ProductSubscriptionPaymentFailedMail;
use App\Mail\ProductSubscriptionStatusMail;
use App\Mail\WelcomeCustomerMail;
use App\Models\Category;
use App\Models\CheckoutIntent;
use App\Models\Coupon;
use App\Models\DietSubscription;
use App\Models\Inventory;
use App\Models\NotificationLog;
use App\Models\NotificationTemplate;
use App\Models\Nutrition\Child;
use App\Models\Order;
use App\Models\Payment;
use App\Models\Product;
use App\Models\ProductSubscription;
use App\Models\ProductSubscriptionIntent;
use App\Models\ProductSubscriptionPlan;
use App\Models\ProductVariant;
use App\Models\Setting;
use App\Models\SubscriptionPlan;
use App\Models\TaxRate;
use App\Models\User;
use App\Models\WhatsappCampaignTemplate;
use App\Services\Notifications\LifecycleWhatsAppService;
use App\Services\Notifications\OrderNotificationService;
use App\Services\Payments\RefundProcessingService;
use App\Services\ProductSubscriptionFulfillmentService;
use App\Services\StockService;
use App\Services\Storefront\ProductDetailViewService;
use App\Services\Subscriptions\ProductSubscriptionService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\User as SocialiteUser;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class ScalabilityAndNotificationMatrixTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->app[PermissionRegistrar::class]->forgetCachedPermissions();
        Cache::flush();
    }

    public function test_pdp_static_data_uses_cache_and_invalidates_on_product_and_coupon_changes(): void
    {
        $category = Category::factory()->create(['is_active' => true]);
        $product = Product::factory()->create([
            'category_id' => $category->id,
            'name' => 'Gummies Pro',
            'slug' => 'gummies-pro',
            'is_active' => true,
        ]);

        $service = app(ProductDetailViewService::class);
        $loaded = $service->loadActiveProductBySlug('gummies-pro');

        DB::flushQueryLog();
        DB::enableQueryLog();
        $service->build($loaded, null);
        $coldQueries = count(DB::getQueryLog());

        DB::flushQueryLog();
        $service->build($loaded, null);
        $warmQueries = count(DB::getQueryLog());
        DB::disableQueryLog();

        $this->assertLessThan($coldQueries, $warmQueries, 'Warm PDP build should execute fewer queries due to versioned caching.');

        $coupon = Coupon::create([
            'code' => 'SAVE15',
            'name' => 'Save 15%',
            'discount_type' => 'percentage',
            'discount_value' => 15,
            'is_active' => true,
            'is_featured' => true,
        ]);

        $rebuilt = $service->build($loaded, null);
        $codes = collect($rebuilt['shippingAndOffers']['coupons'] ?? [])->pluck('code')->all();
        $this->assertContains('SAVE15', $codes);

        $coupon->delete();
    }

    public function test_checkout_intent_status_polling_throttles_gateway_requests_within_cooldown(): void
    {
        config([
            'services.cashfree.app_id' => 'cf-app',
            'services.cashfree.secret_key' => 'cf-secret',
            'services.cashfree.env' => 'sandbox',
        ]);

        Http::fake([
            'https://sandbox.cashfree.com/pg/orders/*' => Http::response([
                'order_id' => 'CF-POLL-1',
                'order_status' => 'ACTIVE',
                'order_amount' => 450,
            ], 200),
        ]);

        $user = User::factory()->create(['role' => 'customer', 'is_active' => true]);
        $intent = CheckoutIntent::create([
            'uuid' => (string) Str::uuid(),
            'user_id' => $user->id,
            'payment_method' => 'cashfree',
            'gateway_order_ref' => 'CF-POLL-1',
            'amount' => 450,
            'currency' => 'INR',
            'status' => 'initiated',
            'payload_snapshot' => [],
            'expires_at' => now()->addMinutes(20),
        ]);

        $this->actingAs($user)->getJson(route('user.checkout.intent-status', $intent->uuid))->assertOk();
        $this->actingAs($user)->getJson(route('user.checkout.intent-status', $intent->uuid))->assertOk();

        // Only 1 gateway fetch (+ its payments call) should occur during the 10-second cooldown window.
        Http::assertSentCount(2);
    }

    public function test_activate_diet_subscription_listener_implements_should_queue(): void
    {
        $listener = new ActivateDietSubscription();
        $this->assertInstanceOf(ShouldQueue::class, $listener);
        $this->assertTrue($listener->afterCommit);
    }

    public function test_google_signup_queues_welcome_mail_only_for_new_users(): void
    {
        Mail::fake();
        Setting::set('google_login_enabled', '1', 'auth');

        $socialUser = new SocialiteUser();
        $socialUser->id = 'google-12345';
        $socialUser->name = 'Meera Verma';
        $socialUser->email = 'meera.google@example.com';
        $socialUser->avatar = 'https://example.com/avatar.jpg';

        Socialite::shouldReceive('driver')->with('google')->andReturnSelf();
        Socialite::shouldReceive('setHttpClient')->andReturnSelf();
        Socialite::shouldReceive('user')->andReturn($socialUser);

        $this->get(route('frontend.google.callback'))->assertRedirect();
        Mail::assertQueued(WelcomeCustomerMail::class, 1);

        // Second sign-in with same Google account must NOT re-send welcome email.
        $this->get(route('frontend.google.callback'))->assertRedirect();
        Mail::assertQueued(WelcomeCustomerMail::class, 1);
    }

    public function test_partial_refund_notification_uses_actual_refund_amount(): void
    {
        Mail::fake();
        Http::fake(['*' => Http::response(['success' => true], 200)]);
        config(['services.aisensy.enabled' => true, 'services.aisensy.api_key' => 'test-key', 'services.aisensy.endpoint' => 'https://aisensy.test/api']);

        NotificationTemplate::where('event', 'order_refunded')->update([
            'enabled' => true,
            'whatsapp_campaign' => 'refund_done_camp',
            'whatsapp_params' => ['customer_name', 'order_number', 'refund_amount'],
        ]);

        $order = Order::factory()->create([
            'customer_name' => 'Rohan',
            'customer_email' => 'rohan@example.com',
            'customer_phone' => '9876543210',
            'grand_total' => 1000.00,
            'payment_status' => 'partially_refunded',
        ]);

        Payment::create([
            'order_id' => $order->id,
            'provider' => 'cashfree',
            'transaction_type' => 'refund',
            'status' => 'refunded',
            'currency' => 'INR',
            'amount' => 350.00,
            'gateway_payment_id' => 'RF-PARTIAL-1',
        ]);

        app(OrderNotificationService::class)->send($order, 'order_refunded');

        Mail::assertSent(OrderNotificationMail::class, function (OrderNotificationMail $mail) {
            return str_contains($mail->bodyHtml, 'Rs. 350.00')
                && ! str_contains($mail->bodyHtml, '1,000.00');
        });

        Http::assertSent(fn ($req) => ($req['templateParams'][2] ?? null) === 'Rs. 350.00');
    }

    public function test_low_stock_alert_queues_once_per_24_hours(): void
    {
        Mail::fake();
        User::factory()->create(['role' => 'admin', 'is_active' => true, 'email' => 'ops@nutribuddy.test']);
        $category = Category::factory()->create(['is_active' => true]);
        $product = Product::factory()->create(['category_id' => $category->id, 'is_active' => true]);
        $variant = ProductVariant::create([
            'product_id' => $product->id,
            'name' => 'Pack of 30',
            'sku' => 'LS-SKU-1',
            'price' => 499,
            'is_active' => true,
        ]);

        $inventory = Inventory::create([
            'product_id' => $product->id,
            'product_variant_id' => $variant->id,
            'track_stock' => true,
            'is_batch_tracked' => false,
            'stock_qty' => 3,
            'reserved_qty' => 0,
            'low_stock_threshold' => 5,
            'is_in_stock' => true,
        ]);

        $stock = app(StockService::class);
        $stock->notifyLowStockIfCrossed($inventory, 3);
        $stock->notifyLowStockIfCrossed($inventory, 2);

        Mail::assertQueued(LowStockAlertMail::class, 1);
    }

    public function test_diet_expiring_command_and_webhook_cancel_dispatch_deduplicated_notifications(): void
    {
        Mail::fake();
        Http::fake(['*' => Http::response(['success' => true], 200)]);
        config(['services.aisensy.enabled' => true, 'services.aisensy.api_key' => 'test-key', 'services.aisensy.endpoint' => 'https://aisensy.test/api']);

        WhatsappCampaignTemplate::where('event', 'diet_sub_expiring')->update([
            'enabled' => true,
            'campaign_name' => 'diet_exp_3d',
        ]);

        $user = User::factory()->create(['email' => 'parent@example.com', 'phone' => '9876543210']);
        $plan = SubscriptionPlan::create(['name' => 'Pro Care', 'slug' => 'pro-care', 'price' => 999, 'is_active' => true]);
        $child = Child::create(['user_id' => $user->id, 'name' => 'Anaya', 'sex' => 'girl', 'dob' => now()->subYears(5)]);

        $dietSub = DietSubscription::create([
            'user_id' => $user->id,
            'child_id' => $child->id,
            'subscription_plan_id' => $plan->id,
            'model' => 'Pro Care',
            'status' => 'active',
            'payment_status' => 'paid',
            'razorpay_order_id' => 'sub_diet_exp_1',
            'starts_at' => now()->subDays(27),
            'expires_at' => now()->addDays(3),
        ]);

        $this->artisan('diet:notify-expiring')->assertSuccessful();
        $this->artisan('diet:notify-expiring')->assertSuccessful();

        Mail::assertQueued(DietSubscriptionExpiringCustomerMail::class, 1);
        Http::assertSent(fn ($req) => $req['campaignName'] === 'diet_exp_3d' && ($req['templateParams'][2] ?? null) === '3');
        $this->assertDatabaseHas('notification_logs', [
            'entity_type' => 'diet_subscription',
            'entity_id' => $dietSub->id,
            'event' => 'diet_sub_expiring',
            'channel' => 'email',
        ]);

        // Webhook cancel sends DietSubscriptionCancelledCustomerMail cleanly (signed)
        config([
            'services.cashfree.subscription_app_id' => 'cf-sub-app',
            'services.cashfree.subscription_secret_key' => 'cf-test-secret',
        ]);
        $whBody = json_encode([
            'type' => 'SUBSCRIPTION_STATUS_CHANGED',
            'data' => [
                'subscription_details' => [
                    'subscription_id' => 'sub_diet_exp_1',
                    'subscription_status' => 'CANCELLED',
                ],
            ],
        ], JSON_THROW_ON_ERROR);
        $whTs = (string) time();
        $whSig = base64_encode(hash_hmac('sha256', $whTs.$whBody, 'cf-test-secret', true));

        $this->call('POST', route('cashfree.subscription.webhook'), [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_WEBHOOK_TIMESTAMP' => $whTs,
            'HTTP_X_WEBHOOK_SIGNATURE' => $whSig,
        ], $whBody)->assertOk();

        Mail::assertQueued(DietSubscriptionCancelledCustomerMail::class, 1);
    }

    public function test_stock_conflict_and_product_subscription_lifecycle_send_emails_and_whatsapp(): void
    {
        Mail::fake();
        Queue::fake();
        Http::fake(['*' => Http::response(['success' => true], 200)]);

        $user = User::factory()->create(['role' => 'customer', 'email' => 'subbuyer@example.com', 'phone' => '9876543210']);
        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true, 'email' => 'ops-admin@example.com']);
        $category = Category::factory()->create(['is_active' => true]);
        $tax = TaxRate::factory()->create(['rate' => 5, 'code' => 'GST5', 'is_active' => true]);
        $product = Product::factory()->create(['category_id' => $category->id, 'tax_rate_id' => $tax->id, 'base_price' => 500, 'is_active' => true]);
        $variant = ProductVariant::create(['product_id' => $product->id, 'name' => '60s', 'sku' => 'PSUB-60', 'price' => 500, 'is_active' => true]);
        Inventory::create(['product_id' => $product->id, 'product_variant_id' => $variant->id, 'stock_qty' => 25, 'reserved_qty' => 0, 'is_in_stock' => true]);
        $plan = ProductSubscriptionPlan::create(['product_id' => $product->id, 'duration_months' => 3, 'discount_percent' => 10, 'month_1_price' => 450, 'recurring_price' => 450, 'is_active' => true]);

        // 1. Stock Conflict Refund Email + Lifecycle WhatsApp Job
        $intent = CheckoutIntent::create([
            'uuid' => (string) Str::uuid(),
            'user_id' => $user->id,
            'payment_method' => 'cashfree',
            'gateway_order_ref' => 'CF-CONFLICT-1',
            'amount' => 500,
            'currency' => 'INR',
            'status' => 'stock_conflict',
            'payload_snapshot' => [],
            'expires_at' => now()->addMinutes(10),
        ]);

        app(RefundProcessingService::class)->initiateForStockConflictIntent($intent, 'cashfree', [
            'gateway_order_id' => 'CF-CONFLICT-1',
            'gateway_payment_id' => 'PAY-CF-1',
        ]);

        Mail::assertQueued(OrderStockConflictRefundMail::class, 1);
        Queue::assertPushed(SendLifecycleWhatsAppJob::class, fn (SendLifecycleWhatsAppJob $j) => $j->event === 'order_stock_conflict_refund');

        // 2. Product Subscription Mandate Activated -> Email + WhatsApp Job
        $subIntent = ProductSubscriptionIntent::create([
            'uuid' => (string) Str::uuid(),
            'cf_sub_reference' => 'PSUB-REF-ACT-1',
            'cashfree_subscription_id' => 'CF-SUB-ACT-1',
            'user_id' => $user->id,
            'plan_id' => $plan->id,
            'product_id' => $product->id,
            'variant_id' => $variant->id,
            'month_1_price' => 450,
            'recurring_price' => 450,
            'status' => 'initiated',
            'payload_snapshot' => [
                'shipping_address' => ['name' => 'Buyer', 'phone' => '9876543210', 'address' => '101 Road', 'city' => 'Surat', 'state' => 'Gujarat', 'pincode' => '395007'],
                'billing_same_as_shipping' => true,
            ],
        ]);

        $sub = app(ProductSubscriptionService::class)->finalizeAuthorizedIntent($subIntent, 'ACTIVE', [
            'subscription_id' => 'CF-SUB-ACT-1',
            'next_schedule_date' => now()->addMonth()->toDateString(),
        ]);

        Mail::assertQueued(ProductSubscriptionActivatedMail::class, 1);
        Queue::assertPushed(SendLifecycleWhatsAppJob::class, fn (SendLifecycleWhatsAppJob $j) => $j->event === 'product_sub_activated');

        // 3. Cycle fulfillment notifies Admin via OrderPlacedAdminMail too
        app(ProductSubscriptionFulfillmentService::class)->fulfillCycle($sub, 1, 472.50, 'CF-CYCLE-1');
        Mail::assertQueued(OrderPlacedCustomerMail::class);
        Mail::assertQueued(OrderPlacedAdminMail::class, fn (OrderPlacedAdminMail $m) => $m->hasTo($admin->email));

        // 4. Product Subscription Debit Failed & Pause webhooks queue Emails + WhatsApp Jobs
        $this->postJson(route('webhooks.cashfree.product-subscription'), [
            'type' => 'SUBSCRIPTION_PAYMENT_FAILED',
            'data' => [
                'subscription_details' => ['subscription_id' => 'CF-SUB-ACT-1'],
                'payment' => ['cf_payment_id' => 'FAIL-PAY-1', 'failure_reason' => 'Insufficient funds'],
            ],
        ])->assertOk();

        Mail::assertQueued(ProductSubscriptionPaymentFailedMail::class, 1);
        Queue::assertPushed(SendLifecycleWhatsAppJob::class, fn (SendLifecycleWhatsAppJob $j) => $j->event === 'product_sub_payment_failed');

        $this->postJson(route('webhooks.cashfree.product-subscription'), [
            'type' => 'SUBSCRIPTION_STATUS_CHANGED',
            'data' => [
                'subscription_details' => ['subscription_id' => 'CF-SUB-ACT-1', 'subscription_status' => 'PAUSED'],
            ],
        ])->assertOk();

        Mail::assertQueued(ProductSubscriptionStatusMail::class, 1);
        Queue::assertPushed(SendLifecycleWhatsAppJob::class, fn (SendLifecycleWhatsAppJob $j) => $j->event === 'product_sub_status_changed');
    }

    public function test_admin_can_configure_lifecycle_whatsapp_and_run_diagnostic_tests(): void
    {
        $this->withoutVite();
        Mail::fake();
        Http::fake(['*' => Http::response(['success' => true], 200)]);
        config(['services.aisensy.enabled' => true, 'services.aisensy.api_key' => 'test-key', 'services.aisensy.endpoint' => 'https://aisensy.test/api']);

        $perm = Permission::firstOrCreate(['name' => 'manage administration', 'guard_name' => 'admin']);
        $role = Role::firstOrCreate(['name' => 'Notif Admin', 'guard_name' => 'admin']);
        $role->givePermissionTo($perm);
        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        $admin->assignRole($role);

        $campaign = WhatsappCampaignTemplate::where('event', 'return_approved')->firstOrFail();

        $this->actingAs($admin, 'admin')
            ->get(route('admin.system.notification-templates.index'))
            ->assertOk()
            ->assertSee('SMTP &amp; Email Configuration', false)
            ->assertSee('1-Click Live Delivery Diagnostics')
            ->assertSee('Extended AiSensy WhatsApp Campaigns')
            ->assertSee('Defined System Emails')
            ->assertDontSee('<textarea', false)
            ->assertDontSee('name="whatsapp_params"', false);

        // Save SMTP & AiSensy secrets safely (encrypted in DB, never leaked back to HTML)
        $this->actingAs($admin, 'admin')
            ->put(route('admin.system.notification-templates.smtp.update'), [
                'mail_mailer' => 'smtp',
                'mail_host' => 'smtp.hostinger.com',
                'mail_port' => 587,
                'mail_encryption' => 'tls',
                'mail_username' => 'noreply@nutribuddy.com',
                'mail_password' => 'super-secret-smtp-pass-99',
                'mail_from_address' => 'support@nutribuddy.com',
                'mail_from_name' => 'NutriBuddy Care',
            ])
            ->assertRedirect();

        $this->assertSame('smtp.hostinger.com', config('mail.mailers.smtp.host'));
        $this->assertSame('super-secret-smtp-pass-99', config('mail.mailers.smtp.password'));
        $rawMailPass = Setting::where('key', 'mail_password')->value('value');
        $this->assertStringStartsWith('enc:', (string) $rawMailPass);

        $this->actingAs($admin, 'admin')
            ->put(route('admin.system.notification-templates.whatsapp.update'), [
                'aisensy_enabled' => '1',
                'aisensy_endpoint' => 'https://backend.aisensy.com/campaign/t1/api/v2',
                'aisensy_api_key' => 'aisensy-secret-api-key-77',
                'aisensy_otp_campaign' => 'nb_otp_v1',
            ])
            ->assertRedirect();

        $this->assertSame('aisensy-secret-api-key-77', config('services.aisensy.api_key'));
        $rawAiKey = Setting::where('key', 'aisensy_api_key')->value('value');
        $this->assertStringStartsWith('enc:', (string) $rawAiKey);

        // Blank password / key on re-save preserves encrypted secrets and HTML never leaks them
        $this->actingAs($admin, 'admin')
            ->put(route('admin.system.notification-templates.smtp.update'), [
                'mail_mailer' => 'smtp',
                'mail_host' => 'smtp.hostinger.com',
                'mail_port' => 587,
                'mail_encryption' => 'tls',
                'mail_username' => 'noreply@nutribuddy.com',
                'mail_password' => '',
                'mail_from_address' => 'support@nutribuddy.com',
                'mail_from_name' => 'NutriBuddy Care',
            ])
            ->assertRedirect();
        $this->assertSame('super-secret-smtp-pass-99', config('mail.mailers.smtp.password'));

        $this->actingAs($admin, 'admin')
            ->get(route('admin.system.notification-templates.index'))
            ->assertOk()
            ->assertDontSee('super-secret-smtp-pass-99')
            ->assertDontSee('aisensy-secret-api-key-77');

        // Toggle-only update preserves defined email subject & body
        $emailTpl = NotificationTemplate::where('event', 'order_confirmed')->where('channel', 'email')->firstOrFail();
        $origSubject = $emailTpl->subject;
        $this->actingAs($admin, 'admin')
            ->put(route('admin.system.notification-templates.update', $emailTpl), ['enabled' => '1'])
            ->assertSessionHas('success');
        $this->assertTrue($emailTpl->fresh()->enabled);
        $this->assertSame($origSubject, $emailTpl->fresh()->subject);

        // Live rendered preview modal endpoint works cleanly across defined system mails
        foreach (['welcome_google', 'stock_conflict_refund', 'product_sub_activated', 'diet_expiring', 'low_stock_admin'] as $previewKey) {
            $this->actingAs($admin, 'admin')
                ->getJson(route('admin.system.notification-templates.preview-mail', $previewKey))
                ->assertOk()
                ->assertJsonStructure(['subject', 'html']);
        }

        $this->actingAs($admin, 'admin')
            ->put(route('admin.system.notification-templates.lifecycle.update', $campaign), [
                'enabled' => '1',
                'campaign_name' => 'ret_approved_v1',
            ])
            ->assertRedirect();

        $this->assertDatabaseHas('whatsapp_campaign_templates', [
            'event' => 'return_approved',
            'enabled' => true,
            'campaign_name' => 'ret_approved_v1',
        ]);

        $this->actingAs($admin, 'admin')
            ->post(route('admin.system.notification-templates.test-email'), [
                'recipient_email' => 'qa@nutribuddy.test',
                'subject' => 'Live Check',
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        Mail::assertSent(OrderNotificationMail::class, fn (OrderNotificationMail $m) => $m->hasTo('qa@nutribuddy.test'));

        $this->actingAs($admin, 'admin')
            ->post(route('admin.system.notification-templates.test-whatsapp'), [
                'recipient_phone' => '9876543210',
                'campaign_name' => 'ret_approved_v1',
                'sample_params' => 'Aditi, RET-101, ORD-202',
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        Http::assertSent(fn ($req) => $req['campaignName'] === 'ret_approved_v1'
            && $req['templateParams'] === ['Aditi', 'RET-101', 'ORD-202']);
    }
}
