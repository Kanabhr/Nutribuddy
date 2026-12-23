<?php

namespace App\Http\Controllers\Frontend\Storefront;

use App\Http\Controllers\Controller;
use App\Models\Product;
use App\Models\Setting;
use App\Services\Storefront\ProductSearchService;
use App\Services\Storefront\ProductDetailViewService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;

class ProductController extends Controller
{
    public function index(Request $request, ProductSearchService $search)
    {
        $rawQuery = $request->query('q');
        $searchQuery = is_string($rawQuery) ? trim(mb_substr($rawQuery, 0, ProductSearchService::MAX_QUERY_LENGTH)) : '';
        $perPage = min(max((int) $request->integer('per_page', 24), 12), 48);

        $catalogMeta = Cache::remember('storefront.product_catalog_meta.v3', now()->addMinutes(10), function () {
            $products = Product::query()
                ->where('is_active', true)
                ->with([
                    'category:id,name,slug,deleted_at',
                    'taxRate:id,rate,show_in_checkout',
                    'variants' => fn($query) => $query
                        ->select(['id', 'product_id', 'price', 'compare_at_price', 'is_default', 'is_active', 'position'])
                        ->where('is_active', true)
                        ->orderBy('position')
                        ->orderBy('id'),
                ])
                ->select(['id', 'category_id', 'base_price', 'tax_rate_id', 'is_variant_enabled'])
                ->get();

            $categoryCounts = $products
                ->groupBy(fn($item) => $item->category->slug ?? 'uncategorized')
                ->map(fn($items, $slug) => [
                    'slug' => $slug,
                    'name' => $items->first()->category->name ?? 'Uncategorized',
                    'count' => $items->count(),
                ])
                ->sortBy('name')
                ->values();

            // Calculate prices using the same logic as cards: default variant price
            $prices = $products->map(function ($item) {
                if ($item->is_variant_enabled && $item->variants->isNotEmpty()) {
                    $variant = $item->variants->firstWhere('is_default', true) ?: $item->variants->first();

                    return (float) ($variant?->display_price ?? $item->display_price);
                }

                return (float) $item->display_price;
            });

            return [
                'categoryCounts' => $categoryCounts,
                'totalProducts' => $products->count(),
                'minPrice' => max(0, (int) floor($prices->min() ?? 0)),
                'maxPrice' => max(0, (int) ceil($prices->max() ?? 0)),
            ];
        });

        $type = strtolower(trim((string) ($request->input('type') ?: $request->input('tab') ?: 'all')));

        $productsQuery = Product::where('is_active', true)
            ->select([
                'id',
                'category_id',
                'tax_rate_id',
                'name',
                'slug',
                'sku',
                'short_description',
                'base_price',
                'compare_at_price',
                'shipping_price',
                'is_active',
                'is_combo',
                'combo_tagline',
                'combo_badge',
                'is_featured',
                'flavor',
                'pack_size',
                'age_group',
                'dosage',
                'card_image_path',
                'card_hover_image_path',
                'tags',
                'deleted_at',
                'is_variant_enabled',
            ]);

        if (in_array($type, ['combos', 'combo'], true)) {
            $productsQuery->where('is_combo', true);
        } elseif (in_array($type, ['individual', 'single'], true)) {
            $productsQuery->where(function ($q) {
                $q->where('is_combo', false)->orWhereNull('is_combo');
            });
        }

        $search->apply($productsQuery, $searchQuery);

        $products = $productsQuery
            ->with([
                'primaryImage:id,product_id,image_path,is_primary',
                'category:id,name,slug,deleted_at',
                'images:id,product_id,image_path,is_primary,sort_order',
                'taxRate:id,rate,show_in_checkout',
                'inventory',
                'variants' => fn($query) => $query
                    ->select(['id', 'product_id', 'name', 'sku', 'attributes', 'price', 'compare_at_price', 'is_default', 'is_active', 'position', 'image_path'])
                    ->where('is_active', true)
                    ->withLiveStock()
                    ->orderBy('position')
                    ->orderBy('id'),
                'comboItems.childVariant' => fn($query) => $query->withLiveStock(),
                'comboItems.childVariant.product',
                'subscriptionPlans' => fn($query) => $query->where('is_active', true)->orderBy('sort_order'),
            ])
            ->withCount(['reviews' => fn($query) => $query->where('is_active', true)])
            ->withAvg(['reviews' => fn($query) => $query->where('is_active', true)], 'rating')
            ->orderBy('id')
            ->latest('id')
            ->paginate($perPage)
            ->withQueryString();

        return response()
            ->view('pages.all-products', [
                'products' => $products,
                'categoryCounts' => $catalogMeta['categoryCounts'],
                'totalProducts' => $catalogMeta['totalProducts'],
                'minPrice' => $catalogMeta['minPrice'],
                'maxPrice' => max($catalogMeta['minPrice'], $catalogMeta['maxPrice']),
                'searchQuery' => $searchQuery,
            ]);
    }

    public function search(Request $request)
    {
        $q = $request->query('q');

        return redirect()->route('product', is_string($q) && trim($q) !== '' ? ['q' => trim($q)] : []);
    }

    public function show($slug, ProductDetailViewService $pdpViewService)
    {
        $product = $pdpViewService->loadActiveProductBySlug((string) $slug);
        $viewData = $pdpViewService->build($product, auth()->check() ? (int) auth()->id() : null);

        return response()->view('pages.product', $viewData);
    }

    public function checkPincode(Request $request, ProductDetailViewService $pdpViewService): JsonResponse
    {
        $pincode = trim((string) $request->query('pincode', ''));
        $pattern = (string) config('storefront.pincode.pattern', '/^\d{6}$/');

        if (!preg_match($pattern, $pincode)) {
            return response()->json([
                'valid' => false,
                'message' => __('product.offers.pincode_invalid'),
            ], 422);
        }

        $minDays = max(0, (int) Setting::get('delivery_min_days', config('storefront.shipping.delivery_min_days', 2)));
        $maxDays = max($minDays, (int) Setting::get('delivery_max_days', config('storefront.shipping.delivery_max_days', 4)));
        $freeShippingThreshold = (float) Setting::get('free_shipping_threshold', config('storefront.shipping.free_shipping_threshold', 500));

        $start = Carbon::now()->addDays($minDays)->translatedFormat('j F');
        $end = Carbon::now()->addDays($maxDays)->translatedFormat('j F');
        $shippingLabel = __('product.offers.free_shipping_badge', [
            'threshold' => $pdpViewService->formatMoney($freeShippingThreshold),
        ]);

        $codAvailable = filter_var(
            Setting::get('cod_enabled', config('storefront.shipping.cod_available', true)),
            FILTER_VALIDATE_BOOLEAN
        );

        return response()->json([
            'valid' => true,
            'pincode' => $pincode,
            'cod_available' => $codAvailable,
            'free_shipping_threshold' => $freeShippingThreshold,
            'delivery_start' => $start,
            'delivery_end' => $end,
            'message' => __('product.offers.pincode_valid', [
                'start' => $start,
                'end' => $end,
                'shipping' => $shippingLabel,
            ]),
        ]);
    }
}
