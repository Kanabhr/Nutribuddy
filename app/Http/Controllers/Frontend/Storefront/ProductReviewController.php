<?php

namespace App\Http\Controllers\Frontend\Storefront;

use App\Http\Controllers\Controller;
use App\Http\Requests\Frontend\StoreProductReviewRequest;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\ProductReview;
use App\Services\Storefront\ProductReviewService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class ProductReviewController extends Controller
{
    public function store(StoreProductReviewRequest $request, Product $product, ProductReviewService $reviews)
    {
        $validated = $request->validated();
        $reviews->create(
            $product,
            (int) Auth::id(),
            $validated,
            $request->file('review_images', []),
            $request->file('review_video'),
        );

        return back()->with('success', 'Your review has been submitted and is awaiting approval.');
    }

    public function userIndex(Request $request)
    {
        $userId = Auth::id();
        $statusFilter = $request->string('status')->toString();

        $purchasedProducts = OrderItem::whereHas('order', function ($query) use ($userId) {
            $query->where('user_id', $userId)
                ->whereIn('status', ['delivered', 'completed']);
        })
            ->with(['product' => function ($query) use ($userId) {
                $query->with([
                    'primaryImage',
                    'category:id,name',
                    'reviews' => function ($reviewQuery) use ($userId) {
                        $reviewQuery->where('user_id', $userId);
                    },
                ]);
            }])
            ->get()
            ->unique('product_id')
            ->pluck('product')
            ->filter(fn ($product) => $product && $product->reviews->isEmpty())
            ->values();

        $userReviews = ProductReview::where('user_id', $userId)
            ->with('product.primaryImage')
            ->when($statusFilter === 'published', fn ($q) => $q->where('is_active', true))
            ->when($statusFilter === 'pending', fn ($q) => $q->where('is_active', false))
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate(10)
            ->withQueryString();

        return view('frontend.account.reviews', compact('purchasedProducts', 'userReviews', 'statusFilter'));
    }
}
