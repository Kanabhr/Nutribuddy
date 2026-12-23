<?php

namespace Tests\Feature;

use App\Models\CustomerAddress;
use App\Models\DietSubscription;
use App\Models\Setting;
use App\Models\User;
use App\Services\Nutrition\DietGstService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

class DietPlanGstTest extends TestCase
{
    use RefreshDatabase;

    private function subscription(?string $state = null, float $amount = 999): DietSubscription
    {
        $user = User::factory()->create();
        if ($state) {
            CustomerAddress::create(['user_id' => $user->id, 'full_name' => 'P', 'phone' => '9876543210', 'address_line_1' => 'A', 'city' => 'C', 'state' => $state, 'postal_code' => '380001', 'country' => 'India']);
        }

        return DietSubscription::create(['user_id' => $user->id, 'model' => 'Plus (Monthly)', 'status' => 'active', 'payment_status' => 'paid', 'amount_paid' => $amount, 'starts_at' => now()])->fresh();
    }

    private function invoice(DietSubscription $subscription): string
    {
        return view('pdf.invoices.diet-subscription', ['subscription' => $subscription])->render();
    }

    public function test_admin_can_save_clear_and_not_break_the_rate(): void
    {
        Permission::findOrCreate('manage administration', 'admin');
        $admin = User::factory()->create(['role' => 'admin', 'is_active' => 1]);
        $admin->givePermissionTo(Permission::findByName('manage administration', 'admin'));
        $post = fn ($rate) => $this->actingAs($admin, 'admin')->post(route('admin.ecommerce.settings.invoice.update'), ['company_name' => 'NB', 'store_state' => 'Gujarat', 'diet_plan_gst_rate' => $rate]);

        $post('18')->assertSessionHasNoErrors();
        $this->assertSame(18.0, DietGstService::currentRate());
        $this->get(route('admin.ecommerce.settings.invoice'))->assertOk()->assertSee('name="diet_plan_gst_rate"', false);
        $post('150')->assertSessionHasErrors('diet_plan_gst_rate');
        $post('-1')->assertSessionHasErrors('diet_plan_gst_rate');
        $post('')->assertSessionHasNoErrors();
        $this->assertNull(DietGstService::currentRate());
    }

    public function test_no_rate_keeps_the_invoice_as_it_was(): void
    {
        $html = $this->invoice($this->subscription());
        $this->assertStringContainsString('Subscription Charge', $html);
        $this->assertStringNotContainsString('CGST', $html);
        $this->assertStringNotContainsString('Place of Supply', $html);
    }

    public function test_same_state_splits_cgst_sgst_inside_the_same_price(): void
    {
        Setting::set('store_state', 'Gujarat');
        Setting::set(DietGstService::SETTING_KEY, '18');
        $subscription = $this->subscription('Gujarat');

        $gst = DietGstService::breakdown($subscription, 'Gujarat');
        $this->assertSame(['CGST (9%)' => 76.2, 'SGST (9%)' => 76.19], $gst['lines']);
        $this->assertSame(999.0, round($gst['taxable'] + array_sum($gst['lines']), 2));
        $this->assertSame('999.00', $subscription->amount_paid);
        $this->assertStringContainsString('846.61', $this->invoice($subscription));
    }

    public function test_other_state_uses_igst_and_missing_address_uses_seller_state(): void
    {
        Setting::set(DietGstService::SETTING_KEY, '5');
        $this->assertSame(['IGST (5%)' => 47.57], DietGstService::breakdown($this->subscription('Madhya Pradesh'), 'Gujarat')['lines']);
        $this->assertSame(['CGST (2.5%)', 'SGST (2.5%)'], array_keys(DietGstService::breakdown($this->subscription(), 'Gujarat')['lines']));
    }

    public function test_changing_the_rate_does_not_rewrite_old_invoices_and_free_plans_have_none(): void
    {
        $before = $this->subscription();
        Setting::set(DietGstService::SETTING_KEY, '18');
        $at18 = $this->subscription();
        $free = $this->subscription(null, 0);
        Setting::set(DietGstService::SETTING_KEY, '5');

        $this->assertNull(DietGstService::breakdown($before->fresh(), 'Gujarat'));
        $this->assertSame(18.0, DietGstService::breakdown($at18->fresh(), 'Gujarat')['rate']);
        $this->assertNull(DietGstService::breakdown($free, 'Gujarat'));
    }
}
