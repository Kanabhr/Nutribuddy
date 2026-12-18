<?php

namespace Tests\Feature;

use App\Models\Setting;
use App\Models\User;
use App\Support\HomePopupConfig;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class HomePopupTest extends TestCase
{
    use RefreshDatabase;

    public function test_brain_gummies_hero_cta_links_to_the_product_detail_page(): void
    {
        $this->get(route('home'))
            ->assertOk()
            ->assertSee(
                '<a href="'.route('product.show', 'dha-brahmi-brain-gummies').'" class="hbtn hbtn-main">Shop Brain Gummies',
                false
            );
    }

    public function test_home_page_hides_popup_by_default_and_shows_dynamic_image_when_enabled(): void
    {
        Storage::fake('public');

        $defaultHome = $this->get(route('home'))->assertOk();
        $defaultHome->assertDontSee('id="homePromoPopup"', false);

        $admin = $this->adminWithPermissions(['view content', 'manage content']);

        // Enabling without an uploaded image must not render a hardcoded fallback image.
        $this->actingAs($admin, 'admin')
            ->put(route('admin.home-popup.update'), [
                'status' => '1',
            ])
            ->assertRedirect(route('admin.home-popup.edit'));

        $this->get(route('home'))
            ->assertOk()
            ->assertDontSee('id="homePromoPopup"', false);

        // Upload an image and keep enabled -> home page must render popup dynamically.
        $firstImage = UploadedFile::fake()->image('promo-banner.jpg');
        $this->actingAs($admin, 'admin')
            ->put(route('admin.home-popup.update'), [
                'status' => '1',
                'image' => $firstImage,
            ])
            ->assertRedirect(route('admin.home-popup.edit'));

        $firstPath = (string) Setting::get(HomePopupConfig::SETTING_IMAGE_PATH);
        $this->assertNotSame('', $firstPath);
        Storage::disk('public')->assertExists($firstPath);

        $enabledHome = $this->get(route('home'))->assertOk();
        $enabledHome->assertSee('id="homePromoPopup"', false);
        $enabledHome->assertSee('id="homePromoPopupClose"', false);
        $enabledHome->assertSee(route('storage.public', ['path' => $firstPath]), false);
        $enabledHome->assertSee('window.setTimeout(openPopup, 2500);', false);
        $enabledHome->assertSee('localStorage', false);
        $enabledHome->assertSee('nb_home_popup_last_shown_at', false);
        $enabledHome->assertSee('24 * 60 * 60 * 1000', false);
        $enabledHome->assertSee('hasCooldownElapsed()', false);
        $enabledHome->assertDontSee('sessionStorage', false);

        // Replace image -> old file must be removed and new image served.
        $secondImage = UploadedFile::fake()->image('promo-banner-v2.png');
        $this->actingAs($admin, 'admin')
            ->put(route('admin.home-popup.update'), [
                'status' => '1',
                'image' => $secondImage,
            ])
            ->assertRedirect(route('admin.home-popup.edit'));

        $secondPath = (string) Setting::get(HomePopupConfig::SETTING_IMAGE_PATH);
        $this->assertNotSame($firstPath, $secondPath);
        Storage::disk('public')->assertMissing($firstPath);
        Storage::disk('public')->assertExists($secondPath);

        $this->get(route('home'))
            ->assertOk()
            ->assertSee(route('storage.public', ['path' => $secondPath]), false);

        // Disable without deleting image -> home page must hide popup while preserving image in admin.
        $this->actingAs($admin, 'admin')
            ->put(route('admin.home-popup.update'), [
                'status' => '0',
            ])
            ->assertRedirect(route('admin.home-popup.edit'));

        $this->get(route('home'))
            ->assertOk()
            ->assertDontSee('id="homePromoPopup"', false);
        Storage::disk('public')->assertExists($secondPath);

        // Remove current image -> clears setting and deletes file from public disk.
        $this->actingAs($admin, 'admin')
            ->put(route('admin.home-popup.update'), [
                'status' => '1',
                'remove_current_image' => '1',
            ])
            ->assertRedirect(route('admin.home-popup.edit'));

        $this->assertSame('', (string) Setting::get(HomePopupConfig::SETTING_IMAGE_PATH));
        Storage::disk('public')->assertMissing($secondPath);
    }

    public function test_admin_home_popup_routes_enforce_content_permissions_and_appear_in_sidebar(): void
    {
        $unauthorized = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        $this->actingAs($unauthorized, 'admin')
            ->get(route('admin.home-popup.edit'))
            ->assertForbidden();

        $viewer = $this->adminWithPermissions(['view content']);
        $viewerPage = $this->actingAs($viewer, 'admin')
            ->get(route('admin.home-popup.edit'))
            ->assertOk();
        $viewerPage->assertSee('Home Popup');
        $viewerPage->assertSee(route('admin.home-popup.edit'), false);

        $this->actingAs($viewer, 'admin')
            ->put(route('admin.home-popup.update'), ['status' => '1'])
            ->assertForbidden();
    }

    private function adminWithPermissions(array $permissions): User
    {
        $role = Role::firstOrCreate([
            'name' => 'HomePopup Tester '.implode('-', $permissions),
            'guard_name' => 'admin',
        ]);
        foreach ($permissions as $perm) {
            Permission::firstOrCreate(['name' => $perm, 'guard_name' => 'admin']);
            $role->givePermissionTo($perm);
        }

        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        $admin->assignRole($role);

        return $admin;
    }
}
