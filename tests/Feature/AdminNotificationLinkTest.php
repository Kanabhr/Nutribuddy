<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Models\User;
use App\Notifications\NewOrderNotification;
use App\Support\AdminNotificationLink;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * NB-020: admin notification links must not depend on the APP_URL the queue worker happened to have.
 */
class AdminNotificationLinkTest extends TestCase
{
    use RefreshDatabase;

    public function test_new_order_notification_stores_a_relative_link_even_when_app_url_is_localhost(): void
    {
        Config::set('app.url', 'http://localhost');
        $order = new Order(['customer_name' => 'Test Buyer', 'order_number' => 'NB-TEST-1']);
        $order->id = 174;

        $data = (new NewOrderNotification($order))->toArray(new User);

        $this->assertSame('/admin/ecommerce/orders/174', $data['action_url']);
    }

    public function test_helper_reduces_absolute_and_stale_urls_to_a_path(): void
    {
        $this->assertSame('/admin/ecommerce/orders/174', AdminNotificationLink::relative('http://localhost/admin/ecommerce/orders/174'));
        $this->assertSame('/admin/x?tab=1#top', AdminNotificationLink::relative('https://uat.example.com/admin/x?tab=1#top'));
        $this->assertSame('/admin/x', AdminNotificationLink::relative('/admin/x'));
        $this->assertNull(AdminNotificationLink::relative(null));
        $this->assertNull(AdminNotificationLink::relative(''));
        $this->assertNull(AdminNotificationLink::relative('javascript:alert(1)'));
    }

    public function test_old_notification_with_localhost_link_renders_as_a_working_link(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        Permission::findOrCreate('view audit log', 'admin');
        $role = Role::create(['name' => 'Super Admin', 'guard_name' => 'admin']);
        $admin = User::factory()->create(['role' => 'admin', 'is_active' => 1]);
        $admin->assignRole($role);

        $admin->notifications()->create([
            'id' => (string) Str::uuid(),
            'type' => NewOrderNotification::class,
            'data' => [
                'title' => 'New Order Received',
                'message' => 'Customer A has placed a new order #1.',
                'action_url' => 'http://localhost/admin/ecommerce/orders/174',
            ],
        ]);

        $this->actingAs($admin, 'admin')
            ->get(route('admin.ecommerce.notifications.index'))
            ->assertOk()
            ->assertSee('href="/admin/ecommerce/orders/174"', false)
            ->assertDontSee('http://localhost/admin/ecommerce/orders/174', false);
    }
}
