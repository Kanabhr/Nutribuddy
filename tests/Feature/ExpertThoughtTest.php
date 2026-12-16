<?php

namespace Tests\Feature;

use App\Models\ExpertThought;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class ExpertThoughtTest extends TestCase
{
    use RefreshDatabase;

    public function test_storefront_hides_expert_thoughts_section_when_empty_and_renders_active_in_order(): void
    {
        $empty = $this->get(route('broadcast'))->assertOk();
        $empty->assertDontSee('nb-experts-section', false);
        $empty->assertDontSee('Dr. Seema Jani', false);

        ExpertThought::create([
            'name' => 'Dr. Hidden Expert',
            'role' => 'Inactive Specialist',
            'role_icon_key' => 'shield',
            'quote' => 'Should stay hidden when inactive.',
            'sort_order' => 0,
            'status' => false,
        ]);

        ExpertThought::create([
            'name' => 'Dr. Second Expert',
            'role' => 'Pediatric Nutritionist',
            'role_icon_key' => 'apple',
            'quote' => 'Second item in order.',
            'sort_order' => 2,
            'status' => true,
        ]);

        ExpertThought::create([
            'name' => 'Dr. First Expert',
            'role' => 'Pediatrician',
            'role_icon_key' => 'shield',
            'quote' => 'First item in order.',
            'sort_order' => 1,
            'status' => true,
        ]);

        $response = $this->get(route('broadcast'))->assertOk();
        $html = $response->getContent();

        $response->assertSee('nb-experts-section', false);
        $response->assertSee('data-nb-experts-grid', false);
        $response->assertSee('data-nb-experts-slider-controls', false);
        $response->assertSeeInOrder(['Dr. First Expert', 'Dr. Second Expert']);
        $response->assertSee('First item in order.', false);
        $response->assertSee('Second item in order.', false);
        $response->assertDontSee('Dr. Hidden Expert', false);
        $this->assertStringContainsString('img/pediatrician.png', $html);

        $css = str_replace("\r\n", "\n", (string) file_get_contents(public_path('assets/css/broadcast.css')));
        $this->assertMatchesRegularExpression('/\.nb-experts-grid \{[^}]*display:\s*flex;[^}]*scroll-snap-type:\s*x mandatory;/s', $css);
        $this->assertStringContainsString('flex: 0 0 calc((100% - 52px) / 3);', $css);
        $this->assertStringContainsString('flex: 0 0 min(84vw, 330px);', $css);

        $js = (string) file_get_contents(public_path('assets/js/pages/broadcast.js'));
        $this->assertStringContainsString('data-nb-experts-slider-controls', $js);
        $this->assertStringContainsString('hideWhenNoOverflow: true', $js);
    }

    public function test_admin_can_create_update_replace_remove_image_and_delete_expert_thought(): void
    {
        Storage::fake('public');
        $admin = $this->adminWithPermissions(['view content', 'manage content']);

        $firstImage = UploadedFile::fake()->image('expert-1.jpg');
        $this->actingAs($admin, 'admin')
            ->post(route('admin.expert-thoughts.store'), [
                'name' => 'Dr. Kavita Rao',
                'role' => 'Child Nutritionist',
                'role_icon_key' => 'sprout',
                'quote' => 'Steady habits shape lifelong nutrition.',
                'image' => $firstImage,
                'sort_order' => 3,
                'status' => 1,
            ])
            ->assertRedirect(route('admin.expert-thoughts.index'));

        $thought = ExpertThought::firstOrFail();
        $this->assertNotNull($thought->image_path);
        Storage::disk('public')->assertExists($thought->image_path);
        $oldPath = $thought->image_path;

        $replacement = UploadedFile::fake()->image('expert-2.png');
        $this->actingAs($admin, 'admin')
            ->put(route('admin.expert-thoughts.update', $thought), [
                'name' => 'Dr. Kavita Rao MD',
                'role' => 'Senior Nutritionist',
                'role_icon_key' => 'brain',
                'quote' => 'Balanced meals build strong immunity.',
                'image' => $replacement,
                'sort_order' => 1,
                'status' => 1,
            ])
            ->assertRedirect(route('admin.expert-thoughts.index'));

        $thought->refresh();
        $this->assertSame('Dr. Kavita Rao MD', $thought->name);
        $this->assertSame('brain', $thought->role_icon_key);
        $this->assertNotSame($oldPath, $thought->image_path);
        Storage::disk('public')->assertMissing($oldPath);
        Storage::disk('public')->assertExists($thought->image_path);

        $secondPath = $thought->image_path;
        $this->actingAs($admin, 'admin')
            ->put(route('admin.expert-thoughts.update', $thought), [
                'name' => 'Dr. Kavita Rao MD',
                'role' => 'Senior Nutritionist',
                'role_icon_key' => 'brain',
                'quote' => 'Balanced meals build strong immunity.',
                'remove_current_image' => 1,
                'sort_order' => 1,
                'status' => 1,
            ])
            ->assertRedirect(route('admin.expert-thoughts.index'));

        $thought->refresh();
        $this->assertNull($thought->image_path);
        Storage::disk('public')->assertMissing($secondPath);

        $this->actingAs($admin, 'admin')
            ->delete(route('admin.expert-thoughts.destroy', $thought))
            ->assertRedirect();

        $this->assertDatabaseMissing('expert_thoughts', ['id' => $thought->id]);
    }

    public function test_expert_thoughts_admin_routes_enforce_content_permissions(): void
    {
        $unauthorized = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        $this->actingAs($unauthorized, 'admin')
            ->get(route('admin.expert-thoughts.index'))
            ->assertForbidden();

        $viewer = $this->adminWithPermissions(['view content']);
        $this->actingAs($viewer, 'admin')
            ->get(route('admin.expert-thoughts.index'))
            ->assertOk();
        $this->actingAs($viewer, 'admin')
            ->get(route('admin.expert-thoughts.create'))
            ->assertForbidden();
        $this->actingAs($viewer, 'admin')
            ->post(route('admin.expert-thoughts.store'), [
                'name' => 'Blocked',
                'role' => 'Pediatrician',
                'role_icon_key' => 'shield',
                'quote' => 'Not allowed.',
            ])
            ->assertForbidden();
    }

    private function adminWithPermissions(array $permissions): User
    {
        $role = Role::firstOrCreate(['name' => 'ExpertThought Tester '.implode('-', $permissions), 'guard_name' => 'admin']);
        foreach ($permissions as $perm) {
            Permission::firstOrCreate(['name' => $perm, 'guard_name' => 'admin']);
            $role->givePermissionTo($perm);
        }

        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        $admin->assignRole($role);

        return $admin;
    }
}
