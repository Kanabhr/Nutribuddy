@extends('layouts.user-panel')
@section('title', 'My Reviews — NutriBuddy Kids')
@section('panel-page-class', 'panel-order panel-reviews')

@push('styles')
<style>
    .panel-reviews .rev-section-head {
        display: flex;
        flex-wrap: wrap;
        align-items: center;
        justify-content: space-between;
        gap: 12px;
        margin: 0 0 18px;
    }

    .panel-reviews .rev-section-title {
        font-family: 'Fredoka One', cursive;
        color: var(--dk);
        margin: 0;
        font-size: 1.25rem;
        border-left: 5px solid var(--pk);
        padding-left: 12px;
    }

    .panel-reviews .rev-section-title.is-history {
        border-left-color: var(--mn);
    }

    .panel-reviews .rev-filter-pills {
        display: flex;
        flex-wrap: wrap;
        gap: 8px;
        align-items: center;
    }

    .panel-reviews .rev-pending-list {
        display: flex;
        flex-direction: column;
        gap: 16px;
        margin-bottom: 34px;
    }

    .panel-reviews .rev-pending-card {
        background: #fff;
        border-radius: 20px;
        padding: 20px;
        border: 2px solid var(--border);
        box-shadow: 0 6px 20px rgba(26, 10, 62, 0.04);
        transition: 0.2s ease;
    }

    .panel-reviews .rev-pending-card:hover {
        border-color: #fbcfe8;
        box-shadow: 0 10px 26px rgba(26, 10, 62, 0.06);
    }

    .panel-reviews .rev-pending-top {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 16px;
        flex-wrap: wrap;
    }

    .panel-reviews .rev-pending-prod {
        display: flex;
        align-items: center;
        gap: 14px;
        min-width: 0;
        flex: 1 1 240px;
    }

    .panel-reviews .rev-thumb {
        width: 66px;
        height: 66px;
        border-radius: 14px;
        overflow: hidden;
        border: 1.5px solid var(--border);
        background: #fff;
        padding: 5px;
        flex-shrink: 0;
    }

    .panel-reviews .rev-thumb.is-sm {
        width: 48px;
        height: 48px;
        border-radius: 12px;
        padding: 4px;
    }

    .panel-reviews .rev-thumb img {
        width: 100%;
        height: 100%;
        object-fit: contain;
        display: block;
    }

    .panel-reviews .rev-prod-meta {
        min-width: 0;
    }

    .panel-reviews .rev-prod-name {
        font-weight: 800;
        color: var(--dk);
        font-size: 1.02rem;
        margin: 0 0 4px;
        line-height: 1.3;
    }

    .panel-reviews .rev-prod-cat {
        display: inline-block;
        font-size: 0.72rem;
        color: var(--pu);
        background: var(--pul, #f3e8ff);
        padding: 3px 10px;
        border-radius: 999px;
        font-weight: 800;
        text-transform: uppercase;
        letter-spacing: 0.5px;
    }

    .panel-reviews .rev-rate-btn {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        gap: 6px;
        padding: 10px 22px;
        border-radius: 999px;
        font-size: 0.88rem;
        font-weight: 800;
        background: linear-gradient(135deg, #ff4d8f, #f43f5e);
        color: #fff;
        border: none;
        cursor: pointer;
        box-shadow: 0 6px 16px rgba(244, 63, 94, 0.25);
        transition: transform 0.2s ease, box-shadow 0.2s ease;
        white-space: nowrap;
    }

    .panel-reviews .rev-rate-btn:hover {
        transform: translateY(-1px);
        box-shadow: 0 8px 20px rgba(244, 63, 94, 0.34);
    }

    .panel-reviews .rev-form-wrap {
        display: none;
        margin-top: 20px;
        padding-top: 20px;
        border-top: 1.5px dashed var(--border);
    }

    .panel-reviews .rev-form-grid {
        display: grid;
        grid-template-columns: 185px minmax(0, 1fr) 250px;
        gap: 18px;
        align-items: start;
    }

    .panel-reviews .rev-rating-box {
        background: #faf7ff;
        border: 1.5px solid #ede9fe;
        border-radius: 16px;
        padding: 14px 12px;
        text-align: center;
    }

    .panel-reviews .rev-rating-label {
        display: block;
        font-weight: 900;
        font-size: 0.7rem;
        color: var(--muted);
        margin-bottom: 8px;
        letter-spacing: 0.9px;
        text-transform: uppercase;
    }

    .panel-reviews .star-opt {
        font-size: 1.65rem;
        color: #e2e8f0;
        cursor: pointer;
        transition: 0.15s ease;
        margin: 0 1px;
        display: inline-block;
    }

    .panel-reviews .rev-rating-score {
        margin-top: 6px;
        font-size: 0.76rem;
        font-weight: 800;
        color: var(--pu);
    }

    .panel-reviews .rev-textarea {
        width: 100%;
        min-height: 112px;
        padding: 14px 16px;
        border-radius: 16px;
        border: 1.5px solid #e2e8f0;
        font-size: 0.92rem;
        font-family: inherit;
        background: #f8fafc;
        transition: 0.2s ease;
        resize: vertical;
        color: var(--dk);
    }

    .panel-reviews .rev-textarea:focus {
        outline: none;
        border-color: #f472b6;
        background: #fff;
        box-shadow: 0 0 0 4px #fce7f3;
    }

    .panel-reviews .rev-upload-row {
        display: flex;
        gap: 10px;
    }

    .panel-reviews .rev-upload-col {
        flex: 1;
    }

    .panel-reviews .rev-upload-btn {
        border: 2px dashed #d8dee9;
        border-radius: 12px;
        height: 46px;
        display: flex;
        align-items: center;
        justify-content: center;
        cursor: pointer;
        background: #f8fafc;
        transition: 0.2s;
        color: #64748b;
        font-weight: 700;
        font-size: 0.82rem;
    }

    .panel-reviews .rev-upload-btn:hover {
        background: #fff1f2;
        border-color: #fda4af;
        color: #e11d48;
    }

    .panel-reviews .rev-submit-btn {
        width: 100%;
        margin-top: 12px;
        padding: 12px 16px;
        border-radius: 14px;
        font-size: 0.92rem;
        font-weight: 800;
        background: var(--dk);
        color: #fff;
        border: none;
        cursor: pointer;
        box-shadow: 0 6px 16px rgba(26, 10, 62, 0.14);
        transition: 0.2s ease;
    }

    .panel-reviews .rev-submit-btn:hover {
        opacity: 0.94;
    }

    .panel-reviews .preview-container {
        display: flex;
        flex-wrap: wrap;
        gap: 10px;
        margin-top: 10px;
    }

    .panel-reviews .preview-box {
        position: relative;
        width: 58px;
        height: 58px;
        border-radius: 12px;
        overflow: visible;
    }

    .panel-reviews .preview-box-inner {
        width: 100%;
        height: 100%;
        border-radius: 12px;
        overflow: hidden;
        border: 2px solid #fff;
        box-shadow: 0 3px 10px rgba(0, 0, 0, 0.1);
        background: #000;
    }

    .panel-reviews .preview-box img,
    .panel-reviews .preview-box video {
        width: 100%;
        height: 100%;
        object-fit: cover;
    }

    .panel-reviews .remove-btn {
        position: absolute;
        top: -6px;
        right: -6px;
        background: #ef4444;
        color: #fff;
        border: 2px solid #fff;
        border-radius: 50%;
        width: 20px;
        height: 20px;
        font-size: 10px;
        font-weight: bold;
        cursor: pointer;
        display: flex;
        align-items: center;
        justify-content: center;
        z-index: 10;
        padding: 0;
    }

    .panel-reviews .rev-flash {
        border-radius: 14px;
        padding: 12px 16px;
        margin-bottom: 18px;
        font-size: 0.88rem;
        font-weight: 700;
    }

    .panel-reviews .rev-flash.is-success {
        background: #ecfdf5;
        border: 1.5px solid #a7f3d0;
        color: #065f46;
    }

    .panel-reviews .rev-flash.is-error {
        background: #fef2f2;
        border: 1.5px solid #fecaca;
        color: #991b1b;
    }

    .panel-reviews .rev-empty-box {
        text-align: center;
        padding: 40px 20px;
        background: #fff;
        border-radius: 20px;
        border: 2px dashed var(--border);
        margin-bottom: 30px;
    }

    .panel-reviews .rev-stars-inline {
        color: #f59e0b;
        font-size: 0.95rem;
        letter-spacing: 1px;
        white-space: nowrap;
    }

    .panel-reviews .rev-comment-cell {
        max-width: 340px;
        min-width: 200px;
        white-space: normal;
        line-height: 1.5;
        font-weight: 500;
    }

    .panel-reviews .rev-media-strip {
        display: flex;
        gap: 6px;
        flex-wrap: wrap;
        align-items: center;
    }

    .panel-reviews .rev-media-thumb {
        width: 44px;
        height: 44px;
        border-radius: 10px;
        overflow: hidden;
        border: 1.5px solid var(--border);
        cursor: pointer;
        position: relative;
        background: #000;
        flex-shrink: 0;
    }

    .panel-reviews .rev-media-thumb img,
    .panel-reviews .rev-media-thumb video {
        width: 100%;
        height: 100%;
        object-fit: cover;
        display: block;
    }

    .panel-reviews .pag-btn {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        text-decoration: none;
        color: var(--dk);
    }

    @media (max-width: 960px) {
        .panel-reviews .rev-form-grid {
            grid-template-columns: 1fr;
            gap: 14px;
        }
    }

    @media (max-width: 768px) {
        .panel-reviews .orders-card {
            background: transparent !important;
            border: none !important;
            padding: 0 !important;
            box-shadow: none !important;
        }

        .panel-reviews .mobile-orders {
            display: flex !important;
            flex-direction: column;
            gap: 14px;
        }

        .panel-reviews .orders-table {
            display: none !important;
        }

        .panel-reviews .pagination {
            background: #fff;
            border-radius: 16px;
            border: 2px solid var(--border);
            padding: 12px 14px;
            margin-top: 16px;
        }

        .panel-reviews .rev-pending-card {
            padding: 16px;
            border-radius: 18px;
        }
    }

    @media (max-width: 600px) {
        .panel-reviews .rev-rate-btn {
            width: 100%;
        }

        #rlbPrev { left: 4px !important; }
        #rlbNext { right: 4px !important; }
    }
</style>
@endpush

@section('panel-content')
    <div class="page">
        @if(session('success'))
            <div class="rev-flash is-success" role="status">{{ session('success') }}</div>
        @endif

        @if($errors->any())
            <div class="rev-flash is-error" role="alert">
                <ul style="margin: 0; padding-left: 18px;">
                    @foreach($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        <!-- PENDING YOUR REVIEW -->
        <div class="rev-section-head">
            <h5 class="rev-section-title">Pending Your Review</h5>
        </div>

        @if($purchasedProducts->isNotEmpty())
            <div class="rev-pending-list">
                @foreach($purchasedProducts as $product)
                    <div class="rev-pending-card">
                        <div class="rev-pending-top">
                            <div class="rev-pending-prod">
                                <div class="rev-thumb">
                                    <img src="{{ $product->primaryImage ? asset('storage/' . $product->primaryImage->image_path) : asset('img/product2.png') }}"
                                        onerror="this.onerror=null; this.src='{{ asset('img/product2.png') }}';"
                                        alt="{{ $product->name }}">
                                </div>
                                <div class="rev-prod-meta">
                                    <h6 class="rev-prod-name">{{ $product->name }}</h6>
                                    <span class="rev-prod-cat">{{ $product->category?->name ?? 'Immunity & Growth' }}</span>
                                </div>
                            </div>
                            <button type="button" class="rev-rate-btn" onclick="toggleReviewForm('{{ $product->id }}')">
                                ★ Rate Now
                            </button>
                        </div>

                        <div id="reviewForm_{{ $product->id }}" class="rev-form-wrap">
                            <form action="{{ route('reviews.store', $product->id) }}" method="POST" enctype="multipart/form-data">
                                @csrf
                                <div class="rev-form-grid">
                                    <div class="rev-rating-box">
                                        <label class="rev-rating-label">Your Rating</label>
                                        <div class="rating-input_{{ $product->id }}">
                                            @for($i = 1; $i <= 5; $i++)
                                                <span data-val="{{ $i }}" class="star-opt star-opt-{{ $product->id }}">★</span>
                                            @endfor
                                        </div>
                                        <div class="rev-rating-score" id="ratingText_{{ $product->id }}">5 / 5 Stars</div>
                                        <input type="hidden" name="rating" id="ratingValue_{{ $product->id }}" value="5">
                                    </div>

                                    <div>
                                        <textarea name="comment" rows="3" class="rev-textarea" placeholder="Tell us what you loved about it..." required></textarea>
                                    </div>

                                    <div>
                                        <div class="rev-upload-row">
                                            <div class="rev-upload-col">
                                                <label class="rev-upload-btn" onclick="document.getElementById('img_input_{{ $product->id }}').click()">
                                                    <span>+ Photos</span>
                                                </label>
                                                <input type="file" id="img_input_{{ $product->id }}" name="review_images[]" multiple accept="image/*" style="display: none;" onchange="handleFileSelect(event, '{{ $product->id }}', 'image')">
                                            </div>
                                            <div class="rev-upload-col">
                                                <label class="rev-upload-btn" onclick="document.getElementById('vid_input_{{ $product->id }}').click()">
                                                    <span>+ Video</span>
                                                </label>
                                                <input type="file" id="vid_input_{{ $product->id }}" name="review_video" accept="video/*" style="display: none;" onchange="handleFileSelect(event, '{{ $product->id }}', 'video')">
                                            </div>
                                        </div>

                                        <div id="previewContainer_image_{{ $product->id }}" class="preview-container"></div>
                                        <div id="previewContainer_video_{{ $product->id }}" class="preview-container"></div>

                                        <button type="submit" class="rev-submit-btn">Post Review 🚀</button>
                                    </div>
                                </div>
                            </form>
                        </div>
                    </div>
                @endforeach
            </div>
        @else
            <div class="rev-empty-box">
                <div style="font-size: 2.5rem; margin-bottom: 10px;">⭐</div>
                <h5 style="color: var(--dk); margin: 0 0 6px; font-weight: 800;">No products pending review</h5>
                <p style="color: var(--muted); font-size: 0.88rem; margin: 0;">Delivered products waiting for your feedback will appear here.</p>
            </div>
        @endif

        <!-- MY REVIEW HISTORY TABLE -->
        <div class="rev-section-head">
            <h5 class="rev-section-title is-history">My Review History</h5>
            <div class="rev-filter-pills">
                <a href="{{ route('user.reviews.index') }}" class="act-btn" style="{{ empty($statusFilter) ? 'background:var(--pk);color:#fff;border-color:var(--pk);' : 'background:#f1f5f9;color:#334155;' }}">All</a>
                <a href="{{ route('user.reviews.index', ['status' => 'published']) }}" class="act-btn" style="{{ ($statusFilter ?? '') === 'published' ? 'background:#059669;color:#fff;border-color:#059669;' : 'background:#f1f5f9;color:#334155;' }}">Published</a>
                <a href="{{ route('user.reviews.index', ['status' => 'pending']) }}" class="act-btn" style="{{ ($statusFilter ?? '') === 'pending' ? 'background:#d97706;color:#fff;border-color:#d97706;' : 'background:#f1f5f9;color:#334155;' }}">Pending Approval</a>
            </div>
        </div>

        <div class="orders-card fade-in d1">
            <div style="overflow-x:auto">
                <table class="orders-table">
                    <thead>
                        <tr>
                            <th>Product</th>
                            <th>Rating</th>
                            <th>Review</th>
                            <th>Media</th>
                            <th>Status</th>
                            <th>Date</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($userReviews as $review)
                            @php
                                $histImages = !empty($review->images) ? $review->images : ($review->image_path ? [$review->image_path] : []);
                                $productImg = $review->product?->primaryImage
                                    ? asset('storage/' . $review->product->primaryImage->image_path)
                                    : asset('img/product2.png');
                            @endphp
                            <tr>
                                <td>
                                    <div style="display:flex; align-items:center; gap:12px;">
                                        <div class="rev-thumb is-sm">
                                            <img src="{{ $productImg }}" onerror="this.onerror=null; this.src='{{ asset('img/product2.png') }}';" alt="{{ $review->product?->name ?? 'Product' }}">
                                        </div>
                                        <div>
                                            @if($review->product?->slug)
                                                <a href="{{ route('product.show', $review->product->slug) }}" class="order-id" style="margin-bottom:2px;">{{ $review->product->name }}</a>
                                            @else
                                                <span class="order-id" style="margin-bottom:2px;">{{ $review->product?->name ?? 'Product Unavailable' }}</span>
                                            @endif
                                        </div>
                                    </div>
                                </td>
                                <td>
                                    <div class="rev-stars-inline">
                                        @for($i = 0; $i < 5; $i++){{ $i < $review->rating ? '★' : '☆' }}@endfor
                                    </div>
                                    <small style="color:var(--muted); font-size:0.74rem;">{{ $review->rating }}/5</small>
                                </td>
                                <td class="rev-comment-cell">
                                    <div>{{ $review->comment }}</div>
                                    @include('partials.review-admin-reply', ['review' => $review])
                                </td>
                                <td>
                                    @if(count($histImages) > 0 || $review->video_path)
                                        <div class="rev-media-strip">
                                            @foreach($histImages as $hIdx => $img)
                                                <div class="rev-media-thumb" onclick="openReviewLightbox({{ json_encode($histImages) }}, {{ $hIdx }})">
                                                    <img src="{{ asset('storage/' . $img) }}" alt="Review photo">
                                                </div>
                                            @endforeach
                                            @if($review->video_path)
                                                <div class="rev-media-thumb" onclick="window.open('{{ asset('storage/' . $review->video_path) }}')">
                                                    <video src="{{ asset('storage/' . $review->video_path) }}"></video>
                                                    <div style="position:absolute; inset:0; display:flex; align-items:center; justify-content:center; color:#fff; background:rgba(0,0,0,0.35); font-size:0.85rem;">▶</div>
                                                </div>
                                            @endif
                                        </div>
                                    @else
                                        <span style="color:var(--muted);">—</span>
                                    @endif
                                </td>
                                <td>
                                    <span class="status-badge {{ $review->is_active ? 's-delivered' : 's-pending' }}">
                                        {{ $review->is_active ? 'Published' : 'Pending Approval' }}
                                    </span>
                                </td>
                                <td style="color:var(--muted); white-space:nowrap;">{{ $review->created_at?->format('M d, Y') }}</td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="6" style="text-align:center; padding: 48px 20px;">
                                    <div style="font-size: 2.5rem; margin-bottom: 10px;">💬</div>
                                    <h4 style="color: var(--dk); margin: 0 0 6px;">No Reviews Found</h4>
                                    <p style="color: var(--muted); margin: 0;">Your submitted product reviews will appear here.</p>
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            <!-- MOBILE CARDS -->
            <div class="mobile-orders">
                @forelse($userReviews as $review)
                    @php
                        $histImages = !empty($review->images) ? $review->images : ($review->image_path ? [$review->image_path] : []);
                        $productImg = $review->product?->primaryImage
                            ? asset('storage/' . $review->product->primaryImage->image_path)
                            : asset('img/product2.png');
                    @endphp
                    <div class="m-order-card">
                        <div class="m-card-top">
                            <div style="display:flex; align-items:center; gap:10px; min-width:0;">
                                <div class="rev-thumb is-sm">
                                    <img src="{{ $productImg }}" onerror="this.onerror=null; this.src='{{ asset('img/product2.png') }}';" alt="{{ $review->product?->name ?? 'Product' }}">
                                </div>
                                <div style="min-width:0;">
                                    <div class="m-id" style="overflow-wrap:anywhere;">{{ $review->product?->name ?? 'Product Unavailable' }}</div>
                                    <div class="m-date">{{ $review->created_at?->format('M d, Y') }}</div>
                                </div>
                            </div>
                            <span class="status-badge {{ $review->is_active ? 's-delivered' : 's-pending' }}">
                                {{ $review->is_active ? 'Published' : 'Pending Approval' }}
                            </span>
                        </div>

                        <div style="margin: 10px 0 8px;">
                            <span class="rev-stars-inline">@for($i = 0; $i < 5; $i++){{ $i < $review->rating ? '★' : '☆' }}@endfor</span>
                            <span style="font-size:0.78rem; color:var(--muted); font-weight:700; margin-left:4px;">({{ $review->rating }}/5)</span>
                        </div>

                        <p style="margin:0; font-size:0.88rem; line-height:1.55; color:var(--dk);">{{ $review->comment }}</p>

                        @include('partials.review-admin-reply', ['review' => $review])

                        @if(count($histImages) > 0 || $review->video_path)
                            <div class="rev-media-strip" style="margin-top:12px;">
                                @foreach($histImages as $hIdx => $img)
                                    <div class="rev-media-thumb" onclick="openReviewLightbox({{ json_encode($histImages) }}, {{ $hIdx }})">
                                        <img src="{{ asset('storage/' . $img) }}" alt="Review photo">
                                    </div>
                                @endforeach
                                @if($review->video_path)
                                    <div class="rev-media-thumb" onclick="window.open('{{ asset('storage/' . $review->video_path) }}')">
                                        <video src="{{ asset('storage/' . $review->video_path) }}"></video>
                                        <div style="position:absolute; inset:0; display:flex; align-items:center; justify-content:center; color:#fff; background:rgba(0,0,0,0.35); font-size:0.85rem;">▶</div>
                                    </div>
                                @endif
                            </div>
                        @endif
                    </div>
                @empty
                    <div class="rev-empty-box" style="margin-bottom:0;">
                        <div style="font-size: 2.3rem; margin-bottom: 8px;">💬</div>
                        <h4 style="color: var(--dk); margin: 0 0 6px;">No Reviews Found</h4>
                        <p style="color: var(--muted); font-size: 0.85rem; margin: 0;">Your submitted product reviews will appear here.</p>
                    </div>
                @endforelse
            </div>

            @if($userReviews->hasPages())
                <div class="pagination">
                    <span class="pag-info">
                        Showing {{ $userReviews->firstItem() }} to {{ $userReviews->lastItem() }} of {{ $userReviews->total() }} reviews
                    </span>
                    <div class="pag-btns">
                        @if ($userReviews->onFirstPage())
                            <span class="pag-btn" style="opacity: 0.5; cursor: not-allowed;">‹</span>
                        @else
                            <a href="{{ $userReviews->previousPageUrl() }}" class="pag-btn">‹</a>
                        @endif

                        @php
                            $start = max($userReviews->currentPage() - 2, 1);
                            $end = min($start + 4, $userReviews->lastPage());
                            if ($end - $start < 4) {
                                $start = max($end - 4, 1);
                            }
                        @endphp

                        @for ($i = $start; $i <= $end; $i++)
                            @if ($i == $userReviews->currentPage())
                                <span class="pag-btn active">{{ $i }}</span>
                            @else
                                <a href="{{ $userReviews->url($i) }}" class="pag-btn">{{ $i }}</a>
                            @endif
                        @endfor

                        @if ($userReviews->hasMorePages())
                            <a href="{{ $userReviews->nextPageUrl() }}" class="pag-btn">›</a>
                        @else
                            <span class="pag-btn" style="opacity: 0.5; cursor: not-allowed;">›</span>
                        @endif
                    </div>
                </div>
            @endif
        </div>
    </div>

    {{-- ─── REVIEW PHOTO LIGHTBOX ─── --}}
    <div id="reviewLightboxOverlay"
        style="display:none; position:fixed; inset:0; z-index:99999; background:rgba(0,0,0,0.92); align-items:center; justify-content:center; flex-direction:column;"
        onclick="if(event.target===this) closeReviewLightbox()">
        <button onclick="closeReviewLightbox()"
            style="position:absolute; top:18px; right:24px; background:rgba(255,255,255,0.12); border:none; color:#fff; width:40px; height:40px; border-radius:50%; font-size:20px; cursor:pointer; display:flex; align-items:center; justify-content:center; backdrop-filter:blur(4px); transition:.2s;"
            onmouseenter="this.style.background='rgba(255,255,255,0.25)'" onmouseleave="this.style.background='rgba(255,255,255,0.12)'">✕</button>

        <div style="position:relative; max-width:92vw; max-height:75vh; display:flex; align-items:center; justify-content:center;">
            <button id="rlbPrev"
                style="position:absolute; left:-52px; background:rgba(255,255,255,0.12); border:none; color:#fff; width:44px; height:44px; border-radius:50%; font-size:26px; cursor:pointer; display:flex; align-items:center; justify-content:center; backdrop-filter:blur(4px); transition:.2s; z-index:2;"
                onmouseenter="this.style.background='rgba(255,255,255,0.28)'" onmouseleave="this.style.background='rgba(255,255,255,0.12)'">‹</button>

            <img id="rlbMainImg" src="" alt="Review photo"
                style="max-width:92vw; max-height:75vh; object-fit:contain; border-radius:10px; box-shadow:0 8px 40px rgba(0,0,0,0.6); user-select:none;">

            <button id="rlbNext"
                style="position:absolute; right:-52px; background:rgba(255,255,255,0.12); border:none; color:#fff; width:44px; height:44px; border-radius:50%; font-size:26px; cursor:pointer; display:flex; align-items:center; justify-content:center; backdrop-filter:blur(4px); transition:.2s; z-index:2;"
                onmouseenter="this.style.background='rgba(255,255,255,0.28)'" onmouseleave="this.style.background='rgba(255,255,255,0.12)'">›</button>
        </div>

        <div id="rlbCounter" style="color:rgba(255,255,255,0.6); font-size:0.85rem; margin-top:12px; letter-spacing:0.5px;"></div>
        <div id="rlbThumbs" style="display:flex; gap:8px; margin-top:14px; max-width:90vw; overflow-x:auto; padding:4px 0 8px; scrollbar-width:thin;"></div>
    </div>

    @push('scripts')
    <script>
        let rlbImages = [];
        let rlbIndex = 0;
        let rlbTouchStartX = 0;

        function openReviewLightbox(imagesArray, startIndex = 0) {
            rlbImages = Array.isArray(imagesArray) ? imagesArray : JSON.parse(imagesArray);
            if (!rlbImages.length) return;
            rlbIndex = startIndex;
            document.getElementById('reviewLightboxOverlay').style.display = 'flex';
            document.body.style.overflow = 'hidden';
            rlbRender();
        }

        function closeReviewLightbox() {
            document.getElementById('reviewLightboxOverlay').style.display = 'none';
            document.body.style.overflow = '';
        }

        function rlbRender() {
            const mainImg = document.getElementById('rlbMainImg');
            const thumbs = document.getElementById('rlbThumbs');
            const counter = document.getElementById('rlbCounter');
            const prevBtn = document.getElementById('rlbPrev');
            const nextBtn = document.getElementById('rlbNext');

            mainImg.src = '/storage/' + rlbImages[rlbIndex];
            counter.textContent = `${rlbIndex + 1} / ${rlbImages.length}`;
            prevBtn.style.display = rlbImages.length > 1 ? 'flex' : 'none';
            nextBtn.style.display = rlbImages.length > 1 ? 'flex' : 'none';

            thumbs.innerHTML = '';
            rlbImages.forEach((img, idx) => {
                const t = document.createElement('img');
                t.src = '/storage/' + img;
                t.alt = 'thumbnail';
                t.style.cssText = `width:56px; height:56px; object-fit:cover; border-radius:7px; cursor:pointer; flex-shrink:0; transition:.2s; border:2px solid ${idx === rlbIndex ? '#fff' : 'transparent'}; opacity:${idx === rlbIndex ? '1' : '0.55'};`;
                t.onclick = (e) => { e.stopPropagation(); rlbIndex = idx; rlbRender(); };
                thumbs.appendChild(t);
            });

            const activeThumb = thumbs.children[rlbIndex];
            if (activeThumb) activeThumb.scrollIntoView({ behavior: 'smooth', block: 'nearest', inline: 'center' });
        }

        document.getElementById('rlbPrev').onclick = (e) => { e.stopPropagation(); rlbIndex = (rlbIndex - 1 + rlbImages.length) % rlbImages.length; rlbRender(); };
        document.getElementById('rlbNext').onclick = (e) => { e.stopPropagation(); rlbIndex = (rlbIndex + 1) % rlbImages.length; rlbRender(); };

        document.addEventListener('keydown', function(e) {
            if (document.getElementById('reviewLightboxOverlay').style.display !== 'flex') return;
            if (e.key === 'ArrowLeft') { rlbIndex = (rlbIndex - 1 + rlbImages.length) % rlbImages.length; rlbRender(); }
            if (e.key === 'ArrowRight') { rlbIndex = (rlbIndex + 1) % rlbImages.length; rlbRender(); }
            if (e.key === 'Escape') closeReviewLightbox();
        });

        document.getElementById('reviewLightboxOverlay').addEventListener('touchstart', (e) => { rlbTouchStartX = e.touches[0].clientX; }, { passive: true });
        document.getElementById('reviewLightboxOverlay').addEventListener('touchend', (e) => {
            const diff = rlbTouchStartX - e.changedTouches[0].clientX;
            if (Math.abs(diff) > 40) {
                rlbIndex = diff > 0 ? (rlbIndex + 1) % rlbImages.length : (rlbIndex - 1 + rlbImages.length) % rlbImages.length;
                rlbRender();
            }
        }, { passive: true });

        const fileStore = {};

        function handleFileSelect(event, productId, type) {
            const input = event.target;
            if (!input.files || input.files.length === 0) return;

            const storeKey = `${productId}_${type}`;
            const dt = fileStore[storeKey] || new DataTransfer();
            if (type === 'video') dt.items.clear();
            for (let i = 0; i < input.files.length; i++) dt.items.add(input.files[i]);

            fileStore[storeKey] = dt;
            input.files = dt.files;
            renderPreviews(productId, type);
        }

        function removeFile(productId, type, index) {
            const storeKey = `${productId}_${type}`;
            const dt = fileStore[storeKey];
            if (!dt) return;

            const newDt = new DataTransfer();
            for (let i = 0; i < dt.files.length; i++) {
                if (i !== index) newDt.items.add(dt.files[i]);
            }

            fileStore[storeKey] = newDt;
            const inputId = type === 'image' ? `img_input_${productId}` : `vid_input_${productId}`;
            document.getElementById(inputId).files = newDt.files;
            renderPreviews(productId, type);
        }

        function renderPreviews(productId, type) {
            const dt = fileStore[`${productId}_${type}`];
            const container = document.getElementById(`previewContainer_${type}_${productId}`);
            container.innerHTML = '';
            if (!dt || dt.files.length === 0) return;

            for (let i = 0; i < dt.files.length; i++) {
                const file = dt.files[i];
                const url = URL.createObjectURL(file);
                const box = document.createElement('div');
                box.className = 'preview-box';

                const innerBox = document.createElement('div');
                innerBox.className = 'preview-box-inner';

                if (type === 'image' || file.type.startsWith('image/')) {
                    const img = document.createElement('img');
                    img.src = url;
                    innerBox.appendChild(img);
                } else {
                    const vid = document.createElement('video');
                    vid.src = url;
                    innerBox.appendChild(vid);
                }

                const removeBtn = document.createElement('button');
                removeBtn.className = 'remove-btn';
                removeBtn.innerHTML = '✕';
                removeBtn.type = 'button';
                removeBtn.onclick = () => removeFile(productId, type, i);

                box.appendChild(innerBox);
                box.appendChild(removeBtn);
                container.appendChild(box);
            }
        }

        function toggleReviewForm(productId) {
            const form = document.getElementById('reviewForm_' + productId);
            if (!form) return;
            const isHidden = window.getComputedStyle(form).display === 'none';
            if (isHidden) {
                form.style.display = 'block';
                fileStore[`${productId}_image`] = new DataTransfer();
                fileStore[`${productId}_video`] = new DataTransfer();
                document.getElementById(`img_input_${productId}`).files = fileStore[`${productId}_image`].files;
                document.getElementById(`vid_input_${productId}`).files = fileStore[`${productId}_video`].files;
                document.getElementById(`previewContainer_image_${productId}`).innerHTML = '';
                document.getElementById(`previewContainer_video_${productId}`).innerHTML = '';
            } else {
                form.style.display = 'none';
            }
        }

        document.querySelectorAll('.star-opt').forEach(star => {
            const productId = star.parentElement.className.split('_')[1];
            const scoreLabel = document.getElementById('ratingText_' + productId);

            star.addEventListener('click', function() {
                const val = this.getAttribute('data-val');
                document.getElementById('ratingValue_' + productId).value = val;
                if (scoreLabel) scoreLabel.textContent = `${val} / 5 ${val === '1' ? 'Star' : 'Stars'}`;
                document.querySelectorAll('.star-opt-' + productId).forEach(s => {
                    const active = parseInt(s.getAttribute('data-val')) <= parseInt(val);
                    s.style.color = active ? '#FFD700' : '#e2e8f0';
                    s.style.transform = active ? 'scale(1.1)' : 'scale(1)';
                });
            });

            star.addEventListener('mouseover', function() {
                const val = this.getAttribute('data-val');
                document.querySelectorAll('.star-opt-' + productId).forEach(s => {
                    s.style.color = parseInt(s.getAttribute('data-val')) <= parseInt(val) ? '#fde047' : '#e2e8f0';
                });
            });

            star.addEventListener('mouseout', function() {
                const val = document.getElementById('ratingValue_' + productId).value;
                document.querySelectorAll('.star-opt-' + productId).forEach(s => {
                    s.style.color = parseInt(s.getAttribute('data-val')) <= parseInt(val) ? '#FFD700' : '#e2e8f0';
                    s.style.transform = 'scale(1)';
                });
            });
        });

        window.addEventListener('DOMContentLoaded', () => {
            document.querySelectorAll('[id^="ratingValue_"]').forEach(input => {
                const productId = input.id.split('_')[1];
                document.querySelectorAll('.star-opt-' + productId).forEach(s => { s.style.color = '#FFD700'; });
            });
        });
    </script>
    @endpush
@endsection
