<?php

namespace Tests\Feature;

use App\Models\ExpertThought;
use App\Models\PodcastEpisode;
use App\Models\PodcastShort;
use App\Models\PodcastShortCategory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class BroadcastPageTest extends TestCase
{
    use RefreshDatabase;

    public function test_broadcast_page_does_not_render_mojibake_in_static_copy(): void
    {
        $response = $this->get(route('broadcast'));

        $response->assertOk();
        $this->assertStringContainsString('https://www.youtube-nocookie.com', (string) $response->headers->get('Content-Security-Policy'));
        $response->assertSee('Podcast - NutriBuddy', false);
        $response->assertSee("We'll try to cover it in our next podcast.", false);
        $response->assertSee('1-3 Years', false);

        foreach (['â€™', 'â€“', 'â€œ', 'â€', 'Ã¢', '�'] as $artifact) {
            $this->assertStringNotContainsString($artifact, $response->getContent());
        }
    }

    public function test_broadcast_page_renders_only_the_first_home_banner(): void
    {
        PodcastEpisode::create([
            'youtube_url' => 'https://www.youtube.com/watch?v=2N7gqene98I',
            'tags' => 'Child Health, Immunity',
            'title' => 'Is Your Child Really a Picky Eater?',
            'description' => 'Understand why kids refuse certain foods and what actually works to build better food habits.',
            'expert_name' => 'Dr. Seema Jani',
            'expert_designation' => 'Pediatrician',
            'host_label' => 'Hosted by',
            'host_name' => 'Khushali Dodiya',
            'status' => true,
        ]);
        PodcastEpisode::create([
            'youtube_url' => 'https://www.youtube.com/watch?v=H326D6aLYTQ',
            'tags' => 'Nutrition',
            'title' => 'The Perfect Plate Pressure: Is It Helping or Hurting?',
            'expert_name' => 'Dr. Ankita Kothari',
            'expert_designation' => 'Dietitian & Child Nutrition Expert',
            'host_label' => 'Posted by',
            'host_name' => 'Khushali Dodiya',
            'sort_order' => 1,
            'status' => true,
        ]);

        $immunityCategory = PodcastShortCategory::create([
            'name' => 'Immunity',
            'slug' => 'immunity',
            'icon_key' => 'shield',
            'sort_order' => 1,
            'status' => true,
        ]);
        $brainCategory = PodcastShortCategory::create([
            'name' => 'Brain & Learning',
            'slug' => 'brain-learning',
            'icon_key' => 'brain',
            'sort_order' => 2,
            'status' => true,
        ]);

        $shortOne = PodcastShort::create([
            'title' => 'Decoding Packaged Food Labels',
            'youtube_url' => 'https://www.youtube.com/shorts/short000001',
            'sort_order' => 1,
            'status' => true,
        ]);
        $shortOne->categories()->sync([$immunityCategory->id]);

        $shortTwo = PodcastShort::create([
            'title' => 'Are You Making Your Child Overeat?',
            'youtube_url' => 'https://youtu.be/short000002',
            'sort_order' => 2,
            'status' => true,
        ]);
        $shortTwo->categories()->sync([$brainCategory->id]);

        ExpertThought::create([
            'name' => 'Dr. Seema Jani',
            'role' => 'Pediatrician',
            'role_icon_key' => 'shield',
            'quote' => 'A healthy routine often supports a child more than quick fixes.',
            'sort_order' => 1,
            'status' => true,
        ]);
        ExpertThought::create([
            'name' => 'Dr. Ankita Kothari',
            'role' => 'Pediatric Nutritionist',
            'role_icon_key' => 'apple',
            'quote' => 'Nutrition is not about perfection. It is about consistency and balance.',
            'sort_order' => 2,
            'status' => true,
        ]);
        ExpertThought::create([
            'name' => 'Seema Jani',
            'role' => 'Child Development Expert',
            'role_icon_key' => 'sprout',
            'quote' => 'Children grow best when care, patience and habits work together.',
            'sort_order' => 3,
            'status' => true,
        ]);

        $response = $this->get(route('broadcast'));
        $html = $response->getContent();

        $response->assertOk();
        $response->assertSee('THE NUTRI BUDDY PODCAST', false);
        $response->assertSee('Expert Conversations', false);
        $response->assertSee('Healthier Kids', false);
        $response->assertSee('Watch Latest Episode', false);
        $response->assertSee('Explore All Episodes', false);
        $response->assertSee('img/podcast.png', false);
        $response->assertDontSee('img/02.png', false);
        $response->assertSee('broadcast-hero', false);
        $response->assertSee('.broadcast-hero .benefit-card', false);
        $response->assertSee('broadcast-hero-trust-bar', false);
        $response->assertSee('Sleep &amp; Daily Routine', false);
        $response->assertDontSee('Big Dreams Begin', false);
        $response->assertDontSee('Grandma Kadha', false);
        $response->assertDontSee('Daily Multivitamin', false);
        $response->assertDontSee('broadcast-video-card', false);
        $response->assertSee('nb-episode-section', false);
        $response->assertSee('FEATURED CONVERSATION', false);
        $response->assertSee('Latest <span class="nb-episode-heading-accent">Episode</span>', false);
        $response->assertSee('Is Your Child Really a Picky Eater?', false);
        $response->assertSee('Dr. Seema Jani', false);
        $response->assertSee('Khushali Dodiya', false);
        $response->assertSee('https://www.youtube-nocookie.com/embed/H326D6aLYTQ', false);
        $response->assertSee('https://www.youtube-nocookie.com/embed/2N7gqene98I', false);
        $this->assertSame(5, substr_count($html, '<iframe'));
        $response->assertSee('assets/js/pages/broadcast.js', false);
        $response->assertSee('nb-topics-section', false);
        $response->assertSee('PODCAST TOPICS', false);
        $response->assertSee('Topics We <span class="nb-topics-heading-accent">Cover</span>', false);
        $response->assertSee('Seasonal Care', false);
        $response->assertSee('Parenting', false);
        $response->assertSee('If You Want Us to Discuss or Ask Any Question with an Expert,', false);
        $response->assertSee('Let Us Know!', false);
        $response->assertSee('data-nb-podcast-question-form', false);
        $response->assertSee('nb-library-section', false);
        $response->assertSee('PODCAST LIBRARY', false);
        $response->assertSee('Conversations <span class="nb-library-heading-accent">Worth Your Time</span>', false);
        $response->assertSee('The Perfect Plate Pressure: Is It Helping or Hurting?', false);
        $response->assertSee('The Perfect Plate Pressure: Is It Helping or Hurting?', false);
        $response->assertSee('Dr. Ankita Kothari', false);
        $response->assertDontSee('data-nb-library-view-all', false);
        $response->assertSee('nb-shorts-section', false);
        $response->assertSee('NUTRI BUDDY SHORTS', false);
        $response->assertSee('Quick Answers to Everyday <span class="nb-shorts-heading-accent">Parenting Questions</span>', false);
        $response->assertSee('data-nb-shorts-filter="immunity"', false);
        $response->assertSee('data-nb-shorts-filter="brain-learning"', false);
        $response->assertSee('https://www.youtube-nocookie.com/embed/short000001', false);
        $response->assertSee('https://www.youtube-nocookie.com/embed/short000002', false);
        $response->assertDontSee('nb-short-caption', false);
        $response->assertDontSee('View All Shorts', false);
        $response->assertSee('nb-experts-section', false);
        $response->assertSee('EXPERT THOUGHTS', false);
        $response->assertSee('A Few Thoughtful Words <span class="nb-experts-heading-accent">From Our Experts</span>', false);
        $response->assertSee('Pediatric Nutritionist', false);
        $response->assertSee('Child Development Expert', false);
        $response->assertSee('consistency and balance.', false);
        $response->assertSee('nb-guest-section', false);
        $response->assertSee('Be a Guest on the', false);
        $response->assertSee('Nutri Buddy Podcast', false);
        $response->assertSee('Share Your', false);
        $response->assertSee('Reach', false);
        $response->assertSee('Create', false);
        $response->assertSee('data-nb-guest-form', false);
        $response->assertSee('Apply to Be a Guest', false);
    }

    public function test_product_promo_banner_contains_image_and_links_to_broadcast_and_diet_chart(): void
    {
        $productView = file_get_contents(resource_path('views/frontend/storefront/products/show.blade.php'));
        $productCss = file_get_contents(public_path('assets/css/product.css'));

        $this->assertStringContainsString('class="pdp-promo-banner-img"', $productView);
        $this->assertStringContainsString('class="pdp-promo-banner-media"', $productView);
        $this->assertStringContainsString("route('broadcast')", $productView);
        $this->assertStringContainsString("route('diet_chart')", $productView);
        $this->assertStringContainsString('>Podcast</a>', $productView);
        $this->assertMatchesRegularExpression(
            '/\.pdp-promo-banner-wrap \{[^}]*max-width: 1248px;/s',
            $productCss
        );
        $this->assertMatchesRegularExpression(
            '/\.pdp-promo-banner-media \{[^}]*max-height: 480px;[^}]*aspect-ratio: 2\.6 \/ 1;/s',
            $productCss
        );
        $this->assertMatchesRegularExpression(
            '/\.pdp-promo-banner-img \{[^}]*object-fit: cover;/s',
            $productCss
        );
        $this->assertStringContainsString('linear-gradient(110deg, #ff428e, #8a3df0)', $productCss);
        $this->assertStringContainsString('background: #64289b;', $productCss);
    }

    public function test_navbar_contains_podcast_link_for_desktop_and_mobile(): void
    {
        $headerView = file_get_contents(resource_path('views/partials/header.blade.php'));

        $this->assertIsString($headerView);
        $this->assertSame(2, substr_count($headerView, '<a href="{{ route(\'broadcast\') }}">Podcast</a>'));
    }
}
