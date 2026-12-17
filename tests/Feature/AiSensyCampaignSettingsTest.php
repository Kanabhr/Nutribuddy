<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Models\Setting;
use App\Models\User;
use App\Services\Notifications\AiSensyService;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Http;
use ReflectionProperty;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class AiSensyCampaignSettingsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->app[PermissionRegistrar::class]->forgetCachedPermissions();
        $this->clearSettingCache();
        config([
            'services.aisensy.enabled' => true,
            'services.aisensy.api_key' => 'test-aisensy-key',
            'services.aisensy.endpoint' => 'https://aisensy.test/api',
            'services.aisensy.otp_campaign' => null,
            'services.aisensy.order_paid_campaign' => null,
        ]);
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

    public function test_send_otp_uses_campaign_name_from_database_over_env_config(): void
    {
        Http::fake(['*' => Http::response(['success' => true], 200)]);
        config(['services.aisensy.otp_campaign' => 'legacy_env_otp']);
        Setting::set(AiSensyService::SETTING_OTP_CAMPAIGN, 'db_otp_campaign', 'notifications');

        $sent = app(AiSensyService::class)->sendOtp('9876543210', '654321');

        $this->assertTrue($sent);
        Http::assertSent(fn (HttpRequest $request) => $request['campaignName'] === 'db_otp_campaign'
            && $request['destination'] === '919876543210'
            && $request['templateParams'] === ['654321']);
    }

    public function test_send_order_paid_uses_campaign_name_from_database_over_env_config(): void
    {
        Http::fake(['*' => Http::response(['success' => true], 200)]);
        config(['services.aisensy.order_paid_campaign' => 'legacy_env_paid']);
        Setting::set(AiSensyService::SETTING_ORDER_PAID_CAMPAIGN, 'db_order_paid_campaign', 'notifications');

        $order = Order::factory()->create([
            'customer_name' => 'Asha',
            'customer_phone' => '9876543210',
            'payment_method' => 'razorpay',
            'grand_total' => 750,
        ]);

        $sent = app(AiSensyService::class)->sendOrderPaid($order);

        $this->assertTrue($sent);
        Http::assertSent(fn (HttpRequest $request) => $request['campaignName'] === 'db_order_paid_campaign'
            && $request['destination'] === '919876543210'
            && $request['templateParams'][0] === 'Asha'
            && $request['templateParams'][1] === (string) $order->order_number);
    }

    public function test_campaigns_fall_back_to_env_config_when_database_setting_is_empty(): void
    {
        Http::fake(['*' => Http::response(['success' => true], 200)]);
        config([
            'services.aisensy.otp_campaign' => 'env_otp_fallback',
            'services.aisensy.order_paid_campaign' => 'env_paid_fallback',
        ]);

        $order = Order::factory()->create([
            'customer_phone' => '9876543210',
            'grand_total' => 500,
        ]);

        $service = app(AiSensyService::class);
        $this->assertTrue($service->sendOtp('9876543210', '112233'));
        $this->assertTrue($service->sendOrderPaid($order));

        Http::assertSent(fn (HttpRequest $request) => $request['campaignName'] === 'env_otp_fallback');
        Http::assertSent(fn (HttpRequest $request) => $request['campaignName'] === 'env_paid_fallback');
    }

    public function test_admin_can_save_aisensy_campaigns_in_database_and_unauthorized_admin_is_forbidden(): void
    {
        $this->withoutVite();
        $this->withoutMiddleware(ValidateCsrfToken::class);

        $allowed = $this->adminWith(['manage administration']);
        $denied = $this->adminWith(['manage orders']);

        $this->actingAs($denied, 'admin')
            ->put(route('admin.system.notification-templates.campaigns.update'), [
                AiSensyService::SETTING_OTP_CAMPAIGN => 'otp_prod',
                AiSensyService::SETTING_ORDER_PAID_CAMPAIGN => 'paid_prod',
            ])
            ->assertForbidden();

        $this->actingAs($allowed, 'admin')
            ->put(route('admin.system.notification-templates.campaigns.update'), [
                AiSensyService::SETTING_OTP_CAMPAIGN => 'otp_prod',
                AiSensyService::SETTING_ORDER_PAID_CAMPAIGN => 'paid_prod',
            ])
            ->assertSessionHas('success');

        $this->assertSame('otp_prod', Setting::get(AiSensyService::SETTING_OTP_CAMPAIGN));
        $this->assertSame('paid_prod', Setting::get(AiSensyService::SETTING_ORDER_PAID_CAMPAIGN));

        $this->actingAs($allowed, 'admin')
            ->get(route('admin.system.notification-templates.index'))
            ->assertOk()
            ->assertSee('otp_prod')
            ->assertSee('paid_prod');
    }

    public function test_auth_settings_displays_otp_campaign_read_only_and_avoids_duplicate_override(): void
    {
        $this->withoutVite();
        $this->withoutMiddleware(ValidateCsrfToken::class);

        Setting::set(AiSensyService::SETTING_OTP_CAMPAIGN, 'otp_prod_canonical', 'notifications');

        $admin = $this->adminWith(['manage administration']);

        $this->actingAs($admin, 'admin')
            ->get(route('admin.ecommerce.settings.auth'))
            ->assertOk()
            ->assertDontSee('name="aisensy_otp_campaign"', false)
            ->assertSee('otp_prod_canonical')
            ->assertSee(route('admin.system.notification-templates.index'));

        $this->actingAs($admin, 'admin')
            ->post(route('admin.ecommerce.settings.auth.update'), [
                'phone_login_enabled' => '1',
                'aisensy_otp_campaign' => 'should_not_overwrite',
            ])
            ->assertSessionHas('success');

        $this->assertSame('otp_prod_canonical', Setting::get(AiSensyService::SETTING_OTP_CAMPAIGN));
    }

    /** @param list<string> $permissions */
    private function adminWith(array $permissions): User
    {
        foreach (['manage orders', 'manage administration'] as $permission) {
            Permission::findOrCreate($permission, 'admin');
        }

        $role = Role::create(['name' => 'Role '.uniqid(), 'guard_name' => 'admin']);
        $role->givePermissionTo($permissions);
        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        $admin->assignRole($role);

        return $admin;
    }
}
