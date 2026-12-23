<?php

namespace Tests\Feature;

use App\Models\BlogPost;
use App\Models\Category;
use App\Models\Ingredient;
use App\Models\PodcastEpisode;
use App\Models\Product;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Header search covers the whole storefront, not only products. */
class SiteSearchTest extends TestCase
{
    use RefreshDatabase;

    private function makePost(string $title, array $extra = []): BlogPost
    {
        return BlogPost::create(array_merge([
            'title' => $title,
            'slug' => str($title)->slug(),
            'content' => '<p>Body</p>',
            'status' => 'published',
            'published_at' => now()->subDay(),
        ], $extra));
    }

    /** @return array<string, list<string>> */
    private function results(string $q): array
    {
        return collect($this->get(route('search', ['q' => $q]))->assertOk()->viewData('groups'))
            ->map(fn ($items) => $items->pluck('title')->all())->all();
    }

    public function test_one_search_finds_products_blogs_ingredients_and_podcasts(): void
    {
        $category = Category::create(['name' => 'Kids', 'slug' => 'kids', 'is_active' => true]);
        Product::create(['category_id' => $category->id, 'name' => 'Zinc Gummies', 'slug' => 'zinc-gummies', 'sku' => 'Z1', 'base_price' => 500, 'is_active' => true]);
        $this->makePost('Why kids need zinc');
        Ingredient::create(['main_heading' => 'Zinc', 'short_heading' => 'Zn', 'is_active' => true]);
        PodcastEpisode::create(['title' => 'Zinc with Dr Rao', 'youtube_url' => 'https://youtu.be/abcdefghijk', 'status' => true]);

        $results = $this->results('zinc');

        $this->assertSame(['Zinc Gummies'], $results['Products']);
        $this->assertSame(['Why kids need zinc'], $results['Blog & Tips']);
        $this->assertSame(['Zinc'], $results['Ingredients']);
        $this->assertSame(['Zinc with Dr Rao'], $results['Podcast']);
    }

    public function test_static_pages_are_found(): void
    {
        $this->assertContains('Return Policy', $this->results('refund')['Pages']);
        $this->assertContains('Contact Us', $this->results('contact')['Pages']);
    }

    public function test_every_page_link_in_the_index_opens(): void
    {
        foreach (['nutribuddy', 'policy', 'diet', 'parents', 'products', 'terms', 'contact', 'expert'] as $q) {
            foreach ($this->get(route('search', ['q' => $q]))->viewData('groups')['Pages'] ?? [] as $page) {
                $this->get($page['url'])->assertOk();
            }
        }
    }

    public function test_hidden_content_is_never_returned(): void
    {
        $this->makePost('Secret zebra draft', ['status' => 'draft']);
        $this->makePost('Zebra tomorrow', ['published_at' => now()->addDay()]);
        Ingredient::create(['main_heading' => 'Zebra root', 'short_heading' => 'Z', 'is_active' => false]);
        PodcastEpisode::create(['title' => 'Zebra talk', 'youtube_url' => 'https://youtu.be/abcdefghijk', 'status' => false]);

        $this->assertSame([], $this->results('zebra'));
    }

    public function test_html_markup_in_a_blog_does_not_match_and_all_words_are_needed(): void
    {
        $this->makePost('Lunch ideas', ['content' => '<p class="qwerty">Paneer wrap</p>']);

        $this->assertSame([], $this->results('qwerty'));
        $this->assertSame(['Lunch ideas'], $this->results('paneer lunch')['Blog & Tips']);
        $this->assertSame([], $this->results('paneer spaceship'));
    }

    public function test_empty_odd_and_unsafe_queries_are_handled(): void
    {
        $this->get('/search')->assertOk()->assertSee('Search NutriBuddy');
        $this->get('/search?q[]=x')->assertOk();
        $this->assertSame([], $this->results('%%'));
        $this->get(route('search', ['q' => '<script>alert(1)</script>']))->assertOk()
            ->assertSee('No results')->assertDontSee('<script>alert(1)</script>', false);
    }
}
