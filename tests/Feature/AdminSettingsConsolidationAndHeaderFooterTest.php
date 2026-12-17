<?php

namespace Tests\Feature;

use App\Models\Setting;
use App\Models\User;
use App\Services\Ecommerce\InvoiceCompanyProfile;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class AdminSettingsConsolidationAndHeaderFooterTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->withoutMiddleware(ValidateCsrfToken::class);

        Permission::findOrCreate('view administration', 'admin');
        Permission::findOrCreate('manage administration', 'admin');
        $role = Role::create(['name' => 'Super Settings Tester', 'guard_name' => 'admin']);
        $role->givePermissionTo(['view administration', 'manage administration']);

        $this->admin = User::factory()->create([
            'role' => 'admin',
            'is_active' => true,
        ]);
        $this->admin->assignRole($role);
    }

    public function test_setting_get_json_preserves_json_arrays_while_keeping_setting_get_scalar_safe(): void
    {
        $links = [
            ['platform' => 'instagram', 'url' => 'https://instagram.com/nutribuddy'],
            ['platform' => 'youtube', 'url' => 'https://youtube.com/@nutribuddy'],
        ];

        Setting::set('side_section_social_links', json_encode($links), 'side_section');

        $this->assertSame([], Setting::get('side_section_social_links', []));
        $this->assertSame($links, Setting::getJson('side_section_social_links', []));
    }

    public function test_admin_settings_forms_have_zero_duplicate_config_fields(): void
    {
        $general = $this->actingAs($this->admin, 'admin')
            ->get(route('admin.ecommerce.settings.general'))
            ->assertOk();
        $general->assertSee('name="site_name"', false)
            ->assertSee('name="website_url"', false)
            ->assertSee('name="meta_description"', false)
            ->assertSee('name="meta_keywords"', false)
            ->assertDontSee('name="company_name"', false)
            ->assertDontSee('name="store_state"', false)
            ->assertDontSee('name="contact_phone"', false)
            ->assertDontSee('name="contact_email"', false)
            ->assertDontSee('name="address"', false)
            ->assertDontSee('name="gst_number"', false)
            ->assertDontSee('name="invoice_prefix"', false);

        $invoice = $this->actingAs($this->admin, 'admin')
            ->get(route('admin.ecommerce.settings.invoice'))
            ->assertOk();
        $invoice->assertSee('name="company_name"', false)
            ->assertSee('name="store_state"', false)
            ->assertSee('name="gst_number"', false)
            ->assertSee('name="pan_number"', false)
            ->assertSee('name="cin_number"', false)
            ->assertSee('name="invoice_prefix"', false)
            ->assertSee('name="invoice_next_number"', false)
            ->assertDontSee('name="company_phone"', false)
            ->assertDontSee('name="company_email"', false)
            ->assertDontSee('name="company_address"', false)
            ->assertDontSee('name="website_url"', false);

        $headerFooter = $this->actingAs($this->admin, 'admin')
            ->get(route('admin.ecommerce.side-section.index'))
            ->assertOk();
        $headerFooter->assertSee('Header &amp; Footer Settings', false)
            ->assertSee('name="contact_number"', false)
            ->assertSee('name="email"', false)
            ->assertSee('name="address"', false)
            ->assertSee('name="description"', false);

        $auth = $this->actingAs($this->admin, 'admin')
            ->get(route('admin.ecommerce.settings.auth'))
            ->assertOk();
        $auth->assertDontSee('name="aisensy_otp_campaign"', false);
    }

    public function test_header_footer_and_general_settings_drive_storefront_contact_page_and_invoices(): void
    {
        Storage::fake('public');

        $this->actingAs($this->admin, 'admin')
            ->post(route('admin.ecommerce.settings.general.update'), [
                'site_name' => 'NutriKids Global',
                'website_url' => 'nutrikids.in',
                'meta_description' => 'Science-backed kids wellness & nutrition.',
                'meta_keywords' => 'kids gummies, pediatric nutrition',
            ])
            ->assertSessionHas('success');

        $this->assertSame('https://nutrikids.in', Setting::get('website_url'));

        $this->actingAs($this->admin, 'admin')
            ->post(route('admin.ecommerce.side-section.update'), [
                'contact_number' => '+91 9090908080',
                'email' => 'support@nutrikids.in',
                'address' => '77 Wellness Park, SG Highway, Ahmedabad - 380054',
                'description' => 'Clean daily pediatric nutrition trusted by parents.',
                'social_platform' => ['instagram', 'youtube'],
                'social_url' => ['https://instagram.com/nutrikids', 'https://youtube.com/@nutrikids'],
                'logo' => UploadedFile::fake()->image('brand-logo.png'),
            ])
            ->assertSessionHas('success');

        $savedLogo = Setting::get('side_section_logo');
        $this->assertNotEmpty($savedLogo);

        // Reloading Header & Footer form populates saved social links accurately
        $this->actingAs($this->admin, 'admin')
            ->get(route('admin.ecommerce.side-section.index'))
            ->assertOk()
            ->assertSee('https://instagram.com/nutrikids')
            ->assertSee('https://youtube.com/@nutrikids');

        // Storefront page receives header logo, footer brand text, address, phone, email, social links, copyright, and SEO meta
        $home = $this->get(route('home'))->assertOk();
        $home->assertSee($savedLogo)
            ->assertSee('Clean daily pediatric nutrition trusted by parents.')
            ->assertSee('77 Wellness Park, SG Highway, Ahmedabad - 380054')
            ->assertSee('+91 9090908080')
            ->assertSee('support@nutrikids.in')
            ->assertSee('https://instagram.com/nutrikids')
            ->assertSee('https://youtube.com/@nutrikids')
            ->assertSee('NutriKids Global')
            ->assertSee('Science-backed kids wellness &amp; nutrition.', false)
            ->assertSee('kids gummies, pediatric nutrition');

        // Contact Us page reads the same single-source contact info
        $this->get(route('contact'))
            ->assertOk()
            ->assertSee('support@nutrikids.in')
            ->assertSee('+91 9090908080')
            ->assertSee('77 Wellness Park, SG Highway, Ahmedabad - 380054');

        // Tax invoices inherit Header & Footer contact details + General website URL
        $profile = InvoiceCompanyProfile::resolve();
        $this->assertSame('+91 9090908080', $profile['companyPhone']);
        $this->assertSame('support@nutrikids.in', $profile['companyEmail']);
        $this->assertSame('77 Wellness Park, SG Highway, Ahmedabad - 380054', $profile['companyAddress']);
        $this->assertSame('nutrikids.in', $profile['companyWebsite']);

        // Reject unsafe non-http(s) social URLs
        $this->actingAs($this->admin, 'admin')
            ->post(route('admin.ecommerce.side-section.update'), [
                'contact_number' => '+91 9090908080',
                'email' => 'support@nutrikids.in',
                'social_platform' => ['website'],
                'social_url' => ['javascript:alert(1)'],
            ])
            ->assertSessionHasErrors(['social_url.0']);

        // Admin can remove custom logo cleanly
        $this->actingAs($this->admin, 'admin')
            ->post(route('admin.ecommerce.side-section.update'), [
                'contact_number' => '+91 9090908080',
                'email' => 'support@nutrikids.in',
                'remove_logo' => '1',
            ])
            ->assertSessionHas('success');

        $this->assertSame('', (string) Setting::get('side_section_logo', ''));
        Storage::disk('public')->assertMissing($savedLogo);
    }
}
