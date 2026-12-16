@php
    $isEdit = isset($thought);
    $selectedIcon = old('role_icon_key', $isEdit ? $thought->role_icon_key : 'shield');
@endphp

<form method="POST" action="{{ $formAction }}" enctype="multipart/form-data">
    @csrf
    @if ($isEdit)
        @method('PUT')
    @endif

    <div class="card border-0 radius-12 mb-24">
        <div class="card-header bg-base border-bottom py-16 px-24">
            <h5 class="card-title mb-0">Expert Details</h5>
        </div>
        <div class="card-body p-24">
            <div class="row g-3">
                <div class="col-md-6">
                    <label class="form-label">Expert Name <span class="text-danger">*</span></label>
                    <input type="text" name="name" class="form-control" required
                        placeholder="e.g. Dr. Seema Jani"
                        value="{{ old('name', $isEdit ? $thought->name : '') }}">
                    @error('name')<span class="text-danger small d-block">{{ $message }}</span>@enderror
                </div>
                <div class="col-md-6">
                    <label class="form-label">Role / Designation <span class="text-danger">*</span></label>
                    <input type="text" name="role" class="form-control" required
                        placeholder="e.g. Pediatrician, Pediatric Nutritionist"
                        value="{{ old('role', $isEdit ? $thought->role : '') }}">
                    @error('role')<span class="text-danger small d-block">{{ $message }}</span>@enderror
                </div>
                <div class="col-md-6">
                    <label class="form-label">Role Badge Icon <span class="text-danger">*</span></label>
                    <select name="role_icon_key" class="form-select" required>
                        @foreach ($iconOptions as $iconKey => $iconLabel)
                            <option value="{{ $iconKey }}" @selected($selectedIcon === $iconKey)>{{ $iconLabel }}</option>
                        @endforeach
                    </select>
                    @error('role_icon_key')<span class="text-danger small d-block">{{ $message }}</span>@enderror
                </div>
                <div class="col-md-6">
                    <label class="form-label">Expert Avatar Image (Optional)</label>
                    <input type="file" name="image" class="form-control" accept="image/jpeg,image/png,image/webp">
                    <small class="text-secondary d-block mt-1">If omitted, the default pediatrician avatar illustration is used.</small>
                    @if ($isEdit && $thought->image_path)
                        <div class="mt-12">
                            <img src="{{ $thought->image_url }}" alt="{{ $thought->name }}" class="w-80-px h-80-px rounded-circle border object-fit-cover">
                        </div>
                        <label class="form-check mt-2">
                            <input type="checkbox" name="remove_current_image" value="1" class="form-check-input">
                            <span class="form-check-label">Remove current image</span>
                        </label>
                    @endif
                    @error('image')<span class="text-danger small d-block">{{ $message }}</span>@enderror
                </div>
                <div class="col-12">
                    <label class="form-label">Thought / Quote <span class="text-danger">*</span></label>
                    <textarea name="quote" class="form-control" rows="3" required maxlength="1000"
                        placeholder="e.g. A healthy routine often supports a child more than quick fixes.">{{ old('quote', $isEdit ? $thought->quote : '') }}</textarea>
                    @error('quote')<span class="text-danger small d-block">{{ $message }}</span>@enderror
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
                    <input type="number" name="sort_order" class="form-control" value="{{ old('sort_order', $isEdit ? $thought->sort_order : 0) }}">
                    @error('sort_order')<span class="text-danger small d-block">{{ $message }}</span>@enderror
                </div>
                <div class="col-md-4">
                    <input type="hidden" name="status" value="0">
                    <label class="form-check form-switch d-flex align-items-center gap-2 p-0 mb-2">
                        <input type="checkbox" name="status" value="1" class="form-check-input m-0" {{ old('status', $isEdit ? $thought->status : true) ? 'checked' : '' }}>
                        <span class="form-check-label">Active</span>
                    </label>
                    @error('status')<span class="text-danger small d-block">{{ $message }}</span>@enderror
                </div>
            </div>
        </div>
    </div>

    <div class="card border-0 radius-12 mb-24">
        <div class="card-body p-24 text-end">
            <a href="{{ route('admin.expert-thoughts.index') }}" class="btn btn-light px-32 me-2">Cancel</a>
            <button type="submit" class="btn btn-primary-600 px-32">{{ $submitLabel }}</button>
        </div>
    </div>
</form>
