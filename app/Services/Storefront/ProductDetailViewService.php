<?php

namespace App\Services\Storefront;

use App\Models\Coupon;
use App\Models\ExpertEndorsement;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\ProductSubscriptionPlan;
use App\Models\Setting;
use App\Services\Loyalty\CoinRewardCalculator;
use App\Services\PricingService;
use App\Support\ExpertEndorsementConfig;
use App\Support\HtmlSanitizer;
use App\Support\StorefrontCache;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class ProductDetailViewService
{
    public function __construct(
        private readonly ProductReviewService $reviewService
    ) {}

    public function loadActiveProductBySlug(string $slug): Product
    {
        return Product::with($this->productEagerLoads())
            ->where('slug', $slug)
            ->where('is_active', true)
            ->firstOrFail();
    }

    public function loadProductByIdForPreview(int $productId): Product
    {
        return Product::with($this->productEagerLoads())
            ->findOrFail($productId);
    }

    /**
     * Prepare all view data required by the Product Detail Page without Blade queries or hardcoded business values.
     *
     * @return array<string, mixed>
     */
    public function build(Product $product, ?int $authUserId = null): array
    {
        $pdpVersion = StorefrontCache::pdpVersion();
        $relatedLimit = max(1, (int) config('storefront.related_products_limit', 8));

        $relatedProducts = Cache::remember(
            "storefront.pdp.related.{$pdpVersion}.{$product->id}.{$relatedLimit}",
            now()->addMinutes(10),
            function () use ($product, $relatedLimit) {
                $items = $this->relatedProductsQuery($product->id)
                    ->where('category_id', $product->category_id)
                    ->limit($relatedLimit)
                    ->get();

                if ($items->count() < $relatedLimit) {
                    $fallbackProducts = $this->relatedProductsQuery($product->id)
                        ->whereNotIn('id', $items->pluck('id'))
                        ->limit($relatedLimit - $items->count())
                        ->get();

                    $items = $items->concat($fallbackProducts);
                }

                return $items;
            }
        );

        $sharedCatalog = Cache::remember(
            "storefront.pdp.shared_catalog.{$pdpVersion}",
            now()->addMinutes(10),
            function (): array {
                $familyProducts = Product::query()
                    ->where('is_active', true)
                    ->where(function ($query) {
                        $query->where('is_combo', false)->orWhereNull('is_combo');
                    })
                    ->with([
                        'primaryImage',
                        'category',
                        'images',
                        'taxRate',
                        'variants' => fn ($query) => $query
                            ->where('is_active', true)
                            ->with(['inventory', 'product.taxRate'])
                            ->orderBy('position')
                            ->orderBy('id'),
                        'subscriptionPlans' => fn ($query) => $query->where('is_active', true)->orderBy('sort_order')->orderBy('duration_months'),
                    ])
                    ->orderByDesc('is_featured')
                    ->orderBy('id')
                    ->get();

                $familyComboProducts = Product::query()
                    ->where('is_active', true)
                    ->where('is_combo', true)
                    ->with([
                        'primaryImage',
                        'category',
                        'images',
                        'taxRate',
                        'variants' => fn ($query) => $query
                            ->where('is_active', true)
                            ->with(['inventory', 'product.taxRate'])
                            ->orderBy('position')
                            ->orderBy('id'),
                        'comboItems.childVariant.product.primaryImage',
                        'comboItems.childVariant.product.images',
                        'comboItems.childVariant.inventory',
                        'subscriptionPlans' => fn ($query) => $query->where('is_active', true)->orderBy('sort_order')->orderBy('duration_months'),
                    ])
                    ->orderByDesc('is_featured')
                    ->orderBy('id')
                    ->get();

                $storewideSubscriptionPlans = ProductSubscriptionPlan::query()
                    ->whereNull('product_id')
                    ->where('is_active', true)
                    ->orderBy('sort_order')
                    ->orderBy('duration_months')
                    ->get();

                return compact('familyProducts', 'familyComboProducts', 'storewideSubscriptionPlans');
            }
        );

        $familyProducts = $sharedCatalog['familyProducts'];
        $familyComboProducts = $sharedCatalog['familyComboProducts'];
        $storewideSubscriptionPlans = $sharedCatalog['storewideSubscriptionPlans'];

        if (! $product->is_combo) {
            $familyProducts = collect([$product])
                ->concat($familyProducts->where('id', '!=', $product->id))
                ->unique('id')
                ->values();
        }

        $reviewState = 'guest';
        $userReview = null;
        if ($authUserId !== null) {
            $userReview = $this->reviewService->existingReview($product, $authUserId);
            if ($userReview) {
                $reviewState = 'already_reviewed';
            } elseif ($this->reviewService->hasPurchased($product, $authUserId)) {
                $reviewState = 'can_review';
            } else {
                $reviewState = 'not_purchased';
            }
        }

        $currencySymbol = (string) config('storefront.currency_symbol', '₹');
        $currencyLocale = (string) config('storefront.currency_locale', 'en-IN');
        $defaultImageUrl = Product::resolveImageUrl(null, (string) config('storefront.default_product_image', 'img/product2.png'))
            ?: asset((string) config('storefront.default_product_image', 'img/product2.png'));

        $galleryUrls = $this->resolveGalleryUrls($product, $defaultImageUrl);
        $mainGalleryImageUrl = $galleryUrls->first() ?: $defaultImageUrl;

        $variantState = $this->buildVariantState($product);
        $initialPrice = (float) $variantState['initialPrice'];
        $initialComparePrice = (float) $variantState['initialComparePrice'];

        $subscriptionData = $this->buildSubscriptionData(
            $product,
            $storewideSubscriptionPlans,
            $initialPrice,
            $initialComparePrice,
            $currencySymbol
        );

        $shippingAndOffers = $this->buildShippingAndOffers($currencySymbol);
        $reviewsSummary = $this->buildReviewsSummary($product);
        $ingredientSection = $this->buildIngredientSection($product);
        $expertEndorsements = $this->loadExpertEndorsements($product);

        $transformSection = $this->buildTransformSection($product);
        $featuresSection = $this->buildFeaturesSection($product);
        $problemSection = $this->buildProblemSection($product);
        $formulaSection = $this->buildFormulaSection($product);
        $benefitsSection = $this->buildBenefitsSection($product);
        $featureTags = $this->buildFeatureTags($product);
        $familyCards = $this->buildFamilySectionData($product, $familyProducts, $familyComboProducts, $storewideSubscriptionPlans, $defaultImageUrl);

        $seo = [
            'title' => trim((string) ($product->meta_title ?: ($product->name.' | '.config('app.name', 'NutriBuddy')))),
            'description' => trim((string) ($product->meta_description ?: Str::limit(strip_tags((string) ($product->short_description ?: $product->description)), 160))),
            'keywords' => trim((string) ($product->meta_keywords ?? '')),
            'ogImage' => $mainGalleryImageUrl,
            'url' => route('product.show', $product->slug),
        ];

        $taxNote = $this->resolveTaxNote($product);

        $pdpJsConfig = [
            'enabled' => true,
            'productId' => (string) $product->id,
            'selectedVariantId' => (string) ($variantState['defVariant']?->id ?? ''),
            'variants' => $variantState['frontendVariants'],
            'initialAvailable' => $variantState['initialAvailable'],
            'maxCartQty' => $variantState['initialMaxQty'],
            'subscriptionPlans' => $subscriptionData['plans'],
            'subscribeCheckoutUrl' => route('subscribe.checkout'),
            'checkoutUrl' => route('checkout.index'),
            'cartUrl' => route('user.cart.index'),
            'cartStoreUrl' => route('user.cart.store'),
            'cartItemBaseUrl' => url('/user/cart/items'),
            'pincodeCheckUrl' => route('storefront.pincode.check'),
            'currencySymbol' => $currencySymbol,
            'currencyLocale' => $currencyLocale,
            'defaultProductImage' => $defaultImageUrl,
            'selectedAttributes' => $variantState['initialSelectedAttributes'],
            'isLoggedIn' => $authUserId !== null,
            'fallbackCartMeta' => [
                'product_name' => $product->name,
                'variant_name' => $variantState['initialSelectedLabel'],
                'image' => $mainGalleryImageUrl,
                'unit_price' => $initialPrice,
                'product_url' => route('product.show', $product->slug),
            ],
            'i18n' => [
                'available' => __('product.variants.available'),
                'outOfStock' => __('product.variants.out_of_stock'),
                'outOfStockTitle' => __('product.variants.out_of_stock_title'),
                'selectAvailableOptions' => __('product.variants.select_available_options'),
                'addToCart' => __('product.purchase.add_to_cart'),
                'addToCartPlus' => __('product.purchase.add_to_cart_plus'),
                'adding' => __('product.purchase.adding'),
                'added' => __('product.purchase.added'),
                'addedToast' => __('product.purchase.added_toast'),
                'addedShortToast' => __('product.purchase.added_short_toast'),
                'unableToAdd' => __('product.purchase.unable_to_add'),
                'chooseOptionFirst' => __('product.purchase.choose_option_first'),
                'selectPlan' => __('product.purchase.select_plan'),
                'selectPlanTitle' => __('product.purchase.select_plan_title'),
                'selectValidVariant' => __('product.purchase.select_valid_variant'),
                'cartLoading' => __('product.purchase.cart_loading'),
                'stockLimitWarning' => __('product.purchase.stock_limit_warning'),
                'subscriptionPreview' => __('product.purchase.subscription_preview'),
                'oneTimePurchase' => __('product.purchase.one_time'),
                'startSubscriptionTemplate' => __('product.purchase.start_subscription'),
                'month1Today' => __('product.purchase.month_1_today'),
                'monthNTemplate' => __('product.purchase.month_n'),
                'monthlyDeliveriesTemplate' => __('product.purchase.monthly_deliveries'),
                'planSavingTemplate' => __('product.purchase.plan_saving_note'),
                'earnCoinsTemplate' => __('product.pricing.earn_coins', ['coins' => ':coins', 'coin_name' => (string) config('storefront.loyalty.coin_name', 'NB Coins')]),
                'saveLabelTemplate' => __('product.pricing.save_label'),
                'discountBadgeTemplate' => __('product.badges.discount_off'),
                'couponAppliedTemplate' => __('product.offers.coupon_applied_toast'),
                'readMore' => __('product.ingredients.read_more'),
                'readLess' => __('product.ingredients.read_less'),
                'pincodeInvalid' => __('product.offers.pincode_invalid'),
            ],
        ];

        return compact(
            'product',
            'relatedProducts',
            'familyProducts',
            'familyComboProducts',
            'storewideSubscriptionPlans',
            'reviewState',
            'userReview',
            'seo',
            'currencySymbol',
            'defaultImageUrl',
            'galleryUrls',
            'mainGalleryImageUrl',
            'variantState',
            'subscriptionData',
            'shippingAndOffers',
            'reviewsSummary',
            'ingredientSection',
            'expertEndorsements',
            'transformSection',
            'featuresSection',
            'problemSection',
            'formulaSection',
            'benefitsSection',
            'featureTags',
            'familyCards',
            'taxNote',
            'pdpJsConfig'
        );
    }

    public function formatMoney(float|int $amount, ?string $symbol = null): string
    {
        $currencySymbol = $symbol ?? (string) config('storefront.currency_symbol', '₹');

        return $currencySymbol.number_format((float) $amount, 0);
    }

    /** @return array<int|string, mixed> */
    private function productEagerLoads(): array
    {
        return [
            'category',
            'taxRate',
            'inventory',
            'primaryImage',
            'images',
            'variants' => fn ($query) => $query->orderBy('position')->orderBy('id'),
            'variants.inventory',
            'variants.product.taxRate',
            'reviews' => fn ($query) => $query->where('is_active', true)->latest(),
            'reviews.user',
            'ingredients' => fn ($query) => $query
                ->where('is_active', true)
                ->orderBy('sort_order')
                ->orderBy('id'),
            'ingredients.benefits',
            'ingredients.category',
            'comboItems.childVariant.product.primaryImage',
            'comboItems.childVariant.product.images',
            'comboItems.childVariant.product.ingredients' => fn ($query) => $query
                ->where('is_active', true)
                ->orderBy('sort_order')
                ->orderBy('id'),
            'comboItems.childVariant.product.ingredients.benefits',
            'comboItems.childVariant.product.ingredients.category',
            'comboItems.childVariant.inventory',
            'subscriptionPlans' => fn ($query) => $query->where('is_active', true)->orderBy('sort_order')->orderBy('duration_months'),
            'subscriptionPlans.freeGiftVariant',
        ];
    }

    private function relatedProductsQuery(int $excludeProductId)
    {
        return Product::query()
            ->where('id', '!=', $excludeProductId)
            ->where('is_active', true)
            ->with(['primaryImage', 'category', 'images', 'taxRate', 'variants.inventory', 'variants.product.taxRate'])
            ->withCount(['reviews' => fn ($query) => $query->where('is_active', true)])
            ->withAvg(['reviews' => fn ($query) => $query->where('is_active', true)], 'rating');
    }

    private function resolveFirstOwnImageUrl(?Product $product, ?Product $currentProduct = null): ?string
    {
        if (! $product) {
            return null;
        }

        $primary = ($currentProduct !== null && $product->id === $currentProduct->id)
            ? ($product->images->firstWhere('is_primary', true) ?: $product->images->first())
            : ($product->primaryImage ?: $product->images->first());

        $candidates = array_merge(
            [$product->card_image_path, $primary?->image_path],
            $product->images->pluck('image_path')->all(),
            [$product->card_hover_image_path]
        );

        return Product::resolveFirstExistingImage($candidates);
    }

    private function resolveGalleryUrls(Product $product, string $defaultImageUrl): Collection
    {
        $galleryUrls = $product->images
            ->sortBy([['is_primary', 'desc'], ['sort_order', 'asc'], ['id', 'asc']])
            ->map(fn ($img) => Product::resolveImageUrl($img->image_path))
            ->filter()
            ->values();

        if ($galleryUrls->isEmpty()) {
            $cardFallback = Product::resolveFirstExistingImage(
                [$product->card_image_path, $product->card_hover_image_path]
            );

            if ($cardFallback !== null) {
                $galleryUrls = collect([$cardFallback]);
            } elseif ($product->is_combo) {
                $comboChildImages = $product->comboItems
                    ->map(fn ($comboItem) => $this->resolveFirstOwnImageUrl($comboItem->childVariant?->product))
                    ->filter()
                    ->unique()
                    ->values();

                $galleryUrls = $comboChildImages->isNotEmpty()
                    ? $comboChildImages
                    : collect([$defaultImageUrl]);
            } else {
                $galleryUrls = collect([$defaultImageUrl]);
            }
        }

        return $galleryUrls;
    }

    /** @return array<string, mixed> */
    private function buildVariantState(Product $product): array
    {
        $isAgeAttribute = static fn ($attributeName) => str_contains(strtolower(trim((string) $attributeName)), 'age')
            || str_contains(strtolower(trim((string) $attributeName)), 'suitable');
        $isSizeAttribute = static fn ($attributeName) => in_array(strtolower(trim((string) $attributeName)), ['size', 'pack size'], true);

        $variantProducts = $product->variants
            ->filter(fn ($variant) => $variant->is_active && ! empty($variant->attributes))
            ->values();

        $defVariant = $variantProducts->firstWhere('is_default', true)
            ?: $variantProducts->first()
            ?: $product->variants
                ->where('is_active', true)
                ->sortBy([['is_default', 'desc'], ['position', 'asc'], ['id', 'asc']])
                ->first();

        $initialPrice = (float) ($defVariant ? $defVariant->display_price : $product->display_price);
        $initialComparePrice = (float) ($defVariant ? ($defVariant->display_compare_price ?? 0) : ($product->display_compare_price ?? 0));

        $defVariantAttributes = is_array($defVariant?->attributes) ? $defVariant->attributes : [];
        $variantAge = collect($defVariantAttributes)->first(
            fn ($value, $key) => $isAgeAttribute($key) && trim((string) $value) !== ''
        );
        $variantPack = collect($defVariantAttributes)->first(
            fn ($value, $key) => $isSizeAttribute($key) && trim((string) $value) !== ''
        );
        $variantFlavour = collect($defVariantAttributes)->first(
            fn ($value, $key) => in_array(strtolower(trim((string) $key)), ['flavour', 'flavor'], true) && trim((string) $value) !== ''
        );

        $defAge = trim((string) ($product->age_group ?: ($variantAge ?? config('storefront.defaults.age_group', ''))));
        $defPack = trim((string) ($product->pack_size ?: ($variantPack ?? '')));
        $defFlavour = trim((string) ($product->flavor ?: ($variantFlavour ?? '')));
        $purchaseUnitLabel = $defPack !== '' ? $defPack : __('product.purchase.default_unit');

        $variantAttributeGroups = [];
        if (! empty($product->variant_types) && is_array($product->variant_types)) {
            $variantAttributeGroups = $product->variant_types;
        } else {
            foreach ($variantProducts as $variant) {
                foreach ($variant->attributes ?? [] as $name => $value) {
                    $variantAttributeGroups[$name] ??= [];
                    if ($value !== '' && ! in_array($value, $variantAttributeGroups[$name], true)) {
                        $variantAttributeGroups[$name][] = $value;
                    }
                }
            }
        }

        $ageVariantAttributeName = null;
        $ageVariantValues = [];
        foreach ($variantProducts as $variant) {
            foreach ($variant->attributes ?? [] as $attributeName => $value) {
                if (! $isAgeAttribute($attributeName) || trim((string) $value) === '') {
                    continue;
                }

                $ageVariantAttributeName ??= $attributeName;
                if (
                    strcasecmp(trim((string) $ageVariantAttributeName), trim((string) $attributeName)) === 0 &&
                    ! in_array($value, $ageVariantValues, true)
                ) {
                    $ageVariantValues[] = $value;
                }
            }
        }

        foreach (array_keys($variantAttributeGroups) as $attributeName) {
            if ($isAgeAttribute($attributeName)) {
                unset($variantAttributeGroups[$attributeName]);
            }
        }

        $hasAgeVariantGroup = $ageVariantAttributeName !== null && ! empty($ageVariantValues);
        if ($hasAgeVariantGroup) {
            $variantAttributeGroups[$ageVariantAttributeName] = $ageVariantValues;
        }

        $ageDisplayGroup = $hasAgeVariantGroup
            ? ['attribute' => $ageVariantAttributeName, 'values' => $ageVariantValues, 'is_static_age' => false]
            : ($defAge !== '' ? ['attribute' => null, 'values' => [$defAge], 'is_static_age' => true] : null);

        $variantDisplayGroups = [];
        $ageDisplayGroupInserted = false;
        foreach ($variantAttributeGroups as $attributeName => $values) {
            if ($isAgeAttribute($attributeName)) {
                continue;
            }

            $variantDisplayGroups[] = ['attribute' => $attributeName, 'values' => $values, 'is_static_age' => false];
            if ($isSizeAttribute($attributeName) && $ageDisplayGroup) {
                $variantDisplayGroups[] = $ageDisplayGroup;
                $ageDisplayGroupInserted = true;
            }
        }

        if (! $ageDisplayGroupInserted && $ageDisplayGroup) {
            $variantDisplayGroups[] = $ageDisplayGroup;
        }

        $initialSelectedAttributes = $defVariantAttributes;
        foreach ($variantAttributeGroups as $attrName => $values) {
            $hasGroupSelection = false;
            foreach ($initialSelectedAttributes as $k => $v) {
                if (strcasecmp(trim((string) $k), trim((string) $attrName)) === 0) {
                    $hasGroupSelection = true;
                    break;
                }
            }
            if (! $hasGroupSelection && ! empty($values)) {
                $initialSelectedAttributes[$attrName] = $values[0];
            }
        }

        $initialSelectedLabel = collect($initialSelectedAttributes)
            ->filter(fn ($value) => trim((string) $value) !== '')
            ->map(fn ($value, $key) => $key.': '.$value)
            ->implode(' / ');

        $maxCap = max(1, (int) config('storefront.max_cart_qty', 99));
        $comboStockLimit = $product->is_combo ? $this->comboAvailableQuantity($product) : null;
        $comboChildrenAvailable = ! $product->is_combo
            || $comboStockLimit === null
            || $comboStockLimit > 0;

        $frontendVariants = $variantProducts
            ->map(function ($variant) use ($maxCap, $product) {
            ->map(function ($variant) use ($maxCap, $comboStockLimit, $comboChildrenAvailable) {
                $attrs = is_array($variant->attributes) ? $variant->attributes : [];
                $price = (float) $variant->display_price;
                $comparePrice = (float) ($variant->display_compare_price ?? 0);
                $inv = $variant->inventory;
                $trackStock = (bool) ($inv?->track_stock ?? false);
                $availableQty = $trackStock
                    ? max(0, (int) ($inv?->stock_qty ?? 0) - (int) ($inv?->reserved_qty ?? 0))
                    : $maxCap;
                if ($comboStockLimit !== null) {
                    $availableQty = min($availableQty, $comboStockLimit);
                }
                $isInStock = (bool) ($inv?->is_in_stock ?? true);
                $variantImagePath = trim((string) ($variant->image_path ?? ''));
                $variantImageUrl = $variantImagePath !== ''
                    ? ($this->resolveSectionAsset($variantImagePath) ?: (Product::resolveImageUrl($variantImagePath) ?: null))
                    : null;

                return [
                    'id' => $variant->id,
                    'name' => $variant->name,
                    'sku' => $variant->sku,
                    'image' => $variantImageUrl,
                    'attributes' => $attrs,
                    'price' => $price,
                    'compare_price' => $comparePrice,
                    'save_amount' => max(0, $comparePrice - $price),
                    'discount_percent' => $comparePrice > $price ? round((($comparePrice - $price) / $comparePrice) * 100) : 0,
                    'coins' => CoinRewardCalculator::forAmount(PricingService::taxableAmountForUnit($product, $variant)),
                    'stock_qty' => $availableQty,
                    'track_stock' => $trackStock,
                    'is_in_stock' => $isInStock,
                    'available' => $comboChildrenAvailable && (! $trackStock || ($isInStock && $availableQty > 0)),
                ];
            })
            ->values();

        if ($frontendVariants->isNotEmpty()) {
            $firstMatch = $frontendVariants->firstWhere('id', $defVariant?->id) ?: $frontendVariants->first();
            $initialAvailable = (bool) ($firstMatch['available'] ?? true);
            $initialMaxQty = $initialAvailable
                ? max(1, min($maxCap, (int) ($firstMatch['stock_qty'] ?? $maxCap)))
                : 0;
        } else {
            $parentInv = $defVariant?->inventory ?: $product->inventory;
            $trackStock = (bool) ($parentInv?->track_stock ?? false);
            $availableQty = $trackStock
                ? max(0, (int) ($parentInv?->stock_qty ?? 0) - (int) ($parentInv?->reserved_qty ?? 0))
                : $maxCap;
            $isInStock = (bool) ($parentInv?->is_in_stock ?? true);
            $initialAvailable = ! $trackStock || ($isInStock && $availableQty > 0);
            $initialMaxQty = $initialAvailable ? max(1, min($maxCap, $availableQty)) : 0;
        }

        if ($product->is_combo) {
            $initialAvailable = $initialAvailable && $comboChildrenAvailable;
            $initialMaxQty = $initialAvailable
                ? min($initialMaxQty, $comboStockLimit ?? $maxCap)
                : 0;
        }

        return [
            'variantProducts' => $variantProducts,
            'defVariant' => $defVariant,
            'initialPrice' => $initialPrice,
            'initialComparePrice' => $initialComparePrice,
            'discountPercent' => $initialComparePrice > $initialPrice ? round((($initialComparePrice - $initialPrice) / $initialComparePrice) * 100) : 0,
            'initialCoins' => CoinRewardCalculator::forAmount(PricingService::taxableAmountForUnit($product, $defVariant)),
            'defAge' => $defAge,
            'defPack' => $defPack,
            'defFlavour' => $defFlavour,
            'purchaseUnitLabel' => $purchaseUnitLabel,
            'variantAttributeGroups' => $variantAttributeGroups,
            'variantDisplayGroups' => $variantDisplayGroups,
            'initialSelectedAttributes' => $initialSelectedAttributes,
            'initialSelectedLabel' => $initialSelectedLabel,
            'frontendVariants' => $frontendVariants,
            'initialAvailable' => $initialAvailable,
            'initialMaxQty' => $initialMaxQty,
            'maxCartQty' => $maxCap,
        ];
    }

    /** @return array<string, mixed> */
    private function buildSubscriptionData(
        Product $product,
        Collection $storewidePlans,
        float $initialPrice,
        float $initialComparePrice,
        string $currencySymbol
    ): array {
        $dbPlans = $product->subscriptionPlans->isNotEmpty()
            ? $product->subscriptionPlans
            : $storewidePlans;

        $plans = $dbPlans->map(function ($plan) use ($initialComparePrice, $initialPrice) {
            $calc = $plan->calculateTotal((float) ($initialComparePrice ?: $initialPrice));

            return [
                'id' => $plan->id,
                'months' => (int) $plan->duration_months,
                'month_1_price' => (float) $plan->month_1_price,
                'monthly_price' => (float) $plan->recurring_price,
                'total' => $calc['total'],
                'saving' => $calc['saving'],
                'badge' => $plan->badge_text,
                'free_gift' => $plan->free_gift_label,
            ];
        })->values();

        $lowestSubMonthly = $plans->isNotEmpty() ? (float) $plans->min('monthly_price') : null;
        $lowestPlanMonth1Price = $plans->isNotEmpty() ? (float) ($plans->first()['month_1_price'] ?? $initialPrice) : $initialPrice;
        $durationsText = $plans->pluck('months')->map(fn ($m) => (string) $m)->values()->all();
        $durationsFormatted = count($durationsText) > 1
            ? implode(', ', array_slice($durationsText, 0, -1)).' or '.end($durationsText)
            : ($durationsText[0] ?? '');

        return [
            'hasPlans' => $plans->isNotEmpty(),
            'plans' => $plans,
            'lowestSubMonthly' => $lowestSubMonthly,
            'lowestPlanMonth1Price' => $lowestPlanMonth1Price,
            'durationsFormatted' => $durationsFormatted,
            'currencySymbol' => $currencySymbol,
        ];
    }

    /** @return array<string, mixed> */
    private function buildShippingAndOffers(string $currencySymbol): array
    {
        $freeShippingThreshold = (float) Setting::get('free_shipping_threshold', config('storefront.shipping.free_shipping_threshold', 500));
        $codAvailable = filter_var(Setting::get('cod_enabled', config('storefront.shipping.cod_available', true)), FILTER_VALIDATE_BOOLEAN);
        $minDays = max(0, (int) Setting::get('delivery_min_days', config('storefront.shipping.delivery_min_days', 2)));
        $maxDays = max($minDays, (int) Setting::get('delivery_max_days', config('storefront.shipping.delivery_max_days', 4)));

        $deliveryStart = Carbon::now()->addDays($minDays)->translatedFormat('j F');
        $deliveryEnd = Carbon::now()->addDays($maxDays)->translatedFormat('j F');

        $tier1Qty = max(1, (int) Setting::get('bulk_tier_1_qty', config('storefront.offers.bulk_tier_1_qty', 2)));
        $tier1Pct = max(0, (int) Setting::get('bulk_tier_1_percent', config('storefront.offers.bulk_tier_1_percent', 5)));
        $tier2Qty = max($tier1Qty + 1, (int) Setting::get('bulk_tier_2_qty', config('storefront.offers.bulk_tier_2_qty', 3)));
        $tier2Pct = max(0, (int) Setting::get('bulk_tier_2_percent', config('storefront.offers.bulk_tier_2_percent', 10)));

        $activeCoupons = Cache::remember(
            'storefront.pdp.featured_coupons.'.StorefrontCache::pdpVersion(),
            now()->addMinutes(5),
            fn () => Coupon::query()
                ->where('is_active', true)
                ->where('is_featured', true)
                ->whereNull('user_id')
                ->orderByDesc('discount_value')
                ->get()
        )
            ->filter(fn (Coupon $coupon) => $coupon->isCurrentlyValid())
            ->map(function (Coupon $coupon) use ($currencySymbol) {
                $summary = $coupon->discount_type === 'percentage'
                    ? rtrim(rtrim(number_format((float) $coupon->discount_value, 2, '.', ''), '0'), '.').'% off'
                    : $currencySymbol.number_format((float) $coupon->discount_value, 0).' off';

                return [
                    'code' => $coupon->code,
                    'name' => $coupon->name ?: $summary,
                    'summary' => $summary,
                    'min_order_amount' => (float) ($coupon->min_order_amount ?? 0),
                ];
            })
            ->values();

        return [
            'freeShippingThreshold' => $freeShippingThreshold,
            'freeShippingFormatted' => $this->formatMoney($freeShippingThreshold, $currencySymbol),
            'codAvailable' => $codAvailable,
            'deliveryStart' => $deliveryStart,
            'deliveryEnd' => $deliveryEnd,
            'hasBulkOffer' => $tier1Pct > 0 || $tier2Pct > 0,
            'bulkQty1' => $tier1Qty,
            'bulkPct1' => $tier1Pct,
            'bulkQty2' => $tier2Qty,
            'bulkPct2' => $tier2Pct,
            'coupons' => $activeCoupons,
        ];
    }

    /** @return array<string, mixed> */
    private function buildReviewsSummary(Product $product): array
    {
        $allActiveReviews = $product->reviews->where('is_active', true)->values();
        $totalReviews = $allActiveReviews->count();
        $ratingAvg = $totalReviews > 0 ? round((float) $allActiveReviews->avg('rating'), 1) : 0.0;

        $sampleLimit = max(1, (int) config('storefront.reviews_summary_sample_limit', 20));
        $sampled = $allActiveReviews->take($sampleLimit);
        $sampledCount = $sampled->count();

        $ratingDistribution = [];
        foreach ([5, 4, 3, 2, 1] as $star) {
            $starCount = $sampled->where('rating', $star)->count();
            $ratingDistribution[] = [
                'star' => $star,
                'count' => $starCount,
                'percent' => $sampledCount > 0 ? round(($starCount / $sampledCount) * 100, 1) : 0,
            ];
        }

        $perPage = max(1, (int) config('storefront.reviews_per_page', 5));
        $videoReviews = $product->reviews()
            ->where('is_active', true)
            ->whereNotNull('video_path')
            ->with('user')
            ->latest()
            ->paginate($perPage, ['*'], 'vpage');

        $textReviews = $product->reviews()
            ->where('is_active', true)
            ->whereNull('video_path')
            ->with('user')
            ->latest()
            ->paginate($perPage, ['*'], 'tpage');

        $reviewerIds = collect($videoReviews->items())
            ->concat($textReviews->items())
            ->pluck('user_id')
            ->filter()
            ->unique()
            ->values();

        $verifiedUserIds = [];
        if ($reviewerIds->isNotEmpty()) {
            $verifiedUserIds = OrderItem::query()
                ->where('product_id', $product->id)
                ->whereHas('order', fn ($query) => $query
                    ->whereIn('user_id', $reviewerIds)
                    ->whereIn('status', ['delivered', 'completed']))
                ->with('order:id,user_id')
                ->get()
                ->pluck('order.user_id')
                ->filter()
                ->unique()
                ->all();
        }

        return [
            'hasReviews' => $totalReviews > 0,
            'totalCount' => $totalReviews,
            'ratingAvg' => $ratingAvg,
            'ratingFormatted' => number_format($ratingAvg, 1),
            'ratingDistribution' => $ratingDistribution,
            'videoReviews' => $videoReviews,
            'textReviews' => $textReviews,
            'verifiedUserIds' => $verifiedUserIds,
            'thumbLimit' => max(1, (int) config('storefront.review_thumb_limit', 3)),
        ];
    }

    /**
     * @return array{show: bool, hasHeader: bool, heading: string, title: string, subtitle: string, items: array<int, array<string, mixed>>}
     */
    private function buildIngredientSection(Product $product): array
    {
        $ingredients = $product->ingredients->where('is_active', true)->values();

        if ($ingredients->isEmpty() && $product->is_combo) {
            $ingredients = $product->comboItems
                ->map(fn ($item) => $item->childVariant?->product?->ingredients)
                ->filter()
                ->flatten(1)
                ->where('is_active', true)
                ->unique('id')
                ->sortBy([['sort_order', 'asc'], ['id', 'asc']])
                ->values();
        }

        $heading = trim((string) ($product->ingredients_heading ?? ''));
        $rawTitle = trim((string) ($product->ingredients_title ?? ''));
        $title = $rawTitle !== '' ? HtmlSanitizer::clean($rawTitle) : '';
        if (trim(strip_tags($title)) === '') {
            $title = '';
        }
        $subtitle = trim((string) ($product->ingredients_subtitle ?? ''));

        $items = $ingredients
            ->map(function ($ing): ?array {
                $name = trim((string) ($ing->main_heading ?? ''));
                $shortName = trim((string) ($ing->short_heading ?? ''));
                $tabLabel = $shortName !== '' ? $shortName : $name;

                if ($tabLabel === '' && $name === '') {
                    return null;
                }

                $benefits = $ing->benefits
                    ->pluck('heading')
                    ->map(fn ($heading) => trim((string) $heading))
                    ->filter()
                    ->values()
                    ->all();

                return [
                    'id' => (int) $ing->id,
                    'name' => $name !== '' ? $name : $tabLabel,
                    'shortName' => $tabLabel,
                    'image' => $ing->icon_path ? Product::resolveImageUrl($ing->icon_path) : null,
                    'latin' => trim((string) ($ing->dosage_heading_one ?? '')),
                    'dosage' => trim((string) ($ing->dosage_heading_two ?? '')),
                    'desc' => trim((string) ($ing->description ?? '')),
                    'benefits' => $benefits,
                ];
            })
            ->filter()
            ->values()
            ->all();

        return [
            'show' => $items !== [],
            'hasHeader' => $heading !== '' || $title !== '' || $subtitle !== '',
            'heading' => $heading,
            'title' => $title,
            'subtitle' => $subtitle,
            'items' => $items,
        ];
    }

    /** @return array<string, mixed> */
    private function loadExpertEndorsements(Product $product): array
    {
        $settings = ExpertEndorsementConfig::resolveSettings();

        if (! Schema::hasTable('expert_endorsements')) {
            return array_merge($settings, [
                'items' => collect(),
                'featuredVideo' => null,
                'featuredVideoMedia' => null,
            ]);
        }

        $items = Cache::remember(
            'storefront.pdp.endorsements.'.StorefrontCache::pdpVersion().'.'.$product->id,
            now()->addMinutes(10),
            fn () => ExpertEndorsement::query()
                ->where('is_active', true)
                ->where(fn ($q) => $q->where('product_id', $product->id)->orWhereNull('product_id'))
                ->orderByRaw('CASE WHEN product_id IS NOT NULL THEN 0 ELSE 1 END')
                ->orderBy('sort_order')
                ->orderBy('id')
                ->get()
        );

        $featuredVideo = $items->first(fn ($item) => filled($item->video_label) || filled($item->video_url));
        $featuredVideoMedia = $featuredVideo
            ? ExpertEndorsementConfig::resolveVideoMedia($featuredVideo->video_url)
            : null;

        return array_merge($settings, [
            'items' => $items,
            'featuredVideo' => $featuredVideo,
            'featuredVideoMedia' => $featuredVideoMedia,
        ]);
    }

    /** @return array<string, mixed> */
    private function buildTransformSection(Product $product): array
    {
        $description = trim((string) ($product->transform_description ?? ''));
        $beforeImg = $this->resolveSectionAsset((string) ($product->transform_before_image ?: $product->transform_main_image ?: ''));
        $afterImg = $this->resolveSectionAsset((string) ($product->transform_after_image ?? ''));
        $beforeLabel = trim((string) ($product->transform_before_label ?? ''));
        $beforeSublabel = trim((string) ($product->transform_before_sublabel ?? ''));
        $afterLabel = trim((string) ($product->transform_after_label ?? ''));
        $afterSublabel = trim((string) ($product->transform_after_sublabel ?? ''));

        $colors = ['rgba(255,77,143,.12)', 'rgba(0,191,255,.12)', 'rgba(0,214,143,.12)', 'rgba(255,214,0,.15)'];
        $results = collect(is_array($product->transform_results) ? $product->transform_results : [])
            ->filter(fn ($result) => is_array($result) && collect(['image', 'title', 'description', 'week'])
                ->contains(fn ($field) => trim((string) ($result[$field] ?? '')) !== ''))
            ->values()
            ->map(function ($result, $index) use ($colors) {
                return [
                    'image' => $this->resolveSectionAsset((string) ($result['image'] ?? '')),
                    'title' => trim((string) ($result['title'] ?? '')),
                    'description' => trim((string) ($result['description'] ?? '')),
                    'week' => trim((string) ($result['week'] ?? '')),
                    'color' => $colors[$index % count($colors)],
                ];
            })
            ->all();

        $hasBeforeAfterSlider = $beforeImg !== '' && $afterImg !== '';
        $hasContent = $description !== '' || $hasBeforeAfterSlider || $beforeLabel !== '' || $afterLabel !== '' || $results !== [];

        return compact(
            'hasContent',
            'description',
            'beforeImg',
            'afterImg',
            'hasBeforeAfterSlider',
            'beforeLabel',
            'beforeSublabel',
            'afterLabel',
            'afterSublabel',
            'results'
        );
    }

    /** @return array<string, mixed> */
    private function buildFeaturesSection(Product $product): array
    {
        $heading = trim((string) ($product->features_heading ?? ''));
        $rawTitle = trim((string) ($product->features_title ?? ''));
        $title = $rawTitle !== '' ? HtmlSanitizer::clean($rawTitle) : '';
        $subtitle = trim((string) ($product->features_subtitle ?? ''));
        $bgColors = ['var(--mnl)', 'var(--pkl)', 'var(--yel)'];

        $items = collect(is_array($product->features_items) ? $product->features_items : [])
            ->filter(fn ($item) => is_array($item) && collect(['icon', 'title', 'description'])
                ->contains(fn ($field) => trim((string) ($item[$field] ?? '')) !== ''))
            ->values()
            ->map(fn ($item, $index) => [
                'icon' => $this->resolveSectionAsset((string) ($item['icon'] ?? '')),
                'title' => trim((string) ($item['title'] ?? '')),
                'description' => trim((string) ($item['description'] ?? '')),
                'bgColor' => $bgColors[$index % count($bgColors)],
            ])
            ->all();

        $comparisonTitle = trim((string) ($product->features_comparison_title ?? ''));
        $comparisonRows = collect(is_array($product->features_comparison_rows) ? $product->features_comparison_rows : [])
            ->filter(fn ($row) => is_array($row) && collect(['feature', 'us', 'others'])
                ->contains(fn ($field) => trim((string) ($row[$field] ?? '')) !== ''))
            ->values()
            ->all();

        $hasContent = $heading !== '' || $title !== '' || $subtitle !== '' || $items !== [] || $comparisonTitle !== '' || $comparisonRows !== [];

        return compact('hasContent', 'heading', 'title', 'subtitle', 'items', 'comparisonTitle', 'comparisonRows');
    }

    /** @return array<string, mixed> */
    private function buildProblemSection(Product $product): array
    {
        $cards = collect(is_array($product->problem_cards) ? $product->problem_cards : [])
            ->filter(fn ($card) => is_array($card) && (! empty($card['title']) || ! empty($card['description']) || ! empty($card['icon'])))
            ->values()
            ->map(fn ($card) => [
                'title' => trim((string) ($card['title'] ?? '')),
                'description' => trim((string) ($card['description'] ?? '')),
                'icon' => ! empty($card['icon']) ? $this->resolveSectionAsset((string) $card['icon']) : '',
            ])
            ->all();

        $heading = trim((string) ($product->problem_heading ?? ''));
        $rawTitle = trim((string) ($product->problem_title ?? ''));
        $title = $rawTitle !== '' ? HtmlSanitizer::clean($rawTitle) : '';
        $subtitle = trim((string) ($product->problem_subtitle ?? ''));

        return [
            'hasContent' => $cards !== [],
            'heading' => $heading,
            'title' => $title,
            'subtitle' => $subtitle,
            'cards' => $cards,
        ];
    }

    /** @return array<string, mixed> */
    private function buildFormulaSection(Product $product): array
    {
        $eyebrow = trim((string) ($product->formula_eyebrow ?? ''));
        $rawHeading = trim((string) ($product->formula_heading ?? ''));
        $heading = $rawHeading !== '' ? HtmlSanitizer::clean($rawHeading) : '';
        $subheading = trim((string) ($product->formula_subheading ?? ''));
        $tag = trim((string) ($product->formula_tag ?? ''));
        $bgWord = trim((string) ($product->formula_bg_word ?? ''));
        $image = $this->resolveSectionAsset((string) ($product->formula_image ?? ''));

        $statLeftNum = trim((string) ($product->formula_stat_left_num ?? ''));
        $statLeftTitle = trim((string) ($product->formula_stat_left_title ?? ''));
        $statLeftSub = trim((string) ($product->formula_stat_left_sub ?? ''));

        $statRightNum = trim((string) ($product->formula_stat_right_num ?? ''));
        $statRightTitle = trim((string) ($product->formula_stat_right_title ?? ''));
        $statRightSub = trim((string) ($product->formula_stat_right_sub ?? ''));

        $badges = collect(is_array($product->formula_badges) ? $product->formula_badges : [])
            ->map(fn ($badge) => trim((string) $badge))
            ->filter()
            ->values()
            ->all();

        $caption = trim((string) ($product->formula_caption ?? ''));
        $btnPrimaryText = trim((string) ($product->formula_button_primary_text ?? ''));
        $btnPrimaryUrl = trim((string) ($product->formula_button_primary_url ?? ''));
        $btnSecondaryText = trim((string) ($product->formula_button_secondary_text ?? ''));
        $btnSecondaryUrl = trim((string) ($product->formula_button_secondary_url ?? ''));
        $footnote = trim((string) ($product->formula_footnote ?? ''));

        $hasContent = $eyebrow !== ''
            || $heading !== ''
            || $subheading !== ''
            || $image !== ''
            || $statLeftNum !== ''
            || $statRightNum !== ''
            || $badges !== [];

        return compact(
            'hasContent',
            'eyebrow',
            'heading',
            'subheading',
            'tag',
            'bgWord',
            'image',
            'statLeftNum',
            'statLeftTitle',
            'statLeftSub',
            'statRightNum',
            'statRightTitle',
            'statRightSub',
            'badges',
            'caption',
            'btnPrimaryText',
            'btnPrimaryUrl',
            'btnSecondaryText',
            'btnSecondaryUrl',
            'footnote'
        );
    }

    /** @return array<string, mixed> */
    private function buildBenefitsSection(Product $product): array
    {
        $cards = collect(is_array($product->benefits_cards) ? $product->benefits_cards : [])
            ->filter(fn ($card) => is_array($card) && (! empty($card['title']) || ! empty($card['description']) || ! empty($card['icon'])))
            ->values()
            ->map(fn ($card) => [
                'title' => trim((string) ($card['title'] ?? '')),
                'description' => trim((string) ($card['description'] ?? '')),
                'icon' => ! empty($card['icon']) ? $this->resolveSectionAsset((string) $card['icon']) : '',
            ])
            ->all();

        return [
            'hasContent' => $cards !== [],
            'cards' => $cards,
        ];
    }

    /** @return Collection<int, array{icon: string, iconUrl: ?string, text: string}> */
    private function buildFeatureTags(Product $product): Collection
    {
        $rawProductTags = $product->tags;
        if (is_string($rawProductTags)) {
            $rawProductTags = array_map(function ($item) {
                preg_match('/^([\x{1F300}-\x{1F9FF}\x{2600}-\x{26FF}\x{2700}-\x{27BF}])?\s*(.*)$/u', trim((string) $item), $m);

                return ['icon' => $m[1] ?? '', 'text' => $m[2] ?? trim((string) $item)];
            }, array_filter(array_map('trim', explode(',', $rawProductTags))));
        }

        return collect(is_array($rawProductTags) ? $rawProductTags : [])
            ->map(function ($tag) {
                if (is_string($tag)) {
                    $text = trim($tag);

                    return ['icon' => '', 'iconUrl' => null, 'text' => $text];
                }
                if (! is_array($tag)) {
                    return null;
                }
                $icon = trim((string) ($tag['icon'] ?? ''));

                return [
                    'icon' => $icon,
                    'iconUrl' => $icon !== '' ? Product::resolveImageUrl($icon) : null,
                    'text' => trim((string) ($tag['text'] ?? '')),
                ];
            })
            ->filter(fn ($tag) => is_array($tag) && $tag['text'] !== '')
            ->values();
    }

    /** @return array{individual: Collection, combos: Collection} */
    private function buildFamilySectionData(
        Product $currentProduct,
        Collection $familyProducts,
        Collection $familyComboProducts,
        Collection $storewideSubscriptionPlans,
        string $defaultImageUrl
    ): array {
        $isAgeAttribute = static fn ($attributeName) => str_contains(strtolower(trim((string) $attributeName)), 'age')
            || str_contains(strtolower(trim((string) $attributeName)), 'suitable');
        $isSizeAttribute = static fn ($attributeName) => in_array(strtolower(trim((string) $attributeName)), ['size', 'pack size'], true);

        $resolveFamilyImage = function (?Product $familyProduct) use ($currentProduct, $defaultImageUrl): string {
            return $this->resolveFirstOwnImageUrl($familyProduct, $currentProduct) ?: $defaultImageUrl;
        };

        $individual = $familyProducts->map(function (Product $familyProduct) use ($isAgeAttribute, $isSizeAttribute, $resolveFamilyImage) {
            $activeVariants = $familyProduct->variants
                ->filter(fn ($v) => $v->is_active)
                ->sortBy([['is_default', 'desc'], ['position', 'asc'], ['id', 'asc']])
                ->values();
            $variantsWithAttrs = $activeVariants
                ->filter(fn ($v) => is_array($v->attributes) && count(array_filter($v->attributes, fn ($val) => trim((string) $val) !== '')) > 0)
                ->values();
            $pool = $variantsWithAttrs->isNotEmpty() ? $variantsWithAttrs : $activeVariants;
            $defaultVariant = $pool->firstWhere('is_default', true) ?: $pool->first() ?: $activeVariants->first();

            $price = (float) ($defaultVariant?->display_price ?? $familyProduct->display_price);
            $comparePrice = (float) ($defaultVariant?->display_compare_price ?? ($familyProduct->display_compare_price ?? 0));
            $defAttrs = is_array($defaultVariant?->attributes) ? $defaultVariant->attributes : [];

            $flavourAttrName = null;
            $flavors = collect();
            $sizeAttrName = null;
            $sizes = collect();
            $ageAttrName = null;
            $ages = collect();

            foreach ($variantsWithAttrs as $v) {
                foreach ($v->attributes ?? [] as $k => $val) {
                    $cleanVal = trim((string) $val);
                    if ($cleanVal === '') {
                        continue;
                    }
                    $keyLower = strtolower(trim((string) $k));
                    if ($keyLower === 'flavour' || $keyLower === 'flavor') {
                        $flavourAttrName ??= (string) $k;
                        $flavors->push($cleanVal);
                    } elseif ($isSizeAttribute($k)) {
                        $sizeAttrName ??= (string) $k;
                        $sizes->push($cleanVal);
                    } elseif ($isAgeAttribute($k)) {
                        $ageAttrName ??= (string) $k;
                        $ages->push($cleanVal);
                    }
                }
            }

            $flavors = $flavors->filter()->unique()->values();
            if ($flavors->isEmpty() && trim((string) ($familyProduct->flavor ?? '')) !== '') {
                $flavors = collect([trim((string) $familyProduct->flavor)]);
            }

            $sizes = $sizes->filter()->unique()->values();
            if ($sizes->isEmpty() && trim((string) ($familyProduct->pack_size ?? '')) !== '') {
                $sizes = collect([trim((string) $familyProduct->pack_size)]);
            }

            $ages = $ages->filter()->unique()->values();
            if ($ages->isEmpty() && trim((string) ($familyProduct->age_group ?? '')) !== '') {
                $ages = collect([trim((string) $familyProduct->age_group)]);
            }

            $defFlavor = trim((string) (collect($defAttrs)->first(fn ($val, $k) => in_array(strtolower(trim((string) $k)), ['flavour', 'flavor'], true)) ?? $flavors->first() ?? ''));
            $defSize = trim((string) (collect($defAttrs)->first(fn ($val, $k) => $isSizeAttribute($k)) ?? $sizes->first() ?? ''));
            $defAge = trim((string) (collect($defAttrs)->first(fn ($val, $k) => $isAgeAttribute($k)) ?? $ages->first() ?? ''));

            $defaultLabel = collect($defAttrs)
                ->filter(fn ($val) => trim((string) $val) !== '')
                ->map(fn ($val, $k) => $k.': '.trim((string) $val))
                ->implode(' / ');
            if ($defaultLabel === '' && $defaultVariant) {
                $defaultLabel = trim((string) ($defaultVariant->name ?? ''));
            }

            $variantsPayload = $pool->map(function ($v) {
                $inv = $v->inventory;
                $sq = (int) ($inv?->stock_qty ?? 0);
                $ts = (bool) ($inv?->track_stock ?? false);
                $cleanAttrs = [];
                foreach ($v->attributes ?? [] as $k => $val) {
                    $cleanVal = trim((string) $val);
                    if ($cleanVal !== '') {
                        $cleanAttrs[(string) $k] = $cleanVal;
                    }
                }

                return [
                    'id' => $v->id,
                    'name' => $v->name,
                    'attributes' => $cleanAttrs,
                    'price' => (float) $v->display_price,
                    'compare_price' => (float) ($v->display_compare_price ?? 0),
                    'available' => ! $ts || (($inv?->is_in_stock ?? true) && ($sq - (int) ($inv?->reserved_qty ?? 0)) > 0),
                ];
            })->values()->all();

            $defaultInv = $defaultVariant?->inventory;
            $isAvailable = ! $defaultInv || ! $defaultInv->track_stock
                || (($defaultInv->is_in_stock ?? true) && ((int) $defaultInv->stock_qty - (int) $defaultInv->reserved_qty) > 0);

            return [
                'product' => $familyProduct,
                'defaultVariant' => $defaultVariant,
                'price' => $price,
                'comparePrice' => $comparePrice,
                'flavourAttrName' => $flavourAttrName,
                'flavors' => $flavors,
                'sizeAttrName' => $sizeAttrName,
                'sizes' => $sizes,
                'ageAttrName' => $ageAttrName,
                'ages' => $ages,
                'defFlavor' => $defFlavor,
                'defSize' => $defSize,
                'defAge' => $defAge,
                'defaultLabel' => $defaultLabel,
                'variantsPayload' => $variantsPayload,
                'isAvailable' => $isAvailable,
                'imageUrl' => $resolveFamilyImage($familyProduct),
            ];
        });

        $comboImageLimit = max(1, (int) config('storefront.family_combo_image_limit', 3));

        $combos = $familyComboProducts->map(function (Product $comboPack) use ($currentProduct, $storewideSubscriptionPlans, $resolveFamilyImage, $comboImageLimit, $defaultImageUrl) {
            $activeVariants = $comboPack->variants
                ->filter(fn ($v) => $v->is_active)
                ->sortBy([['is_default', 'desc'], ['position', 'asc'], ['id', 'asc']])
                ->values();
            $variant = $activeVariants->first();
            $price = (float) ($variant?->display_price ?? $comboPack->display_price);
            $comparePrice = (float) ($variant?->display_compare_price ?? ($comboPack->display_compare_price ?? 0));
            $saving = max(0, $comparePrice - $price);

            $images = collect();
            $comboOwnImage = $this->resolveFirstOwnImageUrl($comboPack, $currentProduct);

            if ($comboOwnImage !== null) {
                $images->push([
                    'src' => $comboOwnImage,
                    'alt' => $comboPack->name,
                ]);
            } else {
                foreach ($comboPack->comboItems as $comboItem) {
                    $childProd = $comboItem->childVariant?->product;
                    if (! $childProd) {
                        continue;
                    }
                    $childImgUrl = $this->resolveFirstOwnImageUrl($childProd, $currentProduct);
                    if ($childImgUrl === null) {
                        continue;
                    }
                    $repeatCount = max(1, (int) $comboItem->quantity);
                    for ($qIdx = 0; $qIdx < $repeatCount && $images->count() < $comboImageLimit; $qIdx++) {
                        $images->push([
                            'src' => $childImgUrl,
                            'alt' => $childProd->name,
                        ]);
                    }
                }
            }

            if ($images->isEmpty()) {
                $images->push([
                    'src' => $defaultImageUrl,
                    'alt' => $comboPack->name,
                ]);
            }

            $itemsSummary = $comboPack->comboItems
                ->map(function ($comboItem) {
                    $childName = $comboItem->childVariant?->product?->name ?? $comboItem->childVariant?->name;
                    if (! $childName) {
                        return null;
                    }
                    $qtyPrefix = (int) $comboItem->quantity > 1 ? ((int) $comboItem->quantity.' × ') : '';

                    return $qtyPrefix.$childName;
                })
                ->filter()
                ->implode(' + ');

            $description = $comboPack->combo_tagline
                ?: ($comboPack->short_description ? Str::limit(strip_tags((string) $comboPack->short_description), 105) : $itemsSummary);

            $totalQty = max($comboPack->comboItems->sum('quantity'), $comboPack->comboItems->count());
            $factLabel = trim((string) ($comboPack->age_group ?: ($comboPack->combo_badge ?: ($comboPack->category?->name ?? __('product.family.combo_pack_fallback')))));

            $comboPlans = $comboPack->subscriptionPlans->isNotEmpty()
                ? $comboPack->subscriptionPlans
                : $storewideSubscriptionPlans;
            $minRenewal = $comboPlans->isNotEmpty()
                ? (float) $comboPlans->min('recurring_price')
                : null;

            $inv = $variant?->inventory;
            $selfAvailable = ! $inv || ! $inv->track_stock
                || (($inv->is_in_stock ?? true) && ((int) $inv->stock_qty - (int) $inv->reserved_qty) > 0);
            $isAvailable = $selfAvailable && $this->isComboChildrenAvailable($comboPack);

            return [
                'product' => $comboPack,
                'variant' => $variant,
                'price' => $price,
                'comparePrice' => $comparePrice,
                'saving' => $saving,
                'images' => $images,
                'description' => $description ?: $comboPack->name,
                'totalQty' => $totalQty,
                'factLabel' => $factLabel,
                'minRenewal' => $minRenewal,
                'isAvailable' => $isAvailable,
                'primaryImg' => $images->first()['src'] ?? $resolveFamilyImage($comboPack),
            ];
        });

        return [
            'individual' => $individual,
            'combos' => $combos,
        ];
    }

    private function isComboChildrenAvailable(Product $comboProduct): bool
    {
        if (! $comboProduct->is_combo) {
            return true;
        }

        $availableQuantity = $this->comboAvailableQuantity($comboProduct);

        return $availableQuantity === null || $availableQuantity > 0;
    }

    /**
     * Returns the number of complete combos available from component stock, or null when all components are untracked.
     */
    private function comboAvailableQuantity(Product $comboProduct): ?int
    {
        $comboItems = $comboProduct->comboItems;
        if ($comboItems->isEmpty()) {
            return 0;
        }

        $minimumAvailableCombos = null;
        foreach ($comboItems as $comboItem) {
            $childVariant = $comboItem->childVariant;
            if (! $childVariant || ! $childVariant->is_active || ! $childVariant->product?->is_active) {
                return 0;
            }

            $inv = $childVariant?->inventory;
            if ($inv && $inv->track_stock) {
                $available = max(0, (int) $inv->stock_qty - (int) $inv->reserved_qty);
                $possibleCombos = intdiv($available, max(1, (int) $comboItem->quantity));
                $minimumAvailableCombos = $minimumAvailableCombos === null
                    ? $possibleCombos
                    : min($minimumAvailableCombos, $possibleCombos);
            }
        }

        return $minimumAvailableCombos;
    }

    private function resolveTaxNote(Product $product): string
    {
        $taxRate = $product->taxRate;
        if ($taxRate && (bool) $taxRate->show_in_checkout && (float) $taxRate->rate > 0) {
            $rate = rtrim(rtrim(number_format((float) $taxRate->rate, 2, '.', ''), '0'), '.');

            return __('product.pricing.plus_tax', ['rate' => $rate]);
        }

        return __('product.pricing.tax_inclusive');
    }

    private function resolveSectionAsset(?string $path): string
    {
        $path = trim((string) $path);
        if ($path === '') {
            return '';
        }

        if (Str::startsWith($path, ['img/', 'assets/', '/img/', '/assets/'])) {
            return asset(ltrim($path, '/'));
        }

        if (Storage::disk('public')->exists($path)) {
            return route('storage.public', ['path' => $path]);
        }

        return '';
    }
}
