@extends('layouts.admin')

@php
    $title = 'Home Popup';
    $subTitle = 'Content & Reviews / Home Popup';
    $canManage = auth('admin')->user()?->can('manage content');
    $isEnabled = old('status', $popup['enabled'] ? '1' : '0') === '1' || old('status') === true;
    $hasImage = !empty($popup['image_url']);
@endphp

@section('content')
    <form method="POST" action="{{ route('admin.home-popup.update') }}" enctype="multipart/form-data">
        @csrf
        @method('PUT')

        <div class="card border-0 radius-12 mb-24">
            <div class="card-header bg-base border-bottom py-16 px-24 d-flex align-items-center justify-content-between">
                <div>
                    <h5 class="card-title mb-1">Home Page Popup</h5>
                    <small class="text-secondary">Configure the popup image shown after ~2.5 seconds when visitors open the home page.</small>
                </div>
                @if ($popup['should_display'])
                    <span class="badge bg-success-100 text-success-600">Live on Home Page</span>
                @elseif ($popup['enabled'])
                    <span class="badge bg-warning-100 text-warning-600">Enabled (Upload Image to Show)</span>
                @else
                    <span class="badge bg-danger-100 text-danger-600">Disabled</span>
                @endif
            </div>
            <div class="card-body p-24">
                <div class="row g-4">
                    <div class="col-12">
                        <label class="form-label d-block">Popup Visibility</label>
                        <input type="hidden" name="status" value="0">
                        <label class="form-check form-switch d-inline-flex align-items-center gap-2 p-0">
                            <input type="checkbox" name="status" value="1" class="form-check-input m-0"
                                {{ $isEnabled ? 'checked' : '' }} {{ $canManage ? '' : 'disabled' }}>
                            <span class="form-check-label fw-semibold">Enable Home Page Popup</span>
                        </label>
                        <small class="text-secondary d-block mt-1">Turn off to hide the popup on the home page without deleting the uploaded image.</small>
                        @error('status')<span class="text-danger small d-block">{{ $message }}</span>@enderror
                    </div>

                    <div class="col-lg-6">
                        <label class="form-label">Popup Image</label>
                        <input type="file" name="image" id="homePopupImageInput" class="form-control"
                            accept="image/jpeg,image/png,image/webp" {{ $canManage ? '' : 'disabled' }}>
                        <small class="text-secondary d-block mt-1">Allowed formats: JPG, JPEG, PNG, WEBP. Max size: 4MB.</small>
                        @error('image')<span class="text-danger small d-block">{{ $message }}</span>@enderror

                        @if ($hasImage && $canManage)
                            <label class="form-check mt-3">
                                <input type="checkbox" name="remove_current_image" value="1" class="form-check-input">
                                <span class="form-check-label text-danger">Remove current popup image</span>
                            </label>
                            @error('remove_current_image')<span class="text-danger small d-block">{{ $message }}</span>@enderror
                        @endif
                    </div>

                    <div class="col-lg-6">
                        <label class="form-label d-block">Current Popup Preview</label>
                        <div class="border rounded-3 p-16 bg-light d-flex align-items-center justify-content-center" style="min-height: 220px;">
                            <img id="homePopupPreviewImg"
                                src="{{ $popup['image_url'] ?? '' }}"
                                alt="Home popup preview"
                                class="img-fluid rounded-2 {{ $hasImage ? '' : 'd-none' }}"
                                style="max-height: 260px; object-fit: contain;">
                            <span id="homePopupEmptyPreview" class="text-secondary {{ $hasImage ? 'd-none' : '' }}">
                                No popup image uploaded yet.
                            </span>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        @if ($canManage)
            <div class="card border-0 radius-12 mb-24">
                <div class="card-body p-24 text-end">
                    <button type="submit" class="btn btn-primary-600 px-32">Save Popup Settings</button>
                </div>
            </div>
        @endif
    </form>
@endsection

@push('scripts')
    <script>
        (function () {
            const input = document.getElementById('homePopupImageInput');
            const previewImg = document.getElementById('homePopupPreviewImg');
            const emptyText = document.getElementById('homePopupEmptyPreview');
            if (!input || !previewImg) return;

            input.addEventListener('change', function () {
                const file = this.files && this.files[0];
                if (!file) return;

                const reader = new FileReader();
                reader.onload = function (event) {
                    previewImg.src = event.target.result;
                    previewImg.classList.remove('d-none');
                    if (emptyText) emptyText.classList.add('d-none');
                };
                reader.readAsDataURL(file);
            });
        })();
    </script>
@endpush
