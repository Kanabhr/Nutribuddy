<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\Admin\Dashboard\DashboardOverviewService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/** NB-023: every admin user can open /admin; business figures still need dashboard permission. */
class AdminBasicDashboardTest extends TestCase
{
    use RefreshDatabase;

    private function adminWith(array $permissions): User
    {
        $this->app[PermissionRegistrar::class]->forgetCachedPermissions();
        $role = Role::create(['name' => 'QA Staff', 'guard_name' => 'admin']);
        foreach ($permissions as $permission) {
            Permission::findOrCreate($permission, 'admin');
        }
        $role->syncPermissions($permissions);

        return User::factory()->create(['role' => 'admin', 'is_active' => 1])->assignRole($role);
    }

    public function test_staff_sees_only_the_welcome_message_and_no_figures(): void
    {
        $this->mock(DashboardOverviewService::class)->shouldNotReceive('stats');

        $this->actingAs($this->adminWith(['view diet chart']), 'admin')
            ->get('/admin')
            ->assertOk()
            ->assertViewIs('admin.dashboard.basic')
            ->assertSee('Welcome to the NutriBuddy Panel')
            ->assertDontSee('Avg. Order Value')
            ->assertSee(route('admin.ecommerce.diet-plans.index'), false)
            ->assertDontSee(route('admin.ecommerce.orders.index'), false);
    }

    public function test_user_with_no_permissions_also_gets_the_basic_dashboard(): void
    {
        $this->actingAs($this->adminWith([]), 'admin')->get('/admin')->assertOk()->assertViewIs('admin.dashboard.basic');
    }

    public function test_real_dashboard_and_protected_pages_are_unchanged(): void
    {
        $viewer = $this->adminWith(['view dashboard']);
        $this->actingAs($viewer, 'admin')->get('/admin')->assertOk()->assertViewIs('admin.dashboard.overview');
        $this->get(route('admin.ecommerce.orders.index'))->assertForbidden();
    }

    public function test_analytics_and_export_still_need_permission(): void
    {
        $this->actingAs($this->adminWith(['view diet chart']), 'admin');
        $this->get(route('admin.analytics'))->assertForbidden();
        $this->get(route('admin.dashboard.export'))->assertForbidden();
    }

    public function test_guest_and_customer_cannot_open_it(): void
    {
        $this->get('/admin')->assertRedirect(route('signin'));
        $this->actingAs(User::factory()->create(['role' => 'customer']), 'web')->get('/admin')->assertRedirect(route('signin'));
    }
}
