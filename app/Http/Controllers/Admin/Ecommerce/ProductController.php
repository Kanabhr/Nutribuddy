<?php

namespace App\Http\Controllers\Admin\Ecommerce;

use App\Http\Controllers\Admin\ResourceIndexFallbacks;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\Ecommerce\BulkDeleteProductsRequest;
use App\Http\Requests\Admin\Ecommerce\StoreProductRequest;
use App\Http\Requests\Admin\Ecommerce\UpdateProductInventoryRequest;
use App\Http\Requests\Admin\Ecommerce\UpdateProductProblemSolutionRequest;
use App\Http\Requests\Admin\Ecommerce\UpdateProductRequest;
use App\Models\Attribute;
use App\Models\Category;
use App\Models\Ingredient;
use App\Models\Product;
use App\Models\ProductImage;
use App\Models\ProductVariant;
use App\Models\TaxRate;
use App\Services\Ecommerce\ProductContentService;
use App\Services\Ecommerce\ProductManagementService;
use App\Services\Payments\CashfreeSubscriptionService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class ProductController extends Controller
{
    use ResourceIndexFallbacks;

    public function index(Request $request): View
    {
        $query = Product::with(['category', 'taxRate', 'images'])->withLiveStock();
        if ($request->filled('category_id')) {
            $query->where('category_id', $request->category_id);
        }
        if ($request->filled('search')) {
            $term = trim((string) $request->input('search'));
            $query->where(function ($q) use ($term) {
                $q->where('name', 'like', "%{$term}%")
                    ->orWhere('sku', 'like', "%{$term}%");
            });
        }

        return view('admin.ecommerce.products.index', [
            'products' => $query->latest()->paginate(25)->withQueryString(),
            'trashCount' => Product::onlyTrashed()->count(),
            'categories' => Category::where('is_active', true)->orderBy('name')->get(['id', 'name']),
            'taxRates' => TaxRate::where('is_active', true)->orderBy('sort_order')->get(['id', 'name', 'rate']),
        ]);
    }

    public function trash(Request $request): View
    {
        $query = Product::onlyTrashed()->with(['category', 'taxRate', 'images'])->withLiveStock();
        if ($request->filled('category_id')) {
            $query->where('category_id', $request->category_id);
        }
        if ($request->filled('search')) {
            $term = trim((string) $request->input('search'));
            $query->where(function ($q) use ($term) {
                $q->where('name', 'like', "%{$term}%")
                    ->orWhere('sku', 'like', "%{$term}%");
            });
        }

        return view('admin.ecommerce.products.trash', [
            'products' => $query->latest('deleted_at')->paginate(25)->withQueryString(),
            'activeCount' => Product::count(),
            'categories' => Category::where('is_active', true)->orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function create(): View
    {
        return view('admin.ecommerce.products.create', [
            'categories' => Category::where('is_active', true)->orderBy('name')->get(['id', 'name']),
            'taxRates' => TaxRate::where('is_active', true)->orderBy('sort_order')->get(['id', 'name', 'rate']),
            'attributes' => Attribute::where('is_active', true)->orderBy('position')->orderBy('name')->get(),
            'availableIngredients' => Ingredient::with('category:id,name')->where('is_active', true)->orderBy('sort_order')->orderBy('main_heading')->get(['id', 'ingredient_category_id', 'main_heading', 'short_heading']),
            'availableVariants' => ProductVariant::with(['product:id,name'])->withLiveStock()
                ->where('is_active', true)
                ->get(),
        ]);
    }

    public function store(StoreProductRequest $request, ProductManagementService $products): RedirectResponse
    {
        $validated = $request->validated();
        $response = $products->store($request, $validated);
        $this->flashHighShippingWarningIfApplicable($validated);

        return $response;
    }

    public function edit(Product $product, ProductContentService $content): View|RedirectResponse
    {
        if ($product->is_combo) {
            return redirect()->route('admin.ecommerce.combos.edit', $product);
        }

        $product->load(['comboItems.childVariant.product', 'subscriptionPlans', 'ingredients', 'inventory']);
        $product->loadSum(
            ['batches as direct_valid_batch_qty' => fn ($q) => $q->whereNull('product_variant_id')->active()->notExpired()],
            'qty_available'
        );
        $product->load([
            'variants' => fn ($q) => $q->withLiveStock(),
            'comboItems.childVariant' => fn ($q) => $q->withLiveStock(),
        ]);

        return view('admin.ecommerce.products.edit', [
            'product' => $product,
            'categories' => Category::where('is_active', true)->orderBy('name')->get(['id', 'name']),
            'taxRates' => TaxRate::where('is_active', true)->orderBy('sort_order')->get(['id', 'name', 'rate']),
            'attributes' => Attribute::where('is_active', true)->orderBy('position')->orderBy('name')->get(),
            'availableIngredients' => Ingredient::with('category:id,name')->where('is_active', true)->orderBy('sort_order')->orderBy('main_heading')->get(['id', 'ingredient_category_id', 'main_heading', 'short_heading']),
            'problemSolutionDefaults' => $content->defaultProblemSolutionContent(),
            'availableVariants' => ProductVariant::with(['product:id,name'])->withLiveStock()
                ->where('is_active', true)
                ->get(),
        ]);
    }

    public function problemSolutionIndex(Request $request, ProductContentService $content): View
    {
        $allProducts = Product::with(['category', 'images'])->latest()->get();
        $product = $request->filled('product_id')
            ? $allProducts->firstWhere('id', (int) $request->product_id)
            : $allProducts->first();
        if (! $product) {
            $product = $allProducts->first();
        }

        return view('admin.ecommerce.products.problem-solution', [
            'product' => $product,
            'products' => $allProducts,
            'defaults' => $content->defaultProblemSolutionContent(),
            'isProblemSolutionHub' => true,
        ]);
    }

    public function problemSolution(Product $product, ProductContentService $content): View
    {
        return view('admin.ecommerce.products.problem-solution', [
            'product' => $product,
            'defaults' => $content->defaultProblemSolutionContent(),
        ]);
    }

    public function updateProblemSolution(UpdateProductProblemSolutionRequest $request, Product $product, ProductManagementService $products): RedirectResponse
    {
        return $products->updateProblemSolution($request, $product, $request->validated());
    }

    public function update(UpdateProductRequest $request, Product $product, ProductManagementService $products): RedirectResponse
    {
        $validated = $request->validated();
        $response = $products->update($request, $product, $validated);
        $this->flashHighShippingWarningIfApplicable($validated);

        return $response;
    }

    private function flashHighShippingWarningIfApplicable(array $validated): void
    {
        $price = (float) ($validated['base_price'] ?? 0);
        $shipping = (float) ($validated['shipping_price'] ?? 0);
        if ($price > 0 && $shipping >= ($price * 0.5)) {
            session()->flash(
                'warning',
                'Shipping (INR '.number_format($shipping, 2).') is 50% or more of selling price (INR '.number_format($price, 2).'). Checkout uses store-wide order shipping rules.'
            );
        }
    }

    public function destroy(Product $product, ProductManagementService $products): RedirectResponse
    {
        return $products->destroy($product);
    }

    public function restore(int $product, ProductManagementService $products): RedirectResponse
    {
        return $products->restore($product);
    }

    public function forceDestroy(int $product, ProductManagementService $products): RedirectResponse
    {
        return $products->forceDestroy($product);
    }

    public function bulkForceDestroy(BulkDeleteProductsRequest $request, ProductManagementService $products): RedirectResponse
    {
        return $products->bulkForceDestroy($request->validated());
    }

    public function updateInventory(UpdateProductInventoryRequest $request, Product $product, ProductManagementService $products): RedirectResponse
    {
        return $products->updateInventory($product, $request->validated());
    }

    public function deleteImage(ProductImage $image, ProductManagementService $products): RedirectResponse
    {
        return $products->deleteImage($image);
    }

    public function syncSubscriptionPlans(Product $product, CashfreeSubscriptionService $cashfree): RedirectResponse
    {
        $summary = $cashfree->syncAllPlansForProduct($product, true);

        if ($summary['failed'] > 0) {
            $reason = ! empty($summary['errors']) ? implode(' | ', array_unique($summary['errors'])) : 'Check Cashfree credentials and logs.';

            return back()->with('warning', "Synced {$summary['synced']} plan(s); {$summary['failed']} failed ({$reason}).");
        }

        return back()->with('success', "All {$summary['synced']} subscription plan(s) synced with Cashfree.");
    }
}
