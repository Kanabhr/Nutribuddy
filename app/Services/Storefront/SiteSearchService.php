<?php

namespace App\Services\Storefront;

use App\Models\BlogPost;
use App\Models\ExpertThought;
use App\Models\Ingredient;
use App\Models\PodcastEpisode;
use App\Models\PodcastShort;
use App\Models\Product;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * Whole-site storefront search. Only content a visitor can already open is searched, and every
 * word of the query must match the same item.
 */
class SiteSearchService
{
    private const PER_GROUP = 12;

    public function __construct(private readonly ProductSearchService $products) {}

    /** @return array{groups: array<string, Collection>, total: int, productTotal: int} */
    public function search(string $query): array
    {
        $terms = $this->products->terms($query);
        if ($terms === []) {
            return ['groups' => [], 'total' => 0, 'productTotal' => 0];
        }

        $productQuery = $this->products->apply(Product::query()->where('is_active', true), $query);
        $productTotal = (clone $productQuery)->count();

        $groups = array_filter([
            'Products' => $productQuery->latest('id')->take(self::PER_GROUP)->get()
                ->map(fn (Product $p) => $this->item($p->name, $p->short_description, route('product.show', $p->slug))),
            'Pages' => $this->pages($terms),
            'Blog & Tips' => $this->blogPosts($terms),
            'Ingredients' => $this->ingredients($terms),
            'Podcast' => $this->podcast($terms),
            'FAQs' => $this->faqs($terms),
        ], fn (Collection $items) => $items->isNotEmpty());

        return [
            'groups' => $groups,
            'total' => collect($groups)->sum(fn (Collection $items) => $items->count()),
            'productTotal' => $productTotal,
        ];
    }

    /**
     * These pages are plain Blade files, so they are listed here with the words people look for.
     * Add a line when a new public page is created.
     */
    private function pages(array $terms): Collection
    {
        return collect([
            ['Home', 'home', 'NutriBuddy kids nutrition and wellness.', 'homepage gummies'],
            ['About Us', 'about', 'Our story, mission and team.', 'company brand who we are'],
            ['Products', 'product', 'All NutriBuddy products and combos.', 'shop buy gummies store price'],
            ['Personalized Diet Chart', 'diet_chart', 'Diet plans made for your child.', 'subscription plan plus pro premium nutritionist meal food'],
            ['Testimonials', 'testimonials', 'What parents say about NutriBuddy.', 'reviews feedback parents'],
            ['Ingredients', 'ingredients', 'What goes into our products.', 'vitamins minerals herbs natural'],
            ['Podcast', 'broadcast', 'Expert talks on child nutrition.', 'episodes videos doctor broadcast'],
            ['Blog & Tips', 'blog', 'Nutrition advice for parents.', 'articles recipes'],
            ['Contact Us', 'contact', 'Get in touch with our team.', 'support help phone email address'],
            ['Return Policy', 'return-policy', 'Returns, refunds and cancellations.', 'refund exchange cancel replacement'],
            ['Privacy Policy', 'privacy', 'How we handle your data.', 'data security'],
            ['Terms & Conditions', 'terms', 'Terms for using NutriBuddy.', 'legal'],
            ['Cookie Policy', 'cookies', 'How we use cookies.', 'tracking'],
        ])
            ->filter(fn (array $page) => $this->matches($terms, $page[0].' '.$page[2].' '.$page[3]))
            ->map(fn (array $page) => $this->item($page[0], $page[2], route($page[1])))
            ->values();
    }

    private function blogPosts(array $terms): Collection
    {
        $query = BlogPost::query()
            ->with('category:id,name')
            ->where('status', 'published')
            ->whereNotNull('published_at')
            ->where('published_at', '<=', now());

        // The body is HTML, so SQL narrows the list and matches() drops hits that are only in the markup.
        return $this->like($query, $terms, ['title', 'short_description', 'content', 'tags'], 'category', 'name')
            ->latest('published_at')
            ->take(self::PER_GROUP * 5)
            ->get()
            ->filter(fn (BlogPost $post) => $this->matches($terms, implode(' ', [
                $post->title, $post->short_description, $post->content, $post->tags, $post->category?->name,
            ])))
            ->take(self::PER_GROUP)
            ->map(fn (BlogPost $post) => $this->item($post->title, $post->excerpt, route('blog.show', $post->slug ?: $post->id)))
            ->values();
    }

    private function ingredients(array $terms): Collection
    {
        $query = Ingredient::query()->where('is_active', true);

        return $this->like($query, $terms, ['main_heading', 'short_heading', 'description'])
            ->orderBy('sort_order')
            ->take(self::PER_GROUP)
            ->get()
            ->map(fn (Ingredient $i) => $this->item($i->main_heading ?: $i->short_heading, $i->description, route('ingredients')));
    }

    private function podcast(array $terms): Collection
    {
        $url = route('broadcast');

        return collect()
            ->concat($this->like(PodcastEpisode::active(), $terms, ['title', 'description', 'tags', 'expert_name', 'expert_designation'])
                ->orderBy('sort_order')->take(self::PER_GROUP)->get()
                ->map(fn (PodcastEpisode $e) => $this->item($e->title, $e->description, $url.'#nbLibraryHeading')))
            ->concat($this->like(PodcastShort::active(), $terms, ['title'])
                ->orderBy('sort_order')->take(self::PER_GROUP)->get()
                ->map(fn (PodcastShort $s) => $this->item($s->title, 'Short video', $url.'#nbShortsHeading')))
            ->concat($this->like(ExpertThought::active(), $terms, ['name', 'role', 'quote'])
                ->orderBy('sort_order')->take(self::PER_GROUP)->get()
                ->map(fn (ExpertThought $t) => $this->item($t->name, $t->quote, $url.'#nbExpertsHeading')))
            ->take(self::PER_GROUP);
    }

    private function faqs(array $terms): Collection
    {
        $faqs = trans('faq.default_items');

        return collect(is_array($faqs) ? $faqs : [])
            ->filter(fn (array $faq) => $this->matches($terms, ($faq['question'] ?? '').' '.($faq['answer'] ?? '')))
            ->map(fn (array $faq) => $this->item($faq['question'] ?? '', $faq['answer'] ?? '', route('contact').'#faqs'))
            ->values();
    }

    /** @param list<string> $columns */
    private function like(Builder $query, array $terms, array $columns, ?string $relation = null, ?string $relationColumn = null): Builder
    {
        foreach ($terms as $term) {
            $like = '%'.addcslashes($term, '\\%_').'%';
            $query->where(function (Builder $q) use ($columns, $like, $relation, $relationColumn): void {
                foreach ($columns as $column) {
                    $q->orWhere($column, 'like', $like);
                }
                if ($relation !== null) {
                    $q->orWhereHas($relation, fn (Builder $r) => $r->where($relationColumn, 'like', $like));
                }
            });
        }

        return $query;
    }

    private function matches(array $terms, string $text): bool
    {
        $text = mb_strtolower($this->plain($text));

        return collect($terms)->every(fn (string $term) => str_contains($text, $term));
    }

    /** @return array{title: string, excerpt: string, url: string} */
    private function item(?string $title, ?string $excerpt, string $url): array
    {
        return ['title' => $this->plain($title), 'excerpt' => Str::limit($this->plain($excerpt), 140), 'url' => $url];
    }

    private function plain(?string $html): string
    {
        $text = html_entity_decode(strip_tags(str_replace('<', ' <', (string) $html)), ENT_QUOTES | ENT_HTML5, 'UTF-8');

        return trim((string) preg_replace('/\s+/u', ' ', $text));
    }
}
