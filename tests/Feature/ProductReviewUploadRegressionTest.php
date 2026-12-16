<?php

namespace Tests\Feature;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\ProductReview;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ProductReviewUploadRegressionTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');
    }

    public function test_review_uploads_are_saved_with_the_pending_review_and_existing_redirect_contract(): void
    {
        $product = Product::factory()->create();
        $user = $this->buyerOf($product);

        $this->actingAs($user)
            ->post(route('reviews.store', $product), [
                'rating' => 5,
                'comment' => 'Helpful product',
                'review_images' => [UploadedFile::fake()->image('review.jpg')],
                'review_video' => UploadedFile::fake()->create('review.mp4', 100, 'video/mp4'),
            ])
            ->assertRedirect()
            ->assertSessionHas('success', 'Your review has been submitted and is awaiting approval.');

        $review = ProductReview::firstOrFail();
        $this->assertSame($user->id, $review->user_id);
        $this->assertFalse($review->is_active);
        $this->assertCount(1, $review->images);
        Storage::disk('public')->assertExists($review->image_path);
        Storage::disk('public')->assertExists($review->video_path);
    }

    public function test_non_buyer_and_duplicate_reviewer_cannot_submit_review(): void
    {
        $product = Product::factory()->create();
        $nonBuyer = User::factory()->create();
        $buyer = $this->buyerOf($product);

        $this->actingAs($nonBuyer)
            ->post(route('reviews.store', $product), [
                'rating' => 5,
                'comment' => 'Never bought this',
            ])
            ->assertForbidden();

        ProductReview::create([
            'product_id' => $product->id,
            'user_id' => $buyer->id,
            'rating' => 5,
            'comment' => 'First review',
            'is_active' => false,
        ]);

        $this->actingAs($buyer)
            ->post(route('reviews.store', $product), [
                'rating' => 4,
                'comment' => 'Duplicate review',
            ])
            ->assertForbidden();

        $this->assertDatabaseCount('product_reviews', 1);
    }
    
    private function buyerOf(Product $product, string $status = 'delivered'): User
    {
        $user = User::factory()->create();
        $order = Order::factory()->create(['user_id' => $user->id, 'status' => $status]);
                OrderItem::factory()->create([
            'order_id' => $order->id,
            'product_id' => $product->id,
            'product_name' => $product->name,
            'sku' => 'TEST-SKU-'.$product->id,
        ]);

        return $user;
    }

    public function test_product_page_review_box_depends_on_purchase_state(): void
    {
        $product = Product::factory()->create();
        $url = route('product.show', $product->slug);

        // Guest
        $this->get($url)->assertOk()->assertSee('Please log in to review this product.');

        // Logged in, no purchase
        $this->actingAs(User::factory()->create())->get($url)->assertOk()
            ->assertSee('Only customers who have received this product can review it.');

        // Order not yet delivered
        $this->actingAs($this->buyerOf($product, 'processing'))->get($url)->assertOk()
            ->assertSee('Only customers who have received this product can review it.');

        // Delivered order: form is shown
        $this->actingAs($this->buyerOf($product))->get($url)->assertOk()
            ->assertSee('Post review')
            ->assertSee(route('reviews.store', $product->id), false);
    }

    public function test_product_page_shows_already_reviewed_note(): void
    {
        $product = Product::factory()->create();
        $buyer = $this->buyerOf($product);
        ProductReview::create([
            'product_id' => $product->id, 'user_id' => $buyer->id, 'rating' => 5,
            'comment' => 'Nice', 'is_active' => false,
        ]);

        $this->actingAs($buyer)->get(route('product.show', $product->slug))->assertOk()
            ->assertSee('you have already reviewed this product')
            ->assertDontSee('Post review');
    }

    public function test_user_reviews_page_renders_table_responsive_cards_pending_filter_and_backend_pagination(): void
    {
        $user = User::factory()->create();
        $pendingProduct = Product::factory()->create(['name' => 'Pending Vitamin Gummies']);
        $reviewedProduct = Product::factory()->create(['name' => 'Already Reviewed Drops']);

        foreach ([$pendingProduct, $reviewedProduct] as $prod) {
            $order = Order::factory()->create(['user_id' => $user->id, 'status' => 'delivered']);
            OrderItem::factory()->create([
                'order_id' => $order->id,
                'product_id' => $prod->id,
                'product_name' => $prod->name,
                'sku' => 'REV-SKU-' . $prod->id,
            ]);
        }

        // Create 12 reviews for pagination check (first on the already-reviewed delivered product).
        ProductReview::create([
            'product_id' => $reviewedProduct->id,
            'user_id' => $user->id,
            'rating' => 5,
            'comment' => 'Oldest review comment 01',
            'is_active' => true,
        ])->forceFill(['created_at' => now()->subDays(20)])->save();

        for ($i = 2; $i <= 12; $i++) {
            $p = Product::factory()->create(['name' => "History Product {$i}"]);
            ProductReview::create([
                'product_id' => $p->id,
                'user_id' => $user->id,
                'rating' => 4,
                'comment' => "Review comment {$i}",
                'is_active' => $i % 2 === 0,
            ])->forceFill(['created_at' => now()->subDays(20 - $i)])->save();
        }

        // Page 1 shows Pending product (Rate Now), hides already reviewed product from Pending, shows table + mobile cards + page 1 of 12 reviews.
        $page1 = $this->actingAs($user)->get(route('user.reviews.index'));
        $page1->assertOk()
            ->assertSee('Pending Vitamin Gummies')
            ->assertSee('Rate Now')
            ->assertSee('class="orders-table"', false)
            ->assertSee('class="mobile-orders"', false)
            ->assertSee('Showing 1 to 10 of 12 reviews')
            ->assertSee('Review comment 12')
            ->assertDontSee('Oldest review comment 01');

        // Confirm Already Reviewed Drops is NOT in Pending list (only in review history).
        $html = $page1->getContent();
        $pendingStart = strpos($html, 'PENDING YOUR REVIEW');
        $historyStart = strpos($html, 'MY REVIEW HISTORY TABLE');
        $this->assertNotFalse($pendingStart);
        $this->assertNotFalse($historyStart);
        $pendingSection = substr($html, $pendingStart, $historyStart - $pendingStart);
        $this->assertStringContainsString('Pending Vitamin Gummies', $pendingSection);
        $this->assertStringNotContainsString('Already Reviewed Drops', $pendingSection);

        // Page 2 shows remaining 2 older reviews.
        $this->actingAs($user)
            ->get(route('user.reviews.index', ['page' => 2]))
            ->assertOk()
            ->assertSee('Showing 11 to 12 of 12 reviews')
            ->assertSee('Oldest review comment 01');

        // Status filter preserves backend pagination query.
        $this->actingAs($user)
            ->get(route('user.reviews.index', ['status' => 'pending']))
            ->assertOk()
            ->assertSee('Pending Approval')
            ->assertDontSee('Oldest review comment 01');
    }
}
