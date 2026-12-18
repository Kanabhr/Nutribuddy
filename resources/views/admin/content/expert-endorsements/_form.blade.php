@php
    $isEdit = isset($endorsement);
    $selectedProductId = old('product_id', $isEdit ? $endorsement->product_id : '');
    $hasUploadedVideo = $isEdit && $endorsement->is_uploaded_video;
    $videoUrlValue = old('video_url', ($isEdit && !$hasUploadedVideo) ? $endorsement->video_url : '');
@endphp

<form method="POST" action="{{ $formAction }}" enctype="multipart/form-data">
    @csrf
    @if ($isEdit)
        @method('PUT')
    @endif

    <div class="card border-0 radius-12 mb-24">
        <div class="card-header bg-base border-bottom py-16 px-24">
            <h5 class="card-title mb-0">Pediatrician / Nutritionist Details</h5>
        </div>
        <div class="card-body p-24">
            <div class="row g-3">
                <div class="col-md-6">
                    <label class="form-label">Applies To Product</label>
                    <select name="product_id" class="form-select">
                        <option value="">All Products (Global Endorsement)</option>
                        @foreach ($products as $prod)
                            <option value="{{ $prod->id }}" @selected((string) $selectedProductId === (string) $prod->id)>{{ $prod->name }}</option>
                        @endforeach
                    </select>
                    <small class="text-secondary d-block mt-1">Leave as "All Products" to show across every product detail page, or pick one product to prioritize for it.</small>
                    @error('product_id')<span class="text-danger small d-block">{{ $message }}</span>@enderror
                </div>

                <div class="col-md-6">
                    <label class="form-label">Doctor / Expert Name <span class="text-danger">*</span></label>
                    <input type="text" name="name" class="form-control" required maxlength="255"
                        placeholder="e.g. Dr. Anita Nair"
                        value="{{ old('name', $isEdit ? $endorsement->name : '') }}">
                    @error('name')<span class="text-danger small d-block">{{ $message }}</span>@enderror
                </div>

                <div class="col-12">
                    <label class="form-label">Credentials &amp; Experience</label>
                    <input type="text" name="credentials" class="form-control" maxlength="255"
                        placeholder="e.g. MBBS, DCH · Pediatrician, Bangalore · 18 yrs experience"
                        value="{{ old('credentials', $isEdit ? $endorsement->credentials : '') }}">
                    @error('credentials')<span class="text-danger small d-block">{{ $message }}</span>@enderror
                </div>

                <div class="col-12">
                    <label class="form-label">Endorsement Quote <span class="text-danger">*</span></label>
                    <textarea name="quote" class="form-control" rows="3" required maxlength="1000"
                        placeholder="e.g. As a pediatrician, I am selective about what I recommend...">{{ old('quote', $isEdit ? $endorsement->quote : '') }}</textarea>
                    @error('quote')<span class="text-danger small d-block">{{ $message }}</span>@enderror
                </div>
            </div>
        </div>
    </div>

    <div class="card border-0 radius-12 mb-24">
        <div class="card-header bg-base border-bottom py-16 px-24">
            <h5 class="card-title mb-0">Featured Video Box (Optional)</h5>
        </div>
        <div class="card-body p-24">
            <div class="row g-3">
                <div class="col-md-6">
                    <label class="form-label">Video Caption / Label</label>
                    <input type="text" name="video_label" class="form-control" maxlength="255"
                        placeholder="e.g. Dr. Anita Nair — Pediatrician, Bangalore"
                        value="{{ old('video_label', $isEdit ? $endorsement->video_label : '') }}">
                    <small class="text-secondary d-block mt-1">The first active endorsement with a video label or URL populates the featured video card on the left.</small>
                    @error('video_label')<span class="text-danger small d-block">{{ $message }}</span>@enderror
                </div>

                <div class="col-md-6">
                    <label class="form-label">Video URL (YouTube or Direct MP4 URL)</label>
                    <input type="url" name="video_url" class="form-control" maxlength="500"
                        placeholder="https://www.youtube.com/watch?v=..."
                        value="{{ $videoUrlValue }}">
                    @error('video_url')<span class="text-danger small d-block">{{ $message }}</span>@enderror
                </div>

                <div class="col-12">
                    <label class="form-label">Or Upload Video File (MP4 / WebM / OGG, Max 20MB)</label>
                    <input type="file" name="video_file" class="form-control" accept="video/mp4,video/webm,video/ogg">
                    <small class="text-secondary d-block mt-1">Uploading a video file overrides the Video URL above.</small>
                    @error('video_file')<span class="text-danger small d-block">{{ $message }}</span>@enderror

                    @if ($hasUploadedVideo)
                        <div class="mt-12 p-12 border rounded-2 bg-light d-flex flex-wrap align-items-center justify-content-between gap-2">
                            <span class="small text-secondary">Current uploaded video: <code>{{ $endorsement->video_url }}</code></span>
                            <label class="form-check m-0">
                                <input type="checkbox" name="remove_current_video" value="1" class="form-check-input">
                                <span class="form-check-label text-danger small">Remove uploaded video</span>
                            </label>
                        </div>
                    @endif
                </div>
            </div>
        </div>
    </div>

    <div class="card border-0 radius-12 mb-24">
        <div class="card-header bg-base border-bottom py-16 px-24">
            <h5 class="card-title mb-0">Display Settings</h5>
        </div>
        <div class="card-body p-24">
            <div class="row g-3 align-items-end">
                <div class="col-md-4">
                    <label class="form-label">Sort Order</label>
                    <input type="number" name="sort_order" min="0" class="form-control"
                        value="{{ old('sort_order', $isEdit ? $endorsement->sort_order : 0) }}">
                    @error('sort_order')<span class="text-danger small d-block">{{ $message }}</span>@enderror
                </div>
                <div class="col-md-4">
                    <input type="hidden" name="is_active" value="0">
                    <label class="form-check form-switch d-flex align-items-center gap-2 p-0 mb-2">
                        <input type="checkbox" name="is_active" value="1" class="form-check-input m-0"
                            {{ old('is_active', $isEdit ? $endorsement->is_active : true) ? 'checked' : '' }}>
                        <span class="form-check-label">Active</span>
                    </label>
                    @error('is_active')<span class="text-danger small d-block">{{ $message }}</span>@enderror
                </div>
            </div>
        </div>
    </div>

    <div class="card border-0 radius-12 mb-24">
        <div class="card-body p-24 text-end">
            <a href="{{ route('admin.expert-endorsements.index') }}" class="btn btn-light px-32 me-2">Cancel</a>
            <button type="submit" class="btn btn-primary-600 px-32">{{ $submitLabel }}</button>
        </div>
    </div>
</form>
