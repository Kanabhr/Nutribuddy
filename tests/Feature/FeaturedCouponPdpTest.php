<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Coupon;
use App\Models\Product;
use App\Models\User;
use App\Services\Storefront\ProductDetailViewService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class FeaturedCouponPdpTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->app[PermissionRegistrar::class]->forgetCachedPermissions();
    }

    public function test_admin_can_toggle_featured_coupon_and_pdp_displays_only_featured_coupons(): void
    {
        $this->withoutVite();

        $perm = Permission::firstOrCreate(['name' => 'manage promotions', 'guard_name' => 'admin']);
        $role = Role::firstOrCreate(['name' => 'Promo Admin', 'guard_name' => 'admin']);
        $role->givePermissionTo($perm);
        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        $admin->assignRole($role);

        $category = Category::factory()->create(['is_active' => true]);
        $product = Product::factory()->create([
            'category_id' => $category->id,
            'name' => 'Growth Gummies',
            'slug' => 'growth-gummies',
            'is_active' => true,
        ]);

        // 1. Create non-featured coupon via Admin
        $this->actingAs($admin, 'admin')
            ->post(route('admin.ecommerce.coupons.store'), [
                'code' => 'HIDDEN20',
                'name' => 'Hidden Promo',
                'discount_type' => 'percentage',
                'discount_value' => 20,
                'is_active' => '1',
                'is_featured' => '0',
            ])
            ->assertRedirect();

        // 2. Create featured coupon via Admin
        $this->actingAs($admin, 'admin')
            ->post(route('admin.ecommerce.coupons.store'), [
                'code' => 'FEAT10',
                'name' => 'Featured Offer',
                'discount_type' => 'percentage',
                'discount_value' => 10,
                'is_active' => '1',
                'is_featured' => '1',
            ])
            ->assertRedirect();

        $hidden = Coupon::where('code', 'HIDDEN20')->firstOrFail();
        $featured = Coupon::where('code', 'FEAT10')->firstOrFail();
        $this->assertFalse($hidden->is_featured);
        $this->assertTrue($featured->is_featured);

        // PDP offers only list FEAT10 (never HIDDEN20)
        $viewData = app(ProductDetailViewService::class)->build($product->fresh(), null);
        $pdpCodes = collect($viewData['shippingAndOffers']['coupons'])->pluck('code')->all();
        $this->assertSame(['FEAT10'], $pdpCodes);

        // Toggle HIDDEN20 -> featured=1 and verify PDP cache updates immediately
        $this->actingAs($admin, 'admin')
            ->put(route('admin.ecommerce.coupons.update', $hidden), [
                'code' => 'HIDDEN20',
                'name' => 'Now Featured',
                'discount_type' => 'percentage',
                'discount_value' => 20,
                'is_active' => '1',
                'is_featured' => '1',
            ])
            ->assertRedirect();

        $updatedData = app(ProductDetailViewService::class)->build($product->fresh(), null);
        $updatedCodes = collect($updatedData['shippingAndOffers']['coupons'])->pluck('code')->all();
        $this->assertContains('HIDDEN20', $updatedCodes);
        $this->assertContains('FEAT10', $updatedCodes);
    }

    public function test_admin_coupon_assign_to_user_lists_and_searches_customers_by_name_phone_and_email(): void
    {
        $this->withoutVite();

        $perm = Permission::firstOrCreate(['name' => 'manage promotions', 'guard_name' => 'admin']);
        $role = Role::firstOrCreate(['name' => 'Promo Admin', 'guard_name' => 'admin']);
        $role->givePermissionTo($perm);
        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        $admin->assignRole($role);

        $customer = User::factory()->create([
            'role' => 'customer',
            'name' => 'Sneha Kapoor',
            'phone' => '9876543210',
            'email' => 'sneha.kapoor@example.com',
        ]);

        // Index page renders customer options right away (not only "Any User")
        $this->actingAs($admin, 'admin')
            ->get(route('admin.ecommerce.coupons.index'))
            ->assertOk()
            ->assertSee('Sneha Kapoor (9876543210 · sneha.kapoor@example.com)', false);

        // Search by phone, email, and name all return the customer with both phone and email
        foreach (['9876543210', 'sneha.kapoor@example.com', 'Sneha'] as $query) {
            $res = $this->actingAs($admin, 'admin')
                ->getJson(route('admin.ecommerce.coupons.customers.search', ['q' => $query]))
                ->assertOk();

            $items = $res->json('items');
            $this->assertCount(1, $items);
            $this->assertSame((string) $customer->id, $items[0]['value']);
            $this->assertStringContainsString('9876543210', $items[0]['text']);
            $this->assertStringContainsString('sneha.kapoor@example.com', $items[0]['text']);
        }
    }
}
