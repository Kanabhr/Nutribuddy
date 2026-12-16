<?php

namespace Tests\Feature;

use App\Models\BlogPost;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class BlogAuthorProfileTest extends TestCase
{
    use RefreshDatabase;

    private function contentAdmin(): User
    {
        $this->app[PermissionRegistrar::class]->forgetCachedPermissions();
        $viewPerm = Permission::findOrCreate('view content', 'admin');
        $managePerm = Permission::findOrCreate('manage content', 'admin');

        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        $admin->givePermissionTo([$viewPerm, $managePerm]);

        return $admin;
    }

    public function test_admin_can_add_update_and_remove_blog_author_bio_and_profile_picture(): void
    {
        Storage::fake('public');
        $admin = $this->contentAdmin();

        $this->actingAs($admin, 'admin')
            ->post(route('admin.ecommerce.blog-posts.store'), [
                'title' => 'Kids Micronutrient Guide',
                'author_name' => 'Dr. Meera Iyer',
                'author_bio' => 'Board-certified pediatric nutritionist with 12 years in child immunity.',
                'author_image' => UploadedFile::fake()->image('meera.jpg', 200, 200),
                'content' => '<p>Comprehensive child nutrition guide.</p>',
                'status' => 'published',
            ])
            ->assertRedirect(route('admin.ecommerce.blog-posts.index'));

        $post = BlogPost::where('title', 'Kids Micronutrient Guide')->firstOrFail();
        $this->assertSame('Dr. Meera Iyer', $post->author_name);
        $this->assertSame('Board-certified pediatric nutritionist with 12 years in child immunity.', $post->author_bio);
        $this->assertNotEmpty($post->author_image);
        Storage::disk('public')->assertExists($post->author_image);

        // Frontend blog page displays author bio & image.
        $this->get(route('blog.show', $post->slug))
            ->assertOk()
            ->assertSee('Dr. Meera Iyer')
            ->assertSee('Board-certified pediatric nutritionist with 12 years in child immunity.')
            ->assertSee($post->author_image);

        // Removing existing author photo cleans it up from storage.
        $oldImage = $post->author_image;
        $this->actingAs($admin, 'admin')
            ->put(route('admin.ecommerce.blog-posts.update', $post), [
                'title' => 'Kids Micronutrient Guide',
                'author_name' => 'Dr. Meera Iyer',
                'author_bio' => 'Updated nutritionist bio.',
                'remove_author_image' => '1',
                'content' => '<p>Comprehensive child nutrition guide.</p>',
                'status' => 'published',
            ])
            ->assertRedirect();

        $post->refresh();
        $this->assertNull($post->author_image);
        $this->assertSame('Updated nutritionist bio.', $post->author_bio);
        Storage::disk('public')->assertMissing($oldImage);
    }

    public function test_blog_listing_and_detail_do_not_render_reviews_or_faq(): void
    {
        $post = BlogPost::create([
            'title' => 'Healthy Snack Ideas',
            'slug' => 'healthy-snack-ideas',
            'content' => '<p>Simple snack ideas for children.</p>',
            'status' => 'published',
        ]);

        $this->get(route('blog'))
            ->assertOk()
            ->assertDontSee('testi-section', false)
            ->assertDontSee('faq-section', false);

        $this->get(route('blog.show', $post->slug))
            ->assertOk()
            ->assertDontSee('testi-section', false)
            ->assertDontSee('faq-section', false);
    }
}
