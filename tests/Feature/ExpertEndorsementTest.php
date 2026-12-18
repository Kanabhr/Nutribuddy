<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\ExpertEndorsement;
use App\Models\Product;
use App\Models\Setting;
use App\Models\User;
use App\Support\ExpertEndorsementConfig;
use Database\Seeders\ExpertEndorsementSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class ExpertEndorsementTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->app[PermissionRegistrar::class]->forgetCachedPermissions();
    }

    public function test_admin_pediatricians_say_routes_enforce_permissions_and_appear_in_sidebar(): void
    {
        $unauthorized = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        $this->actingAs($unauthorized, 'admin')
            ->get(route('admin.expert-endorsements.index'))
            ->assertForbidden();

        $viewer = $this->adminWithPermissions(['view content']);
        $page = $this->actingAs($viewer, 'admin')
            ->get(route('admin.expert-endorsements.index'))
            ->assertOk();

        $page->assertSee('Pediatricians Say');
        $page->assertSee(route('admin.expert-endorsements.index'), false);

        $this->actingAs($viewer, 'admin')
            ->get(route('admin.expert-endorsements.create'))
            ->assertForbidden();

        $this->actingAs($viewer, 'admin')
            ->post(route('admin.expert-endorsements.store'), [
                'name' => 'Dr. Unauthorized',
                'quote' => 'Blocked write test.',
            ])
            ->assertForbidden();

        $this->actingAs($viewer, 'admin')
            ->put(route('admin.expert-endorsements.settings.update'), [
                'eyebrow' => 'Blocked',
            ])
            ->assertForbidden();
    }

    public function test_admin_can_manage_endorsements_settings_and_render_dynamically_on_pdp(): void
    {
        Storage::fake('public');

        $category = Category::factory()->create(['is_active' => true]);
        $product = Product::factory()->create([
            'category_id' => $category->id,
            'name' => 'Brain Booster Gummies',
            'slug' => 'brain-booster-gummies',
            'is_active' => true,
            'base_price' => 649.00,
        ]);
        $otherProduct = Product::factory()->create([
            'category_id' => $category->id,
            'name' => 'Immunity Gummies',
            'slug' => 'immunity-gummies',
            'is_active' => true,
            'base_price' => 599.00,
        ]);

        $admin = $this->adminWithPermissions(['view content', 'manage content']);

        // Update section header + metric stats dynamically.
        $this->actingAs($admin, 'admin')
            ->put(route('admin.expert-endorsements.settings.update'), [
                'eyebrow' => 'CLINICAL VOICE',
                'title' => 'Trusted By <span class="acc">Doctors</span>',
                'subtitle' => 'Recommended daily by pediatric specialists across India.',
                'stats' => [
                    ['value' => '75+', 'label' => 'Doctors', 'color' => 'var(--pk)'],
                    ['value' => '4 Yrs', 'label' => 'Clinical R&D', 'color' => 'var(--ye)'],
                    ['value' => '25K+', 'label' => 'Families', 'color' => 'var(--mn)'],
                ],
            ])
            ->assertRedirect(route('admin.expert-endorsements.index'));

        // Create global endorsement with YouTube URL.
        $this->actingAs($admin, 'admin')
            ->post(route('admin.expert-endorsements.store'), [
                'product_id' => '',
                'name' => 'Dr. Global Pediatrician',
                'credentials' => 'MD Pediatrics · Mumbai',
                'quote' => 'Clean formula suitable for daily nutrition.',
                'video_label' => 'Watch Dr. Global Pediatrician',
                'video_url' => 'https://www.youtube.com/watch?v=dQw4w9WgXcQ',
                'sort_order' => 2,
                'is_active' => '1',
            ])
            ->assertRedirect(route('admin.expert-endorsements.index'));

        // Create product-specific endorsement with uploaded video file.
        $videoFile = UploadedFile::fake()->create('doctor-clip.mp4', 100, 'video/mp4');
        $this->actingAs($admin, 'admin')
            ->post(route('admin.expert-endorsements.store'), [
                'product_id' => $product->id,
                'name' => 'Dr. Product Specialist',
                'credentials' => 'MBBS, DCH · Bangalore',
                'quote' => 'Specifically great for Brain Booster Gummies.',
                'video_label' => 'Dr. Product Specialist — 2 min review',
                'video_file' => $videoFile,
                'sort_order' => 1,
                'is_active' => '1',
            ])
            ->assertRedirect(route('admin.expert-endorsements.index'));

        // Inactive endorsement should not appear on storefront PDP.
        ExpertEndorsement::create([
            'product_id' => $product->id,
            'name' => 'Dr. Hidden Inactive',
            'quote' => 'Should stay hidden.',
            'sort_order' => 3,
            'is_active' => false,
        ]);

        $productSpecific = ExpertEndorsement::where('name', 'Dr. Product Specialist')->firstOrFail();
        Storage::disk('public')->assertExists($productSpecific->video_url);

        // Product page renders settings, stats, product-specific endorsement first, and uploaded video src.
        $pdp = $this->get(route('product.show', $product->slug))->assertOk();
        $pdp->assertSee('CLINICAL VOICE');
        $pdp->assertSee('Trusted By <span class="acc">Doctors</span>', false);
        $pdp->assertSee('Recommended daily by pediatric specialists across India.');
        $pdp->assertSee('75+');
        $pdp->assertSee('25K+');
        $pdp->assertSeeInOrder(['Dr. Product Specialist', 'Dr. Global Pediatrician']);
        $pdp->assertSee('data-doc-video-type="video"', false);
        $pdp->assertSee(route('storage.public', ['path' => $productSpecific->video_url]), false);
        $pdp->assertDontSee('Dr. Hidden Inactive');

        // Other product only sees global endorsement + its YouTube embed URL.
        $otherPdp = $this->get(route('product.show', $otherProduct->slug))->assertOk();
        $otherPdp->assertSee('Dr. Global Pediatrician');
        $otherPdp->assertSee('data-doc-video-type="youtube"', false);
        $otherPdp->assertSee('https://www.youtube-nocookie.com/embed/dQw4w9WgXcQ?autoplay=1&rel=0');
        $otherPdp->assertDontSee('Dr. Product Specialist');

        // Edit and update endorsement.
        $this->actingAs($admin, 'admin')
            ->get(route('admin.expert-endorsements.edit', $productSpecific))
            ->assertOk()
            ->assertSee('Dr. Product Specialist');

        $this->actingAs($admin, 'admin')
            ->put(route('admin.expert-endorsements.update', $productSpecific), [
                'product_id' => $product->id,
                'name' => 'Dr. Product Specialist Updated',
                'credentials' => 'MBBS, DCH · Bangalore',
                'quote' => 'Updated quote for Brain Booster Gummies.',
                'video_label' => 'Dr. Product Specialist — 2 min review',
                'sort_order' => 1,
                'is_active' => '1',
            ])
            ->assertRedirect(route('admin.expert-endorsements.index'));

        $this->assertDatabaseHas('expert_endorsements', [
            'id' => $productSpecific->id,
            'name' => 'Dr. Product Specialist Updated',
        ]);

        // Delete product-specific endorsement and verify uploaded video cleanup.
        $storedPath = $productSpecific->video_url;
        $this->actingAs($admin, 'admin')
            ->delete(route('admin.expert-endorsements.destroy', $productSpecific))
            ->assertRedirect();

        $this->assertDatabaseMissing('expert_endorsements', ['id' => $productSpecific->id]);
        Storage::disk('public')->assertMissing($storedPath);
    }

    public function test_expert_endorsement_seeder_populates_defaults_and_renders_on_product_page(): void
    {
        $category = Category::factory()->create(['is_active' => true]);
        $product = Product::factory()->create([
            'category_id' => $category->id,
            'name' => 'Kid Gummies',
            'slug' => 'kid-gummies',
            'is_active' => true,
            'base_price' => 499.00,
        ]);

        $this->seed(ExpertEndorsementSeeder::class);
        $this->seed(ExpertEndorsementSeeder::class);

        $this->assertSame(3, ExpertEndorsement::count());
        $this->assertCount(3, Setting::getJson(ExpertEndorsementConfig::SETTING_STATS, []));

        $response = $this->get(route('product.show', $product->slug))->assertOk();
        $response->assertSee('Expert Endorsement');
        $response->assertSee('Dr. Anita Nair');
        $response->assertSee('Dr. Rajesh Kapoor');
        $response->assertSee('Dt. Meena Iyer');
        $response->assertSee('50+');
        $response->assertSee('3 Yrs');
        $response->assertSee('10K+');
    }

    private function adminWithPermissions(array $permissions): User
    {
        $role = Role::firstOrCreate([
            'name' => 'Endorsement Tester '.implode('-', $permissions),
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
