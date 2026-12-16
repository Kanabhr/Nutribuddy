<?php

namespace Tests\Feature;

use App\Models\PodcastEpisode;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class PodcastEpisodeTest extends TestCase
{
    use RefreshDatabase;

    public function test_youtube_accessor_supports_all_requested_url_formats(): void
    {
        $urls = [
            'https://www.youtube.com/watch?v=abc12345678&feature=share',
            'https://youtu.be/abc12345678?t=12',
            'https://www.youtube.com/embed/abc12345678?rel=0',
            'https://www.youtube.com/shorts/abc12345678?feature=share',
            'https://www.youtube.com/live/abc12345678?si=token',
        ];

        foreach ($urls as $url) {
            $episode = new PodcastEpisode(['youtube_url' => $url]);

            $this->assertSame('abc12345678', $episode->youtube_id);
            $this->assertSame('https://www.youtube-nocookie.com/embed/abc12345678', $episode->embed_url);
        }

        $invalid = new PodcastEpisode(['youtube_url' => 'https://example.com/video/abc12345678']);
        $this->assertNull($invalid->youtube_id);
        $this->assertNull($invalid->embed_url);
    }

    public function test_broadcast_hides_empty_and_inactive_episodes_and_renders_optional_fields(): void
    {
        $this->get(route('broadcast'))->assertOk()->assertDontSee('nb-episode-section', false);

        $episode = PodcastEpisode::create([
            'youtube_url' => 'https://youtu.be/abc12345678',
            'status' => true,
        ]);

        $response = $this->get(route('broadcast'));
        $response->assertSee('nb-episode-section', false);
        $response->assertSee('https://www.youtube-nocookie.com/embed/abc12345678', false);
        $response->assertSee('nb-episode-mobile-link', false);
        $response->assertSee('nb-library-mobile-link', false);
        $response->assertSee('https://img.youtube.com/vi/abc12345678/hqdefault.jpg', false);
        $response->assertDontSee('nb-episode-title', false);
        $response->assertDontSee('nb-episode-avatar', false);
        $response->assertDontSee('nb-episode-host-icon', false);

        $episode->update(['status' => false]);
        $this->get(route('broadcast'))->assertDontSee('nb-episode-section', false);
    }

    public function test_admin_can_create_update_remove_image_and_delete_episode(): void
    {
        Storage::fake('public');
        $admin = $this->adminWithContentPermission();

        $image = UploadedFile::fake()->image('expert-one.jpg');
        $create = $this->actingAs($admin, 'admin')->post(route('admin.podcasts.store'), [
            'youtube_url' => 'https://www.youtube.com/watch?v=abc12345678',
            'tags' => 'Child Health, Immunity',
            'title' => 'Episode title',
            'description' => 'Episode description',
            'expert_name' => 'Expert Name',
            'expert_designation' => 'Pediatrician',
            'expert_image' => $image,
            'host_label' => 'Presented by',
            'host_name' => 'Host Name',
            'sort_order' => 2,
            'status' => 1,
        ]);

        $create->assertRedirect(route('admin.podcasts.index'));
        $episode = PodcastEpisode::firstOrFail();
        Storage::disk('public')->assertExists($episode->expert_image);
        $oldImage = $episode->expert_image;

        $replacement = UploadedFile::fake()->image('expert-two.png');
        $this->actingAs($admin, 'admin')->put(route('admin.podcasts.update', $episode), [
            'youtube_url' => 'https://youtu.be/abc12345678',
            'expert_image' => $replacement,
            'status' => 1,
        ])->assertRedirect(route('admin.podcasts.index'));

        $episode->refresh();
        $this->assertNotSame($oldImage, $episode->expert_image);
        Storage::disk('public')->assertMissing($oldImage);
        Storage::disk('public')->assertExists($episode->expert_image);

        $replacementImage = $episode->expert_image;
        $this->actingAs($admin, 'admin')->put(route('admin.podcasts.update', $episode), [
            'remove_current_image' => 1,
            'status' => 1,
        ])->assertRedirect(route('admin.podcasts.index'));

        $episode->refresh();
        $this->assertNull($episode->expert_image);
        Storage::disk('public')->assertMissing($replacementImage);

        $this->actingAs($admin, 'admin')->delete(route('admin.podcasts.destroy', $episode))
            ->assertRedirect();
        $this->assertDatabaseMissing('podcast_episodes', ['id' => $episode->id]);
    }

    public function test_admin_rejects_a_non_youtube_url(): void
    {
        $admin = $this->adminWithContentPermission();

        $response = $this->actingAs($admin, 'admin')->post(route('admin.podcasts.store'), [
            'youtube_url' => 'https://example.com/video/abc12345678',
        ]);

        $response->assertSessionHasErrors('youtube_url');
        $this->assertDatabaseCount('podcast_episodes', 0);
    }

    public function test_podcast_library_shows_three_episodes_initially_and_toggles_extra_episodes(): void
    {
        foreach (range(1, 3) as $index) {
            PodcastEpisode::create([
                'youtube_url' => "https://youtu.be/abc1234567{$index}",
                'title' => "Episode {$index}",
                'sort_order' => $index,
                'status' => true,
            ]);
        }

        $threeHtml = $this->get(route('broadcast'))->assertOk()->getContent();
        $this->assertSame(3, substr_count($threeHtml, 'data-nb-library-card'));
        $this->assertStringNotContainsString('data-nb-library-view-all', $threeHtml);

        PodcastEpisode::create([
            'youtube_url' => 'https://youtu.be/abc12345674',
            'title' => 'Episode 4',
            'sort_order' => 4,
            'status' => true,
        ]);

        $fourHtml = $this->get(route('broadcast'))->assertOk()->getContent();
        $this->assertSame(4, substr_count($fourHtml, 'data-nb-library-card'));
        $this->assertSame(1, preg_match_all('/class="nb-library-card"[^>]*\bhidden\b/', $fourHtml));
        $this->assertStringContainsString('data-nb-library-view-all', $fourHtml);
        $this->assertStringContainsString('View All Episodes', $fourHtml);
        $this->assertStringContainsString('data-nb-library-slider-controls', $fourHtml);
        $this->assertStringContainsString('data-nb-library-prev', $fourHtml);
        $this->assertStringContainsString('data-nb-library-next', $fourHtml);

        $js = file_get_contents(public_path('assets/js/pages/broadcast.js'));
        $this->assertNotFalse($js);
        $this->assertStringContainsString('initialLimit: 3', $js);
        $this->assertStringContainsString("collapseLabel = 'View Less'", $js);
        $this->assertStringContainsString('data-nb-library-slider-controls', $js);

        $css = str_replace("\r\n", "\n", (string) file_get_contents(public_path('assets/css/broadcast.css')));
        $this->assertStringContainsString(".nb-library-slider-controls,\n.nb-shorts-slider-controls {\n    display: none;\n}", $css);
        $this->assertStringContainsString('scroll-snap-type: x mandatory;', $css);
        $this->assertStringContainsString('width: 100% !important;', $css);
        $this->assertMatchesRegularExpression('/@media \(max-width: 640px\).*?\.nb-library-actions \{[^}]*display:\s*none;/s', $css);
        $this->assertMatchesRegularExpression('/@media \(max-width: 640px\).*?\.nb-episode-mobile-link \{[^}]*display:\s*block;/s', $css);
        $this->assertMatchesRegularExpression('/@media \(max-width: 640px\).*?\.nb-library-mobile-link \{[^}]*display:\s*block;/s', $css);
    }

    private function adminWithContentPermission(): User
    {
        Permission::create(['name' => 'manage content', 'guard_name' => 'admin']);
        $role = Role::create(['name' => 'Podcast Manager', 'guard_name' => 'admin']);
        $role->givePermissionTo('manage content');
        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        $admin->assignRole($role);

        return $admin;
    }
}
