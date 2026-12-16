<?php

namespace Tests\Feature;

use App\Models\PodcastShort;
use App\Models\PodcastShortCategory;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class PodcastShortTest extends TestCase
{
    use RefreshDatabase;

    public function test_broadcast_hides_shorts_section_when_no_active_shorts_exist(): void
    {
        $response = $this->get(route('broadcast'));

        $response->assertOk();
        $response->assertDontSee('nb-shorts-section', false);
        $response->assertDontSee('NUTRI BUDDY SHORTS', false);
    }

    public function test_admin_can_create_new_categories_and_shorts_and_broadcast_renders_them_dynamically(): void
    {
        $admin = $this->adminWithContentPermission();

        $this->actingAs($admin, 'admin')
            ->post(route('admin.podcast-short-categories.store'), [
                'name' => 'Sleep & Routine',
                'icon_key' => 'heart',
                'sort_order' => 1,
                'status' => 1,
            ])
            ->assertRedirect(route('admin.podcast-short-categories.index'));

        $category = PodcastShortCategory::firstOrFail();
        $this->assertSame('sleep-routine', $category->slug);

        $this->actingAs($admin, 'admin')
            ->post(route('admin.podcast-shorts.store'), [
                'title' => 'Bedtime Milk Myth',
                'youtube_url' => 'https://www.youtube.com/shorts/xyz98765432?feature=share',
                'category_ids' => [$category->id],
                'sort_order' => 1,
                'status' => 1,
            ])
            ->assertRedirect(route('admin.podcast-shorts.index'));

        $short = PodcastShort::firstOrFail();
        $this->assertSame('xyz98765432', $short->youtube_id);
        $this->assertTrue($short->categories->contains('id', $category->id));

        $broadcast = $this->get(route('broadcast'));
        $broadcast->assertOk();
        $broadcast->assertSee('nb-shorts-section', false);
        $broadcast->assertSee('Sleep &amp; Routine', false);
        $broadcast->assertSee('data-nb-shorts-filter="sleep-routine"', false);
        $broadcast->assertSee('data-nb-short-categories="all sleep-routine "', false);
        $broadcast->assertSee('https://www.youtube-nocookie.com/embed/xyz98765432?rel=0', false);
        $broadcast->assertSee('nb-short-mobile-link', false);
        $broadcast->assertSee('https://img.youtube.com/vi/xyz98765432/hqdefault.jpg', false);
    }

    public function test_admin_can_update_and_delete_categories_and_shorts(): void
    {
        $admin = $this->adminWithContentPermission();

        $catOne = PodcastShortCategory::create([
            'name' => 'Immunity',
            'slug' => 'immunity',
            'icon_key' => 'shield',
            'status' => true,
        ]);
        $catTwo = PodcastShortCategory::create([
            'name' => 'Food Habits',
            'slug' => 'food-habits',
            'icon_key' => 'bowl',
            'status' => true,
        ]);

        $short = PodcastShort::create([
            'title' => 'Healthy Snacks',
            'youtube_url' => 'https://youtu.be/snk12345678',
            'status' => true,
        ]);
        $short->categories()->sync([$catOne->id]);

        $this->actingAs($admin, 'admin')
            ->put(route('admin.podcast-shorts.update', $short), [
                'title' => 'Healthy Tiffin Snacks',
                'youtube_url' => 'https://www.youtube.com/shorts/snk87654321',
                'category_ids' => [$catTwo->id],
                'sort_order' => 3,
                'status' => 1,
            ])
            ->assertRedirect(route('admin.podcast-shorts.index'));

        $short->refresh();
        $this->assertSame('Healthy Tiffin Snacks', $short->title);
        $this->assertSame([$catTwo->id], $short->categories()->pluck('podcast_short_categories.id')->all());

        $this->actingAs($admin, 'admin')
            ->put(route('admin.podcast-short-categories.update', $catTwo), [
                'name' => 'Smart Food Habits',
                'slug' => 'smart-food-habits',
                'icon_key' => 'bowl',
                'sort_order' => 2,
                'status' => 1,
            ])
            ->assertRedirect(route('admin.podcast-short-categories.index'));

        $catTwo->refresh();
        $this->assertSame('smart-food-habits', $catTwo->slug);

        $this->actingAs($admin, 'admin')
            ->delete(route('admin.podcast-shorts.destroy', $short))
            ->assertRedirect();
        $this->assertDatabaseMissing('podcast_shorts', ['id' => $short->id]);

        $this->actingAs($admin, 'admin')
            ->delete(route('admin.podcast-short-categories.destroy', $catOne))
            ->assertRedirect();
        $this->assertDatabaseMissing('podcast_short_categories', ['id' => $catOne->id]);
    }

    public function test_admin_rejects_invalid_short_youtube_url_and_requires_permission(): void
    {
        $unauthorized = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        $this->actingAs($unauthorized, 'admin')
            ->get(route('admin.podcast-shorts.index'))
            ->assertForbidden();

        $admin = $this->adminWithContentPermission();
        $this->actingAs($admin, 'admin')
            ->post(route('admin.podcast-shorts.store'), [
                'youtube_url' => 'https://example.com/not-youtube',
            ])
            ->assertSessionHasErrors('youtube_url');

        $this->assertDatabaseCount('podcast_shorts', 0);
    }

    public function test_shorts_section_shows_four_shorts_initially_and_toggles_extra_shorts(): void
    {
        foreach (range(1, 4) as $index) {
            PodcastShort::create([
                'title' => "Short {$index}",
                'youtube_url' => "https://www.youtube.com/shorts/shrt123456{$index}",
                'sort_order' => $index,
                'status' => true,
            ]);
        }

        $fourHtml = $this->get(route('broadcast'))->assertOk()->getContent();
        $this->assertSame(4, substr_count($fourHtml, 'data-nb-short-card'));
        $this->assertStringNotContainsString('data-nb-shorts-view-all', $fourHtml);

        PodcastShort::create([
            'title' => 'Short 5',
            'youtube_url' => 'https://www.youtube.com/shorts/shrt1234565',
            'sort_order' => 5,
            'status' => true,
        ]);

        $fiveHtml = $this->get(route('broadcast'))->assertOk()->getContent();
        $this->assertSame(5, substr_count($fiveHtml, 'data-nb-short-card'));
        $this->assertSame(1, preg_match_all('/class="nb-short-card"[^>]*\bhidden\b/', $fiveHtml));
        $this->assertStringContainsString('data-nb-shorts-view-all', $fiveHtml);
        $this->assertStringContainsString('View All Shorts', $fiveHtml);
        $this->assertStringContainsString('data-nb-shorts-slider-controls', $fiveHtml);
        $this->assertStringContainsString('data-nb-shorts-prev', $fiveHtml);
        $this->assertStringContainsString('data-nb-shorts-next', $fiveHtml);

        $js = file_get_contents(public_path('assets/js/pages/broadcast.js'));
        $this->assertNotFalse($js);
        $this->assertStringContainsString('initialLimit: 4', $js);
        $this->assertStringContainsString("expandLabel: 'View All Shorts'", $js);
        $this->assertStringContainsString("collapseLabel: 'View Less'", $js);
        $this->assertStringContainsString('data-nb-shorts-slider-controls', $js);

        $css = str_replace("\r\n", "\n", (string) file_get_contents(public_path('assets/css/broadcast.css')));
        $this->assertStringContainsString(".nb-library-slider-controls,\n.nb-shorts-slider-controls {\n    display: none;\n}", $css);
        $this->assertMatchesRegularExpression('/\.nb-short-video-wrap iframe \{[^}]*width:\s*100% !important;[^}]*height:\s*100% !important;/s', $css);
        $this->assertMatchesRegularExpression('/\.nb-shorts-grid \{[^}]*display:\s*flex;[^}]*scroll-snap-type:\s*x mandatory;/s', $css);
        $this->assertMatchesRegularExpression('/@media \(max-width: 640px\).*?\.nb-shorts-actions \{[^}]*display:\s*none;/s', $css);
        $this->assertMatchesRegularExpression('/@media \(max-width: 640px\).*?\.nb-short-mobile-link \{[^}]*display:\s*block;/s', $css);
    }

    private function adminWithContentPermission(): User
    {
        Permission::firstOrCreate(['name' => 'manage content', 'guard_name' => 'admin']);
        $role = Role::create(['name' => 'Shorts Manager', 'guard_name' => 'admin']);
        $role->givePermissionTo('manage content');
        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        $admin->assignRole($role);

        return $admin;
    }
}
