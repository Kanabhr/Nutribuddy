@extends('layouts.main')
@section('title', $seo['title'] ?? ($product->name . ' | ' . config('app.name')))

@push('meta')
    @if (!empty($seo['description']))
        <meta name="description" content="{{ $seo['description'] }}">
    @endif
    @if (!empty($seo['keywords']))
        <meta name="keywords" content="{{ $seo['keywords'] }}">
    @endif
    <meta property="og:type" content="product">
    <meta property="og:title" content="{{ $seo['title'] ?? $product->name }}">
    @if (!empty($seo['description']))
        <meta property="og:description" content="{{ $seo['description'] }}">
    @endif
    @if (!empty($seo['ogImage']))
        <meta property="og:image" content="{{ $seo['ogImage'] }}">
    @endif
    @if (!empty($seo['url']))
        <meta property="og:url" content="{{ $seo['url'] }}">
    @endif
@endpush

@push('styles')
    <link rel="stylesheet"
        href="{{ asset('assets/css/product.css') }}?v={{ filemtime(public_path('assets/css/product.css')) }}">
@endpush

@section('content')
    @php
        $defVariant = $variantState['defVariant'];
        $initialPrice = (float) $variantState['initialPrice'];
        $initialComparePrice = (float) $variantState['initialComparePrice'];
        $initialDiscount = (float) $variantState['discountPercent'];
        $initialCoins = (int) $variantState['initialCoins'];
        $defAge = $variantState['defAge'];
        $defPack = $variantState['defPack'];
        $defFlavour = $variantState['defFlavour'];
        $purchaseUnitLabel = $variantState['purchaseUnitLabel'];
        $variantAttributeGroups = $variantState['variantAttributeGroups'];
        $variantDisplayGroups = $variantState['variantDisplayGroups'];
        $initialSelectedAttributes = $variantState['initialSelectedAttributes'];
        $initialAvailable = (bool) $variantState['initialAvailable'];
        $initialMaxQty = (int) $variantState['initialMaxQty'];

        $isAgeAttribute = static fn ($attributeName) => str_contains(strtolower(trim((string) $attributeName)), 'age')
            || str_contains(strtolower(trim((string) $attributeName)), 'suitable');
        $problemSolutionAsset = static function (?string $path): string {
            $path = trim((string) $path);
            if ($path === '') {
                return '';
            }
            if (\Illuminate\Support\Str::startsWith($path, ['img/', 'assets/', '/img/', '/assets/'])) {
                return asset(ltrim($path, '/'));
            }

            return \Illuminate\Support\Facades\Storage::disk('public')->exists($path)
                ? route('storage.public', ['path' => $path])
                : '';
        };
    @endphp

<style>
/* ============ PDP GALLERY FIX v2 ============ */
.pdp-hero .pdp-gallery {
  --g-h: clamp(380px, calc(100dvh - 190px), 720px);
  --thumb-w: 88px;

  display: grid !important;
  grid-template-columns: var(--thumb-w) minmax(0, 1fr);
  grid-template-rows: var(--g-h) auto;          /* row 1 is FIXED height */
  grid-template-areas:
    "thumbs main"
    ".      caption";
  column-gap: 16px;
  row-gap: 10px;
  align-items: stretch;
  align-self: start;
  position: sticky;
  top: 12px;
  min-width: 0;
}

/* ---- Main image ---- */
.pdp-hero .pdp-gallery .main-img-wrap {
  grid-area: main;
  position: relative;
  height: 100% !important;
  min-height: 0 !important;
  aspect-ratio: auto !important;
  overflow: hidden;
  border-radius: 24px;
  background: #fff8e1;
}
.pdp-hero .pdp-gallery .main-img-wrap .p-image {
  width: 100% !important;
  height: 100% !important;
}
.pdp-hero .pdp-gallery .main-img-wrap #mainPdpImage {
  width: 100% !important;
  height: 100% !important;
  max-width: none !important;
  max-height: none !important;
  object-fit: contain;
  object-position: center;
  display: block;
}

/* ---- Thumbnail column (works even if the JS wrapper is missing) ---- */
.pdp-hero .pdp-gallery .thumb-row,
.pdp-hero .pdp-gallery .pdp-thumbs-slider .thumb-row {
  grid-area: thumbs;
  height: var(--g-h) !important;
  max-height: var(--g-h) !important;
  min-height: 0 !important;
  width: var(--thumb-w) !important;
  display: flex !important;
  flex-direction: column !important;
  flex-wrap: nowrap !important;
  gap: 10px;
  overflow-y: auto !important;
  overflow-x: hidden !important;
  scroll-snap-type: y proximity;
  scroll-behavior: smooth;
  overscroll-behavior: contain;
  padding: 2px;
  /* thin visible scrollbar so users see it scrolls */
  scrollbar-width: thin;
  scrollbar-color: #c9b3ec transparent;
}
.pdp-hero .pdp-gallery .thumb-row::-webkit-scrollbar { width: 5px; }
.pdp-hero .pdp-gallery .thumb-row::-webkit-scrollbar-thumb { background: #c9b3ec; border-radius: 4px; }

.pdp-hero .pdp-gallery .thumb {
  flex: 0 0 auto !important;     /* never shrink/grow */
  width: 100% !important;
  height: auto !important;       /* kills the old fixed height */
  min-height: 0 !important;
  aspect-ratio: 4 / 5;
  overflow: hidden;
  border-radius: 12px;
  border: 2px solid transparent;
  scroll-snap-align: start;
  cursor: pointer;
  background: #fff8e1;
}
.pdp-hero .pdp-gallery .thumb.active { border-color: #5b2a9d; }
.pdp-hero .pdp-gallery .thumb img {
  width: 100% !important;
  height: 100% !important;
  object-fit: cover;
  display: block;
}

/* ---- Arrows wrapper (made by JS) ---- */
.pdp-thumbs-slider {
  grid-area: thumbs;
  height: var(--g-h);
  width: var(--thumb-w);
  min-height: 0;
  display: flex;
  flex-direction: column;
  gap: 6px;
}
.pdp-thumbs-slider .thumb-row {
  flex: 1 1 auto;
  height: auto !important;
  max-height: none !important;
}
.pdp-thumb-arrow {
  flex: 0 0 auto;
  width: 100%;
  height: 26px;
  display: grid;
  place-items: center;
  border: 1px solid rgba(91, 42, 157, .25);
  border-radius: 10px;
  background: #fff;
  color: #5b2a9d;
  cursor: pointer;
  padding: 0;
}
.pdp-thumb-arrow svg { width: 18px; height: 18px; }
.pdp-thumb-arrow[data-dir="next"] svg { transform: rotate(180deg); }
.pdp-thumb-arrow:disabled { opacity: .35; cursor: default; }
.pdp-thumb-arrow[hidden] { display: none; }

.pdp-hero .pdp-gallery .pdp-gallery-caption { grid-area: caption; }

.pdp-gallery-dialog > img {
  max-width: 92vw;
  max-height: 80dvh;
  width: auto;
  height: auto;
  object-fit: contain;
}

/* ---- Mobile: main image on top, thumbs as a horizontal slider ---- */
@media (max-width: 768px) {
  .pdp-hero .pdp-gallery {
    --g-h: min(100vw - 32px, 62dvh);
    --thumb-w: 100%;
    grid-template-columns: minmax(0, 1fr);
    grid-template-rows: var(--g-h) auto auto;
    grid-template-areas: "main" "thumbs" "caption";
    position: static;
  }
  .pdp-thumbs-slider {
    height: auto;
    width: 100%;
    flex-direction: row;
    align-items: center;
  }
  .pdp-hero .pdp-gallery .thumb-row,
  .pdp-hero .pdp-gallery .pdp-thumbs-slider .thumb-row {
    height: auto !important;
    max-height: none !important;
    width: 100% !important;
    flex-direction: row !important;
    overflow-x: auto !important;
    overflow-y: hidden !important;
    scroll-snap-type: x proximity;
  }
  .pdp-hero .pdp-gallery .thumb { width: 68px !important; }
  .pdp-thumb-arrow { width: 26px; height: 68px; }
  .pdp-thumb-arrow[data-dir="prev"] svg { transform: rotate(-90deg); }
  .pdp-thumb-arrow[data-dir="next"] svg { transform: rotate(90deg); }
}
/* ============ PDP THUMB SLIDER – PRETTY STYLE ============ */
.pdp-thumbs-slider {
  position: relative;
  --ft: 0px;   /* top fade size */
  --fb: 0px;   /* bottom fade size */
}

/* show a fade only on the side that has more images */
.pdp-thumbs-slider:has(.pdp-thumb-arrow[data-dir="prev"]:not(:disabled):not([hidden])) { --ft: 34px; }
.pdp-thumbs-slider:has(.pdp-thumb-arrow[data-dir="next"]:not(:disabled):not([hidden])) { --fb: 34px; }

.pdp-hero .pdp-gallery .pdp-thumbs-slider .thumb-row {
  padding: 6px 4px !important;
  gap: 12px !important;
  scrollbar-width: none !important;                 /* hide the purple line */
  -webkit-mask-image: linear-gradient(to bottom, transparent 0, #000 var(--ft), #000 calc(100% - var(--fb)), transparent 100%);
          mask-image: linear-gradient(to bottom, transparent 0, #000 var(--ft), #000 calc(100% - var(--fb)), transparent 100%);
}
.pdp-hero .pdp-gallery .pdp-thumbs-slider .thumb-row::-webkit-scrollbar { display: none !important; }

/* ---- Thumbnails ---- */
.pdp-hero .pdp-gallery .thumb {
  border: 0 !important;
  border-radius: 14px !important;
  opacity: .72;
  transform: scale(.97);
  box-shadow: 0 2px 8px rgba(91, 42, 157, .10);
  transition: opacity .25s ease, transform .25s ease, box-shadow .25s ease;
}
.pdp-hero .pdp-gallery .thumb:hover {
  opacity: 1;
  transform: scale(1);
  box-shadow: 0 6px 16px rgba(91, 42, 157, .20);
}
.pdp-hero .pdp-gallery .thumb.active {
  opacity: 1;
  transform: scale(1);
  box-shadow:
    0 0 0 2px #fff,
    0 0 0 4px #5b2a9d,
    0 8px 20px rgba(255, 77, 143, .30);
}

/* ---- Arrows: floating gradient circles ---- */
.pdp-thumbs-slider .pdp-thumb-arrow {
  position: absolute;
  left: 50%;
  z-index: 5;
  width: 36px;
  height: 36px;
  margin-left: -18px;
  border: 2px solid #fff;
  border-radius: 50%;
  background: linear-gradient(135deg, #ff4d8f 0%, #7b3fe4 100%);
  color: #fff;
  box-shadow: 0 6px 16px rgba(123, 63, 228, .38);
  display: grid;
  place-items: center;
  padding: 0;
  cursor: pointer;
  transition: transform .2s ease, box-shadow .2s ease, opacity .25s ease;
}
.pdp-thumbs-slider .pdp-thumb-arrow[data-dir="prev"] { top: 4px; }
.pdp-thumbs-slider .pdp-thumb-arrow[data-dir="next"] { bottom: 4px; }

.pdp-thumbs-slider .pdp-thumb-arrow svg {
  width: 18px;
  height: 18px;
  stroke-width: 2.6;
}
.pdp-thumbs-slider .pdp-thumb-arrow:hover {
  transform: scale(1.12);
  box-shadow: 0 8px 22px rgba(255, 77, 143, .45);
}
.pdp-thumbs-slider .pdp-thumb-arrow:active { transform: scale(.94); }
.pdp-thumbs-slider .pdp-thumb-arrow:focus-visible {
  outline: 3px solid #5b2a9d;
  outline-offset: 2px;
}

/* hide the arrow at the start/end instead of showing a dull disabled button */
.pdp-thumbs-slider .pdp-thumb-arrow:disabled {
  opacity: 0;
  pointer-events: none;
  transform: scale(.7);
}

/* gentle "more below" bounce on the next arrow */
@keyframes pdpArrowNudge {
  0%, 100% { translate: 0 0; }
  50%      { translate: 0 3px; }
}
.pdp-thumbs-slider .pdp-thumb-arrow[data-dir="next"]:not(:disabled) svg {
  animation: pdpArrowNudge 1.6s ease-in-out infinite;
}
@media (prefers-reduced-motion: reduce) {
  .pdp-thumbs-slider .pdp-thumb-arrow svg { animation: none !important; }
}

/* ---- Mobile: horizontal slider ---- */
@media (max-width: 768px) {
  .pdp-thumbs-slider { --ft: 0px; --fb: 0px; }

  .pdp-thumbs-slider:has(.pdp-thumb-arrow[data-dir="prev"]:not(:disabled):not([hidden])) { --fl: 30px; }
  .pdp-thumbs-slider:has(.pdp-thumb-arrow[data-dir="next"]:not(:disabled):not([hidden])) { --fr: 30px; }

  .pdp-hero .pdp-gallery .pdp-thumbs-slider .thumb-row {
    -webkit-mask-image: linear-gradient(to right, transparent 0, #000 var(--fl, 0px), #000 calc(100% - var(--fr, 0px)), transparent 100%);
            mask-image: linear-gradient(to right, transparent 0, #000 var(--fl, 0px), #000 calc(100% - var(--fr, 0px)), transparent 100%);
  }

  .pdp-thumbs-slider .pdp-thumb-arrow {
    top: 50% !important;
    bottom: auto !important;
    left: auto;
    margin: -18px 0 0 0;
    width: 34px;
    height: 34px;
  }
  .pdp-thumbs-slider .pdp-thumb-arrow[data-dir="prev"] { left: 2px; }
  .pdp-thumbs-slider .pdp-thumb-arrow[data-dir="next"] { right: 2px; }
  .pdp-thumbs-slider .pdp-thumb-arrow[data-dir="prev"] svg { transform: rotate(-90deg); }
  .pdp-thumbs-slider .pdp-thumb-arrow[data-dir="next"] svg { transform: rotate(90deg); animation: none; }
}
/* ============ FIT FIX: box matches the square product images ============ */

/* Gallery: row height now comes from the main image, not a fixed number */
html body .pdp-hero .pdp-gallery {
  grid-template-rows: auto auto !important;
}

/* Main image box = square, capped so it never exceeds the screen height */
html body .pdp-hero .pdp-gallery .main-img-wrap {
  height: auto !important;
  aspect-ratio: 1 / 1 !important;
  max-height: calc(100dvh - 190px) !important;   /* lower 190px if you want it taller */
  background: #fff8e1 !important;
}

html body .pdp-hero .pdp-gallery .main-img-wrap img#mainPdpImage {
  object-fit: contain !important;
  width: 100% !important;
  height: 100% !important;
}

/* Thumbnail column follows the main image height and never pushes the row taller */
html body .pdp-hero .pdp-gallery .pdp-thumbs-slider {
  height: 100% !important;
  min-height: 0 !important;
  max-height: none !important;
  contain: size;                                  /* ignores its own content when sizing the row */
}

/* Thumbnails: square, so square images fill them with no cream bands */
html body .pdp-hero .pdp-gallery .thumb {
  aspect-ratio: 1 / 1 !important;
}
html body .pdp-hero .pdp-gallery .thumb img {
  object-fit: contain !important;
  background: #fff8e1 !important;
}

/* Mobile */
@media (max-width: 768px) {
  html body .pdp-hero .pdp-gallery .main-img-wrap {
    max-height: 70dvh !important;
  }
  html body .pdp-hero .pdp-gallery .pdp-thumbs-slider {
    height: auto !important;
    contain: none;
  }
  html body .pdp-hero .pdp-gallery .thumb {
    width: 68px !important;
    height: 68px !important;
  }
}
</style>
    <div class="pdp-hero">
        <nav class="pdp-breadcrumb" aria-label="{{ __('product.breadcrumb.aria_label') }}">
            <a href="{{ route('home') }}">{{ __('product.breadcrumb.home') }}</a>
            <span aria-hidden="true">/</span>
            <a href="{{ route('product') }}">{{ __('product.breadcrumb.products') }}</a>
            <span aria-hidden="true">/</span>
            <span aria-current="page">{{ $product->name }}</span>
        </nav>

        <!-- LEFT: Gallery -->
        <div class="pdp-gallery">
            <div class="main-img-wrap">
                @if ($product->is_featured)
                    <div class="badge-bestseller">{{ __('product.badges.bestseller') }}</div>
                @endif
                @if ($initialComparePrice > $initialPrice)
                    <div class="badge-discount" id="pdpDiscountBadge">{{ __('product.badges.discount_off', ['percent' => $initialDiscount]) }}</div>
                @else
                    <div class="badge-discount d-none" id="pdpDiscountBadge"></div>
                @endif

                <div class="p-image" style="display:flex;align-items:center;justify-content:center;height:100%;width:100%;line-height:1">
                    <img src="{{ $mainGalleryImageUrl }}" alt="{{ $product->name }}"
                        id="mainPdpImage">
                </div>
            </div>
            <div class="thumb-row">
                @foreach ($galleryUrls as $thumbImageUrl)
                    <div class="thumb {{ $loop->first ? 'active' : '' }}"
                        onclick="changePdpImage(this, '{{ $thumbImageUrl }}', {{ $loop->iteration }})"
                        aria-label="{{ __('product.gallery.view_image', ['number' => $loop->iteration]) }}" role="button" tabindex="0">
                        <img src="{{ $thumbImageUrl }}" alt="{{ $product->name }}">
                    </div>
                @endforeach
            </div>
            <div class="pdp-gallery-caption" data-gallery-caption>
                <span><b data-gallery-count>1 / {{ max(1, $galleryUrls->count()) }}</b><small>{{ __('product.gallery.caption') }}</small></span>
                <div class="pdp-gallery-controls">
                    <button type="button" data-gallery-prev aria-label="{{ __('product.gallery.previous_image') }}">‹</button>
                    <button type="button" data-gallery-next aria-label="{{ __('product.gallery.next_image') }}">›</button>
                    <button type="button" class="pdp-gallery-zoom" data-gallery-zoom aria-label="{{ __('product.gallery.zoom_image') }}">⛶ <span>{{ __('product.gallery.zoom') }}</span></button>
                </div>
            </div>
            <dialog class="pdp-gallery-dialog" data-gallery-dialog aria-label="{{ __('product.gallery.zoom_aria') }}">
                <div class="pdp-gallery-dialog-head">
                    <strong>{{ __('product.gallery.modal_prefix') }} <span data-gallery-dialog-count>1 / {{ max(1, $galleryUrls->count()) }}</span></strong>
                    <button type="button" class="pdp-gallery-dialog-close" data-gallery-close aria-label="{{ __('product.gallery.close_zoom') }}">×</button>
                </div>
                <button type="button" class="pdp-gallery-dialog-nav pdp-gallery-dialog-prev" data-gallery-dialog-prev aria-label="{{ __('product.gallery.previous_image') }}">‹</button>
                <img src="{{ $mainGalleryImageUrl }}" alt="{{ $product->name }}">
                <button type="button" class="pdp-gallery-dialog-nav pdp-gallery-dialog-next" data-gallery-dialog-next aria-label="{{ __('product.gallery.next_image') }}">›</button>
                <p class="pdp-gallery-dialog-caption">{{ $product->name }}</p>
            </dialog>
        </div>

        <!-- RIGHT: Info -->
        <div class="pdp-info">
            <div class="pdp-title-line">
                <h1 class="pdp-name">{{ $product->name }}</h1>
                <a href="#reviews" class="pdp-rating" style="text-decoration: none;">
                    @php
                        $activeReviewsCount = (int) ($reviewsSummary['totalCount'] ?? 0);
                        $rating = (float) ($reviewsSummary['ratingAvg'] ?? 0);
                        $fullStars = floor($rating);
                    @endphp
                    <span class="pdp-rating-summary">
                        <span class="stars" aria-label="{{ __('product.reviews.rating_out_of', ['rating' => number_format($rating, 1)]) }}">
                            @for ($i = 0; $i < 5; $i++)
                                @if ($i < $fullStars || ($i == $fullStars && ($rating - $fullStars) >= 0.5))&#9733;@else&#9734;@endif
                            @endfor
                        </span>
                        <b class="rating-val">{{ number_format($rating, 1) }}</b>
                    </span>
                    <small class="rating-count">{{ __('product.reviews.review_count_label', ['count' => number_format($activeReviewsCount), 'unit' => \Illuminate\Support\Str::plural('review', $activeReviewsCount)]) }}</small>
                </a>
            </div>
            @if (filled($product->problem_subtitle))
                <p class="pdp-subtitle">{{ $product->problem_subtitle }}</p>
            @elseif (filled($product->short_description))
                <p class="pdp-subtitle">{{ strip_tags((string) $product->short_description) }}</p>
            @endif

            <!-- Price -->
            <div class="price-box">
                <div class="price-row pdp-price-line">
                    <div class="price-now" id="pdpPriceNow">{{ $currencySymbol }}{{ number_format($initialPrice, 0) }}</div>
                    @if ($initialComparePrice > $initialPrice)
                        <div class="pdp-mrp"><span>{{ __('product.pricing.mrp_label') }}</span><s class="price-old" id="pdpPriceOld">{{ $currencySymbol }}{{ number_format($initialComparePrice, 0) }}</s></div>
                        <div class="price-save" id="pdpPriceSave">{{ __('product.pricing.save_label', ['amount' => $currencySymbol . number_format($initialComparePrice - $initialPrice, 0), 'percent' => $initialDiscount]) }}</div>
                    @else
                        <div class="price-old d-none" id="pdpPriceOld"></div>
                        <div class="price-save d-none" id="pdpPriceSave"></div>
                    @endif
                    <div class="price-note">{{ $taxNote }}</div>
                </div>
                <button type="button" class="cashback-row pdp-coins-strip" id="pdpCoinsTrigger" aria-haspopup="dialog" aria-controls="pdpCoinsModal">
                    <svg class="pdp-coins-icon" width="18" height="18" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                        <circle cx="8" cy="15" r="6" stroke="currentColor" stroke-width="1.8" />
                        <path d="M8 11.8v6.4M10 13.2c-.4-.7-1-1-2-1s-1.8.5-1.8 1.3c0 2 3.8.8 3.8 2.8 0 .8-.8 1.4-2 1.4-.9 0-1.7-.4-2.1-1.1M14 3.5a7 7 0 0 1 6.5 6.5M17 3.5h-3.5V7" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" />
                    </svg>
                    <b id="pdpCashback">{{ __('product.pricing.earn_coins', ['coins' => $initialCoins, 'coin_name' => config('storefront.loyalty.coin_name')]) }}</b>
                    <svg class="pdp-coins-chevron" width="16" height="16" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                        <path d="m9 18 6-6-6-6" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" />
                    </svg>
                </button>
            </div>

            @if (!empty($variantAttributeGroups))
                <div class="pdp-variant-panel" id="pdpVariantPanel">
                    <div class="pdp-variant-groups">
                        @foreach ($variantDisplayGroups as $group)
                            @if ($group['is_static_age'])
                                <div class="variant-block pdp-suitable-age">
                                    <label class="variant-label" for="pdpSuitableAge">{{ __('product.variants.suitable_age') }}</label>
                                    <div class="pdp-variant-select-wrap">
                                        <select id="pdpSuitableAge" class="pdp-variant-select" aria-label="{{ __('product.variants.suitable_age') }}">
                                            <option value="{{ $group['values'][0] }}" selected>{{ $group['values'][0] }}</option>
                                        </select>
                                        <span class="pdp-variant-select-chevron" aria-hidden="true"></span>
                                    </div>
                                </div>
                            @else
                            @php
                                $attributeName = $group['attribute'];
                                $values = $group['values'];
                                $variantSelectId = 'pdpVariant' . $loop->index;
                                $displayAttributeName = $isAgeAttribute($attributeName)
                                    ? __('product.variants.suitable_age')
                                    : $attributeName;
                            @endphp
                            <div class="variant-block {{ $isAgeAttribute($attributeName) ? 'pdp-suitable-age' : '' }}">
                                <label class="variant-label" for="{{ $variantSelectId }}">{{ $displayAttributeName }}</label>
                                <div class="pdp-variant-select-wrap">
                                    <select id="{{ $variantSelectId }}" class="pdp-variant-select"
                                        data-pdp-variant-select data-attribute-group="{{ $attributeName }}"
                                        data-attribute="{{ $attributeName }}">
                                        @foreach ($values as $value)
                                            @php
                                                $isSelected = false;
                                                foreach ($initialSelectedAttributes as $k => $v) {
                                                    if (strcasecmp(trim((string) $k), trim((string) $attributeName)) === 0 && strcasecmp(trim((string) $v), trim((string) $value)) === 0) {
                                                        $isSelected = true;
                                                        break;
                                                    }
                                                }
                                                if (!$isSelected && $loop->first) {
                                                    $hasGroupSelection = false;
                                                    foreach ($initialSelectedAttributes as $k => $v) {
                                                        if (strcasecmp(trim((string) $k), trim((string) $attributeName)) === 0) {
                                                            $hasGroupSelection = true;
                                                            break;
                                                        }
                                                    }
                                                    if (!$hasGroupSelection) {
                                                        $isSelected = true;
                                                    }
                                                }
                                            @endphp
                                            <option value="{{ $value }}" @selected($isSelected)>{{ $value }}</option>
                                        @endforeach
                                    </select>
                                    <span class="pdp-variant-select-chevron" aria-hidden="true"></span>
                                </div>
                            </div>
                            @endif
                        @endforeach
                    </div>
                </div>
            @elseif ($defFlavour !== '' || $defPack !== '' || $defAge !== '' || filled($product->dosage))
                <div class="variant-container">
                    @if ($defFlavour !== '')
                        <div class="variant-block pdp-static-variant">
                            <label class="variant-label" for="pdpStaticFlavour">{{ __('product.variants.flavour') }}</label>
                            <div class="pdp-variant-select-wrap">
                                <select id="pdpStaticFlavour" class="pdp-variant-select" aria-label="{{ __('product.variants.flavour') }}">
                                    <option value="{{ $defFlavour }}" selected>{{ $defFlavour }}</option>
                                </select>
                                <span class="pdp-variant-select-chevron" aria-hidden="true"></span>
                            </div>
                        </div>
                    @endif

                    @if ($defPack !== '')
                        <div class="variant-block pdp-static-variant">
                            <label class="variant-label" for="pdpStaticSize">{{ __('product.variants.size') }}</label>
                            <div class="pdp-variant-select-wrap">
                                <select id="pdpStaticSize" class="pdp-variant-select" aria-label="{{ __('product.variants.size') }}">
                                    <option value="{{ $defPack }}" selected>{{ $defPack }}</option>
                                </select>
                                <span class="pdp-variant-select-chevron" aria-hidden="true"></span>
                            </div>
                        </div>
                    @endif

                    @if ($defAge !== '')
                        <div class="variant-block pdp-static-variant">
                            <label class="variant-label" for="pdpStaticAge">{{ __('product.variants.suitable_age') }}</label>
                            <div class="pdp-variant-select-wrap">
                                <select id="pdpStaticAge" class="pdp-variant-select" aria-label="{{ __('product.variants.suitable_age') }}">
                                    <option value="{{ $defAge }}" selected>{{ $defAge }}</option>
                                </select>
                                <span class="pdp-variant-select-chevron" aria-hidden="true"></span>
                            </div>
                        </div>
                    @endif

                    @if ($product->dosage)
                        <div class="variant-block">
                            <div class="variant-label">{{ __('product.variants.dosage') }}</div>
                            <div class="variant-row">
                                <div class="vopt active">{{ $product->dosage }}</div>
                            </div>
                        </div>
                    @endif
                </div>
            @endif

            <div class="pdp-coins-modal" id="pdpCoinsModal" hidden aria-hidden="true">
                <div class="pdp-coins-backdrop" data-close-coins-modal></div>
                <section class="pdp-coins-dialog" role="dialog" aria-modal="true" aria-labelledby="pdpCoinsTitle">
                    <div class="pdp-coins-dialog-head">
                        <h2 id="pdpCoinsTitle">{{ __('product.pricing.coins_modal_title', ['brand' => config('app.name')]) }}</h2>
                        <button type="button" class="pdp-coins-close" aria-label="{{ __('product.pricing.coins_modal_close') }}" data-close-coins-modal>×</button>
                    </div>
                    <div class="pdp-coins-reward-card">
                        <svg width="46" height="46" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                            <path d="M13.744 17.736a6 6 0 1 1-7.48-7.48M15 6h1v4m-9.866 4.768.866-.5 2 3.464" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" />
                            <circle cx="16" cy="8" r="6" stroke="currentColor" stroke-width="1.8" />
                        </svg>
                        <strong><span id="pdpCoinsModalAmount">{{ $initialCoins }}</span> {{ config('storefront.loyalty.coin_name') }}</strong>
                        <p>{!! __('product.pricing.coins_modal_shown_on', ['price' => '<span id="pdpCoinsModalPrice">' . e($currencySymbol . number_format($initialPrice, 0)) . '</span>']) !!}</p>
                    </div>
                    <p>{{ __('product.pricing.coins_modal_description') }}</p>
                    <button type="button" class="pdp-coins-got-it" data-close-coins-modal>{{ __('product.pricing.coins_modal_got_it') }}</button>
                </section>
            </div>

            @if ($subscriptionData['hasPlans'])
            <fieldset class="pdp-purchase-options" id="pdp-purchase-options">
                <legend>{{ __('product.purchase.how_to_buy') }}</legend>
                <label class="pdp-purchase-option selected" data-pdp-purchase-option>
                    <input type="radio" name="pdpPurchaseOption" value="once" checked>
                    <span class="pdp-purchase-copy">
                        <b>{{ __('product.purchase.one_time') }}</b>
                        <small>{{ $purchaseUnitLabel }}</small>
                    </span>
                    <strong class="pdp-purchase-price" id="pdpOneTimePrice">{{ $currencySymbol }}{{ number_format($initialPrice, 0) }}</strong>
                </label>
                <label class="pdp-purchase-option pdp-subscription-option" data-pdp-purchase-option>
                    <input type="radio" name="pdpPurchaseOption" value="subscribe">
                    <span class="pdp-purchase-copy">
                        <b>{{ __('product.purchase.subscribe_and_save') }}</b>
                        <small>{{ __('product.purchase.subscribe_durations', ['durations' => $subscriptionData['durationsFormatted'] . ' months']) }}</small>
                    </span>
                    <span class="pdp-subscription-from">
                        <strong>{{ __('product.purchase.subscribe_from', ['price' => $currencySymbol . number_format($subscriptionData['lowestSubMonthly'], 0)]) }}<small>{{ __('product.purchase.per_month') }}</small></strong>
                        <small>{{ __('product.purchase.lower_month_two') }}</small>
                    </span>
                    <button type="button" class="pdp-subscription-toggle" id="pdpSubscriptionToggle"
                        aria-label="Toggle subscription plans" aria-controls="pdpSubscriptionPanel" aria-expanded="false">
                        <svg class="pdp-subscription-chevron" width="18" height="18" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                            <path d="m6 9 6 6 6-6" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" />
                        </svg>
                    </button>
                </label>
                <div class="pdp-subscription-panel" id="pdpSubscriptionPanel" hidden>
                    <span class="pdp-subscription-chip">{{ __('product.purchase.save_cancel_anytime') }}</span>
                    <div class="pdp-subscription-plans">
                        @foreach ($subscriptionData['plans'] as $planItem)
                            <label class="pdp-subscription-plan" data-pdp-subscription-plan data-plan-id="{{ $planItem['id'] }}" data-plan-months="{{ $planItem['months'] }}" data-plan-m1="{{ $planItem['month_1_price'] }}" data-plan-monthly="{{ $planItem['monthly_price'] }}" data-plan-total="{{ $planItem['total'] }}" data-plan-saving="{{ $planItem['saving'] }}">
                                <input type="radio" name="pdpSubscriptionPlan" value="{{ $planItem['id'] }}" data-months="{{ $planItem['months'] }}">
                                <span class="pdp-plan-copy">
                                    <span class="pdp-plan-heading">
                                        <b>{{ __('product.purchase.months_label', ['count' => $planItem['months']]) }}</b>
                                        @if ($planItem['badge'])
                                            <span class="pdp-plan-tag {{ strtolower($planItem['badge']) === 'best value' ? 'pdp-plan-best' : 'pdp-plan-recommended' }}">{{ $planItem['badge'] }}</span>
                                        @endif
                                        <strong>{{ $currencySymbol }}{{ number_format($planItem['monthly_price'], 0) }}<small>{{ __('product.purchase.per_month') }}</small></strong>
                                    </span>
                                    <small>{{ __('product.purchase.month_1_today_note', ['month_1' => $currencySymbol . number_format($planItem['month_1_price'], 0), 'monthly' => $currencySymbol . number_format($planItem['monthly_price'], 0)]) }}</small>
                                    <span class="pdp-plan-badges">
                                        @if ($planItem['saving'] > 0)
                                            <span class="pdp-plan-save">{{ __('product.purchase.save_vs_mrp', ['amount' => $currencySymbol . number_format($planItem['saving'], 0)]) }}</span>
                                        @endif
                                        @if ($planItem['free_gift'])
                                            <span class="pdp-plan-gift">
                                                <svg width="14" height="14" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                                                    <path d="M3 9h18v12H3zM2 5h20v4H2zM12 5v16m0-16H7.5a2.5 2.5 0 1 1 2.5-2.5C10 4 12 5 12 5Zm0 0h4.5A2.5 2.5 0 1 0 14 2.5C14 4 12 5 12 5Z" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" />
                                                </svg>
                                                {{ $planItem['free_gift'] }}
                                            </span>
                                        @endif
                                    </span>
                                </span>
                            </label>
                        @endforeach
                    </div>
                    <div class="pdp-subscription-summary" id="pdpSubscriptionSummary" hidden aria-live="polite">
                        <div class="pdp-subscription-summary-head">
                            <strong>{{ __('product.purchase.your_payment_plan') }}</strong>
                            <small data-plan-deliveries></small>
                        </div>
                        <div class="pdp-subscription-summary-rows">
                            <div data-plan-row="1"><span>{{ __('product.purchase.month_1_today') }}</span><strong>{{ $currencySymbol }}{{ number_format($subscriptionData['lowestPlanMonth1Price'], 0) }}</strong></div>
                            <div data-plan-row="2"><span>{{ __('product.purchase.month_n', ['number' => 2]) }}</span><strong data-plan-month-2></strong></div>
                            <div data-plan-row="3"><span>{{ __('product.purchase.month_n', ['number' => 3]) }}</span><strong data-plan-month-3></strong></div>
                            <div data-plan-row="4"><span>{{ __('product.purchase.month_n', ['number' => 4]) }}</span><strong data-plan-month-4></strong></div>
                        </div>
                        <div class="pdp-subscription-summary-total">
                            <strong>{{ __('product.purchase.plan_total') }}</strong>
                            <strong data-plan-total></strong>
                        </div>
                        <strong class="pdp-subscription-summary-saving" data-plan-saving></strong>
                        <p>{{ __('product.purchase.autopay_note') }}</p>
                        <small>{{ __('product.purchase.checkout_fees_note') }}</small>
                    </div>
                </div>
            </fieldset>
            @endif

            @if ($featureTags->isNotEmpty())
                <section class="pdp-reference-features" aria-label="{{ __('product.features.aria_label') }}">
                    @foreach ($featureTags as $featureTag)
                        <div class="pdp-reference-feature">
                            <span class="pdp-reference-feature-icon">
                                @if ($featureTag['iconUrl'])
                                    <img src="{{ $featureTag['iconUrl'] }}" alt="{{ $featureTag['text'] }}" class="pdp-reference-feature-img" loading="lazy">
                                @elseif ($featureTag['icon'] !== '')
                                    <span class="pdp-reference-feature-emoji" aria-hidden="true">{{ $featureTag['icon'] }}</span>
                                @else
                                    <svg viewBox="0 0 24 24" aria-hidden="true">
                                        <path d="M11 20A7 7 0 0 1 9.8 6.1C15.5 5 17 4.48 19 2c1 2 2 4.18 2 8c0 5.5-4.78 10-10 10Z" />
                                        <path d="M2 21c0-3 1.85-5.36 5.08-6C9.5 14.52 12 13 13 12" />
                                    </svg>
                                @endif
                            </span>
                            <span>{{ $featureTag['text'] }}</span>
                        </div>
                    @endforeach
                </section>
            @endif

            <!-- Action Row (Quantity, Add to Cart, Buy Now) -->
            <div class="pdp-action-row">
                <div class="pdp-qty-wrap">
                    <div class="variant-label">{{ __('product.purchase.quantity_label') }}</div>
                    <div class="pdp-qty-row">
                        <button type="button" class="qty-btn" id="pdpQtyMinus" @disabled(!$initialAvailable)>−</button>
                        <input type="number" id="pdpQtyVal" value="1" min="1" max="{{ max(1, $initialMaxQty) }}" readonly>
                        <button type="button" class="qty-btn" id="pdpQtyPlus" @disabled(!$initialAvailable)>+</button>
                    </div>
                </div>

                <button type="button" class="btn-cart" id="pdpAddToCartBtn" @disabled(!$initialAvailable)>{{ $initialAvailable ? __('product.purchase.add_to_cart') : __('product.variants.out_of_stock_title') }}</button>
                <button type="button" class="btn-buy" id="pdpBuyNowBtn" @disabled(!$initialAvailable)>{{ __('product.purchase.buy_now') }}</button>
            </div>

            @if ($subscriptionData['hasPlans'])
            <button type="button" class="pdp-subscription-cta" id="pdpSubscriptionCta" hidden>
                {{ __('product.purchase.start_subscription', ['amount' => $currencySymbol . number_format($subscriptionData['lowestPlanMonth1Price'], 0)]) }}
            </button>
            @endif

            <div class="pdp-offers-delivery">
                @if ($shippingAndOffers['hasBulkOffer'])
                <!-- <div class="pdp-multi-buy-offer">
                    <svg width="20" height="20" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                        <path d="M20.59 13.41 11 3.83V3H4v7h.83l9.58 9.59a2 2 0 0 0 2.83 0l3.35-3.35a2 2 0 0 0 0-2.83Z" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" />
                        <circle cx="7.5" cy="6.5" r=".8" fill="currentColor" />
                    </svg>
                    <span>
                        <b>{{ __('product.offers.bulk_buy', ['qty1' => $shippingAndOffers['bulkQty1'], 'pct1' => $shippingAndOffers['bulkPct1'], 'qty2' => $shippingAndOffers['bulkQty2'], 'pct2' => $shippingAndOffers['bulkPct2']]) }}</b>
                        <small>{{ __('product.offers.bulk_note') }}</small>
                    </span>
                </div> -->
                @endif

                <button type="button" class="pdp-coupon-offer" id="pdpCouponTrigger" aria-haspopup="dialog" aria-controls="pdpCouponModal">
                    <svg width="25" height="25" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                        <path d="M20.59 13.41 11 3.83V3H4v7h.83l9.58 9.59a2 2 0 0 0 2.83 0l3.35-3.35a2 2 0 0 0 0-2.83Z" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" />
                        <circle cx="7.5" cy="6.5" r=".8" fill="currentColor" />
                    </svg>
                    <span>
                        <b>{{ __('product.offers.available_coupons') }}</b>
                        <small>{{ __('product.offers.check_eligible_offers') }}</small>
                    </span>
                    <svg class="pdp-coupon-chevron" width="19" height="19" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                        <path d="m9 18 6-6-6-6" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" />
                    </svg>
                </button>

                <div class="pdp-shipping-info">
                    <span>
                        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                            <path d="M3 7h11v11H3zM14 10h4l3 3v5h-7z" stroke="currentColor" stroke-width="1.8" stroke-linejoin="round" />
                            <circle cx="7.5" cy="18" r="2" fill="#fff" stroke="currentColor" stroke-width="1.8" />
                            <circle cx="17.5" cy="18" r="2" fill="#fff" stroke="currentColor" stroke-width="1.8" />
                        </svg>
                        {{ __('product.offers.free_shipping_badge', ['threshold' => $shippingAndOffers['freeShippingFormatted']]) }}
                    </span>
                    <span>{{ $shippingAndOffers['codAvailable'] ? __('product.offers.cod_available') : __('product.offers.cod_unavailable') }}</span>
                </div>

                <p class="pdp-delivery-estimate">
                    <svg width="17" height="17" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                        <rect x="3" y="5" width="18" height="16" rx="2" stroke="currentColor" stroke-width="1.8" />
                        <path d="M16 3v4M8 3v4M3 10h18" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" />
                    </svg>
                    <span id="pdpDeliveryEstimateText">{!! __('product.offers.estimated_delivery', ['start' => '<b>' . e($shippingAndOffers['deliveryStart']), 'end' => e($shippingAndOffers['deliveryEnd']) . '</b>']) !!}</span>
                </p>
            </div>

            <section class="pdp-accordion-section" aria-label="Product information">
                <div class="pdp-accordions">
                    @if (!empty($product->accordion_tabs) && is_array($product->accordion_tabs))
                        @foreach ($product->accordion_tabs as $index => $tab)
                            @if (!empty(trim((string) ($tab['title'] ?? ''))))
                                <details class="pdp-accordion" name="pdp-info-accordion">
                                    <summary>{{ $tab['title'] }}</summary>
                                    <div class="pdp-accordion-content">
                                        {!! \App\Support\HtmlSanitizer::clean($tab['content'] ?? '') !!}
                                    </div>
                                </details>
                            @endif
                        @endforeach
                    @else
                        @if (filled($product->description) || filled($product->short_description))
                        <details class="pdp-accordion" name="pdp-info-accordion">
                            <summary>{{ __('product.accordions.product_description') }}</summary>
                            <div class="pdp-accordion-content">
                                @if (!empty(trim((string) ($product->description ?? ''))))
                                    {!! \App\Support\HtmlSanitizer::clean($product->description) !!}
                                @else
                                    <p>{{ $product->short_description }}</p>
                                @endif
                            </div>
                        </details>
                        @endif
                        @if (!empty($ingredientSection['items']))
                        <details class="pdp-accordion" name="pdp-info-accordion">
                            <summary>{{ __('product.accordions.whats_inside') }}</summary>
                            <div class="pdp-accordion-content">
                                <ul>
                                    @foreach ($ingredientSection['items'] as $ingItem)
                                        <li>{{ $ingItem['name'] }}</li>
                                    @endforeach
                                </ul>
                            </div>
                        </details>
                        @endif
                        @if (filled($product->dosage) || filled($product->routine))
                        <details class="pdp-accordion" name="pdp-info-accordion">
                            <summary>{{ __('product.accordions.how_to_use') }}</summary>
                            <div class="pdp-accordion-content">
                                @if (filled($product->dosage))
                                    <p>{{ $product->dosage }}</p>
                                @endif
                                @if (filled($product->routine))
                                    <p>{{ $product->routine }}</p>
                                @endif
                            </div>
                        </details>
                        @endif
                        @if ($subscriptionData['hasPlans'])
                        <details class="pdp-accordion" name="pdp-info-accordion">
                            <summary>{{ __('product.accordions.subscribe_how') }}</summary>
                            <div class="pdp-accordion-content">
                                <p>{{ __('product.accordions.subscribe_how_body') }}</p>
                            </div>
                        </details>
                        @endif
                        <details class="pdp-accordion" name="pdp-info-accordion">
                            <summary>{{ __('product.accordions.shipping_returns') }}</summary>
                            <div class="pdp-accordion-content">
                                <p>{{ __('product.accordions.shipping_returns_free', ['threshold' => $shippingAndOffers['freeShippingFormatted']]) }} {{ __('product.accordions.shipping_returns_cod') }}</p>
                                <p>{{ __('product.accordions.shipping_returns_support', ['brand' => config('app.name')]) }}</p>
                            </div>
                        </details>
                    @endif
                </div>
            </section>

            <div class="pdp-coins-modal" id="pdpCouponModal" hidden aria-hidden="true">
                <div class="pdp-coins-backdrop" data-close-coupon-modal></div>
                <section class="pdp-coins-dialog pdp-coupon-dialog" role="dialog" aria-modal="true" aria-labelledby="pdpCouponTitle">
                    <div class="pdp-coins-dialog-head">
                        <h2 id="pdpCouponTitle">{{ __('product.offers.coupon_modal_title') }}</h2>
                        <button type="button" class="pdp-coins-close" aria-label="{{ __('product.offers.coupon_modal_close') }}" data-close-coupon-modal>×</button>
                    </div>
                    @forelse ($shippingAndOffers['coupons'] as $couponItem)
                        <div class="pdp-coupon-modal-card">
                            <svg width="28" height="28" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                                <path d="M20.59 13.41 11 3.83V3H4v7h.83l9.58 9.59a2 2 0 0 0 2.83 0l3.35-3.35a2 2 0 0 0 0-2.83Z" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" />
                                <circle cx="7.5" cy="6.5" r=".8" fill="currentColor" />
                            </svg>
                            <div class="pdp-coupon-modal-copy">
                                <h3>{{ $couponItem['name'] }}</h3>
                                <p>{{ $couponItem['summary'] }}</p>
                                <b>{{ $couponItem['code'] }}</b>
                            </div>
                            <button type="button" class="pdp-coupon-apply" data-coupon-code="{{ $couponItem['code'] }}" data-close-coupon-modal>{{ __('product.offers.coupon_apply') }}</button>
                        </div>
                    @empty
                        <div class="pdp-coupon-modal-card">
                            <div class="pdp-coupon-modal-copy">
                                <p>{{ __('product.offers.no_coupons_available') }}</p>
                            </div>
                        </div>
                    @endforelse
                    <div class="pdp-coupon-modal-card">
                        <svg width="28" height="28" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                            <path d="M3 7h11v11H3zM14 10h4l3 3v5h-7z" stroke="currentColor" stroke-width="1.8" stroke-linejoin="round" />
                            <circle cx="7.5" cy="18" r="2" fill="#fff" stroke="currentColor" stroke-width="1.8" />
                            <circle cx="17.5" cy="18" r="2" fill="#fff" stroke="currentColor" stroke-width="1.8" />
                        </svg>
                        <div class="pdp-coupon-modal-copy">
                            <h3>{{ __('product.offers.free_shipping_modal_title', ['threshold' => $shippingAndOffers['freeShippingFormatted']]) }}</h3>
                            <p>{{ __('product.offers.free_shipping_modal_desc') }}</p>
                        </div>
                    </div>
                    <p class="pdp-coupon-modal-note">{{ __('product.offers.coupon_modal_note') }}</p>
                </section>
            </div>

        </div>
    </div>
    <!-- ══ PEDIATRICIAN VIDEO ══ -->
    @if ($expertEndorsements['items']->isNotEmpty())
    <section class="doc-section reveal">
        <div style="max-width:1100px;margin:0 auto;">
            <span class="sec-eye">{{ $expertEndorsements['eyebrow'] }}</span>
            <h2 class="sec-title">{!! $expertEndorsements['title'] !!}</h2>
            <p class="sec-sub" style="color:rgba(255,255,255,.5)">{{ $expertEndorsements['subtitle'] }}</p>
            <div class="doc-grid">
                <div>
                    @if ($expertEndorsements['featuredVideo'])
                        @php
                            $videoMedia = $expertEndorsements['featuredVideoMedia'] ?? null;
                        @endphp
                        <div class="doc-video-wrap"
                            @if ($videoMedia)
                                role="button"
                                tabindex="0"
                                aria-label="Play {{ $expertEndorsements['featuredVideo']->video_label ?: $expertEndorsements['featuredVideo']->name }}"
                                data-doc-video-type="{{ $videoMedia['type'] }}"
                                data-doc-video-src="{{ $videoMedia['embed_url'] ?? $videoMedia['src'] ?? $videoMedia['url'] ?? '' }}"
                                data-doc-video-title="{{ $expertEndorsements['featuredVideo']->video_label ?: $expertEndorsements['featuredVideo']->name }}"
                            @endif>
                            <div class="doc-play">▶</div>
                            <div class="doc-video-label">{{ $expertEndorsements['featuredVideo']->video_label ?: $expertEndorsements['featuredVideo']->name }}</div>
                        </div>
                    @endif
                    @if (!empty($expertEndorsements['stats']))
                    <div style="margin-top:16px;display:flex;gap:20px;justify-content:center;flex-wrap:wrap;">
                        @foreach ($expertEndorsements['stats'] as $stat)
                            <div style="text-align:center;">
                                <div style="font-family:'Fredoka One',cursive;font-size:1.8rem;color:{{ $stat['color'] ?? 'var(--pk)' }}">{{ $stat['value'] ?? '' }}</div>
                                <div style="color:rgba(255,255,255,.5);font-size:.78rem">{{ $stat['label'] ?? '' }}</div>
                            </div>
                        @endforeach
                    </div>
                    @endif
                </div>
                <div class="doc-info">
                    @foreach ($expertEndorsements['items'] as $endorsement)
                    <div class="doc-card">
                        <div class="doc-name">{{ $endorsement->name }}</div>
                        @if (filled($endorsement->credentials))
                            <div class="doc-cred">{{ $endorsement->credentials }}</div>
                        @endif
                        <div class="doc-quote">{{ $endorsement->quote }}</div>
                    </div>
                    @endforeach
                </div>
            </div>
        </div>
    </section>
    @endif

    <!-- ════════════════════════════════════════════════
                             PDP PROMO BANNER SECTION
    ════════════════════════════════════════════════ -->
    @if (!empty($product->banner_image))
    <section class="pdp-promo-banner-section" aria-label="Product showcase banner">
        <div class="pdp-promo-banner-wrap">
            <div class="pdp-promo-banner-media">
                <img
                    src="{{ $problemSolutionAsset($product->banner_image) }}"
                    alt="{{ $product->name }} banner"
                    class="pdp-promo-banner-img"
                    loading="lazy">
            </div>
            <div class="pdp-promo-banner-actions">
                <a class="pdp-promo-banner-button pdp-promo-banner-button-broadcast" href="{{ route('broadcast') }}">{{ __('product.banner.podcast') }}</a>
                <a class="pdp-promo-banner-button" href="{{ route('diet_chart') }}">{{ __('product.banner.diet_chart') }}</a>
            </div>
        </div>
    </section>
    @endif

    <!-- ════════════════════════════════════════════════
                                                 NUTRIBUDDY INGREDIENT SECTION
                                            ════════════════════════════════════════════════ -->
    @if ($ingredientSection['show'])
        <section id="nb-ingredients">

            <!-- Mesh BG -->
            <div class="nb-mesh">
                <div class="nb-blob nb-blob-1"></div>
                <div class="nb-blob nb-blob-2"></div>
                <div class="nb-blob nb-blob-3"></div>
                <div class="nb-blob nb-blob-4"></div>
                <!-- Stars -->
                <div class="nb-star" style="width:3px;height:3px;top:12%;left:8%;--dur:5s;--del:0s"></div>
                <div class="nb-star" style="width:4px;height:4px;top:28%;left:22%;--dur:7s;--del:1s"></div>
                <div class="nb-star" style="width:2px;height:2px;top:55%;left:75%;--dur:4s;--del:.5s"></div>
                <div class="nb-star" style="width:5px;height:5px;top:78%;left:90%;--dur:8s;--del:2s"></div>
                <div class="nb-star" style="width:3px;height:3px;top:40%;left:5%;--dur:6s;--del:1.5s"></div>
                <div class="nb-star" style="width:4px;height:4px;top:90%;left:40%;--dur:5s;--del:3s"></div>
                <div class="nb-star" style="width:2px;height:2px;top:18%;left:88%;--dur:9s;--del:.8s"></div>
                <div class="nb-star" style="width:3px;height:3px;top:65%;left:52%;--dur:6s;--del:2.5s"></div>
            </div>

            @if (!empty($ingredientSection['hasHeader']))
                <!-- ── Header ── -->
                <div class="nb-ing-header">
                    @if ($ingredientSection['heading'] !== '')
                        <div class="nb-eyebrow">{{ $ingredientSection['heading'] }}</div>
                    @endif
                    @if ($ingredientSection['title'] !== '')
                        <h2 class="nb-ing-title">{!! $ingredientSection['title'] !!}</h2>
                    @endif
                    @if ($ingredientSection['subtitle'] !== '')
                        <p class="nb-ing-sub">{{ $ingredientSection['subtitle'] }}</p>
                    @endif
                </div>
            @endif

            <div class="nb-ingredient-nav" aria-label="Browse ingredients">
                <button class="nb-ing-arrow" type="button" data-nb-scroll="-1" aria-label="Previous ingredients">‹</button>
                <div class="nb-list-scroll" id="nbList" role="tablist" aria-label="Ingredients">
                    @foreach ($ingredientSection['items'] as $index => $ingItem)
                        <button
                            class="nb-ing-tab{{ $index === 0 ? ' nb-row-active' : '' }}"
                            type="button"
                            role="tab"
                            aria-selected="{{ $index === 0 ? 'true' : 'false' }}"
                            tabindex="{{ $index === 0 ? '0' : '-1' }}"
                            data-id="{{ $ingItem['id'] }}">
                            {{ $ingItem['shortName'] }}
                        </button>
                    @endforeach
                </div>
                <button class="nb-ing-arrow" type="button" data-nb-scroll="1" aria-label="Next ingredients">›</button>
            </div>

            <!-- ── Mobile Accordion Cards ── -->
            <div class="nb-mob-cards" id="nbMobCards">
                @foreach ($ingredientSection['items'] as $index => $ingItem)
                    <div class="nb-mob-card nb-mob-open" data-mobid="{{ $ingItem['id'] }}" @if ($index !== 0) hidden @endif>
                        <div class="nb-mob-card-head">
                            @if (!empty($ingItem['image']))
                                <div class="nb-mob-card-emoji">
                                    <img src="{{ $ingItem['image'] }}" alt="{{ $ingItem['name'] }}" loading="lazy">
                                </div>
                            @endif
                            <div class="nb-mob-card-heading">
                                <div class="nb-mob-card-name">{{ $ingItem['name'] }}</div>
                                @if ($ingItem['latin'] !== '')
                                    <div class="nb-mob-card-latin">{{ $ingItem['latin'] }}</div>
                                @endif
                            </div>
                        </div>
                        @if ($ingItem['dosage'] !== '' || $ingItem['desc'] !== '' || !empty($ingItem['benefits']))
                            <div class="nb-mob-card-body">
                                @if ($ingItem['dosage'] !== '')
                                    <div class="nb-mob-card-amount"><b>{{ __('product.ingredients.amount_label') }}</b><strong>{{ $ingItem['dosage'] }}</strong></div>
                                @endif
                                @if ($ingItem['desc'] !== '')
                                    <div class="nb-mob-card-desc">{{ $ingItem['desc'] }}</div>
                                @endif
                                @if (!empty($ingItem['benefits']))
                                    <button class="nb-mob-read-more" type="button" aria-expanded="false">
                                        <span class="nb-mob-read-more-label">{{ __('product.ingredients.read_more') }}</span>
                                        <span class="nb-mob-read-more-chevron" aria-hidden="true"></span>
                                    </button>
                                    <div class="nb-mob-card-benefits" hidden>
                                        @foreach ($ingItem['benefits'] as $benefit)
                                            <span class="nb-mob-benefit">{{ $benefit }}</span>
                                        @endforeach
                                    </div>
                                @endif
                            </div>
                        @endif
                    </div>
                @endforeach
            </div>

            <!-- ── Desktop: Detail Card ── -->
            <div class="nb-ing-body">
                <div class="nb-detail-wrap">
                    <div id="nbDetailCards">
                        @foreach ($ingredientSection['items'] as $index => $ingItem)
                            <article
                                class="nb-detail-card{{ $index === 0 ? ' nb-card-active' : '' }}"
                                data-detail="{{ $ingItem['id'] }}"
                                @if (empty($ingItem['image'])) style="grid-template-columns: minmax(0, 1fr);" @endif>
                                @if (!empty($ingItem['image']))
                                    <div class="nb-detail-photo-wrap">
                                        <img class="nb-detail-photo" src="{{ $ingItem['image'] }}" alt="{{ $ingItem['name'] }}" loading="lazy">
                                    </div>
                                @endif
                                <div class="nb-detail-copy">
                                    <h3 class="nb-detail-name">{{ $ingItem['name'] }}</h3>
                                    @if ($ingItem['latin'] !== '')
                                        <p class="nb-detail-latin">{{ $ingItem['latin'] }}</p>
                                    @endif
                                    @if ($ingItem['dosage'] !== '')
                                        <div class="nb-ingredient-amount"><b>{{ __('product.ingredients.amount_label') }}</b><strong>{{ $ingItem['dosage'] }}</strong></div>
                                    @endif
                                    @if ($ingItem['desc'] !== '')
                                        <h4 class="nb-detail-what">{{ __('product.ingredients.what_it_does') }}</h4>
                                        <p class="nb-detail-desc">{{ $ingItem['desc'] }}</p>
                                    @endif
                                    @if (!empty($ingItem['benefits']))
                                        <button class="nb-detail-read-more" type="button" aria-expanded="false">
                                            {{ __('product.ingredients.read_more') }} <span aria-hidden="true"></span>
                                        </button>
                                        <div class="nb-detail-benefits" hidden>
                                            <h5>{{ __('product.ingredients.key_benefits') }}</h5>
                                            <div class="nb-benefit-tags">
                                                @foreach ($ingItem['benefits'] as $benefit)
                                                    <span class="nb-benefit-tag">{{ $benefit }}</span>
                                                @endforeach
                                            </div>
                                        </div>
                                    @endif
                                </div>
                            </article>
                        @endforeach
                    </div>
                </div>
            </div><!-- /nb-ing-body -->

        </section>
    @endif
    <!-- end ingredients -->
    <!-- ══ HOW IT TRANSFORMS ══ -->
    @if ($transformSection['hasContent'])
    <section id="transform-section" class="section-wrap transform-section reveal">
        <div style="max-width:1200px;margin:0 auto;">
            <span class="sec-eye">{{ __('product.transform.eyebrow') }}</span>
            <h2 class="sec-title">{!! \App\Support\HtmlSanitizer::clean(__('product.transform.title')) !!}</h2>
            @if ($transformSection['description'] !== '')
                <p class="sec-sub">{{ $transformSection['description'] }}</p>
            @endif
            <div class="transform-grid">
                @if ($transformSection['hasBeforeAfterSlider'])
                <figure class="transform-visual pdp-before-after" style="--split: 50%">
                    <img class="pdp-before-after-image pdp-before-after-after"
                        src="{{ $transformSection['afterImg'] }}"
                        alt="{{ trim($transformSection['afterLabel'] . ' ' . $transformSection['afterSublabel']) }}" loading="lazy" decoding="async">
                    <img class="pdp-before-after-image pdp-before-after-before"
                        src="{{ $transformSection['beforeImg'] }}"
                        alt="{{ trim($transformSection['beforeLabel'] . ' ' . $transformSection['beforeSublabel']) }}" loading="lazy" decoding="async">
                    @if ($transformSection['beforeLabel'] !== '' || $transformSection['beforeSublabel'] !== '')
                        <span class="pdp-before-after-label pdp-before-label">{{ $transformSection['beforeLabel'] }}@if ($transformSection['beforeSublabel'] !== '')<small>{{ $transformSection['beforeSublabel'] }}</small>@endif</span>
                    @endif
                    @if ($transformSection['afterLabel'] !== '' || $transformSection['afterSublabel'] !== '')
                        <span class="pdp-before-after-label pdp-after-label">{{ $transformSection['afterLabel'] }}@if ($transformSection['afterSublabel'] !== '')<small>{{ $transformSection['afterSublabel'] }}</small>@endif</span>
                    @endif
                    <span class="pdp-before-after-divider" aria-hidden="true"><span>← →</span></span>
                    <input type="range" min="0" max="100" value="50"
                        aria-label="{{ __('product.transform.slider_aria') }}"
                        aria-valuetext="50%"
                        oninput="this.closest('.pdp-before-after').style.setProperty('--split', this.value + '%'); this.setAttribute('aria-valuetext', this.value + '%')">
                    <figcaption class="pdp-before-after-hint">{{ __('product.transform.drag_hint') }}</figcaption>
                </figure>
                @endif
                @if ($transformSection['results'] !== [])
                <div class="transform-list">
                    @foreach ($transformSection['results'] as $result)
                        <div class="tr-item">
                            @if ($result['image'] !== '')
                                <div class="tr-icon" style="background:{{ $result['color'] }}">
                                    <img src="{{ $result['image'] }}" alt="{{ $result['title'] }}" loading="lazy" decoding="async">
                                </div>
                            @endif
                            @if ($result['title'] !== '' || $result['description'] !== '' || $result['week'] !== '')
                            <div class="tr-body">
                                @if ($result['title'] !== '')<div class="tr-title">{{ $result['title'] }}</div>@endif
                                @if ($result['description'] !== '')<div class="tr-desc">{{ $result['description'] }}</div>@endif
                                @if ($result['week'] !== '')
                                    <div class="tr-week">{{ $result['week'] }}</div>
                                @endif
                            </div>
                            @endif
                        </div>
                    @endforeach
                </div>
                @endif
            </div>
        </div>
    </section>
    @endif

    <!--  -->
    <!-- ══════════════════════════════
                                                 FEATURES — NO GELATIN etc.
                                            ══════════════════════════════ -->
    @if ($featuresSection['hasContent'])
    <section class="features-section reveal" id="features">
        <div class="feat-inner">
            <div class="feat-layout">
                <div>
                    @if ($featuresSection['heading'] !== '')<span class="sec-eye">{{ $featuresSection['heading'] }}</span>@endif
                    @if ($featuresSection['title'] !== '')<h2 class="feat-title">{!! $featuresSection['title'] !!}</h2>@endif
                    @if ($featuresSection['subtitle'] !== '')<p class="feat-sub">{{ $featuresSection['subtitle'] }}</p>@endif
                    @if ($featuresSection['items'] !== [])
                    <div class="feat-list">
                        @foreach ($featuresSection['items'] as $fItem)
                            <div class="feat-item">
                                @if ($fItem['icon'] !== '')
                                    <div class="feat-item-icon" style="background:{{ $fItem['bgColor'] }}"><img src="{{ $fItem['icon'] }}" alt="{{ $fItem['title'] }}" loading="lazy" decoding="async"></div>
                                @endif
                                @if ($fItem['title'] !== '' || $fItem['description'] !== '')
                                    <div>
                                        @if ($fItem['title'] !== '')<div class="feat-item-title">{{ $fItem['title'] }}</div>@endif
                                        @if ($fItem['description'] !== '')<div class="feat-item-desc">{{ $fItem['description'] }}</div>@endif
                                    </div>
                                @endif
                            </div>
                        @endforeach
                    </div>
                    @endif
                </div>

                <!-- Comparison Table -->
                @if ($featuresSection['comparisonTitle'] !== '' || $featuresSection['comparisonRows'] !== [])
                <div class="comparison-box">
                    @if ($featuresSection['comparisonTitle'] !== '')<div class="comp-title">{{ $featuresSection['comparisonTitle'] }}</div>@endif
                    @if ($featuresSection['comparisonRows'] !== [])
                    <table class="comp-table">
                        <thead>
                            <tr>
                                <th></th>
                                <th class="comp-us-head">{{ __('product.features.us_column', ['brand' => config('app.name')]) }}</th>
                                <th style="color:#aaa">{{ __('product.features.others_column') }}</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($featuresSection['comparisonRows'] as $rIndex => $cRow)
                                @php
                                    $isUsHighlighted = $rIndex % 2 === 0;
                                    $usVal = strtolower(trim((string) ($cRow['us'] ?? '')));
                                    $otherVal = strtolower(trim((string) ($cRow['others'] ?? '')));
                                @endphp
                                <tr class="{{ $isUsHighlighted ? 'comp-us' : '' }}">
                                    <td>{{ $cRow['feature'] ?? '' }}</td>
                                    <td class="{{ ! $isUsHighlighted ? 'comp-us' : '' }}">
                                        @if (in_array($usVal, ['yes', '1', 'true', '✓', 'check']))
                                            <span class="check">✓</span>
                                        @elseif (in_array($usVal, ['no', '0', 'false', '✗', 'cross']))
                                            <span class="cross">✗</span>
                                        @else
                                            {{ $cRow['us'] ?? '' }}
                                        @endif
                                    </td>
                                    <td>
                                        @if (in_array($otherVal, ['yes', '1', 'true', '✓', 'check']))
                                            <span class="check">✓</span>
                                        @elseif (in_array($otherVal, ['no', '0', 'false', '✗', 'cross']))
                                            <span class="cross">✗</span>
                                        @else
                                            {{ $cRow['others'] ?? '' }}
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                    @endif
                </div>
                @endif
            </div>
        </div>
    </section>
    @endif

    <!-- SECTION -->
    @if ($problemSection['hasContent'] || $formulaSection['hasContent'] || $benefitsSection['hasContent'])
    <section class="ps-section ps-problems-section">
        <div class="ps-inner">
            @if ($problemSection['hasContent'])
            <div class="ps-header reveal">
                @if ($problemSection['heading'] !== '')
                    <div class="eyebrow">{{ $problemSection['heading'] }}</div>
                @endif
                @if ($problemSection['title'] !== '')
                    <h2 class="ps-title">{!! $problemSection['title'] !!}</h2>
                @endif
                @if ($problemSection['subtitle'] !== '')
                    <p class="ps-sub">{{ $problemSection['subtitle'] }}</p>
                @endif
            </div>
            <div class="problem-grid">
                @php
                    $pcClasses = ['pc1', 'pc2', 'pc3', 'pc1'];
                    $dClasses = ['d1', 'd2', 'd3', 'd1'];
                @endphp
                @foreach($problemSection['cards'] as $index => $card)
                    <div class="prob-card {{ $pcClasses[$index % 4] }} reveal {{ $dClasses[$index % 4] }}">
                        @if($card['icon'] !== '')
                        <div class="prob-icon pi{{ $index + 1 }}">
                            <img src="{{ $card['icon'] }}" alt="{{ $card['title'] }}" loading="lazy" decoding="async">
                        </div>
                        @endif
                        @if($card['title'] !== '')<div class="prob-name">{{ $card['title'] }}</div>@endif
                        @if($card['description'] !== '')<p class="prob-text">{{ $card['description'] }}</p>@endif
                    </div>
                @endforeach
            </div>
            @endif
        </div>

    @if ($formulaSection['hasContent'])
    @php
        $formulaBadgeSvgs = [
            '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6"><path d="M9 3h6m-5 0v6l-5.4 9a2 2 0 0 0 1.7 3h11.4a2 2 0 0 0 1.7-3L14 9V3M8 15h8"/></svg>',
            '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6"><path d="M12 3a9 9 0 1 0 0 18h1.2a2 2 0 0 0 1.5-3.3 1.8 1.8 0 0 1 1.4-3h1.4A3.5 3.5 0 0 0 21 11.2C21 6.7 17 3 12 3Z"/><circle cx="7.5" cy="10" r="1"/><circle cx="11" cy="7" r="1"/><circle cx="16" cy="8" r="1"/></svg>',
            '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6"><path d="M8 3h8m-6 0v6l-5.4 9a2 2 0 0 0 1.7 3h11.4a2 2 0 0 0 1.7-3L12 9V3M7.5 16h9"/><path d="m4 20 16-16"/></svg>',
            '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6"><path d="M20 4c-8 0-14 4-14 11a5 5 0 0 0 5 5c7 0 9-8 9-16Z"/><path d="M4 21c3-5 6-8 11-11"/></svg>',
        ];
    @endphp
    <section class="pdp-formula-reveal" aria-labelledby="pdp-formula-title">
                <div class="pdp-formula-shell">
                    @if($formulaSection['eyebrow'] !== '' || $formulaSection['heading'] !== '')
                    <header class="pdp-formula-heading section-heading center">
                        @if($formulaSection['eyebrow'] !== '')<p class="pdp-formula-eyebrow eyebrow">{{ $formulaSection['eyebrow'] }}</p>@endif
                        @if($formulaSection['heading'] !== '')<h2 id="pdp-formula-title">{!! $formulaSection['heading'] !!}</h2>@endif
                    </header>
                    @endif
                    @if($formulaSection['subheading'] !== '')
                        <h3 class="pdp-formula-product-name">{{ $formulaSection['subheading'] }}</h3>
                    @endif
                    @if($formulaSection['tag'] !== '')
                    <div class="pdp-ayurveda-pill">
                        <svg aria-hidden="true" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M9 3h6m-5 0v6l-5.5 9.2A1.9 1.9 0 0 0 6.1 21h11.8a1.9 1.9 0 0 0 1.6-2.8L14 9V3M8 15h8"/></svg>
                        {{ $formulaSection['tag'] }}
                    </div>
                    @endif
                    @if($formulaSection['image'] !== '' || $formulaSection['bgWord'] !== '' || $formulaSection['statLeftNum'] !== '' || $formulaSection['statRightNum'] !== '')
                    <div class="pdp-formula-stage">
                        @if($formulaSection['bgWord'] !== '')
                            <span class="pdp-formula-word brain-hero-word" aria-hidden="true">{{ $formulaSection['bgWord'] }}</span>
                        @endif
                        @if($formulaSection['image'] !== '')
                            <img src="{{ $formulaSection['image'] }}" alt="{{ $formulaSection['subheading'] ?: $product->name }}">
                        @endif
                        @if($formulaSection['statLeftNum'] !== '' || $formulaSection['statLeftTitle'] !== '')
                        <div class="pdp-formula-stat pdp-formula-stat--left">
                            <strong>{{ $formulaSection['statLeftNum'] }}</strong>
                            <b>{{ $formulaSection['statLeftTitle'] }}@if($formulaSection['statLeftSub'] !== '')<br><small>{{ $formulaSection['statLeftSub'] }}</small>@endif</b>
                        </div>
                        @endif
                        @if($formulaSection['statRightNum'] !== '' || $formulaSection['statRightTitle'] !== '')
                        <div class="pdp-formula-stat pdp-formula-stat--right">
                            <strong>{{ $formulaSection['statRightNum'] }}</strong>
                            <b>{{ $formulaSection['statRightTitle'] }}@if($formulaSection['statRightSub'] !== '')<br><small>{{ $formulaSection['statRightSub'] }}</small>@endif</b>
                        </div>
                        @endif
                    </div>
                    @endif
                    @if($formulaSection['badges'] !== [])
                    <div class="pdp-formula-badges" aria-label="Product qualities">
                        @foreach($formulaSection['badges'] as $idx => $badgeText)
                            @php
                                $toneClass = 'tone-' . ($idx % 4);
                                $badgeSvg = $formulaBadgeSvgs[$idx % 4];
                            @endphp
                            <div><span class="pdp-formula-icon {{ $toneClass }}" aria-hidden="true">{!! $badgeSvg !!}</span><b>{{ $badgeText }}</b></div>
                        @endforeach
                    </div>
                    @endif
                    @if($formulaSection['caption'] !== '')
                        <p class="pdp-formula-caption">{{ $formulaSection['caption'] }}</p>
                    @endif
                    @if($formulaSection['btnPrimaryText'] !== '' || $formulaSection['btnSecondaryText'] !== '')
                    <div class="pdp-formula-actions">
                        @if($formulaSection['btnPrimaryText'] !== '')
                            <a class="pdp-formula-primary" href="{{ $formulaSection['btnPrimaryUrl'] ?: '#pdpAddToCartBtn' }}">{{ $formulaSection['btnPrimaryText'] }} <span aria-hidden="true">→</span></a>
                        @endif
                        @if($formulaSection['btnSecondaryText'] !== '' && $ingredientSection['show'])
                            <a class="pdp-formula-secondary" href="{{ $formulaSection['btnSecondaryUrl'] ?: '#nb-ingredients' }}">{{ $formulaSection['btnSecondaryText'] }} <span aria-hidden="true">→</span></a>
                        @endif
                    </div>
                    @endif
                    @if($formulaSection['footnote'] !== '')
                        <p class="pdp-formula-note">{{ $formulaSection['footnote'] }}</p>
                    @endif
                </div>
    </section>
    @endif

    <div class="ps-inner">
            @if ($benefitsSection['hasContent'])
            <div class="ps-divider reveal">
                <div class="div-badge">{{ __('product.benefits.divider_badge') }}</div>
            </div>

            <div class="problem-grid benefits-grid">
                @php
                    $nbClasses = [
                        ['pc' => 'pc1', 'd' => 'd1', 'pi' => 'pi1'],
                        ['pc' => 'pc2', 'd' => 'd2', 'pi' => 'pi2'],
                        ['pc' => 'pc3', 'd' => 'd3', 'pi' => 'pi3'],
                        ['pc' => 'pc1', 'd' => 'd1', 'pi' => 'pi4'],
                    ];
                @endphp
                @foreach($benefitsSection['cards'] as $index => $card)
                    @php $c = $nbClasses[$index % 4]; @endphp
                    <div class="prob-card {{ $c['pc'] }} reveal {{ $c['d'] }}">
                        @if($card['icon'] !== '')
                        <div class="prob-icon {{ $c['pi'] }}"><img src="{{ $card['icon'] }}" alt="{{ $card['title'] }}" loading="lazy" decoding="async"></div>
                        @endif
                        @if($card['title'] !== '')<div class="prob-name">{{ $card['title'] }}</div>@endif
                        @if($card['description'] !== '')<p class="prob-text">{{ $card['description'] }}</p>@endif
                    </div>
                @endforeach
            </div>
            @endif
    </div>
    </section>
    @endif

    <!-- ══════════════════════════════════════════
         EXPLORE THE NUTRIBUDDY FAMILY
    ══════════════════════════════════════════ -->
    @if ($familyCards['individual']->isNotEmpty() || $familyCards['combos']->isNotEmpty())
    <section class="pdp-family" data-pdp-family aria-labelledby="pdp-family-title">
        <div class="pdp-family-shell">
            <header class="pdp-family-heading">
                <p class="pdp-family-eyebrow">{{ __('product.family.eyebrow', ['brand' => strtoupper(config('app.name', 'NutriBuddy'))]) }}</p>
                <h2 id="pdp-family-title">{!! \App\Support\HtmlSanitizer::clean(__('product.family.title')) !!}</h2>
                <p>{{ __('product.family.subtitle') }}</p>
            </header>

            <div class="pdp-family-toolbar">
                <div class="pdp-family-tabs" role="tablist" aria-label="{{ __('product.family.tabs_aria') }}">
                    <button type="button" role="tab" id="pdp-family-tab-products" aria-selected="true" aria-controls="pdp-family-panel-products" data-family-tab="products" tabindex="0">
                        {{ __('product.family.individual_tab') }} <span>{{ $familyCards['individual']->count() }}</span>
                    </button>
                    <button type="button" role="tab" id="pdp-family-tab-combos" aria-selected="false" aria-controls="pdp-family-panel-combos" data-family-tab="combos" tabindex="-1">
                        {{ __('product.family.combos_tab') }} <span>{{ $familyCards['combos']->count() }}</span>
                    </button>
                </div>
            </div>

            <div class="pdp-family-panel" id="pdp-family-panel-products" role="tabpanel" aria-labelledby="pdp-family-tab-products" data-family-panel="products">
                <div class="pdp-family-track" data-family-track>
                    @foreach ($familyCards['individual'] as $card)
                        @php
                            $familyProduct = $card['product'];
                        @endphp
                        <article class="pdp-family-card"
                            data-family-card
                            data-product-id="{{ $familyProduct->id }}"
                            data-product-name="{{ $familyProduct->name }}"
                            data-product-url="{{ route('product.show', $familyProduct->slug) }}"
                            data-product-image="{{ $card['imageUrl'] }}"
                            data-age-group="{{ trim((string) ($familyProduct->age_group ?? '')) }}"
                            data-selected-variant-id="{{ $card['defaultVariant']?->id }}"
                            data-selected-variant-label="{{ $card['defaultLabel'] }}"
                            data-selected-variant-price="{{ $card['price'] }}"
                            data-variants='{{ json_encode($card['variantsPayload'], JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT) }}'>
                            <a class="pdp-family-image" href="{{ route('product.show', $familyProduct->slug) }}" aria-label="{{ __('product.family.explore_aria', ['name' => $familyProduct->name]) }}">
                                <img src="{{ $card['imageUrl'] }}" alt="{{ $familyProduct->name }}" loading="lazy" decoding="async">
                            </a>
                            <div class="pdp-family-card-copy">
                                <h3>{{ $familyProduct->name }}</h3>

                                @if ($card['flavors']->isNotEmpty() || $card['sizes']->isNotEmpty() || $card['ages']->isNotEmpty())
                                    <div class="pdp-family-variants" aria-label="{{ __('product.family.options_aria', ['name' => $familyProduct->name]) }}">
                                        @if ($card['flavors']->isNotEmpty())
                                            <div class="pdp-family-variant-col">
                                                <label class="pdp-family-variant-label" for="famFlavour_{{ $familyProduct->id }}">{{ __('product.family.flavour_label') }}</label>
                                                <div class="pdp-family-select-wrap">
                                                    <select id="famFlavour_{{ $familyProduct->id }}" class="pdp-family-select" aria-label="{{ __('product.variants.flavour') }}"
                                                        data-family-select
                                                        data-attribute="{{ $card['flavourAttrName'] ?: '__static_flavour' }}">
                                                        @foreach ($card['flavors'] as $flavorOption)
                                                            <option value="{{ $flavorOption }}" {{ strcasecmp($card['defFlavor'], $flavorOption) === 0 ? 'selected' : '' }}>{{ $flavorOption }}</option>
                                                        @endforeach
                                                    </select>
                                                    <span class="pdp-family-chevron" aria-hidden="true"></span>
                                                </div>
                                            </div>
                                        @endif
                                        @if ($card['sizes']->isNotEmpty())
                                            <div class="pdp-family-variant-col">
                                                <label class="pdp-family-variant-label" for="famSize_{{ $familyProduct->id }}">{{ __('product.family.size_label') }}</label>
                                                <div class="pdp-family-select-wrap">
                                                    <select id="famSize_{{ $familyProduct->id }}" class="pdp-family-select" aria-label="{{ __('product.variants.size') }}"
                                                        data-family-select
                                                        data-attribute="{{ $card['sizeAttrName'] ?: '__static_size' }}">
                                                        @foreach ($card['sizes'] as $sizeOption)
                                                            <option value="{{ $sizeOption }}" {{ strcasecmp($card['defSize'], $sizeOption) === 0 ? 'selected' : '' }}>{{ $sizeOption }}</option>
                                                        @endforeach
                                                    </select>
                                                    <span class="pdp-family-chevron" aria-hidden="true"></span>
                                                </div>
                                            </div>
                                        @endif
                                        @if ($card['ages']->isNotEmpty())
                                            <div class="pdp-family-variant-col">
                                                <label class="pdp-family-variant-label" for="famAge_{{ $familyProduct->id }}">{{ __('product.family.age_label') }}</label>
                                                <div class="pdp-family-select-wrap">
                                                    <select id="famAge_{{ $familyProduct->id }}" class="pdp-family-select" aria-label="{{ __('product.variants.suitable_age') }}"
                                                        data-family-select
                                                        data-attribute="{{ $card['ageAttrName'] ?: '__static_age' }}">
                                                        @foreach ($card['ages'] as $ageOption)
                                                            <option value="{{ $ageOption }}" {{ strcasecmp($card['defAge'], $ageOption) === 0 ? 'selected' : '' }}>{{ $ageOption }}</option>
                                                        @endforeach
                                                    </select>
                                                    <span class="pdp-family-chevron" aria-hidden="true"></span>
                                                </div>
                                            </div>
                                        @endif
                                    </div>
                                @endif
                                <div class="pdp-family-price" data-family-price>
                                    <strong>{{ $currencySymbol }}{{ number_format($card['price'], 0) }}</strong>
                                    @if ($card['comparePrice'] > $card['price'])
                                        <s>{{ $currencySymbol }}{{ number_format($card['comparePrice'], 0) }}</s>
                                    @endif
                                </div>
                                <a class="pdp-family-link" href="{{ route('product.show', $familyProduct->slug) }}">{{ __('product.family.view_product') }} <span aria-hidden="true">→</span></a>
                                <button type="button" class="pdp-family-cart" data-family-add-btn {{ $card['isAvailable'] ? '' : 'disabled' }}>
                                    {{ $card['isAvailable'] ? __('product.purchase.add_to_cart_plus') : __('product.variants.out_of_stock_title') }}
                                </button>
                            </div>
                        </article>
                    @endforeach
                </div>
                <div class="pdp-family-carousel-footer">
                    <div class="pdp-family-arrows">
                        <button type="button" data-family-move="-1" aria-label="{{ __('product.family.prev_product') }}">‹</button>
                        <button type="button" data-family-move="1" aria-label="{{ __('product.family.next_product') }}">›</button>
                    </div>
                </div>
            </div>

            <div class="pdp-family-panel" id="pdp-family-panel-combos" role="tabpanel" aria-labelledby="pdp-family-tab-combos" data-family-panel="combos" hidden>
                <div class="pdp-family-track" data-family-track>
                    @forelse ($familyCards['combos'] as $combo)
                        @php
                            $comboPack = $combo['product'];
                        @endphp
                        <article class="pdp-family-card pdp-family-combo-card"
                            data-family-card
                            data-product-id="{{ $comboPack->id }}"
                            data-product-name="{{ $comboPack->name }}"
                            data-product-url="{{ route('product.show', $comboPack->slug) }}"
                            data-product-image="{{ $combo['primaryImg'] }}"
                            data-age-group="{{ trim((string) ($comboPack->age_group ?? '')) }}"
                            data-selected-variant-id="{{ $combo['variant']?->id }}"
                            data-selected-variant-label="{{ trim((string) ($combo['variant']?->name ?? '')) }}"
                            data-selected-variant-price="{{ $combo['price'] }}"
                            data-variants='{{ json_encode($combo['variantsPayload'] ?? [], JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT) }}'>
                            <a class="pdp-family-combo-image" href="{{ route('product.show', $comboPack->slug) }}" aria-label="{{ __('product.family.combo_image_aria', ['name' => $comboPack->name]) }}">
                                @foreach ($combo['images'] as $comboImage)
                                    <img src="{{ $comboImage['src'] }}" alt="{{ $comboImage['alt'] }}" loading="lazy" decoding="async">
                                @endforeach
                            </a>
                            <div class="pdp-family-card-copy">
                                <h3>{{ $comboPack->name }}</h3>
                                <p>{{ $combo['description'] }}</p>
                                <div class="pdp-family-facts">
                                    <span>{{ $combo['factLabel'] }}</span>
                                    @if ($combo['totalQty'] > 0)
                                        <span>{{ $combo['totalQty'] }} {{ $combo['totalQty'] === 1 ? __('product.family.product_singular') : __('product.family.product_plural') }}</span>
                                    @endif
                                </div>
                                <div class="pdp-family-price" data-family-price>
                                    <strong>{{ $currencySymbol }}{{ number_format($combo['price'], 0) }}</strong>
                                    @if ($combo['comparePrice'] > $combo['price'])
                                        <s>{{ $currencySymbol }}{{ number_format($combo['comparePrice'], 0) }}</s>
                                    @endif
                                    @if ($combo['saving'] > 0)
                                        <span class="pdp-family-saving">{{ __('product.family.saving_badge', ['amount' => $currencySymbol . number_format($combo['saving'], 0)]) }}</span>
                                    @endif
                                </div>
                                @if ($combo['minRenewal'] !== null && $combo['minRenewal'] > 0)
                                    <p class="pdp-family-renewal">{{ __('product.family.subscribe_from', ['price' => $currencySymbol . number_format($combo['minRenewal'], 0)]) }}</p>
                                @endif
                                <a class="pdp-family-link" href="{{ route('product.show', $comboPack->slug) }}">{{ __('product.family.explore_combo') }} <span aria-hidden="true">→</span></a>
                                <button type="button" class="pdp-family-cart" data-family-add-btn {{ $combo['isAvailable'] ? '' : 'disabled' }}>
                                    {{ $combo['isAvailable'] ? __('product.purchase.add_to_cart_plus') : __('product.variants.out_of_stock_title') }}
                                </button>
                            </div>
                        </article>
                    @empty
                        <article class="pdp-family-card pdp-family-combo-card">
                            <div class="pdp-family-card-copy">
                                <h3>{{ __('product.family.empty_combos_title') }}</h3>
                                <p>{{ __('product.family.empty_combos_subtitle', ['brand' => config('app.name', 'NutriBuddy')]) }}</p>
                                <a class="pdp-family-link" href="{{ route('product', ['type' => 'combos']) }}">{{ __('product.family.explore_products') }} <span aria-hidden="true">→</span></a>
                            </div>
                        </article>
                    @endforelse
                </div>
                <div class="pdp-family-carousel-footer">
                    <div class="pdp-family-arrows">
                        <button type="button" data-family-move="-1" aria-label="{{ __('product.family.prev_combo') }}">‹</button>
                        <button type="button" data-family-move="1" aria-label="{{ __('product.family.next_combo') }}">›</button>
                    </div>
                </div>
            </div>
        </div>
    </section>
    @endif

    @if ($subscriptionData['hasPlans'])
    <section class="pdp-subscribe-story" aria-labelledby="pdp-subscribe-story-title">
        <p class="pdp-subscribe-story-eyebrow">{{ __('product.subscribe_story.eyebrow') }}</p>
        <h2 id="pdp-subscribe-story-title">{!! \App\Support\HtmlSanitizer::clean(__('product.subscribe_story.title')) !!}</h2>

        <div class="pdp-subscribe-story-steps">
            <article>
                <span>1</span>
                <h3>{{ __('product.subscribe_story.step_1_title') }}</h3>
                <p>{{ __('product.subscribe_story.step_1_body', ['durations' => $subscriptionData['durationsFormatted'], 'product' => $product->name]) }}</p>
            </article>
            <article>
                <span>2</span>
                <h3>{{ __('product.subscribe_story.step_2_title') }}</h3>
                <p>{{ __('product.subscribe_story.step_2_body', ['amount' => $currencySymbol . number_format($subscriptionData['lowestPlanMonth1Price'], 0)]) }}</p>
            </article>
            <article>
                <span>3</span>
                <h3>{{ __('product.subscribe_story.step_3_title') }}</h3>
                <p>{{ __('product.subscribe_story.step_3_body') }}</p>
            </article>
        </div>

        <a class="pdp-subscribe-story-cta" href="#pdp-purchase-options" data-pdp-subscribe-cta>
            {{ __('product.subscribe_story.cta') }} <span aria-hidden="true">→</span>
        </a>
    </section>
    @endif

    @include('partials.parent-reviews')

    @include('frontend.storefront.products.partials.leave-review')

    @include('partials.faq-section', [
        'faqs' => $product->faqs,
        'faqTitle' => $product->faq_title,
    ])

    <div class="newsletter reveal">
        <span class="sec-eye">{{ __('product.newsletter.eyebrow') }}</span>
        <h2 class="sec-title">{{ __('product.newsletter.title') }}</h2>
        <p class="nl-sub">{{ __('product.newsletter.subtitle') }}</p>
        <form class="nl-form newsletterSubscribeForm" action="{{ route('newsletter.subscribe') }}" method="POST" data-recaptcha-action="newsletter_subscribe" data-recaptcha-ajax="1">
            @csrf
            <input type="hidden" name="source" value="newsletter_block">
            <input class="nl-input" type="email" name="email" maxlength="50" placeholder="{{ __('product.newsletter.placeholder') }}"
                required>
            <button class="hbtn hbtn-main" type="submit" style="padding:13px 28px;font-size:.9rem">{{ __('product.newsletter.cta') }}</button>
            <div class="newsletterSubscribeMessage"
                style="display:none;width:100%;margin-top:8px;font-size:.82rem;font-weight:800;text-align:center;"></div>
        </form>
    </div>

    <div class="pdp-sticky-purchase" data-pdp-sticky-purchase aria-hidden="true">
        <div class="pdp-sticky-product">
            <img src="{{ $mainGalleryImageUrl }}" alt="{{ $product->name }}">
            <span>
                <b>{{ $product->name }}</b>
                <small>{{ collect([$defFlavour, $defPack, $defAge])->filter()->implode(' · ') }}</small>
            </span>
        </div>
        <div class="pdp-sticky-price">
            <b id="pdpStickyPrice">{{ $currencySymbol }}{{ number_format($initialPrice, 0) }}</b>
            <small data-pdp-sticky-purchase-type>{{ __('product.purchase.one_time') }}</small>
        </div>
        <button type="button" class="pdp-sticky-action pdp-sticky-cart" data-pdp-sticky-action="cart" {{ $initialAvailable ? '' : 'disabled' }}>
            {{ __('product.purchase.add_to_cart') }}
            <svg aria-hidden="true" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><circle cx="9" cy="21" r="1"/><circle cx="20" cy="21" r="1"/><path d="M1 1h4l2.7 13.4a2 2 0 0 0 2 1.6h9.7a2 2 0 0 0 2-1.6L23 6H6"/></svg>
        </button>
        <button type="button" class="pdp-sticky-action pdp-sticky-buy" data-pdp-sticky-action="buy" {{ $initialAvailable ? '' : 'disabled' }}>
            {{ __('product.purchase.buy_now') }}
            <svg aria-hidden="true" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M5 12h14M13 6l6 6-6 6"/></svg>
        </button>
    </div>
@endsection

@push('scripts')
    <script id="nbPdpConfig" type="application/json">@json($pdpJsConfig)</script>

    <script>

        document.addEventListener('DOMContentLoaded', function () {

            const purchaseOptions = Array.from(document.querySelectorAll('[data-pdp-purchase-option]'));
            const purchaseInputs = Array.from(document.querySelectorAll('input[name="pdpPurchaseOption"]'));
            const subscriptionOption = document.querySelector('.pdp-subscription-option');
            const subscriptionPanel = document.getElementById('pdpSubscriptionPanel');
            const subscriptionToggle = document.getElementById('pdpSubscriptionToggle');
            const actionRow = document.querySelector('.pdp-action-row');
            const subscriptionCta = document.getElementById('pdpSubscriptionCta');

            if (subscriptionOption && subscriptionPanel && subscriptionToggle) {
                function setSubscriptionPanel(open) {
                    subscriptionPanel.hidden = !open;
                    subscriptionOption.classList.toggle('is-open', open);
                    subscriptionToggle.setAttribute('aria-expanded', open ? 'true' : 'false');
                    if (actionRow) actionRow.hidden = open;
                    if (subscriptionCta) subscriptionCta.hidden = !open;
                }

                purchaseInputs.forEach(function (input) {
                    input.addEventListener('change', function () {
                        purchaseOptions.forEach(function (option) {
                            const optionInput = option.querySelector('input[name="pdpPurchaseOption"]');
                            option.classList.toggle('selected', optionInput === input && input.checked);
                        });

                        setSubscriptionPanel(input.value === 'subscribe' && input.checked);
                    });
                });

                subscriptionToggle.addEventListener('click', function (event) {
                    event.preventDefault();
                    event.stopPropagation();

                    const subscriptionInput = subscriptionOption.querySelector('input[name="pdpPurchaseOption"]');

                    if (!subscriptionInput.checked) {
                        subscriptionInput.checked = true;
                        subscriptionInput.dispatchEvent(new Event('change', { bubbles: true }));
                        return;
                    }

                    setSubscriptionPanel(subscriptionPanel.hidden);
                });

                const selectedPurchaseInput = purchaseInputs.find(function (input) {
                    return input.checked;
                });

                setSubscriptionPanel(selectedPurchaseInput?.value === 'subscribe');
            }

            const pdpAccordions = Array.from(document.querySelectorAll('.pdp-accordions details.pdp-accordion'));
            pdpAccordions.forEach(function (detail) {
                detail.addEventListener('toggle', function () {
                    if (detail.open) {
                        pdpAccordions.forEach(function (other) {
                            if (other !== detail && other.open) {
                                other.open = false;
                            }
                        });
                    }
                });
            });

            document.querySelectorAll('.ps-problems-section .problem-grid').forEach(function (grid, gridIndex) {

                const cards = Array.from(grid.querySelectorAll('.prob-card'));



                if (cards.length < 2 || grid.dataset.sliderReady === 'true') {

                    return;

                }



                grid.dataset.sliderReady = 'true';

                grid.classList.add('problem-slider-track');

                grid.setAttribute('aria-label', gridIndex === 0 ? 'Kids real problems slider' : 'Nutribuddy benefits slider');



                const controls = document.createElement('div');

                controls.className = 'problem-slider-controls';



                const prevBtn = document.createElement('button');

                prevBtn.type = 'button';

                prevBtn.className = 'problem-slider-btn problem-slider-prev';

                prevBtn.setAttribute('aria-label', 'Previous slide');

                prevBtn.textContent = '\u2039';



                const dots = document.createElement('div');

                dots.className = 'problem-slider-dots';

                dots.setAttribute('aria-hidden', 'true');



                const dotBtns = cards.map(function (_, index) {

                    const dot = document.createElement('button');

                    dot.type = 'button';

                    dot.className = 'problem-slider-dot';

                    dot.tabIndex = -1;

                    dot.addEventListener('click', function () {

                        scrollToCard(index);

                    });

                    dots.appendChild(dot);

                    return dot;

                });



                const nextBtn = document.createElement('button');

                nextBtn.type = 'button';

                nextBtn.className = 'problem-slider-btn problem-slider-next';

                nextBtn.setAttribute('aria-label', 'Next slide');

                nextBtn.textContent = '\u203A';



                controls.append(prevBtn, dots, nextBtn);

                grid.insertAdjacentElement('afterend', controls);



                function getActiveIndex() {

                    const gridLeft = grid.getBoundingClientRect().left;

                    return cards.reduce(function (closestIndex, card, index) {

                        const currentDistance = Math.abs(card.getBoundingClientRect().left - gridLeft);

                        const closestDistance = Math.abs(cards[closestIndex].getBoundingClientRect().left - gridLeft);

                        return currentDistance < closestDistance ? index : closestIndex;

                    }, 0);

                }



                function scrollToCard(index) {

                    const card = cards[Math.max(0, Math.min(index, cards.length - 1))];

                    grid.scrollTo({

                        left: card.offsetLeft - cards[0].offsetLeft,

                        behavior: 'smooth'

                    });

                }



                function updateControls() {

                    const activeIndex = getActiveIndex();

                    prevBtn.disabled = activeIndex === 0;

                    nextBtn.disabled = activeIndex === cards.length - 1;

                    dotBtns.forEach(function (dot, index) {

                        dot.classList.toggle('is-active', index === activeIndex);

                    });

                }



                prevBtn.addEventListener('click', function () {

                    scrollToCard(getActiveIndex() - 1);

                });



                nextBtn.addEventListener('click', function () {

                    scrollToCard(getActiveIndex() + 1);

                });



                grid.addEventListener('scroll', function () {

                    window.requestAnimationFrame(updateControls);

                }, { passive: true });



                window.addEventListener('resize', updateControls);

                updateControls();

            });



            document.querySelectorAll('.transform-list').forEach(function (track) {

                const cards = Array.from(track.querySelectorAll('.tr-item'));



                if (cards.length < 2 || track.dataset.sliderReady === 'true') {

                    return;

                }



                track.dataset.sliderReady = 'true';

                track.setAttribute('aria-label', 'Transformation results slider');



                const controls = document.createElement('div');

                controls.className = 'transform-slider-controls';



                const prevBtn = document.createElement('button');

                prevBtn.type = 'button';

                prevBtn.className = 'transform-slider-btn transform-slider-prev';

                prevBtn.setAttribute('aria-label', 'Previous result');

                prevBtn.textContent = '\u2039';



                const dots = document.createElement('div');

                dots.className = 'transform-slider-dots';

                dots.setAttribute('aria-hidden', 'true');



                const dotBtns = cards.map(function (_, index) {

                    const dot = document.createElement('button');

                    dot.type = 'button';

                    dot.className = 'transform-slider-dot';

                    dot.tabIndex = -1;

                    dot.addEventListener('click', function () {

                        scrollToCard(index);

                    });

                    dots.appendChild(dot);

                    return dot;

                });



                const nextBtn = document.createElement('button');

                nextBtn.type = 'button';

                nextBtn.className = 'transform-slider-btn transform-slider-next';

                nextBtn.setAttribute('aria-label', 'Next result');

                nextBtn.textContent = '\u203A';



                controls.append(prevBtn, dots, nextBtn);

                track.insertAdjacentElement('afterend', controls);



                function getActiveIndex() {

                    const trackLeft = track.getBoundingClientRect().left;

                    return cards.reduce(function (closestIndex, card, index) {

                        const currentDistance = Math.abs(card.getBoundingClientRect().left - trackLeft);

                        const closestDistance = Math.abs(cards[closestIndex].getBoundingClientRect().left - trackLeft);

                        return currentDistance < closestDistance ? index : closestIndex;

                    }, 0);

                }



                function scrollToCard(index) {

                    const card = cards[Math.max(0, Math.min(index, cards.length - 1))];

                    track.scrollTo({

                        left: card.offsetLeft - cards[0].offsetLeft,

                        behavior: 'smooth'

                    });

                }



                function updateControls() {

                    const activeIndex = getActiveIndex();

                    prevBtn.disabled = activeIndex === 0;

                    nextBtn.disabled = activeIndex === cards.length - 1;

                    dotBtns.forEach(function (dot, index) {

                        dot.classList.toggle('is-active', index === activeIndex);

                    });

                }



                prevBtn.addEventListener('click', function () {

                    scrollToCard(getActiveIndex() - 1);

                });



                nextBtn.addEventListener('click', function () {

                    scrollToCard(getActiveIndex() + 1);

                });



                track.addEventListener('scroll', function () {

                    window.requestAnimationFrame(updateControls);

                }, { passive: true });



                window.addEventListener('resize', updateControls);

                updateControls();

            });





        });

    </script>
 <script>
document.addEventListener('DOMContentLoaded', function () {
    const gallery = document.querySelector('.pdp-gallery');
    const mainWrap = gallery && gallery.querySelector('.main-img-wrap');
    const row = gallery && gallery.querySelector('.thumb-row');
    if (!gallery || !mainWrap || !row) return;

    const mq = window.matchMedia('(max-width: 768px)');
    const isVertical = () => !mq.matches;

    // 1) Build wrapper + arrows (once)
    let prev, next;
    if (!row.parentElement.classList.contains('pdp-thumbs-slider')) {
        const wrap = document.createElement('div');
        wrap.className = 'pdp-thumbs-slider';
        const chevron = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m6 15 6-6 6 6"/></svg>';
        const makeArrow = (dir, label) => {
            const b = document.createElement('button');
            b.type = 'button';
            b.className = 'pdp-thumb-arrow';
            b.dataset.dir = dir;
            b.setAttribute('aria-label', label);
            b.innerHTML = chevron;
            return b;
        };
        prev = makeArrow('prev', 'Scroll thumbnails back');
        next = makeArrow('next', 'Scroll thumbnails forward');
        row.parentNode.insertBefore(wrap, row);
        wrap.append(prev, row, next);
    }
    const wrapper = row.parentElement;

    // 2) Force the thumbnail column to match the main image height exactly
    function syncHeight() {
        if (!isVertical()) {
            wrapper.style.height = '';
            row.style.maxHeight = '';
            return;
        }
        const h = mainWrap.getBoundingClientRect().height;
        if (h > 0) {
            wrapper.style.height = h + 'px';
            wrapper.style.maxHeight = h + 'px';
        }
        update();
    }

    function update() {
        const vertical = isVertical();
        const max = vertical ? row.scrollHeight - row.clientHeight : row.scrollWidth - row.clientWidth;
        const pos = vertical ? row.scrollTop : row.scrollLeft;
        const overflow = max > 2;
        prev.hidden = next.hidden = !overflow;
        prev.disabled = pos <= 2;
        next.disabled = pos >= max - 2;
    }

    function scrollRow(dir) {
        const first = row.querySelector('.thumb');
        const size = first ? (isVertical() ? first.offsetHeight : first.offsetWidth) + 10 : 100;
        const amount = size * 3 * dir;
        row.scrollBy(isVertical() ? { top: amount, behavior: 'smooth' } : { left: amount, behavior: 'smooth' });
    }

    prev.addEventListener('click', () => scrollRow(-1));
    next.addEventListener('click', () => scrollRow(1));
    row.addEventListener('scroll', () => requestAnimationFrame(update), { passive: true });

    // 3) Keep the active thumbnail in view (works with changePdpImage and the ‹ › buttons)
    function revealActive() {
        const active = row.querySelector('.thumb.active');
        if (!active) return;
        const r = row.getBoundingClientRect();
        const a = active.getBoundingClientRect();
        if (isVertical()) {
            if (a.top < r.top) row.scrollBy({ top: a.top - r.top - 4, behavior: 'smooth' });
            else if (a.bottom > r.bottom) row.scrollBy({ top: a.bottom - r.bottom + 4, behavior: 'smooth' });
        } else {
            if (a.left < r.left) row.scrollBy({ left: a.left - r.left - 4, behavior: 'smooth' });
            else if (a.right > r.right) row.scrollBy({ left: a.right - r.right + 4, behavior: 'smooth' });
        }
    }
    new MutationObserver(revealActive).observe(row, { attributes: true, attributeFilter: ['class'], subtree: true });

    // 4) Re-sync on any size change
    if (window.ResizeObserver) new ResizeObserver(syncHeight).observe(mainWrap);
    window.addEventListener('resize', syncHeight);
    mq.addEventListener('change', syncHeight);
    window.addEventListener('load', syncHeight);
    row.querySelectorAll('img').forEach(img => img.addEventListener('load', update, { once: true }));
    syncHeight();
});

document.addEventListener('DOMContentLoaded', function () {
    document.querySelectorAll('.doc-video-wrap[data-doc-video-type]').forEach(function (box) {
        const activateVideo = function () {
            if (box.dataset.docVideoActive === '1') return;
            const type = box.dataset.docVideoType || '';
            const src = box.dataset.docVideoSrc || '';
            const title = box.dataset.docVideoTitle || 'Pediatrician recommendation';
            if (!src) return;

            if (type === 'external') {
                window.open(src, '_blank', 'noopener,noreferrer');
                return;
            }

            box.dataset.docVideoActive = '1';
            box.innerHTML = '';

            if (type === 'youtube') {
                const iframe = document.createElement('iframe');
                iframe.src = src;
                iframe.title = title;
                iframe.allow = 'accelerometer; autoplay; clipboard-write; encrypted-media; gyroscope; picture-in-picture; web-share';
                iframe.allowFullscreen = true;
                iframe.style.width = '100%';
                iframe.style.height = '100%';
                iframe.style.border = '0';
                box.appendChild(iframe);
            } else if (type === 'video') {
                const video = document.createElement('video');
                video.src = src;
                video.controls = true;
                video.autoplay = true;
                video.playsInline = true;
                video.style.width = '100%';
                video.style.height = '100%';
                video.style.objectFit = 'cover';
                video.style.display = 'block';
                box.appendChild(video);
            }
        };

        box.addEventListener('click', activateVideo);
        box.addEventListener('keydown', function (event) {
            if (event.key === 'Enter' || event.key === ' ') {
                event.preventDefault();
                activateVideo();
            }
        });
    });
});
</script>

@endpush
