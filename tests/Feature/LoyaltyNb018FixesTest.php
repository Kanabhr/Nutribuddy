<?php

namespace Tests\Feature;

use App\Models\Cart;
use App\Models\CartItem;
use App\Models\Category;
use App\Models\CoinTransaction;
use App\Models\Order;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\Setting;
use App\Models\TaxRate;
use App\Models\User;
use App\Services\PricingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use ReflectionProperty;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class LoyaltyNb018FixesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->app[PermissionRegistrar::class]->forgetCachedPermissions();
        $this->clearSettingCache();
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

    private function adminWithPermissions(array $permissions): User
    {
        $role = Role::create(['name' => 'NB018 Tester', 'guard_name' => 'admin']);
        foreach ($permissions as $perm) {
            Permission::firstOrCreate(['name' => $perm, 'guard_name' => 'admin']);
            $role->givePermissionTo($perm);
        }

        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        $admin->assignRole($role);

        return $admin;
    }

    public function test_pdp_promised_coins_match_checkout_pre_tax_credited_coins(): void
    {
        Setting::set('loyalty_earn_percent', 1);
        Setting::set('loyalty_conversion_rate', 10);

        $category = Category::factory()->create(['is_active' => true]);
        $taxRate = TaxRate::create([
            'name' => 'GST 5%',
            'code' => 'GST5',
            'rate' => 5,
            'is_active' => true,
            'show_in_checkout' => true,
        ]);

        $product = Product::factory()->create([
            'category_id' => $category->id,
            'tax_rate_id' => $taxRate->id,
            'name' => 'Parity Check Gummies',
            'slug' => 'parity-check-gummies',
            'base_price' => 681,
            'is_active' => true,
            'is_variant_enabled' => true,
        ]);

        $variant = ProductVariant::create([
            'product_id' => $product->id,
            'name' => 'Standard Pack',
            'sku' => 'PAR-681',
            'price' => 681,
            'attributes' => ['Pack' => '30 Gummies'],
            'is_active' => true,
            'is_default' => true,
        ]);

        // ₹681 with 5% inclusive GST -> taxable base = 648.57 -> 1% * 10 = 64.857 -> floor 64 coins
        $cartItem = new CartItem([
            'product_id' => $product->id,
            'product_variant_id' => $variant->id,
            'quantity' => 1,
        ]);
        $cartItem->setRelation('product', $product);
        $cartItem->setRelation('productVariant', $variant);

        $pricing = app(PricingService::class)->calculate(collect([$cartItem]));
        $this->assertSame(64, $pricing['total_coins_earned']);

        $this->get(route('product.show', $product->slug))
            ->assertOk()
            ->assertSee('Earn 64 ')
            ->assertDontSee('Earn 68 ');
    }

    public function test_wallet_banner_and_rules_text_are_driven_by_admin_settings(): void
    {
        Setting::set('loyalty_conversion_rate', 5);
        Setting::set('loyalty_discount_percentage', 25);
        Setting::set('loyalty_max_redemption_percent', 25);
        Setting::set('loyalty_max_redeemable_coins', 450);
        Setting::set('loyalty_earn_percent', 2);
        Setting::set('return_window_days', 3);
        Setting::set('coin_expiry_months', 9);

        $user = User::factory()->create(['coins_balance' => 100]);

        $this->actingAs($user)
            ->get(route('wallet'))
            ->assertOk()
            ->assertSee('₹20')
            ->assertSee('5 coins = ₹1')
            ->assertSee('25%')
            ->assertSee('450 coins')
            ->assertSee('3 days')
            ->assertSee('9 months')
            ->assertDontSee('10 coins = ₹1')
            ->assertDontSee('up to 30%');
    }

    public function test_admin_can_configure_caps_windows_and_checkout_shows_synced_cap(): void
    {
        $admin = $this->adminWithPermissions(['manage loyalty']);

        Setting::set('loyalty_max_redemption_percent', 15);
        Setting::set('loyalty_max_redeemable_coins', 1000);

        $this->actingAs($admin, 'admin')
            ->post(route('admin.ecommerce.loyalty.settings.update'), [
                'loyalty_conversion_rate' => 10,
                'loyalty_discount_percentage' => 40,
                'loyalty_enabled' => 1,
                'loyalty_earn_percent' => 1.5,
                'loyalty_max_redeemable_coins' => 300,
                'return_window_days' => 2,
                'coin_expiry_months' => 12,
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $this->assertSame('40', (string) Setting::get('loyalty_max_redemption_percent'));
        $this->assertSame('300', (string) Setting::get('loyalty_max_redeemable_coins'));
        $this->assertSame('2', (string) Setting::get('return_window_days'));
        $this->assertSame('12', (string) Setting::get('coin_expiry_months'));

        $category = Category::factory()->create(['is_active' => true]);
        $product = Product::factory()->create([
            'category_id' => $category->id,
            'base_price' => 2000,
            'is_active' => true,
        ]);

        $customer = User::factory()->create(['coins_balance' => 5000]);
        $cart = Cart::create(['user_id' => $customer->id]);
        CartItem::create([
            'cart_id' => $cart->id,
            'product_id' => $product->id,
            'quantity' => 1,
        ]);

        $this->actingAs($customer)
            ->get(route('checkout.index'))
            ->assertOk()
            ->assertSee('Up to 40% (max 300 coins/order)', false)
            ->assertSee('10 coins = ₹1');
    }

    public function test_admin_can_manually_credit_and_debit_customer_coins_with_reason_and_guards(): void
    {
        $admin = $this->adminWithPermissions(['view customers', 'manage customers', 'manage loyalty']);
        $customer = User::factory()->create(['role' => 'customer', 'coins_balance' => 0]);

        $this->actingAs($admin, 'admin')
            ->post(route('admin.ecommerce.customers.coins.adjust', $customer), [
                'direction' => 'credit',
                'amount' => 500,
                'reason' => 'Goodwill compensation for delayed courier',
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->assertSame(500, (int) $customer->fresh()->coins_balance);
        $bonusLot = CoinTransaction::where('user_id', $customer->id)->where('type', 'bonus')->firstOrFail();
        $this->assertSame(500, (int) $bonusLot->remaining);
        $this->assertNotNull($bonusLot->expires_at);
        $this->assertStringContainsString('Goodwill compensation for delayed courier', $bonusLot->description);

        $this->actingAs($admin, 'admin')
            ->post(route('admin.ecommerce.customers.coins.adjust', $customer), [
                'direction' => 'debit',
                'amount' => 200,
                'reason' => 'Reversal of duplicate credit',
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->assertSame(300, (int) $customer->fresh()->coins_balance);
        $this->assertSame(300, (int) $bonusLot->fresh()->remaining);

        // Cannot debit more than available balance
        $this->actingAs($admin, 'admin')
            ->post(route('admin.ecommerce.customers.coins.adjust', $customer), [
                'direction' => 'debit',
                'amount' => 999,
                'reason' => 'Should fail safely',
            ])
            ->assertRedirect()
            ->assertSessionHas('error');

        $this->assertSame(300, (int) $customer->fresh()->coins_balance);
    }

    public function test_uat_admin_can_mature_pending_order_coins_and_expire_them(): void
    {
        $admin = $this->adminWithPermissions(['manage loyalty']);
        $customer = User::factory()->create(['coins_balance' => 0]);
        $order = Order::factory()->for($customer)->create([
            'status' => 'confirmed',
            'payment_status' => 'paid',
        ]);

        $pendingLot = CoinTransaction::create([
            'user_id' => $customer->id,
            'order_id' => $order->id,
            'type' => 'earned',
            'amount' => 64,
            'remaining' => 0,
            'status' => 'pending',
            'idempotency_key' => 'earn:' . $order->id,
            'description' => 'Pending coins',
        ]);

        $this->actingAs($admin, 'admin')
            ->post(route('admin.ecommerce.loyalty.transactions.mature', $pendingLot))
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->assertSame(64, (int) $customer->fresh()->coins_balance);
        $this->assertSame('available', $pendingLot->fresh()->status);
        $this->assertSame(64, (int) $pendingLot->fresh()->remaining);

        $this->actingAs($admin, 'admin')
            ->post(route('admin.ecommerce.loyalty.transactions.expire', $pendingLot))
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->assertSame(0, (int) $customer->fresh()->coins_balance);
        $this->assertSame(0, (int) $pendingLot->fresh()->remaining);
        $this->assertDatabaseHas('coin_transactions', [
            'user_id' => $customer->id,
            'type' => 'spent',
            'reason' => 'expired',
            'amount' => 64,
        ]);
    }
}
