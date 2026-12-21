@extends('layouts.admin')
@php
    $title = 'Edit Product';
    $subTitle = 'Ecommerce / Products / Edit';
    $storageOrAsset = function (?string $path): ?string {
        return \App\Models\Product::resolveImageUrl($path);
    };
@endphp

@section('content')
    <div class="row justify-content-center">
        <div class="col-lg-12">
            @if($product->is_combo)
                <div class="alert alert-success d-flex align-items-center justify-content-between p-16 radius-12 mb-24">
                    <div class="d-flex align-items-center gap-2">
                        <iconify-icon icon="solar:box-minimalistic-bold-duotone" class="fs-4 text-success-600"></iconify-icon>
                        <div>
                            <strong>This is a Combo Pack.</strong> You can manage constituent bundle items and combo details in the dedicated editor.
                        </div>
                    </div>
                    <a href="{{ route('admin.ecommerce.combos.edit', $product) }}" class="btn btn-sm btn-success">
                        Open Dedicated Combo Editor &rarr;
                    </a>
                </div>
            @endif

            <form action="{{ route('admin.ecommerce.products.update', $product) }}" method="POST" enctype="multipart/form-data" id="productForm">
                @csrf
                @method('PUT')
                <input type="hidden" name="product_type" value="{{ $product->product_type }}">

                @include('admin.partials.product-form-tabs', [
                    'formId' => 'productForm',
                    'tabs' => [
                        ['id' => 'tab-core', 'label' => 'Core & Pricing', 'icon' => 'solar:box-outline'],
                        ['id' => 'tab-media', 'label' => 'Media & Variants', 'icon' => 'solar:gallery-outline'],
                        ['id' => 'tab-content', 'label' => 'Page Content', 'icon' => 'solar:document-text-outline'],
                        ['id' => 'tab-benefits', 'label' => 'Problems & Benefits', 'icon' => 'lucide:heart-pulse'],
                        ['id' => 'tab-faqs', 'label' => 'FAQs', 'icon' => 'lucide:help-circle'],
                        ['id' => 'tab-seo', 'label' => 'SEO', 'icon' => 'lucide:search'],
                    ],
                ])

                <div class="tab-content" id="productFormTabContent">
                    <div class="tab-pane fade show active" id="tab-core" role="tabpanel" aria-labelledby="tab-core-tab">

                <!-- 1. GENERAL INFORMATION -->
                <div class="card border-0 radius-12 mb-24">
                    <div class="card-header bg-base border-bottom py-16 px-24">
                        <h5 class="card-title mb-0">General Information</h5>
                    </div>
                    <div class="card-body p-24">
                        <div class="row g-4">
                            <div class="col-md-12">
                                <label class="form-label fw-bold">Product Name <span class="text-danger">*</span></label>
                                <input type="text" name="name" value="{{ old('name', $product->name) }}" class="form-control" placeholder="e.g. GrowStrong Gummies" required>
                                @error('name')<span class="text-danger small">{{ $message }}</span>@enderror
                            </div>
                            <div class="col-md-6">
                                <label class="form-label fw-bold">SKU Code</label>
                                <input type="text" name="sku" value="{{ old('sku', $product->sku) }}" class="form-control" placeholder="Auto generated if empty">
                                @error('sku')<span class="text-danger small">{{ $message }}</span>@enderror
                            </div>
                            <div class="col-md-6">
                                <label class="form-label fw-bold">HSN Code</label>
                                <input type="text" name="hsn_code" value="{{ old('hsn_code', $product->hsn_code) }}" class="form-control" placeholder="e.g. 2106">
                            </div>

                            <div class="col-md-6">
                                <label class="form-label fw-bold">Category <span class="text-danger">*</span></label>
                                <select name="category_id" class="form-select" required>
                                    <option value="">Select Category</option>
                                    @foreach ($categories as $category)
                                        <option value="{{ $category->id }}" {{ old('category_id', $product->category_id) == $category->id ? 'selected' : '' }}>{{ $category->name }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label fw-bold">Tax Rate</label>
                                <select name="tax_rate_id" class="form-select">
                                    <option value="">No Tax / Exempt</option>
                                    @foreach ($taxRates as $tax)
                                        <option value="{{ $tax->id }}" {{ old('tax_rate_id', $product->tax_rate_id) == $tax->id ? 'selected' : '' }}>{{ $tax->name }} ({{ $tax->rate }}%)</option>
                                    @endforeach
                                </select>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- 2. PRICING & STOCK -->
                <div class="card border-0 radius-12 mb-24">
                    <div class="card-header bg-base border-bottom py-16 px-24">
                        <h5 class="card-title mb-0">Pricing & Inventory</h5>
                    </div>
                    <div class="card-body p-24">
                        <div class="row g-4">
                            <div class="col-md-3">
                                <label class="form-label fw-bold">MRP / Compare (₹)</label>
                                <div class="input-group">
                                    <span class="input-group-text bg-light border-end-0">₹</span>
                                    <input type="number" step="0.01" min="0" name="compare_at_price" value="{{ old('compare_at_price', $product->compare_at_price) }}" class="form-control border-start-0" placeholder="0.00">
                                </div>
                            </div>
                            <div class="col-md-3">
                                <label class="form-label fw-bold text-success">Selling Price (₹) <span class="text-danger">*</span></label>
                                <div class="input-group">
                                    <span class="input-group-text bg-light border-end-0">₹</span>
                                    <input type="number" step="0.01" min="0" name="base_price" value="{{ old('base_price', $product->base_price) }}" class="form-control border-start-0" placeholder="0.00" required>
                                </div>
                            </div>

                            <div class="col-md-3">
                                <label class="form-label fw-bold">Shipping (₹)</label>
                                <div class="input-group">
                                    <span class="input-group-text bg-light border-end-0">₹</span>
                                    <input type="number" step="0.01" min="0" name="shipping_price" value="{{ old('shipping_price', $product->shipping_price ?? 0) }}" class="form-control border-start-0" placeholder="0.00">
                                </div>
                                <small class="text-warning-main fw-semibold d-none mt-1" id="shippingHighWarning">
                                    Warning: Shipping is 50% or more of selling price.
                                </small>
                            </div>

                            <div class="col-md-3">
                                <label class="form-label fw-bold text-primary-600">Bottom Price (Incl. GST ₹)</label>
                                <div class="input-group">
                                    <span class="input-group-text bg-light border-end-0">₹</span>
                                    <input type="number" step="0.01" min="0" name="bottom_price" value="{{ old('bottom_price', $product->bottom_price) }}" class="form-control border-start-0" placeholder="Optional floor">
                                </div>
                                <small class="text-muted">Min. selling price after all discounts</small>
                                @error('bottom_price')<span class="text-danger small d-block">{{ $message }}</span>@enderror
                            </div>

                            <div class="col-md-3">
                                <label class="form-label fw-bold">Low Stock Alert Threshold</label>
                                <input type="number" min="0" name="low_stock_threshold" value="{{ old('low_stock_threshold', $product->low_stock_threshold ?? $product->inventory?->low_stock_threshold ?? 5) }}" class="form-control" placeholder="5">
                                <small class="text-muted">Alert when sellable stock ≤ threshold</small>
                            </div>

                            <div class="col-md-3">
                                <label class="form-label fw-bold">Expiry Alert (Days)</label>
                                <input type="number" min="1" max="3650" name="expiry_alert_days" value="{{ old('expiry_alert_days', $product->expiry_alert_days ?? 30) }}" class="form-control" placeholder="30">
                                <small class="text-muted">Warn before batch expiry</small>
                            </div>

                            <div class="col-md-3">
                                <label class="form-label fw-bold">Reorder Cycle (Days)</label>
                                <input type="number" min="1" max="365" name="reorder_cycle_days" value="{{ old('reorder_cycle_days', $product->reorder_cycle_days ?? 30) }}" class="form-control" placeholder="30">
                                <small class="text-muted">Flags due customers for retention</small>
                            </div>
                            
                            @if(!$product->is_combo)
                                <div class="col-md-6" id="parentStockGroup">
                                    <label class="form-label fw-bold">Combined Available Batch Stock (Read-Only)</label>
                                    <div class="input-group">
                                        <span class="input-group-text bg-light"><iconify-icon icon="solar:box-linear"></iconify-icon></span>
                                        <input type="number" id="productStockInput" value="{{ $product->liveSellableStock() ?? 0 }}" class="form-control bg-light fw-bold" readonly>
                                        <a href="{{ route('admin.ecommerce.inventory.index', ['product_id' => $product->id]) }}" class="btn btn-outline-primary">
                                            Manage / Add Batches
                                        </a>
                                    </div>
                                    <small class="text-muted">Automatically combined from active non-expired batches. Manual stock entry is disabled.</small>
                                </div>
                            @endif

                            <div class="col-md-6">
                                <label class="form-label fw-bold">Dosage</label>
                                <input type="text" name="dosage" value="{{ old('dosage', $product->dosage) }}" class="form-control" placeholder="e.g. 1 Gummy daily">
                            </div>

                            <div class="col-md-6">
                                <label class="form-label fw-bold">Routine</label>
                                <input type="text" name="routine" value="{{ old('routine', $product->routine) }}" class="form-control" placeholder="e.g. Morning after breakfast">
                                @error('routine')<span class="text-danger small">{{ $message }}</span>@enderror
                            </div>

                            <div class="col-md-6 d-flex align-items-end gap-24">
                                <input type="hidden" name="track_stock" value="0">
                                <div class="form-check form-switch d-flex align-items-center gap-2 p-0 mb-8">
                                    <input class="form-check-input m-0 float-none" type="checkbox" name="track_stock" value="1" id="track_stock" {{ old('track_stock', $product->inventory?->track_stock ?? true) ? 'checked' : '' }}>
                                    <label class="form-check-label m-0 fw-semibold" for="track_stock">Track Inventory</label>
                                </div>
                                <input type="hidden" name="is_active" value="0">
                                <div class="form-check form-switch d-flex align-items-center gap-2 p-0 mb-8">
                                    <input class="form-check-input m-0 float-none" type="checkbox" name="is_active" value="1" id="is_active" {{ old('is_active', $product->is_active) ? 'checked' : '' }}>
                                    <label class="form-check-label m-0 fw-semibold" for="is_active">Active</label>
                                </div>
                                <input type="hidden" name="is_featured" value="0">
                                <div class="form-check form-switch d-flex align-items-center gap-2 p-0 mb-8">
                                    <input class="form-check-input m-0 float-none" type="checkbox" name="is_featured" value="1" id="is_featured" {{ old('is_featured', $product->is_featured) ? 'checked' : '' }}>
                                    <label class="form-check-label m-0 fw-semibold" for="is_featured">Featured</label>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- 3.5. SUBSCRIBE & SAVE PLANS -->
                @include('admin.ecommerce.products.partials.subscription-plans-settings', ['product' => $product, 'availableVariants' => $availableVariants])

                    </div>
                    <div class="tab-pane fade" id="tab-media" role="tabpanel" aria-labelledby="tab-media-tab">

                @include('admin.ecommerce.products._attribute_variations', ['attributes' => $attributes, 'product' => $product])

                <!-- 5. CARD MEDIA -->
                <div class="card border-0 radius-12 mb-24">
                    <div class="card-header bg-base border-bottom py-16 px-24">
                        <h5 class="card-title mb-0">Product Card Images</h5>
                    </div>
                    <div class="card-body p-24">
                        <div class="row g-4">
                            <div class="col-md-6">
                                <label class="form-label fw-bold">Default Card Image</label>
                                @php $cardImageUrl = $storageOrAsset($product->card_image_path); @endphp
                                @if($cardImageUrl)
                                    <div class="mb-12 radius-12 overflow-hidden border bg-white shadow-sm position-relative" style="width:140px;" id="cardImagePreviewWrap">
                                        <img src="{{ $cardImageUrl }}" id="cardImagePreviewImg" class="w-100 object-fit-cover" style="aspect-ratio:1/1;">
                                    </div>
                                    <div class="form-check mb-8">
                                        <input type="hidden" name="remove_card_image" value="0">
                                        <input class="form-check-input" type="checkbox" name="remove_card_image" value="1" id="removeCardImage">
                                        <label class="form-check-label small text-danger fw-semibold" for="removeCardImage">Remove current default card image (use primary gallery image instead)</label>
                                    </div>
                                @else
                                    <div class="mb-12 radius-12 overflow-hidden border bg-white shadow-sm d-none" style="width:140px;" id="cardImagePreviewWrap">
                                        <img src="" id="cardImagePreviewImg" class="w-100 object-fit-cover" style="aspect-ratio:1/1;">
                                    </div>
                                @endif
                                <input type="file" name="card_image" id="cardImageInput" class="form-control" accept="image/*">
                                @error('card_image')<span class="text-danger small d-block">{{ $message }}</span>@enderror
                            </div>
                            <div class="col-md-6">
                                <label class="form-label fw-bold">Hover Card Image</label>
                                @php $hoverImageUrl = $storageOrAsset($product->card_hover_image_path); @endphp
                                @if($hoverImageUrl)
                                    <div class="mb-12 radius-12 overflow-hidden border bg-white shadow-sm position-relative" style="width:140px;" id="cardHoverPreviewWrap">
                                        <img src="{{ $hoverImageUrl }}" id="cardHoverPreviewImg" class="w-100 object-fit-cover" style="aspect-ratio:1/1;">
                                    </div>
                                    <div class="form-check mb-8">
                                        <input type="hidden" name="remove_card_hover_image" value="0">
                                        <input class="form-check-input" type="checkbox" name="remove_card_hover_image" value="1" id="removeCardHoverImage">
                                        <label class="form-check-label small text-danger fw-semibold" for="removeCardHoverImage">Remove current hover card image</label>
                                    </div>
                                @else
                                    <div class="mb-12 radius-12 overflow-hidden border bg-white shadow-sm d-none" style="width:140px;" id="cardHoverPreviewWrap">
                                        <img src="" id="cardHoverPreviewImg" class="w-100 object-fit-cover" style="aspect-ratio:1/1;">
                                    </div>
                                @endif
                                <input type="file" name="card_hover_image" id="cardHoverInput" class="form-control" accept="image/*">
                                @error('card_hover_image')<span class="text-danger small d-block">{{ $message }}</span>@enderror
                            </div>
                        </div>
                    </div>
                </div>

                <!-- 6. MEDIA -->
                <div class="card border-0 radius-12 mb-24">
                    <div class="card-header bg-base border-bottom py-16 px-24 d-flex justify-content-between align-items-center flex-wrap gap-2">
                        <div>
                            <h5 class="card-title mb-0">Product Gallery</h5>
                        </div>
                        <div class="form-check m-0">
                            <input type="hidden" name="make_uploaded_primary" value="0">
                            <input class="form-check-input" type="checkbox" name="make_uploaded_primary" value="1" id="makeUploadedPrimary" {{ $product->images->isEmpty() ? 'checked' : '' }}>
                            <label class="form-check-label small fw-semibold" for="makeUploadedPrimary">Make first newly uploaded image Primary</label>
                        </div>
                    </div>
                    <div class="card-body p-24">
                        <div class="upload-area border-dashed radius-12 p-32 text-center cursor-pointer bg-white transition-base border-2"
                            onclick="document.getElementById('images').click()" id="dropZone">
                            <input type="file" name="images[]" id="images" class="d-none" multiple accept="image/*">
                            <div class="mb-12">
                                <iconify-icon icon="solar:camera-add-bold" class="text-primary-600 display-4"></iconify-icon>
                            </div>
                            <h6 class="mb-4 text-dark fw-bold">Click to upload or drag & drop</h6>
                            <p class="text-secondary small mb-0">Up to 5MB each (JPG, PNG, WebP)</p>
                        </div>
                        
                        <!-- Existing Images -->
                        <div id="existingImages" class="row g-3 mt-16">
                            @foreach($product->images as $img)
                                @php $galleryImgUrl = $storageOrAsset($img->image_path); @endphp
                                <div class="col-4 col-md-2 position-relative">
                                    <div class="radius-12 overflow-hidden border bg-white shadow-sm h-100 d-flex flex-column">
                                        <img src="{{ $galleryImgUrl ?: asset('assets/images/logo-icon.png') }}" class="w-100 object-fit-cover" style="aspect-ratio:1/1;" alt="{{ $product->name }}">
                                        <label class="d-flex align-items-center justify-content-center gap-1 py-6 px-4 border-top bg-light small fw-semibold cursor-pointer m-0">
                                            <input type="radio" name="primary_image_id" value="{{ $img->id }}" {{ $img->is_primary ? 'checked' : '' }}>
                                            <span>{{ $img->is_primary ? 'Primary' : 'Set Primary' }}</span>
                                        </label>
                                    </div>
                                    <button type="button" class="gallery-delete-btn position-absolute top-0 end-0 m-4 shadow-sm" onclick="if(confirm('Delete image?')){document.getElementById('delete-image-{{ $img->id }}').submit()}" aria-label="Delete image">
                                        <span aria-hidden="true">&times;</span>
                                    </button>
                                </div>
                            @endforeach
                        </div>
                        <div id="imagePreview" class="row g-3 mt-16"></div>
                    </div>
                </div>

                    </div>
                    <div class="tab-pane fade" id="tab-content" role="tabpanel" aria-labelledby="tab-content-tab">

                @component('admin.partials.sub-tabs', [
                    'id' => 'productPageContentSubTabs',
                    'tabs' => [
                        ['id' => 'sub-accordions', 'label' => 'Accordions', 'icon' => 'lucide:list-collapse'],
                        ['id' => 'sub-tags', 'label' => 'Feature Highlights', 'icon' => 'lucide:sparkles'],
                        ['id' => 'sub-transform', 'label' => 'Before / After Results', 'icon' => 'lucide:sliders-horizontal'],
                        ['id' => 'sub-features', 'label' => 'Comparison & Clean', 'icon' => 'lucide:leaf'],
                        ['id' => 'sub-ingredients', 'label' => 'Ingredients', 'icon' => 'lucide:flask-conical'],
                        ['id' => 'sub-formula', 'label' => 'Formula Showcase', 'icon' => 'lucide:award'],
                        ['id' => 'sub-banner', 'label' => 'Showcase Banner', 'icon' => 'lucide:image'],
                    ],
                ])
                    <div class="tab-pane fade show active" id="sub-accordions" role="tabpanel">
                        @include('admin.ecommerce.products.partials.accordion-descriptions', ['product' => $product])
                    </div>

                    <div class="tab-pane fade" id="sub-tags" role="tabpanel">
                        <div class="card border-0 radius-12 mb-24 shadow-sm">
                            <div class="card-header bg-base border-bottom d-flex justify-content-between align-items-center py-16 px-24">
                                <div class="d-flex align-items-center gap-2">
                                    <span class="badge bg-primary-100 text-primary-600 p-2 rounded-2">
                                        <iconify-icon icon="lucide:sparkles" class="fs-5"></iconify-icon>
                                    </span>
                                    <h5 class="card-title mb-0">Product Feature Highlights</h5>
                                </div>
                                <button type="button" class="btn btn-primary-600 btn-sm px-3 d-inline-flex align-items-center gap-1" id="addTagBtn">
                                    <iconify-icon icon="lucide:plus" style="font-size: 16px;"></iconify-icon> Add Feature
                                </button>
                            </div>
                            <div class="card-body p-24">
                                <div id="tagsWrapper"></div>
                                <div id="noTagsMessage" class="text-center py-5 text-muted">
                                    <iconify-icon icon="lucide:list-checks" class="fs-1 opacity-25"></iconify-icon>
                                    <p class="mt-2 mb-0 small">No features yet &mdash; click <strong>Add Feature</strong> to get started.</p>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="tab-pane fade" id="sub-transform" role="tabpanel">
                        @include('admin.ecommerce.products.partials.transform-section-fields', ['product' => $product])
                    </div>

                    <div class="tab-pane fade" id="sub-features" role="tabpanel">
                        @include('admin.ecommerce.products.partials.features-section-fields', ['product' => $product])
                    </div>

                    <div class="tab-pane fade" id="sub-ingredients" role="tabpanel">
                        @include('admin.ecommerce.products.partials.ingredients-section-fields', ['product' => $product])
                    </div>

                    <div class="tab-pane fade" id="sub-formula" role="tabpanel">
                        @include('admin.ecommerce.products.partials.formula-section-fields', ['product' => $product])
                    </div>

                    <div class="tab-pane fade" id="sub-banner" role="tabpanel">
                        @include('admin.ecommerce.products.partials.banner-section-fields', ['product' => $product])
                    </div>
                @endcomponent

                    </div>
                    <div class="tab-pane fade" id="tab-benefits" role="tabpanel" aria-labelledby="tab-benefits-tab">

                <!-- 6. KIDS FACE REAL PROBLEMS -->
                <div class="card border-0 radius-12 mb-24 shadow-sm">
                    <div class="card-header bg-base border-bottom d-flex justify-content-between align-items-center py-16 px-24">
                        <div class="d-flex align-items-center gap-2">
                            <span class="badge bg-warning-100 text-warning-600 p-2 rounded-2">
                                <iconify-icon icon="lucide:alert-circle" class="fs-5"></iconify-icon>
                            </span>
                            <h5 class="card-title mb-0">Kids Face Real Problems (4 Cards)</h5>
                        </div>
                    </div>
                    <div class="card-body p-24">
                        <div class="row g-4 mb-4">
                            <div class="col-md-6">
                                <label class="form-label fw-bold">Section Heading</label>
                                <input type="text" name="problem_heading" value="{{ old('problem_heading', $product->problem_heading ?? 'The Real Picture') }}" class="form-control" placeholder="e.g. The Real Picture">
                            </div>
                            <div class="col-md-6">
                                <label class="form-label fw-bold">Section Subtitle</label>
                                <textarea name="problem_subtitle" class="form-control" rows="1" placeholder="e.g. Today's kids miss out...">{{ old('problem_subtitle', $product->problem_subtitle ?? "Today's kids miss out on essential nutrition every day. We see the gap — and we've closed it.") }}</textarea>
                            </div>
                            <div class="col-md-12">
                                <label class="form-label fw-bold d-flex align-items-center gap-1">
                                    <span>Main Title</span>
                                    <iconify-icon icon="lucide:info" class="text-secondary" data-bs-toggle="tooltip" title='Use <span class="acc"> and <span class="acc2"> for colored text.'></iconify-icon>
                                </label>
                                <input type="text" name="problem_title" value="{{ old('problem_title', $product->problem_title ?? 'Kids Face <span class=&quot;acc&quot;>Real Problems</span> <br>We Built a <span class=&quot;acc2&quot;>Real Solution</span>') }}" class="form-control" placeholder="Main big title...">
                            </div>
                        </div>

                        <div class="row g-4">
                            @for($i = 0; $i < 4; $i++)
                            <div class="col-md-6">
                                <div class="p-16 border rounded bg-light-soft">
                                    <h6 class="mb-3">Problem Card {{ $i + 1 }}</h6>
                                    
                                    <div class="mb-3">
                                        <label class="form-label fw-bold">Title</label>
                                        <input type="text" name="problem_cards[{{ $i }}][title]" value="{{ old('problem_cards.'.$i.'.title', $product->problem_cards[$i]['title'] ?? '') }}" class="form-control" placeholder="e.g. Vitamin & Mineral Deficiency">
                                    </div>
                                    
                                    <div class="mb-3">
                                        <label class="form-label fw-bold">Description</label>
                                        <textarea name="problem_cards[{{ $i }}][description]" class="form-control" rows="2" placeholder="e.g. Processed food strips away nutrients...">{{ old('problem_cards.'.$i.'.description', $product->problem_cards[$i]['description'] ?? '') }}</textarea>
                                    </div>

                                    <div>
                                        <label class="form-label fw-bold">Image</label>
                                        @if(isset($product->problem_cards[$i]['icon']) && $product->problem_cards[$i]['icon'])
                                            <div class="mb-2 position-relative d-inline-block">
                                                <img src="{{ Str::startsWith($product->problem_cards[$i]['icon'], ['img/', 'assets/']) ? asset($product->problem_cards[$i]['icon']) : asset('storage/' . $product->problem_cards[$i]['icon']) }}" alt="Icon" style="height: 40px; border-radius: 4px; object-fit: contain;">
                                                <button type="button" class="btn btn-danger btn-xs position-absolute top-0 start-100 translate-middle rounded-circle p-0 d-flex align-items-center justify-content-center" style="width:20px;height:20px; z-index:10;" onclick="if(confirm('Remove this image?')){document.getElementById('delete-problem-icon-{{$i}}').value='1'; this.parentElement.style.display='none';}" title="Remove image">
                                                    <i class="fas fa-times text-xs" style="font-size: 14px;"></i>
                                                </button>
                                                <input type="hidden" name="delete_problem_card_icon[{{ $i }}]" id="delete-problem-icon-{{$i}}" value="0">
                                            </div>
                                            <input type="hidden" name="problem_cards[{{ $i }}][icon]" value="{{ $product->problem_cards[$i]['icon'] }}">
                                        @endif
                                        <input type="file" name="problem_card_images[{{ $i }}]" class="form-control" accept="image/*">
                                    </div>
                                </div>
                            </div>
                            @endfor
                        </div>
                    </div>
                </div>

                <!-- 6.5. NUTRIBUDDY BENEFITS -->
                <div class="card border-0 radius-12 mb-24">
                    <div class="card-header bg-base border-bottom d-flex justify-content-between align-items-center py-16 px-24">
                        <div class="d-flex align-items-center gap-2">
                            <span class="badge bg-success-100 text-success-600 p-2 rounded-2">
                                <iconify-icon icon="lucide:heart-pulse" class="fs-5"></iconify-icon>
                            </span>
                            <div>
                                <h5 class="card-title mb-0">The Nutribuddy Benefits</h5>
                                <small class="text-secondary">4 dynamic cards shown at the bottom of the product page</small>
                            </div>
                        </div>
                    </div>
                    <div class="card-body p-24">
                        <div class="row g-4">
                            @for($i = 0; $i < 4; $i++)
                            <div class="col-md-6">
                                <div class="p-16 border rounded bg-light-soft">
                                    <h6 class="mb-3">Benefit Card {{ $i + 1 }}</h6>
                                    
                                    <div class="mb-3">
                                        <label class="form-label fw-bold">Title</label>
                                        <input type="text" name="benefits_cards[{{ $i }}][title]" value="{{ old('benefits_cards.'.$i.'.title', $product->benefits_cards[$i]['title'] ?? '') }}" class="form-control" placeholder="e.g. Strong Body & Healthy Growth">
                                    </div>
                                    
                                    <div class="mb-3">
                                        <label class="form-label fw-bold">Description</label>
                                        <textarea name="benefits_cards[{{ $i }}][description]" class="form-control" rows="2" placeholder="e.g. Essential vitamins and minerals...">{{ old('benefits_cards.'.$i.'.description', $product->benefits_cards[$i]['description'] ?? '') }}</textarea>
                                    </div>

                                    <div>
                                        <label class="form-label fw-bold">Icon Image</label>
                                        @if(isset($product->benefits_cards[$i]['icon']) && $product->benefits_cards[$i]['icon'])
                                            <div class="mb-2 position-relative d-inline-block">
                                                <img src="{{ $storageOrAsset($product->benefits_cards[$i]['icon']) ?? asset('assets/images/logo-icon.png') }}" alt="Icon" style="height: 40px; border-radius: 4px; object-fit: contain;">
                                                <button type="button" class="btn btn-danger btn-xs position-absolute top-0 start-100 translate-middle rounded-circle p-0 d-flex align-items-center justify-content-center" style="width:20px;height:20px; z-index:10;" onclick="if(confirm('Remove this icon?')){document.getElementById('delete-benefit-icon-{{$i}}').value='1'; this.parentElement.style.display='none';}" title="Remove icon">
                                                    <i class="fas fa-times text-xs" style="font-size: 14px;"></i>
                                                </button>
                                                <input type="hidden" name="delete_benefits_card_icon[{{ $i }}]" id="delete-benefit-icon-{{$i}}" value="0">
                                            </div>
                                            <input type="hidden" name="benefits_cards[{{ $i }}][icon]" value="{{ $product->benefits_cards[$i]['icon'] }}">
                                        @endif
                                        <input type="file" name="benefits_card_images[{{ $i }}]" class="form-control" accept="image/*">
                                    </div>
                                </div>
                            </div>
                            @endfor
                        </div>
                    </div>
                </div>

                    </div>
                    <div class="tab-pane fade" id="tab-faqs" role="tabpanel" aria-labelledby="tab-faqs-tab">

                @include('admin.ecommerce.products.partials.faq-section-fields', ['product' => $product])

                    </div>
                    <div class="tab-pane fade" id="tab-seo" role="tabpanel" aria-labelledby="tab-seo-tab">

                <!-- 7. SEO -->
                <div class="card border-0 radius-12 mb-24">
                    <div class="card-header bg-base border-bottom py-16 px-24">
                        <h5 class="card-title mb-0">SEO Settings (Google Search)</h5>
                    </div>
                    <div class="card-body p-24">
                        <div class="row g-4">
                            <div class="col-md-6">
                                <label class="form-label fw-bold">Meta Title</label>
                                <input type="text" name="meta_title" value="{{ old('meta_title', $product->meta_title) }}" class="form-control" placeholder="Title for Search Engines">
                            </div>
                            <div class="col-md-6">
                                <label class="form-label fw-bold">Meta Keywords</label>
                                <input type="text" name="meta_keywords" value="{{ old('meta_keywords', $product->meta_keywords) }}" class="form-control" placeholder="Keyword1, Keyword2, ...">
                            </div>
                            <div class="col-12">
                                <label class="form-label fw-bold">Meta Description</label>
                                <textarea name="meta_description" class="form-control" rows="2" placeholder="Brief summary for Google results">{{ old('meta_description', $product->meta_description) }}</textarea>
                            </div>
                        </div>
                    </div>
                </div>

                    </div>
                </div>

                <!-- SAVE BUTTON -->
                <div class="card bg-white border-0 shadow-lg sticky-bottom py-20 px-32 radius-16 mb-40">
                    <div class="d-flex justify-content-end gap-16">
                        <a href="{{ route('admin.ecommerce.products.index') }}" class="btn btn-light px-32 fw-bold">Discard Changes</a>
                        <button type="submit" class="btn btn-primary-600 px-40 fw-bold d-flex align-items-center gap-2">
                            <iconify-icon icon="lucide:save" style="font-size:18px; line-height:1;"></iconify-icon>
                            <span>UPDATE PRODUCT</span>
                        </button>
                    </div>
                </div>
            </form>
        </div>
    </div>

    @foreach ($product->images as $image)
        <form id="delete-image-{{ $image->id }}" action="{{ route('admin.ecommerce.products.images.destroy', $image) }}" method="POST" class="d-none">
            @csrf @method('DELETE')
        </form>
    @endforeach

    <!-- SCRIPTS -->
    <script>
        // ============================================================
        // TAGS MANAGEMENT
        // ============================================================
        let tagCount = 0;
        const tagsWrapper   = document.getElementById('tagsWrapper');
        const noTagsMessage = document.getElementById('noTagsMessage');
        const addTagBtn     = document.getElementById('addTagBtn');

        function syncNoTagsMessage() {
            noTagsMessage.style.display = tagsWrapper.children.length > 0 ? 'none' : 'block';
        }

        function addTagRow(iconPath = '', text = '', previewUrl = '') {
            const index = tagCount++;
            const row = document.createElement('div');
            row.className = 'tag-row admin-feature-row d-grid align-items-center gap-3 px-3 py-2 border-bottom';
            let previewMarkup = `<iconify-icon icon="lucide:image" class="fs-4 text-muted"></iconify-icon>`;
            if (previewUrl) {
                previewMarkup = `<img src="${previewUrl}" class="w-100 h-100 object-fit-contain">`;
            } else if (iconPath && !iconPath.includes('/')) {
                previewMarkup = `<span class="fs-5 lh-1">${iconPath}</span>`;
            } else if (iconPath) {
                previewMarkup = `<img src="/storage/${iconPath.replace(/^\/+/, '')}" class="w-100 h-100 object-fit-contain">`;
            }

            row.innerHTML = `
                <div class="position-relative flex-shrink-0">
                    <div class="tag-icon-preview rounded-2 border bg-light d-flex align-items-center justify-content-center overflow-hidden" style="width:48px;height:48px;">
                        ${previewMarkup}
                    </div>
                    <label class="position-absolute bottom-0 end-0 mb-n1 me-n1 bg-primary text-white rounded-circle d-flex align-items-center justify-content-center cursor-pointer" style="width:18px;height:18px;" title="Upload icon">
                        <iconify-icon icon="lucide:pencil" style="font-size:9px;"></iconify-icon>
                        <input type="file" name="tag_images[${index}]" class="d-none tag-image-input" accept="image/*">
                    </label>
                    <input type="hidden" name="tags[${index}][icon]" value="" class="tag-icon-hidden">
                </div>
                <div class="min-w-0">
                    <input type="text" name="tags[${index}][text]" value=""
                        class="form-control form-control-sm tag-text-input"
                        placeholder="e.g. No Added Sugar" required>
                </div>
                <button type="button" class="admin-feature-delete remove-tag-row" title="Delete feature" aria-label="Delete feature">
                    <i class="fas fa-trash"></i>
                </button>
            `;
            row.querySelector('.tag-icon-hidden').value = iconPath;
            row.querySelector('.tag-text-input').value = text;
            tagsWrapper.appendChild(row);
            syncNoTagsMessage();

            row.querySelector('.tag-image-input').addEventListener('change', function () {
                if (this.files && this.files[0]) {
                    const reader = new FileReader();
                    reader.onload = e => {
                        row.querySelector('.tag-icon-preview').innerHTML =
                            `<img src="${e.target.result}" class="w-100 h-100 object-fit-contain">`;
                        row.querySelector('.tag-icon-hidden').value = '';
                    };
                    reader.readAsDataURL(this.files[0]);
                }
            });

            row.querySelector('.remove-tag-row').addEventListener('click', () => {
                row.remove();
                syncNoTagsMessage();
            });
        }

        @php
            $currentTags = $product->tags;
            if (is_string($currentTags)) {
                $currentTags = array_map(function($t) {
                    preg_match('/^([\x{1F300}-\x{1F9FF}\x{2600}-\x{26FF}\x{2700}-\x{27BF}])?\s*(.*)$/u', $t, $m);
                    return ['icon' => $m[1] ?? '', 'text' => $m[2] ?? $t];
                }, array_filter(array_map('trim', explode(',', $currentTags))));
            }
        @endphp

        @if(!empty($currentTags) && is_array($currentTags))
            @foreach($currentTags as $tag)
                @php
                    $tagIconVal = trim((string) ($tag['icon'] ?? ''));
                    $tagIconPreview = \App\Models\Product::resolveImageUrl($tagIconVal) ?? '';
                @endphp
                addTagRow(@json($tagIconVal), @json((string) ($tag['text'] ?? '')), @json($tagIconPreview));
            @endforeach
        @endif

        addTagBtn.addEventListener('click', () => addTagRow());


        // Advanced variants JS removed

        // GALLERY PREVIEW WITH REMOVE OPTION
        const imageInput = document.getElementById('images');
        const previewContainer = document.getElementById('imagePreview');
        const dropZone = document.getElementById('dropZone');
        let selectedFiles = [];

        function renderPreviews() {
            previewContainer.innerHTML = '';
            selectedFiles.forEach((file, index) => {
                const reader = new FileReader();
                reader.onload = e => {
                    const col = document.createElement('div');
                    col.className = 'col-4 col-md-3 col-lg-2';
                    col.innerHTML = `
                        <div class="position-relative group radius-12 overflow-hidden border shadow-sm h-100 bg-white">
                            <img src="${e.target.result}" class="w-100 h-100 object-fit-cover" style="aspect-ratio:1/1;">
                            <button type="button" class="btn btn-danger btn-xs position-absolute top-0 end-0 m-2 p-0 radius-circle d-flex align-items-center justify-content-center shadow-sm remove-img" 
                                style="width:24px;height:24px; z-index: 10;" data-index="${index}">
                                <i class="fas fa-times text-xs"></i>
                            </button>
                            <div class="position-absolute bottom-0 start-0 w-100 p-1 bg-dark bg-opacity-50 text-white text-xxs text-truncate">
                                ${file.name}
                            </div>
                        </div>
                    `;
                    previewContainer.appendChild(col);

                    col.querySelector('.remove-img').addEventListener('click', function(e) {
                        e.stopPropagation();
                        removeFile(index);
                    });
                };
                reader.readAsDataURL(file);
            });
        }

        function removeFile(index) {
            selectedFiles.splice(index, 1);
            updateInputFiles();
            renderPreviews();
        }

        function updateInputFiles() {
            const dataTransfer = new DataTransfer();
            selectedFiles.forEach(file => dataTransfer.items.add(file));
            imageInput.files = dataTransfer.files;
        }

        imageInput.addEventListener('change', function() {
            const newFiles = Array.from(this.files);
            selectedFiles = [...selectedFiles, ...newFiles];
            updateInputFiles();
            renderPreviews();
        });

        // Drag and Drop
        ['dragenter', 'dragover', 'dragleave', 'drop'].forEach(eventName => {
            dropZone.addEventListener(eventName, e => {
                e.preventDefault();
                e.stopPropagation();
            }, false);
        });

        ['dragenter', 'dragover'].forEach(eventName => {
            dropZone.addEventListener(eventName, () => dropZone.classList.add('border-primary'), false);
        });

        ['dragleave', 'drop'].forEach(eventName => {
            dropZone.addEventListener(eventName, () => dropZone.classList.remove('border-primary'), false);
        });

        dropZone.addEventListener('drop', e => {
            const droppedFiles = Array.from(e.dataTransfer.files);
            selectedFiles = [...selectedFiles, ...droppedFiles];
            updateInputFiles();
            renderPreviews();
        }, false);

        // Live preview for Default Card Image & Hover Card Image
        [
            { inputId: 'cardImageInput', wrapId: 'cardImagePreviewWrap', imgId: 'cardImagePreviewImg', removeId: 'removeCardImage' },
            { inputId: 'cardHoverInput', wrapId: 'cardHoverPreviewWrap', imgId: 'cardHoverPreviewImg', removeId: 'removeCardHoverImage' },
        ].forEach(({ inputId, wrapId, imgId, removeId }) => {
            const input = document.getElementById(inputId);
            const wrap = document.getElementById(wrapId);
            const img = document.getElementById(imgId);
            const removeBox = removeId ? document.getElementById(removeId) : null;
            if (!input || !wrap || !img) return;
            input.addEventListener('change', function () {
                const file = this.files && this.files[0];
                if (!file) return;
                const reader = new FileReader();
                reader.onload = ev => {
                    img.src = ev.target.result;
                    wrap.classList.remove('d-none');
                    if (removeBox) removeBox.checked = false;
                };
                reader.readAsDataURL(file);
            });
        });
    </script>

    <style>
        .form-label { font-size: 0.8125rem; margin-bottom: 0.5rem; }
        .card { border-radius: 12px; }
        .bg-light-soft { background-color: #f8fafc; }
        .btn-soft-danger { background: #fee2e2; color: #dc2626; }
        .btn-soft-primary { background: #eef2ff; color: #4f46e5; }
        .upload-area:hover { background: #fff; border-color: var(--primary); }
        .radius-20 { border-radius: 20px; }
        .btn-xs { padding: 4px 8px; font-size: 11px; }
        .text-xxs { font-size: 10px; }
        .sticky-bottom { position: sticky; bottom: 20px; z-index: 1000; }
        .tag-item .card { transition: box-shadow 0.2s ease, transform 0.2s ease; }
        .tag-item .card:hover { box-shadow: 0 6px 20px rgba(0,0,0,.1) !important; transform: translateY(-2px); }
        .admin-feature-row { grid-template-columns: 60px minmax(0, 1fr) 44px; }
        .admin-feature-delete {
            width: 32px;
            height: 32px;
            padding: 0;
            border: none;
            background: #ffe5e5;
            color: #dc3545;
            border-radius: 6px;
            display: flex;
            align-items: center;
            justify-content: center;
            transition: all 0.2s;
        }
        .admin-feature-delete:hover {
            background: #dc3545;
            color: white;
        }
        .gallery-delete-btn {
            width: 24px;
            height: 24px;
            border: 2px solid #fff;
            border-radius: 50%;
            background: #ef4444;
            color: #fff;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 0;
            line-height: 1;
            cursor: pointer;
            z-index: 5;
            transition: background .18s ease, transform .18s ease;
        }
        .gallery-delete-btn span {
            color: #fff;
            font-size: 20px;
            font-weight: 800;
            line-height: 18px;
            transform: translateY(-1px);
        }
        .gallery-delete-btn:hover {
            background: #dc2626;
            transform: scale(1.06);
        }
        .min-w-0 { min-width: 0; }
        @media (max-width: 575px) {
            .admin-feature-row {
                grid-template-columns: 52px minmax(0, 1fr) 40px;
                gap: 10px !important;
                padding-left: 8px !important;
                padding-right: 8px !important;
            }
            .admin-feature-delete {
                width: 36px;
                height: 36px;
            }
        }
        .radius-12 { border-radius: 12px; }
        .radius-circle { border-radius: 50%; }
    </style>
    <script>
        document.addEventListener('DOMContentLoaded', function () {
            const priceInput = document.querySelector('input[name="base_price"]');
            const shipInput = document.querySelector('input[name="shipping_price"]');
            const warnEl = document.getElementById('shippingHighWarning');
            if (!priceInput || !shipInput || !warnEl) return;

            const syncWarning = () => {
                const price = parseFloat(priceInput.value || '0');
                const ship = parseFloat(shipInput.value || '0');
                const show = Number.isFinite(price) && price > 0 && Number.isFinite(ship) && ship >= (price * 0.5);
                warnEl.classList.toggle('d-none', !show);
            };
            priceInput.addEventListener('input', syncWarning);
            shipInput.addEventListener('input', syncWarning);
            syncWarning();
        });
    </script>
@endsection
