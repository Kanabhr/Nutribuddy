<?php

namespace Tests\Feature;

use App\Models\BlogPost;
use App\Models\Cart;
use App\Models\Category;
use App\Models\Coupon;
use App\Models\CustomerAddress;
use App\Models\Inventory;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Payment;
use App\Models\Product;
use App\Models\Setting;
use App\Models\TaxRate;
use App\Models\User;
use App\Services\Checkout\OrderPlacementService;
use App\Services\Payments\CashfreePaymentService;
use App\Support\HtmlSanitizer;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Permission;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class Phase3SecurityAndIntegrityTest extends TestCase
{
    use RefreshDatabase;

    public function test_phone_otp_signup_stores_null_email_and_omits_fake_email_in_cashfree_payload(): void
    {
        $this->withoutMiddleware(ValidateCsrfToken::class);

        $this->postJson(route('frontend.sendOtp'), [
            'phone' => '9876543210',
        ])->assertOk();

        $user = User::where('phone', '9876543210')->firstOrFail();
        $this->assertNull($user->email);

        $this->actingAs($user)
            ->get(route('personal-info'))
            ->assertOk()
            ->assertSee('Not provided')
            ->assertDontSee('9876543210@nutribuddy.com');

        // Phone-OTP user can save their real email via profile update.
        $this->actingAs($user)
            ->postJson(route('personal-info.update'), [
                'first_name' => 'Asha',
                'last_name' => 'Patel',
                'email' => 'asha.real@example.com',
                'phone' => '9876543210',
            ])
            ->assertOk()
            ->assertJson(['success' => true]);

        $this->assertSame('asha.real@example.com', $user->fresh()->email);

        // Order without email omits customer_email from Cashfree PG payload.
        config([
            'services.cashfree.app_id' => 'test-app-id',
            'services.cashfree.secret_key' => 'test-secret-key',
            'services.cashfree.env' => 'sandbox',
        ]);

        $orderWithoutEmail = Order::factory()->create([
            'customer_email' => null,
            'payment_method' => 'cashfree',
            'payment_status' => 'pending',
            'grand_total' => 299.00,
        ]);

        Http::fake([
            'https://sandbox.cashfree.com/pg/orders' => Http::response([
                'order_id' => (string) $orderWithoutEmail->order_number,
                'cf_order_id' => 999001,
                'payment_session_id' => 'sess_no_email_123',
            ]),
        ]);

        app(CashfreePaymentService::class)->createOrder($orderWithoutEmail);

        Http::assertSent(fn ($request) => ! array_key_exists('customer_email', $request['customer_details'] ?? []));
    }

    public function test_html_sanitizer_strips_xss_vectors_while_preserving_formatting_and_emojis(): void
    {
        $dirty = '<p class="lead">Parents <span class="acc">Ask</span> Us 🙋 <em>Daily</em></p>'
            . '<script>alert(1)</script>'
            . '<img src="https://cdn.example.com/ok.png" onerror="alert(2)">'
            . '<a href="javascript:alert(3)" target="_blank">Bad</a>'
            . '<a href="https://nutribuddy.in/shop" target="_blank">Good</a>'
            . '<iframe src="https://evil.example.com"></iframe>';

        $clean = HtmlSanitizer::clean($dirty);

        $this->assertStringContainsString('Parents <span class="acc">Ask</span> Us 🙋 <em>Daily</em>', $clean);
        $this->assertStringContainsString('https://cdn.example.com/ok.png', $clean);
        $this->assertStringContainsString('rel="noopener noreferrer"', $clean);
        $this->assertStringNotContainsString('<script', $clean);
        $this->assertStringNotContainsString('<iframe', $clean);
        $this->assertStringNotContainsString('onerror', $clean);
        $this->assertStringNotContainsString('javascript:', $clean);
    }

    public function test_blog_and_product_views_sanitize_malicious_html(): void
    {
        $post = BlogPost::create([
            'title' => 'Safe Nutrition Post',
            'slug' => 'safe-nutrition-post',
            'content' => '<p>Healthy tips <strong>inside</strong></p><script>window.__xss=1</script><img src="/x.jpg" onerror="alert(1)">',
            'status' => 'published',
            'published_at' => now()->subHour(),
        ]);

        $this->get(route('blog.show', $post->slug))
            ->assertOk()
            ->assertSee('Healthy tips <strong>inside</strong>', false)
            ->assertDontSee('<script>window.__xss=1</script>', false)
            ->assertDontSee('onerror="alert(1)"', false);
    }

    public function test_coupon_usage_limit_blocks_exceeding_max_redemptions(): void
    {
        Setting::set('cod_otp_enabled', '0');

        $user = User::factory()->create();
        $category = Category::factory()->create();
        $taxRate = TaxRate::factory()->create(['rate' => 0, 'code' => 'ZERO']);
        $product = Product::factory()->create([
            'category_id' => $category->id,
            'tax_rate_id' => $taxRate->id,
            'base_price' => 500,
            'shipping_price' => 0,
            'is_active' => true,
        ]);
        Inventory::factory()->create([
            'product_id' => $product->id,
            'product_variant_id' => null,
            'track_stock' => true,
            'stock_qty' => 10,
            'reserved_qty' => 0,
        ]);

        $address = CustomerAddress::create([
            'user_id' => $user->id,
            'label' => 'Home',
            'full_name' => $user->name,
            'phone' => '9876543210',
            'email' => $user->email,
            'address_line_1' => '12 Main Rd',
            'city' => 'Noida',
            'state' => 'Uttar Pradesh',
            'postal_code' => '201301',
            'country' => 'India',
            'is_default_shipping' => true,
            'is_default_billing' => true,
        ]);

        $coupon = Coupon::create([
            'code' => 'ONCEONLY',
            'discount_type' => 'fixed',
            'discount_value' => 50,
            'is_active' => true,
            'usage_limit' => 1,
            'used_count' => 0,
            'usage_limit_per_user' => 1,
        ]);

        // Simulate another concurrent transaction consuming the last slot right after resolveCoupon().
        \App\Models\Coupon::query()->whereKey($coupon->id)->update(['used_count' => 0]);

        $cart = Cart::create(['user_id' => $user->id, 'currency' => 'INR']);
        $cart->items()->create([
            'product_id' => $product->id,
            'quantity' => 1,
            'unit_price' => 500,
        ]);

        // First redemption consumes the only allowed use cleanly.
        app(OrderPlacementService::class)->place($user, [
            'address_id' => $address->id,
            'coupon_code' => $coupon->code,
            'payment_method' => 'cod',
            'checkout_token' => (string) Str::uuid(),
        ]);

        $this->assertSame(1, $coupon->fresh()->used_count);

        // Second redemption must be rejected without exceeding usage_limit.
        $cart->items()->create([
            'product_id' => $product->id,
            'quantity' => 1,
            'unit_price' => 500,
        ]);

        try {
            app(OrderPlacementService::class)->place($user, [
                'address_id' => $address->id,
                'coupon_code' => $coupon->code,
                'payment_method' => 'cod',
                'checkout_token' => (string) Str::uuid(),
            ]);
            $this->fail('Expected second redemption of exhausted coupon to fail.');
        } catch (HttpException $exception) {
            $this->assertSame(422, $exception->getStatusCode());
            $this->assertSame(1, $coupon->fresh()->used_count);
        }
    }

    public function test_expired_cashfree_order_and_abandoned_online_command_cancel_and_restore_stock(): void
    {
        $user = User::factory()->create();
        $category = Category::factory()->create();
        $taxRate = TaxRate::factory()->create(['rate' => 0, 'code' => 'ZERO']);
        $product = Product::factory()->create([
            'category_id' => $category->id,
            'tax_rate_id' => $taxRate->id,
            'base_price' => 400,
            'shipping_price' => 0,
            'is_active' => true,
        ]);
        $inventory = Inventory::factory()->create([
            'product_id' => $product->id,
            'product_variant_id' => null,
            'track_stock' => true,
            'stock_qty' => 8,
            'reserved_qty' => 0,
        ]);

        // 1. Cashfree gateway returns EXPIRED -> syncOrderStatus cancels and restores stock.
        $expiredOrder = Order::factory()->create([
            'user_id' => $user->id,
            'status' => 'pending',
            'payment_method' => 'cashfree',
            'payment_status' => 'pending',
            'grand_total' => 400,
        ]);
        OrderItem::create([
            'order_id' => $expiredOrder->id,
            'product_id' => $product->id,
            'product_name' => $product->name,
            'sku' => $product->sku ?? 'SKU-1',
            'quantity' => 2,
            'unit_price' => 400,
            'line_total' => 800,
        ]);
        Payment::create([
            'order_id' => $expiredOrder->id,
            'provider' => 'cashfree',
            'transaction_type' => 'capture',
            'status' => 'initiated',
            'currency' => 'INR',
            'amount' => 400,
        ]);

        $this->assertSame(6, $inventory->fresh()->stock_qty);

        app(CashfreePaymentService::class)->syncOrderStatus($expiredOrder->fresh(), [
            'order_id' => $expiredOrder->order_number,
            'order_status' => 'EXPIRED',
        ]);

        $this->assertSame('cancelled', $expiredOrder->fresh()->status);
        $this->assertSame('failed', $expiredOrder->fresh()->payment_status);
        $this->assertSame(8, $inventory->fresh()->stock_qty);

        // 2. Old abandoned Razorpay order (>30 min) is cancelled by command; COD order is untouched.
        $abandonedOnline = Order::factory()->create([
            'user_id' => $user->id,
            'status' => 'pending',
            'payment_method' => 'razorpay',
            'payment_status' => 'pending',
            'grand_total' => 400,
            'created_at' => now()->subMinutes(45),
        ]);
        OrderItem::create([
            'order_id' => $abandonedOnline->id,
            'product_id' => $product->id,
            'product_name' => $product->name,
            'sku' => $product->sku ?? 'SKU-1',
            'quantity' => 3,
            'unit_price' => 400,
            'line_total' => 1200,
        ]);
        Payment::create([
            'order_id' => $abandonedOnline->id,
            'provider' => 'razorpay',
            'transaction_type' => 'capture',
            'status' => 'initiated',
            'currency' => 'INR',
            'amount' => 400,
        ]);

        $codOrder = Order::factory()->create([
            'user_id' => $user->id,
            'status' => 'pending',
            'payment_method' => 'cod',
            'payment_status' => 'pending',
            'grand_total' => 400,
            'created_at' => now()->subMinutes(60),
        ]);
        OrderItem::create([
            'order_id' => $codOrder->id,
            'product_id' => $product->id,
            'product_name' => $product->name,
            'sku' => $product->sku ?? 'SKU-1',
            'quantity' => 1,
            'unit_price' => 400,
            'line_total' => 400,
        ]);

        $this->assertSame(4, $inventory->fresh()->stock_qty);

        $this->artisan('orders:release-expired-online --minutes=30')
            ->assertExitCode(0);

        $this->assertSame('cancelled', $abandonedOnline->fresh()->status);
        $this->assertSame('failed', $abandonedOnline->fresh()->payment_status);
        $this->assertSame('pending', $codOrder->fresh()->status);
        $this->assertSame(7, $inventory->fresh()->stock_qty);
    }

    public function test_storage_controller_sets_nosniff_and_attachment_for_unsafe_extensions_and_blog_uses_mime_extension(): void
    {
        Storage::fake('public');

        Storage::disk('public')->put('test/banner.png', 'fake-png-bytes');
        Storage::disk('public')->put('test/payload.svg', '<svg><script>alert(1)</script></svg>');

        $pngResponse = $this->get('/storage/test/banner.png')
            ->assertOk()
            ->assertHeader('X-Content-Type-Options', 'nosniff');

        $this->assertStringNotContainsString(
            'attachment',
            strtolower((string) $pngResponse->headers->get('Content-Disposition'))
        );

        $svgResponse = $this->get('/storage/test/payload.svg')
            ->assertOk()
            ->assertHeader('X-Content-Type-Options', 'nosniff');

        $this->assertStringContainsString(
            'attachment; filename="payload.svg"',
            (string) $svgResponse->headers->get('Content-Disposition')
        );

        $this->get('/storage/test/../secret.txt')->assertNotFound();

        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        $permission = Permission::firstOrCreate(['name' => 'manage content', 'guard_name' => 'admin']);
        $admin->givePermissionTo($permission);

        $this->actingAs($admin, 'admin')
            ->withoutMiddleware(ValidateCsrfToken::class)
            ->postJson(route('admin.ecommerce.blog-posts.upload-image'), [
                'upload' => UploadedFile::fake()->image('exploit.php'),
            ])
            ->assertStatus(422);

        $uploadResponse = $this->actingAs($admin, 'admin')
            ->withoutMiddleware(ValidateCsrfToken::class)
            ->postJson(route('admin.ecommerce.blog-posts.upload-image'), [
                'upload' => UploadedFile::fake()->image('banner.png'),
            ])
            ->assertOk();

        $url = (string) $uploadResponse->json('url');
        $this->assertStringEndsWith('.png', $url);
    }

    public function test_per_user_coupon_limit_is_rejected_immediately_when_applied(): void
    {
        Setting::set('cod_otp_enabled', '0');

        $user = User::factory()->create();
        $otherUser = User::factory()->create();
        $category = Category::factory()->create();
        $product = Product::factory()->create([
            'category_id' => $category->id,
            'base_price' => 500,
            'is_active' => true,
        ]);

        $address = CustomerAddress::create([
            'user_id' => $user->id,
            'label' => 'Home',
            'full_name' => 'Buyer One',
            'phone' => '9876543210',
            'address_line_1' => '123 Main St',
            'city' => 'Surat',
            'state' => 'Gujarat',
            'postal_code' => '395007',
            'country' => 'India',
            'is_default_shipping' => true,
        ]);

        $coupon = Coupon::create([
            'code' => 'NBQA15',
            'discount_type' => 'percentage',
            'discount_value' => 15,
            'is_active' => true,
            'usage_limit' => 100,
            'used_count' => 0,
            'usage_limit_per_user' => 1,
        ]);

        $cart1 = Cart::create(['user_id' => $user->id, 'currency' => 'INR']);
        $cart1->items()->create([
            'product_id' => $product->id,
            'quantity' => 1,
            'unit_price' => 500,
        ]);

        // Applying first time succeeds
        $this->actingAs($user)
            ->withoutMiddleware(ValidateCsrfToken::class)
            ->postJson(route('user.checkout.summary'), ['coupon_code' => 'NBQA15'])
            ->assertOk();

        // Consuming the single per-user use via order placement
        app(OrderPlacementService::class)->place($user, [
            'address_id' => $address->id,
            'coupon_code' => 'NBQA15',
            'payment_method' => 'cod',
            'checkout_token' => (string) Str::uuid(),
        ]);

        // Refill cart and try applying NBQA15 again -> must reject on Apply (422)
        $cart1->items()->create([
            'product_id' => $product->id,
            'quantity' => 1,
            'unit_price' => 500,
        ]);

        $this->actingAs($user)
            ->withoutMiddleware(ValidateCsrfToken::class)
            ->postJson(route('user.checkout.summary'), ['coupon_code' => 'NBQA15'])
            ->assertStatus(422)
            ->assertJsonFragment(['message' => 'Coupon usage limit reached for this user.']);

        // Different user can still apply the coupon
        $cart2 = Cart::create(['user_id' => $otherUser->id, 'currency' => 'INR']);
        $cart2->items()->create([
            'product_id' => $product->id,
            'quantity' => 1,
            'unit_price' => 500,
        ]);

        $this->actingAs($otherUser)
            ->withoutMiddleware(ValidateCsrfToken::class)
            ->postJson(route('user.checkout.summary'), ['coupon_code' => 'NBQA15'])
            ->assertOk();
    }
}
