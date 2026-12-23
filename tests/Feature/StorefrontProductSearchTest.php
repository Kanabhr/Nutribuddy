<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Ingredient;
use App\Models\Product;
use App\Models\ProductComboItem;
use App\Models\ProductVariant;
use App\Models\TaxRate;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

/**
 * NB-025: header search, /search, and server-side product search over name, ingredients, tags and combos.
 */
class StorefrontProductSearchTest extends TestCase
{
    use RefreshDatabase;

    private Category $category;

    private TaxRate $taxRate;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();

        $this->taxRate = TaxRate::create(['name' => 'GST 18%', 'code' => 'GST18', 'rate' => 18, 'is_active' => true, 'show_in_checkout' => true]);
        $this->category = Category::create(['name' => 'Kids Wellness', 'slug' => 'kids-wellness', 'is_active' => true]);
    }

    private function product(string $name, array $extra = []): Product
    {
        static $n = 0;
        $n++;

        $product = Product::create(array_merge([
            'category_id' => $this->category->id,
            'tax_rate_id' => $this->taxRate->id,
            'name' => $name,
            'slug' => 'p-'.$n,
            'sku' => 'SKU-'.$n,
            'base_price' => 500,
            'is_active' => true,
            'is_combo' => false,
        ], $extra));
        ProductVariant::create(['product_id' => $product->id, 'name' => 'Default', 'sku' => 'V-'.$n, 'price' => 500, 'is_active' => true, 'is_default' => true]);

        return $product;
    }

    private function ingredient(string $name, bool $active = true): Ingredient
    {
        return Ingredient::create(['main_heading' => $name, 'short_heading' => $name, 'is_active' => $active]);
    }

    /** @return list<string> */
    private function names(string $url): array
    {
        return $this->get($url)->assertOk()->viewData('products')->pluck('name')->all();
    }

    public function test_dha_finds_products_by_ingredient_and_combos_that_contain_them(): void
    {
        $kadha = $this->product('Tasty Kadha');
        $dhaGummy = $this->product('Brain Gummies');
        $dhaGummy->ingredients()->attach($this->ingredient('DHA Omega-3'));
        $sibling = $this->product('Sibling Pack', ['is_combo' => true]);
        ProductComboItem::create(['combo_product_id' => $sibling->id, 'child_variant_id' => $dhaGummy->variants()->first()->id, 'quantity' => 1]);
        $this->product('Calcium Chews');

        $names = $this->names('/product?q=DHA');

        // Tasty Kadha matches by the letters "dha" inside "Kadha"; the other two by ingredient.
        $this->assertEqualsCanonicalizing(['Tasty Kadha', 'Brain Gummies', 'Sibling Pack'], $names);
        $this->assertNotContains('Calcium Chews', $names);
    }

    public function test_combo_search_finds_combos_even_without_the_word_in_the_name(): void
    {
        $this->product('Sibling Pack', ['is_combo' => true]);
        $this->product('Exam Ready Bundle Deal', ['is_combo' => true]);
        $this->product('Single Gummies');

        $names = $this->names('/product?q=combo');

        $this->assertEqualsCanonicalizing(['Sibling Pack', 'Exam Ready Bundle Deal'], $names);
    }

    public function test_search_matches_tags_flavour_and_category(): void
    {
        $this->product('Mystery Pack', ['tags' => ['immunity', 'winter']]);
        $this->product('Fruit Chews', ['flavor' => 'Mango']);
        $other = Category::create(['name' => 'Bone Health', 'slug' => 'bone-health', 'is_active' => true]);
        $this->product('Calcium Pack', ['category_id' => $other->id]);

        $this->assertSame(['Mystery Pack'], $this->names('/product?q=immunity'));
        $this->assertSame(['Fruit Chews'], $this->names('/product?q=mango'));
        $this->assertSame(['Calcium Pack'], $this->names('/product?q=bone'));
    }

    public function test_every_word_must_match_and_inactive_items_stay_hidden(): void
    {
        $dha = $this->ingredient('DHA Omega-3');
        $a = $this->product('Brain Gummies');
        $a->ingredients()->attach($dha);
        $b = $this->product('Brain Syrup');
        $this->product('Hidden Brain Gummies', ['is_active' => false])->ingredients()->attach($dha);
        $off = $this->product('Plain Chews');
        $off->ingredients()->attach($this->ingredient('DHA Retired', active: false));

        $this->assertSame(['Brain Gummies'], $this->names('/product?q=brain+dha'));
        $this->assertNotContains('Plain Chews', $this->names('/product?q=dha'));
    }

    public function test_wildcards_in_the_query_are_literal_and_no_match_is_handled(): void
    {
        $this->product('Brain Gummies');

        $this->assertSame([], $this->names('/product?q=%25%25'));
        $this->assertSame([], $this->names('/product?q=zzzzzz'));
        $this->get('/product?q=zzzzzz')->assertOk()->assertSee('No products found');
    }

    public function test_name_matches_rank_before_ingredient_matches(): void
    {
        $viaIngredient = $this->product('Calcium Chews');
        $viaIngredient->ingredients()->attach($this->ingredient('DHA Omega-3'));
        $this->product('DHA Gummies');

        $this->assertSame(['DHA Gummies', 'Calcium Chews'], $this->names('/product?q=dha'));
    }

    public function test_results_are_paginated_and_every_page_is_reachable(): void
    {
        foreach (range(1, 30) as $i) {
            $this->product('Gummy '.$i);
        }

        $page1 = $this->get('/product')->assertOk();
        $this->assertCount(24, $page1->viewData('products'));
        $page1->assertSee('plp-pagination', false);

        $page2 = $this->get('/product?page=2')->assertOk();
        $this->assertCount(6, $page2->viewData('products'));

        // Search result pages keep the query.
        $this->get('/product?q=gummy&page=2')->assertOk()->assertSee('q=gummy', false);
    }

    public function test_malformed_and_single_letter_queries_are_handled(): void
    {
        $this->product('Zinc Drops');
        $this->product('Honey');

        $this->get('/product?q[]=x')->assertOk();
        $this->assertSame(['Zinc Drops'], $this->names('/product?q=z'));
    }

    public function test_type_tabs_go_back_to_page_one_and_counts_cover_all_pages(): void
    {
        foreach (range(1, 30) as $i) {
            $this->product('Gummy '.$i, ['is_combo' => $i < 3]);
        }

        $html = $this->get('/product?page=2')->assertOk()
            ->assertSee('<span id="plpVisible">30</span>', false)
            ->assertSee('id="plpRange">25-30</span>', false)
            ->getContent();

        preg_match('/href="([^"]*type=combos[^"]*)"/', $html, $match);
        $this->assertCount(2, $this->names(html_entity_decode($match[1])));
    }

    public function test_search_route_redirects_to_the_product_page_with_the_query(): void
    {
        $this->get('/search?q=dha')->assertRedirect(route('product', ['q' => 'dha']));
        $this->get('/search')->assertRedirect(route('product'));
        $this->get('/search?q[]=x')->assertRedirect(route('product'));
    }

    public function test_header_has_a_search_box_that_submits_to_the_product_page(): void
    {
        $this->get(route('home'))
            ->assertOk()
            ->assertSee('class="nav-search"', false)
            ->assertSee('name="q"', false);
    }
}
