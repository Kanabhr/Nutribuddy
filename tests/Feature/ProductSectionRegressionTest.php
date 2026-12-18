<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Coupon;
use App\Models\ExpertEndorsement;
use App\Models\Ingredient;
use App\Models\Inventory;
use App\Models\Product;
use App\Models\ProductComboItem;
use App\Models\ProductImage;
use App\Models\ProductReview;
use App\Models\ProductSubscriptionPlan;
use App\Models\ProductVariant;
use App\Models\Setting;
use App\Models\TaxRate;
use App\Models\User;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class ProductSectionRegressionTest extends TestCase
{
    use RefreshDatabase;

    public function test_mobile_product_rating_keeps_review_count_on_the_same_row(): void
    {
        $productCss = file_get_contents(public_path('assets/css/product.css'));

        $this->assertMatchesRegularExpression(
            '/\.pdp-hero \.pdp-info \.pdp-rating \{[^}]*flex-direction: row;[^}]*\}/s',
            $productCss
        );
        $this->assertMatchesRegularExpression(
            '/\.pdp-hero \.pdp-info \.pdp-rating \.rating-count \{[^}]*flex-basis: auto;[^}]*white-space: nowrap;[^}]*\}/s',
            $productCss
        );
        $this->assertMatchesRegularExpression(
            '/\.pdp-hero \.pdp-info \.pdp-plan-heading \{[^}]*display: grid;[^}]*grid-template-columns: minmax\(0, 1fr\) auto;[^}]*\}/s',
            $productCss
        );
    }

    public function test_delivery_estimate_icon_aligns_with_its_text(): void
    {
        $productCss = file_get_contents(public_path('assets/css/product.css'));
        $productView = file_get_contents(resource_path('views/frontend/storefront/products/show.blade.php'));

        $this->assertMatchesRegularExpression(
            '/\.pdp-hero \.pdp-info \.pdp-delivery-estimate \{[^}]*display: flex;[^}]*align-items: center;[^}]*\}/s',
            $productCss
        );
        $this->assertStringContainsString(
            "__('product.offers.estimated_delivery'",
            $productView
        );
        $this->assertStringContainsString('id="pdpDeliveryEstimateText"', $productView);
    }

    public function test_product_benefits_divider_uses_solution_label(): void
    {
        $this->assertSame('Solution', __('product.benefits.divider_badge'));
    }

    public function test_world_nutrition_map_omits_country_picker_and_research_notes(): void
    {
        $mapHtml = file_get_contents(public_path('assets/research/world-nutrition-map.html'));

        $this->assertStringNotContainsString('EXPLORE A COUNTRY', $mapHtml);
        $this->assertStringNotContainsString('class="nb-study-note"', $mapHtml);
        $this->assertStringNotContainsString('<details class="nb-research">', $mapHtml);
        $this->assertStringContainsString(".on('click', (_, d) => select(d.properties.id))", $mapHtml);
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->app[PermissionRegistrar::class]->forgetCachedPermissions();
    }

    public function test_storefront_product_catalog_page_renders_successfully(): void
    {
        $category = Category::factory()->create(['name' => 'Vitamins', 'is_active' => true]);
        $taxRate = TaxRate::factory()->create(['rate' => 18.0, 'is_active' => true]);

        $product = Product::factory()->create([
            'category_id' => $category->id,
            'tax_rate_id' => $taxRate->id,
            'is_active' => true,
            'base_price' => 499.00,
        ]);

        $response = $this->get(route('product'));

        $response->assertStatus(200);
        $response->assertViewIs('pages.all-products');
        $response->assertViewHas('products');
        $response->assertViewHas('categoryCounts');
        $response->assertSee('overflow-x: clip;', false);
        $response->assertSee('position: sticky;', false);
        $response->assertSee('top: 84px;', false);
        $response->assertSee('top: 80px;', false);
    }

    public function test_product_detail_shows_suitable_age_after_size_when_age_is_not_configured(): void
    {
        $category = Category::factory()->create(['is_active' => true]);
        $product = Product::factory()->create([
            'category_id' => $category->id,
            'name' => 'Kids Lemon Gummies',
            'slug' => 'kids-lemon-gummies',
            'is_active' => true,
            'product_type' => 'variable',
            'is_variant_enabled' => true,
            'age_group' => null,
            'variant_types' => [
                'Flavour' => ['Lemon Ginger'],
                'Size' => ['15pcs'],
            ],
        ]);

        ProductVariant::create([
            'product_id' => $product->id,
            'name' => '15 Piece Pack',
            'sku' => 'KIDS-GUMMY-15',
            'price' => 399.00,
            'attributes' => [
                'Flavour' => 'Lemon Ginger',
                'Size' => '15pcs',
            ],
            'is_active' => true,
            'is_default' => true,
        ]);

        $response = $this->get(route('product.show', 'kids-lemon-gummies'));

        $response->assertStatus(200);
        $response->assertSeeInOrder([
            'data-attribute-group="Size"',
            'pdp-suitable-age',
            'Suitable Age',
            '4+',
        ]);
        $response->assertDontSee('Choose Your Option');
        $response->assertDontSee('Choose the flavour, size, and suitable age before adding to cart.');
        $response->assertDontSee('pdp-reference-features', false);
    }

    public function test_product_detail_page_loads_with_variants_and_inventory(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-11-15 10:00:00'));

        Setting::set('free_shipping_threshold', '500');
        Setting::set('cod_enabled', '1');
        Setting::set('delivery_min_days', '2');
        Setting::set('delivery_max_days', '4');

        $category = Category::factory()->create(['is_active' => true]);
        $product = Product::factory()->create([
            'category_id' => $category->id,
            'name' => 'Brain Booster Gummies',
            'slug' => 'brain-booster-gummies',
            'is_active' => true,
            'product_type' => 'variable',
            'is_variant_enabled' => true,
            'variant_types' => [
                'Flavour' => ['Lemon Ginger', 'Orange'],
                'Size' => ['15pcs', '30pcs'],
                'Age Group' => [],
            ],
            'problem_subtitle' => 'Algal DHA, Brahmi & Shankhpushpi, with essential nutrients.',
            'dosage' => 'Take 1 gummy daily after a meal.',
            'formula_eyebrow' => 'Meet your nutrition buddy',
            'formula_heading' => 'Little gummy.<br>Thoughtful formula.',
            'formula_subheading' => 'Brain Booster Gummies',
            'formula_tag' => 'Ayurveda + nutraceutical',
            'formula_image' => 'assets/brain/hero-reveal.webp',
            'formula_stat_left_num' => '20 mg',
            'formula_stat_left_title' => 'Brahmi & Shankhpushpi',
            'formula_badges' => ['No preservatives', '100% vegetarian'],
            'formula_button_primary_text' => 'Choose your plan',
            'formula_button_primary_url' => '#pdp-purchase-options',
            'formula_button_secondary_text' => 'Explore ingredients',
            'formula_button_secondary_url' => '#nb-ingredients',
            'transform_before_image' => 'assets/brain/routine-before.png',
            'transform_after_image' => 'assets/brain/routine-after.webp',
            'ingredients_heading' => 'Ingredient Transparency',
            'ingredients_title' => 'What’s inside <span>every gummy?</span>',
            'ingredients_subtitle' => 'Explore our ingredients and what each one does.',
            'tags' => [
                ['icon' => 'img/btn-leafimg.png', 'text' => 'No Added Colours'],
                ['icon' => 'img/btn-leafimg.png', 'text' => 'No Refined Sugar'],
                ['icon' => 'img/btn-leafimg.png', 'text' => 'No Preservatives'],
                ['icon' => 'img/btn-leafimg.png', 'text' => 'No Gelatin'],
                ['icon' => 'img/btn-leafimg.png', 'text' => '100% Vegetarian'],
            ],
        ]);

        ProductImage::create([
            'product_id' => $product->id,
            'image_path' => 'img/newwkadha.png',
            'is_primary' => true,
            'sort_order' => 1,
        ]);

        $variant = ProductVariant::create([
            'product_id' => $product->id,
            'name' => '60 Gummies Pack',
            'sku' => 'GUMMY-60',
            'price' => 649.00,
            'compare_at_price' => 699.00,
            'attributes' => [
                'Flavour' => 'Lemon Ginger',
                'Size' => '15pcs',
            ],
            'is_active' => true,
            'is_default' => true,
        ]);

        $secondVariant = ProductVariant::create([
            'product_id' => $product->id,
            'name' => '30 Gummies Pack',
            'sku' => 'GUMMY-30',
            'price' => 399.00,
            'compare_at_price' => 449.00,
            'attributes' => [
                'Flavour' => 'Orange',
                'Size' => '30pcs',
            ],
            'is_active' => true,
            'is_default' => false,
        ]);

        Inventory::create([
            'product_id' => $product->id,
            'product_variant_id' => $secondVariant->id,
            'stock_qty' => 20,
            'track_stock' => true,
            'is_in_stock' => true,
        ]);

        Inventory::create([
            'product_id' => $product->id,
            'product_variant_id' => $variant->id,
            'stock_qty' => 50,
            'track_stock' => true,
            'is_in_stock' => true,
        ]);

        $ingredient = Ingredient::create([
            'main_heading' => 'Algal DHA',
            'short_heading' => 'Algal DHA',
            'description' => 'Plant-derived omega-3.',
            'dosage_heading_one' => 'Plant-derived omega-3',
            'dosage_heading_two' => '20 mg',
            'is_active' => true,
        ]);
        $product->ingredients()->attach($ingredient->id);

        ExpertEndorsement::create([
            'product_id' => $product->id,
            'name' => 'Dr. Meera Nair',
            'credentials' => 'MD Pediatrics · 12+ yrs',
            'quote' => 'Balanced daily nutrition in a clean gummy format.',
            'video_label' => 'Watch Dr. Meera talk',
            'is_active' => true,
            'sort_order' => 1,
        ]);

        $reviewer = User::factory()->create(['name' => 'Riya Sharma']);
        ProductReview::create([
            'product_id' => $product->id,
            'user_id' => $reviewer->id,
            'rating' => 5,
            'comment' => 'Great taste and easy daily habit.',
            'is_active' => true,
        ]);

        ProductSubscriptionPlan::create([
            'product_id' => $product->id,
            'duration_months' => 2,
            'month_1_price' => 649,
            'recurring_price' => 569,
            'badge_text' => 'Recommended',
            'free_gift_label' => 'Free Tasty Kadha',
            'is_active' => true,
            'sort_order' => 1,
        ]);

        ProductSubscriptionPlan::create([
            'product_id' => $product->id,
            'duration_months' => 3,
            'month_1_price' => 649,
            'recurring_price' => 549,
            'badge_text' => 'Best value',
            'is_active' => true,
            'sort_order' => 2,
        ]);

        ProductSubscriptionPlan::create([
            'product_id' => $product->id,
            'duration_months' => 4,
            'month_1_price' => 649,
            'recurring_price' => 529,
            'is_active' => true,
            'sort_order' => 3,
        ]);

        Coupon::create([
            'code' => 'PREPAID5',
            'name' => 'Extra 5% off prepaid orders',
            'discount_type' => 'percentage',
            'discount_value' => 5,
            'min_order_amount' => 1000,
            'is_active' => true,
        ]);

        $comboProduct = Product::factory()->create([
            'category_id' => $category->id,
            'name' => 'Complete Care',
            'slug' => 'complete-care-combo',
            'is_active' => true,
            'is_combo' => true,
            'product_type' => 'simple',
            'base_price' => 999.00,
            'compare_at_price' => 1199.00,
            'short_description' => 'Total Nutrition Kit',
        ]);
        ProductComboItem::create([
            'combo_product_id' => $comboProduct->id,
            'child_variant_id' => $variant->id,
            'quantity' => 1,
        ]);

        try {
            $response = $this->get(route('product.show', 'brain-booster-gummies'));

            $response->assertStatus(200);
            $response->assertViewIs('pages.product');
            $response->assertViewHas('product');
            $response->assertSee('/img/newwkadha.png', false);
            $response->assertSee('pdp-reference-features');
            $response->assertSee('assets/brain/routine-before.png');
            $response->assertSee('assets/brain/routine-after.webp');
            $response->assertSee('id="transform-section"', false);
            $response->assertSee('Reveal before and after routine images');
            $response->assertSee('pdp-formula-reveal');
            $response->assertSeeInOrder([
                'pdp-hero',
                'Expert Endorsement',
            ]);
            $response->assertSee('Dr. Meera Nair');
            $response->assertSee('Meet your nutrition buddy');
            $response->assertSee('Little gummy.');
            $response->assertSee('Thoughtful formula.');
            $response->assertSee('Brain Booster Gummies');
            $response->assertSee('assets/brain/hero-reveal.webp');
            $response->assertSee('Ayurveda + nutraceutical');
            $response->assertSee('Brahmi & Shankhpushpi');
            $response->assertSee('20 mg');
            $response->assertSee('No preservatives');
            $response->assertSee('100% vegetarian');
            $response->assertSee('Choose your plan');
            $response->assertSee('Explore ingredients');
            $response->assertSee('Ingredient Transparency');
            $response->assertDontSee('nb-summary-bar', false);
            $response->assertSee('What’s inside');
            $response->assertSee('nb-ingredient-nav', false);
            $response->assertSee('role="tablist"', false);
            $ingredientCss = file_get_contents(public_path('assets/css/frontendstyle.css'));
            $this->assertMatchesRegularExpression(
                '/#nb-ingredients \.nb-detail-photo-wrap::before,\s*#nb-ingredients \.nb-detail-photo-wrap::after \{[^}]*border-radius: 50%;/s',
                $ingredientCss
            );
            $this->assertStringContainsString('width: min(74%, 220px);', $ingredientCss);
            $this->assertMatchesRegularExpression('/#nb-ingredients \.nb-mob-card-emoji \{[^}]*border-radius: 50%;/s', $ingredientCss);
            $this->assertMatchesRegularExpression(
                '/#nb-ingredients \.nb-mob-read-more \{[^}]*min-height: 44px;[^}]*white-space: nowrap;/s',
                $ingredientCss
            );
            $productView = file_get_contents(resource_path('views/frontend/storefront/products/show.blade.php'));
            $this->assertStringContainsString('class="nb-mob-read-more-label"', $productView);
            $ingredientScript = file_get_contents(public_path('assets/js/frontendscript.js'));
            $this->assertStringContainsString('readMoreLabel', $ingredientScript);
            $this->assertStringContainsString('readLessLabel', $ingredientScript);
            $mapDocument = file_get_contents(public_path('assets/research/world-nutrition-map.html'));
            $this->assertStringContainsString('Math.min(500, w * .4)', $mapDocument);
            $this->assertStringContainsString('max-width: 1400px', $mapDocument);
            $this->assertStringContainsString('Published study location', preg_replace('/\s+/', ' ', $mapDocument));
            $this->assertStringContainsString('nb-map-legend', $mapDocument);
            $productCss = file_get_contents(public_path('assets/css/product.css'));
            $this->assertMatchesRegularExpression(
                '/\.pdp-formula-heading h2 \{[^}]*font-family: \'Nunito\', sans-serif;[^}]*font-weight: 800;/s',
                $productCss
            );
            $this->assertMatchesRegularExpression(
                '/\.pdp-formula-actions a \{[^}]*font-family: \'Nunito\', sans-serif;[^}]*font-weight: 800;/s',
                $productCss
            );
            $this->assertStringContainsString(
                '.pdp-formula-actions .pdp-formula-primary { background: var(--product-purple); color: #fff; }',
                $productCss
            );
            $this->assertMatchesRegularExpression(
                '/@media \(max-width: 767px\) \{\s*\.pdp-hero \.pdp-info \.pdp-offers-delivery \{\s*margin-bottom: 0px;\s*\}\s*\.pdp-accordion-section \{\s*padding-top: 0;\s*\}\s*\}/s',
                $productCss
            );
            $this->assertStringContainsString('padding: clamp(16px, 2vw, 24px) 24px clamp(32px, 4vw, 48px)', $productCss);
            $this->assertStringContainsString('grid-template-columns: repeat(5, minmax(0, 1fr))', $productCss);
            $this->assertMatchesRegularExpression(
                '/@media \(max-width: 767px\) \{\s*\.pdp-reference-features \{\s*grid-template-columns: repeat\(5, minmax\(0, 1fr\)\);/',
                $productCss
            );
            $this->assertStringContainsString('Children’s supplement use around the world', $mapDocument);
            $response->assertSee('data-gallery-count', false);
            $response->assertSee('data-gallery-prev', false);
            $response->assertSee('data-gallery-next', false);
            $response->assertSee('data-gallery-zoom', false);
            $response->assertDontSee('pdp-zoom-source', false);
            $response->assertDontSee('pdp-zoom-lens', false);
            $response->assertDontSee('pdp-zoom-result', false);
            $zoomScript = file_get_contents(public_path('assets/js/pages/allfile.js'));
            $this->assertStringNotContainsString('initPdpImageZoom', $zoomScript);
            $this->assertStringNotContainsString('pdp-zoom-source', $zoomScript);
            $this->assertStringContainsString('thumbRow.scrollTo({', $zoomScript);
            $this->assertStringNotContainsString('el.scrollIntoView({', $zoomScript);
            $this->assertStringContainsString("select.addEventListener('change'", $zoomScript);
            $this->assertStringContainsString('option.disabled = !possible', $zoomScript);
            $response->assertSee('data-pdp-sticky-purchase', false);
            $response->assertSee('pdpStickyPrice', false);
            $response->assertSee('Lemon Ginger · 15pcs · 4+');
            $response->assertSee('data-pdp-sticky-action="cart"', false);
            $response->assertSee('data-pdp-sticky-action="buy"', false);
            $response->assertSee('EXPLORE THE NUTRI BUDDY FAMILY');
            $response->assertDontSee('pdp-family-chip', false);
            $response->assertSee('One favourite.');
            $response->assertSee('Or a little more.');
            $response->assertSee('Individual products and thoughtful combos, all in one place.');
            $response->assertSee('data-pdp-family', false);
            $response->assertSee('Complete Care');
            $response->assertSee('Total Nutrition Kit');
            $response->assertSee('pdp-subscribe-story', false);
            $response->assertSee('Never run out.');
            $response->assertSee('Save from month two.');
            $response->assertSee('Pick your plan');
            $response->assertSee('See every payment');
            $response->assertSee('Stay in control');
            $response->assertSee('data-pdp-subscribe-cta', false);
            $response->assertSee('id="pdp-purchase-options"', false);
            $response->assertSee('Product description');
            $response->assertSee('What’s inside?');
            $response->assertSee('How do I use it?');
            $response->assertSee('How does Subscribe &amp; Save work?', false);
            $response->assertSee('What are the shipping and return policies?');
            $response->assertSeeInOrder([
                'Estimated delivery between',
                'Product description',
                'What’s inside?',
                'How do I use it?',
            ]);
            $response->assertSee('No Added');
            $response->assertSee('Colours');
            $response->assertSee('No Refined');
            $response->assertSee('Sugar');
            $response->assertSee('Preservatives');
            $response->assertSee('No Gelatin');
            $response->assertSee('Vegetarian');
            $response->assertSee('pdp-subtitle');
            $response->assertSee('Algal DHA, Brahmi & Shankhpushpi, with essential nutrients.');
            $response->assertSee('1 review');
            $response->assertSee('5.0');
            $response->assertSee('₹649');
            $response->assertSee('₹699');
            $response->assertSee('pdp-price-line');
            $response->assertSee('pdp-coins-strip');
            $response->assertSeeInOrder([
                'pdp-price-line',
                'pdpVariantPanel',
                'How do you want to buy?',
            ]);
            $response->assertSeeInOrder([
                'data-attribute-group="Flavour"',
                'data-attribute-group="Size"',
                'pdp-suitable-age',
                'Suitable Age',
                '4+',
            ]);
            $response->assertDontSee('data-attribute-group="Age Group"', false);
            $response->assertSee('data-pdp-variant-select', false);
            $response->assertSee('value="Lemon Ginger"', false);
            $response->assertSee('value="Orange"', false);
            $response->assertSee('value="15pcs"', false);
            $response->assertSee('value="30pcs"', false);
            $response->assertSee('id="pdpSuitableAge"', false);
            $response->assertSee('value="4+"', false);
            $response->assertSee('pdpCoinsModal');
            $response->assertSee('A little thank-you from '.config('app.name'));
            $response->assertSee('How do you want to buy?');
            $response->assertSee('One-time purchase');
            $response->assertSee('Subscribe & Save');
            $response->assertSee('From ₹529');
            $response->assertSee('Lower price from month 2');
            $response->assertDontSee('Plans coming soon');
            $response->assertSee('pdpSubscriptionPanel');
            $response->assertSee('Save from month 2 · Cancel anytime');
            $response->assertSee('2 months');
            $response->assertSee('3 months');
            $response->assertSee('4 months');
            $response->assertSee('Recommended');
            $response->assertSee('Best value');
            $response->assertSee('Free Tasty Kadha');
            $response->assertSee('Buy 2: save 5% · Buy 3+: save 10%');
            $response->assertSee('Available Coupons');
            $response->assertSee('Check eligible offers at checkout');
            $response->assertSee('pdpCouponModal');
            $response->assertSee('Available offers');
            $response->assertSee('Extra 5% off prepaid orders');
            $response->assertSee('PREPAID5');
            $response->assertSee('Free shipping ₹500+');
            $response->assertSee('COD Available');
            $productCss = file_get_contents(public_path('assets/css/product.css'));
            $this->assertStringContainsString('grid-template-columns: repeat(2, minmax(0, 1fr))', $productCss);
            $response->assertSee('Estimated delivery between');
            $response->assertSee('17 November – 19 November');
            $response->assertDontSee('Why Parents Love Brain Booster Gummies');
            $response->assertDontSee('7-Day Return');
            $response->assertSee('Earn');
            $response->assertSee('32 NB');
        } finally {
            Carbon::setTestNow();
        }
    }

    public function test_product_detail_returns_404_for_missing_or_inactive_product(): void
    {
        $this->get(route('product.show', 'does-not-exist-slug'))->assertNotFound();

        $inactive = Product::factory()->create([
            'slug' => 'inactive-product',
            'is_active' => false,
        ]);

        $this->get(route('product.show', $inactive->slug))->assertNotFound();
    }

    public function test_out_of_stock_product_renders_out_of_stock_state_and_disables_cart_actions(): void
    {
        $category = Category::factory()->create(['is_active' => true]);
        $product = Product::factory()->create([
            'category_id' => $category->id,
            'name' => 'Sold Out Drops',
            'slug' => 'sold-out-drops',
            'is_active' => true,
            'product_type' => 'simple',
            'is_variant_enabled' => false,
            'base_price' => 450.00,
        ]);

        Inventory::create([
            'product_id' => $product->id,
            'product_variant_id' => null,
            'stock_qty' => 0,
            'reserved_qty' => 0,
            'track_stock' => true,
            'is_in_stock' => false,
        ]);

        $response = $this->get(route('product.show', $product->slug));

        $response->assertOk();
        $response->assertSee('Out of Stock');
        $this->assertMatchesRegularExpression('/id="pdpAddToCartBtn"[^>]*\bdisabled\b/', $response->getContent());
        $this->assertMatchesRegularExpression('/id="pdpBuyNowBtn"[^>]*\bdisabled\b/', $response->getContent());
    }

    public function test_minimal_product_without_images_reviews_or_variants_renders_cleanly(): void
    {
        $category = Category::factory()->create(['is_active' => true]);
        $product = Product::factory()->create([
            'category_id' => $category->id,
            'name' => 'Plain Wellness Powder',
            'slug' => 'plain-wellness-powder',
            'is_active' => true,
            'product_type' => 'simple',
            'is_variant_enabled' => false,
            'base_price' => 299.00,
            'compare_at_price' => null,
            'short_description' => 'Pure daily supplement.',
            'description' => 'Simple formula without extra sections.',
            'ingredients_heading' => null,
            'ingredients_title' => null,
            'ingredients_subtitle' => null,
            'transform_before_image' => null,
            'transform_after_image' => null,
            'formula_eyebrow' => null,
            'formula_heading' => null,
            'features_items' => null,
            'benefits_cards' => null,
            'faqs' => null,
        ]);

        $response = $this->get(route('product.show', $product->slug));

        $response->assertOk();
        $response->assertSee('Plain Wellness Powder');
        $response->assertSee('₹299');
        $response->assertSee('No customer reviews yet.');
        $response->assertDontSee('design sample');
        $response->assertDontSee('nb-ingredient-nav', false);
        $response->assertDontSee('pdp-formula-reveal');
        $response->assertDontSee('Expert Endorsement');
    }

    public function test_ingredient_section_is_hidden_when_no_admin_ingredients_are_linked(): void
    {
        $category = Category::factory()->create(['is_active' => true]);
        $product = Product::factory()->create([
            'category_id' => $category->id,
            'name' => 'Formula Without Ingredients',
            'slug' => 'formula-without-ingredients',
            'is_active' => true,
            'product_type' => 'simple',
            'is_variant_enabled' => false,
            'base_price' => 399.00,
            'ingredients_heading' => 'Ingredient Transparency',
            'ingredients_title' => 'What is inside this formula?',
            'ingredients_subtitle' => 'Explore every ingredient.',
            'formula_heading' => 'A thoughtful formula',
            'formula_button_secondary_text' => 'Explore ingredients',
            'formula_button_secondary_url' => '#nb-ingredients',
        ]);

        $response = $this->get(route('product.show', $product->slug));

        $response->assertOk();
        $response->assertDontSee('id="nb-ingredients"', false);
        $response->assertDontSee('Ingredient Transparency');
        $response->assertDontSee('What is inside this formula?');
        $response->assertDontSee('Explore ingredients');
    }

    public function test_combo_ingredient_section_is_hidden_when_combo_has_no_admin_ingredients(): void
    {
        $category = Category::factory()->create(['is_active' => true]);
        $childProduct = Product::factory()->create([
            'category_id' => $category->id,
            'name' => 'Child Gummies',
            'slug' => 'child-gummies',
            'is_active' => true,
            'product_type' => 'simple',
            'is_variant_enabled' => false,
            'base_price' => 299.00,
        ]);
        $childVariant = ProductVariant::create([
            'product_id' => $childProduct->id,
            'name' => 'Default',
            'sku' => 'CHILD-GUMMIES',
            'price' => 299.00,
            'is_active' => true,
            'is_default' => true,
        ]);
        $childIngredient = Ingredient::create([
            'main_heading' => 'Child Ginger Extract',
            'short_heading' => 'Ginger',
            'description' => 'Supports digestion.',
            'is_active' => true,
        ]);
        $childProduct->ingredients()->attach($childIngredient);

        $combo = Product::factory()->create([
            'category_id' => $category->id,
            'name' => 'Combo Without Ingredients',
            'slug' => 'combo-without-ingredients',
            'is_active' => true,
            'product_type' => 'simple',
            'is_variant_enabled' => false,
            'is_combo' => true,
            'base_price' => 599.00,
            'ingredients_heading' => 'Ingredient Transparency',
            'ingredients_title' => 'What is inside this combo?',
        ]);
        ProductVariant::create([
            'product_id' => $combo->id,
            'name' => 'Default',
            'sku' => 'COMBO-WITHOUT-INGREDIENTS',
            'price' => 599.00,
            'is_active' => true,
            'is_default' => true,
        ]);
        ProductComboItem::create([
            'combo_product_id' => $combo->id,
            'child_variant_id' => $childVariant->id,
            'quantity' => 1,
        ]);

        $response = $this->get(route('product.show', $combo->slug));

        $response->assertOk();
        $response->assertDontSee('id="nb-ingredients"', false);
        $response->assertDontSee('Ingredient Transparency');
        $response->assertDontSee('What is inside this combo?');
        $response->assertDontSee('Child Ginger Extract');
    }

    public function test_multiple_variants_expose_distinct_prices_stock_and_images_in_pdp_config(): void
    {
        $category = Category::factory()->create(['is_active' => true]);
        $product = Product::factory()->create([
            'category_id' => $category->id,
            'name' => 'Multi Variant Gummies',
            'slug' => 'multi-variant-gummies',
            'is_active' => true,
            'product_type' => 'variable',
            'is_variant_enabled' => true,
            'variant_types' => [
                'Flavour' => ['Mango', 'Berry'],
                'Size' => ['15pcs', '30pcs'],
            ],
        ]);

        $mangoVariant = ProductVariant::create([
            'product_id' => $product->id,
            'name' => 'Mango 15pcs',
            'sku' => 'MV-MANGO-15',
            'price' => 500.00,
            'compare_at_price' => 600.00,
            'attributes' => ['Flavour' => 'Mango', 'Size' => '15pcs'],
            'image_path' => 'img/newwkadha.png',
            'is_active' => true,
            'is_default' => true,
        ]);

        $berryVariant = ProductVariant::create([
            'product_id' => $product->id,
            'name' => 'Berry 30pcs',
            'sku' => 'MV-BERRY-30',
            'price' => 900.00,
            'compare_at_price' => 1100.00,
            'attributes' => ['Flavour' => 'Berry', 'Size' => '30pcs'],
            'image_path' => 'img/product2.png',
            'is_active' => true,
            'is_default' => false,
        ]);

        Inventory::create([
            'product_id' => $product->id,
            'product_variant_id' => $mangoVariant->id,
            'stock_qty' => 8,
            'track_stock' => true,
            'is_in_stock' => true,
        ]);
        Inventory::create([
            'product_id' => $product->id,
            'product_variant_id' => $berryVariant->id,
            'stock_qty' => 0,
            'track_stock' => true,
            'is_in_stock' => false,
        ]);

        $response = $this->get(route('product.show', $product->slug));
        $response->assertOk();

        $html = $response->getContent();
        preg_match('/<script id="nbPdpConfig" type="application\/json">(.*?)<\/script>/s', $html, $matches);
        $this->assertNotEmpty($matches[1] ?? null);

        $config = json_decode(html_entity_decode($matches[1], ENT_QUOTES, 'UTF-8'), true);
        $this->assertIsArray($config);
        $this->assertCount(2, $config['variants'] ?? []);

        $byId = collect($config['variants'])->keyBy('id');
        $this->assertSame(500.0, (float) $byId[(string) $mangoVariant->id]['price']);
        $this->assertTrue((bool) $byId[(string) $mangoVariant->id]['available']);
        $this->assertSame(900.0, (float) $byId[(string) $berryVariant->id]['price']);
        $this->assertFalse((bool) $byId[(string) $berryVariant->id]['available']);
        $this->assertStringContainsString('newwkadha.png', (string) $byId[(string) $mangoVariant->id]['image']);
        $this->assertStringContainsString('product2.png', (string) $byId[(string) $berryVariant->id]['image']);
    }

    public function test_product_price_and_discount_percentage_match_database_values(): void
    {
        $category = Category::factory()->create(['is_active' => true]);
        $product = Product::factory()->create([
            'category_id' => $category->id,
            'name' => 'Discounted Honey Syrup',
            'slug' => 'discounted-honey-syrup',
            'is_active' => true,
            'product_type' => 'simple',
            'is_variant_enabled' => false,
            'base_price' => 400.00,
            'compare_at_price' => 500.00,
        ]);

        $response = $this->get(route('product.show', $product->slug));

        $response->assertOk();
        $response->assertSee('₹400');
        $response->assertSee('₹500');
        $response->assertSee('Save ₹100 (20% Off)');
    }

    public function test_pincode_serviceability_endpoint_validates_and_returns_delivery_details(): void
    {
        $this->getJson(route('storefront.pincode.check', ['pincode' => '123']))
            ->assertStatus(422)
            ->assertJson(['valid' => false]);

        $this->getJson(route('storefront.pincode.check', ['pincode' => '560001']))
            ->assertOk()
            ->assertJson([
                'valid' => true,
                'pincode' => '560001',
            ])
            ->assertJsonStructure([
                'valid',
                'pincode',
                'cod_available',
                'free_shipping_threshold',
                'delivery_start',
                'delivery_end',
                'message',
            ]);
    }

    public function test_authenticated_user_can_add_product_to_cart(): void
    {
        $this->withoutMiddleware(ValidateCsrfToken::class);

        $user = User::factory()->create();
        $product = Product::factory()->create([
            'is_active' => true,
            'base_price' => 350.00,
        ]);

        Inventory::factory()->create([
            'product_id' => $product->id,
            'product_variant_id' => null,
            'track_stock' => false,
            'stock_qty' => 10,
        ]);

        $response = $this->actingAs($user)->postJson(route('user.cart.store'), [
            'product_id' => $product->id,
            'quantity' => 1,
        ]);

        $response->assertSuccessful();
    }

    public function test_admin_with_permission_can_access_products_management_index(): void
    {
        Permission::create(['name' => 'view products', 'guard_name' => 'admin']);
        $role = Role::create(['name' => 'Catalog Manager', 'guard_name' => 'admin']);
        $role->givePermissionTo('view products');

        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        $admin->assignRole($role);

        $response = $this->actingAs($admin, 'admin')->get(route('admin.ecommerce.products.index'));

        $response->assertStatus(200);
        $response->assertViewIs('admin.ecommerce.products.index');
        $response->assertViewHas(['products', 'categories', 'taxRates']);
    }

    public function test_admin_product_resource_pages_use_the_listing_page_without_route_collision(): void
    {
        Permission::create(['name' => 'manage products', 'guard_name' => 'admin']);
        $role = Role::create(['name' => 'Product Manager', 'guard_name' => 'admin']);
        $role->givePermissionTo('manage products');
        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        $admin->assignRole($role);
        $product = Product::factory()->create();

        $this->actingAs($admin, 'admin')
            ->get(route('admin.ecommerce.products.create'))
            ->assertOk()
            ->assertViewIs('admin.ecommerce.products.create');

        $this->actingAs($admin, 'admin')
            ->get(route('admin.ecommerce.products.show', $product))
            ->assertRedirect(route('admin.ecommerce.products.index'));
    }

    public function test_admin_review_status_updates_keep_json_and_redirect_contracts(): void
    {
        Permission::create(['name' => 'manage moderation', 'guard_name' => 'admin']);
        $role = Role::create(['name' => 'Review Moderator', 'guard_name' => 'admin']);
        $role->givePermissionTo('manage moderation');
        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        $admin->assignRole($role);
        $product = Product::factory()->create();
        $user = User::factory()->create();
        $review = ProductReview::create([
            'product_id' => $product->id,
            'user_id' => $user->id,
            'rating' => 5,
            'comment' => 'Great product',
            'is_active' => true,
        ]);
        $videoReview = ProductReview::create([
            'product_id' => $product->id,
            'user_id' => $user->id,
            'rating' => 5,
            'comment' => 'Video review',
            'video_path' => 'reviews/sample.mp4',
            'is_active' => true,
        ]);

        $this->actingAs($admin, 'admin')
            ->patchJson(route('admin.ecommerce.reviews.update', $review), ['is_active' => false])
            ->assertOk()
            ->assertExactJson(['success' => true, 'is_active' => false]);

        $this->patchJson(route('admin.ecommerce.video-reviews.update', $videoReview), ['is_active' => false])
            ->assertOk()
            ->assertExactJson(['success' => true, 'is_active' => false]);

        $this->from(route('admin.ecommerce.reviews.index'))
            ->patch(route('admin.ecommerce.reviews.update', $review), ['is_active' => true])
            ->assertRedirect(route('admin.ecommerce.reviews.index'))
            ->assertSessionHas('success', 'Review status updated successfully.');

        $this->assertDatabaseHas('product_reviews', ['id' => $review->id, 'is_active' => true]);
        $this->assertDatabaseHas('product_reviews', ['id' => $videoReview->id, 'is_active' => false]);
    }

    public function test_admin_product_problem_solution_hub_renders_correctly(): void
    {
        Permission::create(['name' => 'view products', 'guard_name' => 'admin']);
        $role = Role::create(['name' => 'Admin User', 'guard_name' => 'admin']);
        $role->givePermissionTo('view products');

        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        $admin->assignRole($role);

        $product = Product::factory()->create(['is_active' => true]);

        $response = $this->actingAs($admin, 'admin')->get(route('admin.ecommerce.products.problem-solution.index', ['product_id' => $product->id]));

        $response->assertStatus(200);
        $response->assertViewIs('admin.ecommerce.products.problem-solution');
        $response->assertViewHas('product');
    }

    public function test_admin_can_create_a_variant_and_inventory_record(): void
    {
        Permission::create(['name' => 'manage products', 'guard_name' => 'admin']);
        $role = Role::create(['name' => 'Variant Manager', 'guard_name' => 'admin']);
        $role->givePermissionTo('manage products');
        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        $admin->assignRole($role);
        $product = Product::factory()->create(['product_type' => 'simple', 'is_variant_enabled' => false]);

        $this->actingAs($admin, 'admin')->post(route('admin.ecommerce.variants.store'), [
            'product_id' => $product->id,
            'name' => 'Small pack',
            'sku' => 'small-pack',
            'price' => 19.99,
            'stock_qty' => 7,
            'track_stock' => true,
            'is_in_stock' => true,
        ])->assertRedirect();

        $variant = ProductVariant::where('product_id', $product->id)->firstOrFail();
        // Manual stock entry is disabled; variants start at 0 with batch tracking enabled until batches are inwarded.
        $this->assertDatabaseHas('inventories', [
            'product_variant_id' => $variant->id,
            'stock_qty' => 0,
            'is_batch_tracked' => 1,
            'track_stock' => 1,
        ]);
        $this->assertDatabaseHas('products', ['id' => $product->id, 'product_type' => 'variable']);
    }

    public function test_admin_can_create_a_product_with_inventory(): void
    {
        Permission::create(['name' => 'manage products', 'guard_name' => 'admin']);
        $role = Role::create(['name' => 'Product Creator', 'guard_name' => 'admin']);
        $role->givePermissionTo('manage products');
        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        $admin->assignRole($role);

        $this->actingAs($admin, 'admin')->post(route('admin.ecommerce.products.store'), [
            'name' => 'Daily Vitamin',
            'base_price' => 249,
            'product_type' => 'simple',
            'stock_qty' => 8,
        ])->assertRedirect(route('admin.ecommerce.products.index'));

        $product = Product::where('name', 'Daily Vitamin')->firstOrFail();
        $this->assertDatabaseHas('products', ['id' => $product->id, 'slug' => 'daily-vitamin']);
        $this->assertDatabaseHas('inventories', [
            'product_id' => $product->id,
            'stock_qty' => 0,
            'is_batch_tracked' => 1,
        ]);
    }

    public function test_admin_can_update_a_product_without_changing_its_route_contract(): void
    {
        Permission::create(['name' => 'manage products', 'guard_name' => 'admin']);
        $role = Role::create(['name' => 'Product Editor', 'guard_name' => 'admin']);
        $role->givePermissionTo('manage products');
        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        $admin->assignRole($role);
        $product = Product::factory()->create(['name' => 'Old Name', 'slug' => 'old-name']);

        $this->actingAs($admin, 'admin')->put(route('admin.ecommerce.products.update', $product), [
            'name' => 'Updated Name',
            'base_price' => 399,
            'product_type' => 'simple',
            'stock_qty' => 3,
        ])->assertRedirect(route('admin.ecommerce.products.index'));

        $this->assertDatabaseHas('products', ['id' => $product->id, 'name' => 'Updated Name', 'slug' => 'updated-name']);
    }

    public function test_product_detail_combo_pack_prefers_combo_own_image_and_falls_back_to_child_images(): void
    {
        $category = Category::factory()->create(['is_active' => true]);

        $childProduct = Product::factory()->create([
            'category_id' => $category->id,
            'name' => 'Single Child Gummies',
            'slug' => 'single-child-gummies',
            'is_active' => true,
            'is_combo' => false,
            'card_image_path' => null,
            'base_price' => 399.00,
        ]);
        ProductImage::create([
            'product_id' => $childProduct->id,
            'image_path' => 'img/newwkadha.png',
            'is_primary' => false,
            'sort_order' => 1,
        ]);
        $childVariant = ProductVariant::create([
            'product_id' => $childProduct->id,
            'name' => 'Default Pack',
            'sku' => 'CHILD-GUMMY-01',
            'price' => 399.00,
            'is_active' => true,
            'is_default' => true,
        ]);

        $comboWithOwnImage = Product::factory()->create([
            'category_id' => $category->id,
            'name' => 'Combo With Own Image',
            'slug' => 'combo-with-own-image',
            'is_active' => true,
            'is_combo' => true,
            'card_image_path' => 'img/hero-kids.png',
            'base_price' => 699.00,
        ]);
        ProductComboItem::create([
            'combo_product_id' => $comboWithOwnImage->id,
            'child_variant_id' => $childVariant->id,
            'quantity' => 1,
        ]);

        $comboUsingChildFallback = Product::factory()->create([
            'category_id' => $category->id,
            'name' => 'Combo Child Fallback',
            'slug' => 'combo-child-fallback',
            'is_active' => true,
            'is_combo' => true,
            'card_image_path' => null,
            'base_price' => 599.00,
        ]);
        ProductComboItem::create([
            'combo_product_id' => $comboUsingChildFallback->id,
            'child_variant_id' => $childVariant->id,
            'quantity' => 1,
        ]);

        $html = $this->get(route('product.show', $childProduct->slug))
            ->assertOk()
            ->getContent();

        $individualStart = strpos($html, 'id="pdp-family-panel-products"');
        $comboStart = strpos($html, 'id="pdp-family-panel-combos"');
        $comboEnd = strpos($html, '</section>', $comboStart);
        $this->assertNotFalse($individualStart);
        $this->assertNotFalse($comboStart);
        $this->assertNotFalse($comboEnd);

        $individualPanel = substr($html, $individualStart, $comboStart - $individualStart);
        $comboPanel = substr($html, $comboStart, $comboEnd - $comboStart);

        $this->assertStringContainsString('img/newwkadha.png', $individualPanel);
        $this->assertStringNotContainsString('img/product2.png', $individualPanel);
        $this->assertStringContainsString('img/hero-kids.png', $comboPanel);
        $this->assertStringContainsString('img/newwkadha.png', $comboPanel);
        $this->assertStringNotContainsString('img/product2.png', $comboPanel);

        $comboDetailHtml = $this->get(route('product.show', $comboUsingChildFallback->slug))
            ->assertOk()
            ->getContent();
        $this->assertStringContainsString('img/newwkadha.png', $comboDetailHtml);

        $productCss = file_get_contents(public_path('assets/css/product.css'));
        $this->assertMatchesRegularExpression('/\.pdp-family-image img \{[^}]*width:\s*100%;[^}]*height:\s*100%;[^}]*object-fit:\s*cover;/s', $productCss);
        $this->assertMatchesRegularExpression('/\.pdp-family-combo-image \{[^}]*padding:\s*0;/s', $productCss);
        $this->assertMatchesRegularExpression('/\.pdp-family-combo-image img \{[^}]*object-fit:\s*cover;/s', $productCss);
    }

    public function test_variant_modal_places_add_to_cart_beside_more_details_and_qty_stepper_in_summary(): void
    {
        $html = $this->get(route('home'))
            ->assertOk()
            ->getContent();

        $modalStart = strpos($html, 'id="nbVariantModal"');
        $this->assertNotFalse($modalStart);

        $moreWrapStart = strpos($html, 'class="nb-variant-modal__more-wrap"', $modalStart);
        $summaryStart = strpos($html, 'class="nb-variant-modal__summary"', $modalStart);
        $this->assertNotFalse($moreWrapStart);
        $this->assertNotFalse($summaryStart);
        $this->assertGreaterThan($moreWrapStart, $summaryStart);

        $moreWrapHtml = substr($html, $moreWrapStart, $summaryStart - $moreWrapStart);
        $this->assertStringContainsString('id="nbVariantModalDetailsLink"', $moreWrapHtml);
        $this->assertStringContainsString('id="nbVariantModalAdd"', $moreWrapHtml);
        $this->assertLessThan(
            strpos($moreWrapHtml, 'id="nbVariantModalAdd"'),
            strpos($moreWrapHtml, 'id="nbVariantModalDetailsLink"')
        );

        $summaryEnd = strpos($html, '<div class="footer-band"', $summaryStart);
        $summaryHtml = $summaryEnd !== false
            ? substr($html, $summaryStart, $summaryEnd - $summaryStart)
            : substr($html, $summaryStart, 1200);
        $this->assertStringNotContainsString('id="nbVariantModalAdd"', $summaryHtml);
        $this->assertStringContainsString('class="nb-variant-modal__price-qty-row"', $summaryHtml);
        $this->assertStringContainsString('id="nbVariantModalQtyWrap"', $summaryHtml);
        $this->assertStringContainsString('data-nb-variant-qty-dec', $summaryHtml);
        $this->assertStringContainsString('id="nbVariantModalQty"', $summaryHtml);
        $this->assertStringContainsString('data-nb-variant-qty-inc', $summaryHtml);

        $desktopCss = file_get_contents(public_path('assets/css/frontendstyle.css'));
        $this->assertMatchesRegularExpression('/\.nb-variant-modal__more-wrap\s*\{[^}]*display:\s*flex;/s', $desktopCss);
        $this->assertStringContainsString('.nb-variant-modal__qty {', $desktopCss);

        $responsiveCss = file_get_contents(public_path('assets/css/frontendresponsive.css'));
        $this->assertMatchesRegularExpression('/\.nb-variant-modal__price-qty-row\s*\{[^}]*flex-direction:\s*row;[^}]*flex-wrap:\s*nowrap;/s', $responsiveCss);
        $this->assertMatchesRegularExpression('/\.nb-variant-modal__more-wrap\s*\{[^}]*display:\s*grid;[^}]*grid-template-columns:\s*repeat\(2,\s*minmax\(0,\s*1fr\)\);/s', $responsiveCss);

        $frontendJs = file_get_contents(public_path('assets/js/frontendscript.js'));
        $this->assertStringContainsString('function updateVariantModalDisplayedPrice(variant, qty = 1)', $frontendJs);
        $this->assertStringContainsString('updateVariantModalDisplayedPrice(variant, nextQty);', $frontendJs);
        $this->assertStringContainsString('const selectedQty = syncVariantModalQtyControls();', $frontendJs);
        $this->assertStringContainsString('addToCart(productId, selectedQty, variant?.id || null, variantModalAdd)', $frontendJs);
    }

    public function test_explore_family_uses_product_card_markup_and_variant_modal_flow(): void
    {
        $category = Category::factory()->create(['name' => 'Gummies', 'slug' => 'multivitamins', 'is_active' => true]);

        $primaryProduct = Product::factory()->create([
            'category_id' => $category->id,
            'name' => 'Primary Gummies',
            'slug' => 'primary-gummies',
            'is_active' => true,
            'is_combo' => false,
            'base_price' => 499.00,
        ]);
        ProductVariant::create([
            'product_id' => $primaryProduct->id,
            'name' => 'Default',
            'sku' => 'PRIM-01',
            'price' => 499.00,
            'is_active' => true,
            'is_default' => true,
        ]);

        $familyProduct = Product::factory()->create([
            'category_id' => $category->id,
            'name' => 'Family Choice Gummies',
            'slug' => 'family-choice-gummies',
            'is_active' => true,
            'is_combo' => false,
            'base_price' => 599.00,
        ]);
        $variantOne = ProductVariant::create([
            'product_id' => $familyProduct->id,
            'name' => 'Mango 30 pcs',
            'sku' => 'FAM-01',
            'price' => 599.00,
            'attributes' => ['Flavour' => 'Mango', 'Size' => '30 pcs'],
            'is_active' => true,
            'is_default' => true,
        ]);
        ProductVariant::create([
            'product_id' => $familyProduct->id,
            'name' => 'Grape 60 pcs',
            'sku' => 'FAM-02',
            'price' => 999.00,
            'attributes' => ['Flavour' => 'Grape', 'Size' => '60 pcs'],
            'is_active' => true,
            'is_default' => false,
        ]);

        $comboProduct = Product::factory()->create([
            'category_id' => $category->id,
            'name' => 'Family Combo Pack',
            'slug' => 'family-combo-pack',
            'is_active' => true,
            'is_combo' => true,
            'base_price' => 899.00,
        ]);
        ProductComboItem::create([
            'combo_product_id' => $comboProduct->id,
            'child_variant_id' => $variantOne->id,
            'quantity' => 1,
        ]);

        $html = $this->get(route('product.show', $primaryProduct->slug))
            ->assertOk()
            ->getContent();

        $familyStart = strpos($html, 'data-pdp-family');
        $this->assertNotFalse($familyStart);
        $familyEnd = strpos($html, '</section>', $familyStart);
        $familyHtml = substr($html, $familyStart, $familyEnd - $familyStart);

        $this->assertStringContainsString('class="pdp-family-card"', $familyHtml);
        $this->assertStringContainsString('pdp-family-variants', $familyHtml);
        $this->assertStringContainsString('data-family-add-btn', $familyHtml);
        $this->assertStringContainsString('Family Choice Gummies', $familyHtml);
        $this->assertStringContainsString('Family Combo Pack', $familyHtml);
        $this->assertStringContainsString('&quot;stock_qty&quot;:', $familyHtml);
        $this->assertStringContainsString('&quot;track_stock&quot;:', $familyHtml);

        $allFileJs = file_get_contents(public_path('assets/js/pages/allfile.js'));
        $this->assertStringContainsString('window.openVariantModal(card, addBtn)', $allFileJs);
        $this->assertStringContainsString("card.addEventListener('nb:variant-added'", $allFileJs);

        $frontendJs = file_get_contents(public_path('assets/js/frontendscript.js'));
        $this->assertStringContainsString('globalThis.openVariantModal = openVariantModal;', $frontendJs);
        $this->assertStringContainsString("new CustomEvent('nb:variant-added'", $frontendJs);
        $this->assertStringContainsString('if (card && openVariantModal(card, btn))', $frontendJs);

        $catalogHtml = $this->get(route('product'))->assertOk()->getContent();
        $this->assertStringContainsString('Family Combo Pack', $catalogHtml);
        $this->assertStringContainsString('&quot;name&quot;:&quot;Combo Pack&quot;', preg_replace('/\s+/', ' ', $catalogHtml));
    }

    public function test_return_policy_page_renders_with_privacy_policy_list_styles(): void
    {
        $this->get(route('return-policy'))
            ->assertOk()
            ->assertSee('return-text-wrap', false)
            ->assertSee('return-block', false)
            ->assertSee('Return & Refund Policy', false);

        $styleCss = file_get_contents(public_path('assets/css/frontendstyle.css'));
        $this->assertMatchesRegularExpression('/\.return-block p,\s*\.return-block li\s*\{[^}]*font-family:\s*\'DM Sans\',\s*sans-serif;[^}]*line-height:\s*1\.8;/s', $styleCss);
        $this->assertMatchesRegularExpression('/\.return-block ul\s*\{[^}]*margin:\s*0 0 18px 20px;/s', $styleCss);
    }

    public function test_cart_popup_updates_sync_checkout_and_cart_page_summaries(): void
    {
        $frontendJs = file_get_contents(public_path('assets/js/frontendscript.js'));
        $this->assertStringContainsString('function notifyCartUpdated(source = \'popup\')', $frontendJs);
        $this->assertStringContainsString("notifyCartUpdated('popup');", $frontendJs);
        $this->assertStringContainsString('globalThis.nbSyncHeaderCartFromPage =', $frontendJs);

        $allFileJs = file_get_contents(public_path('assets/js/pages/allfile.js'));
        $this->assertStringContainsString("document.addEventListener('nb:cart-updated'", $allFileJs);
        $this->assertStringContainsString('await loadCartSummary();', $allFileJs);
        $this->assertStringContainsString('window.nbSyncHeaderCartFromPage?.();', $allFileJs);
    }

    public function test_checkout_coupon_locks_input_when_applied_and_exposes_remove_button(): void
    {
        $checkoutBlade = file_get_contents(resource_path('views/frontend/storefront/checkout/checkout.blade.php'));
        $this->assertStringContainsString('id="couponApplyBtn"', $checkoutBlade);
        $this->assertStringContainsString('id="couponRemoveBtn" onclick="removeCoupon()"', $checkoutBlade);

        $allFileJs = file_get_contents(public_path('assets/js/pages/allfile.js'));
        $this->assertStringContainsString('function syncCouponUiState(appliedCode = \'\')', $allFileJs);
        $this->assertStringContainsString('couponInput.readOnly = isApplied;', $allFileJs);
        $this->assertStringContainsString('async function removeCoupon()', $allFileJs);
        $this->assertStringContainsString('removeCoupon,', $allFileJs);

        $styleCss = file_get_contents(public_path('assets/css/frontendstyle.css'));
        $this->assertStringContainsString('.coupon-input[readonly]', $styleCss);
        $this->assertStringContainsString('.coupon-remove-btn', $styleCss);
    }

    public function test_testimonials_page_shows_three_reviews_initially_with_view_more_toggle(): void
    {
        $product = Product::factory()->create(['is_active' => true]);
        $user = User::factory()->create(['name' => 'Parent Tester']);

        foreach (range(1, 6) as $i) {
            ProductReview::create([
                'product_id' => $product->id,
                'user_id' => $user->id,
                'rating' => 5,
                'comment' => "Great gummies review {$i}",
                'is_active' => true,
            ]);
        }

        $html = $this->get(route('testimonials'))
            ->assertOk()
            ->getContent();

        $gridStart = strpos($html, 'id="textReviewsGrid"');
        $videoStart = strpos($html, 'class="video-review-section"');
        $this->assertNotFalse($gridStart);
        $this->assertNotFalse($videoStart);

        $sectionHtml = substr($html, $gridStart, $videoStart - $gridStart);
        $this->assertSame(5, substr_count($sectionHtml, 'class="review-card"'));
        $this->assertSame(2, substr_count($sectionHtml, 'data-testimonial-extra hidden'));
        $this->assertStringContainsString('id="toggleTextReviewsBtn"', $sectionHtml);
        $this->assertStringContainsString('>View More</button>', $sectionHtml);
        $this->assertStringNotContainsString('Load More Testimonials', $sectionHtml);

        $styleCss = file_get_contents(public_path('assets/css/frontendstyle.css'));
        $this->assertMatchesRegularExpression('/\.review-card\[hidden\]\s*\{[^}]*display:\s*none\s*!important;/s', $styleCss);
    }

    public function test_indian_rupee_icons_replace_dollar_icons_on_checkout_and_profile(): void
    {
        $checkoutBlade = file_get_contents(resource_path('views/frontend/storefront/checkout/checkout.blade.php'));
        $this->assertStringNotContainsString('M17 5H9.5', $checkoutBlade);
        $this->assertStringNotContainsString('💵', $checkoutBlade);
        $this->assertStringContainsString('<path d="m6 13 8.5 8"/>', $checkoutBlade);

        $profileBlade = file_get_contents(resource_path('views/frontend/account/profile.blade.php'));
        $this->assertStringNotContainsString('💸', $profileBlade);
        $this->assertStringContainsString('<path d="m6 13 8.5 8"/>', $profileBlade);
    }
}
