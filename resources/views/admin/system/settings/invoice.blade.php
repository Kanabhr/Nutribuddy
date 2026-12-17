@extends('layouts.admin')
@php
    $title = 'Company & Invoice Settings';
    $subTitle = 'Manage seller company details, GST number, and 15-digit invoice numbering';
@endphp

@section('content')
    <div class="row g-4">
        <div class="col-12">
            <div class="card">
                <div class="card-header">
                    <h5 class="card-title mb-0">Company Details &amp; Tax Invoice Configuration</h5>
                </div>
                <div class="card-body">
                    <form action="{{ route('admin.ecommerce.settings.invoice.update') }}" method="POST">
                        @csrf
                        <div class="row g-3">
                            <div class="col-md-6">
                                <label class="form-label">Company Legal Name *</label>
                                <div class="icon-field">
                                    <span class="icon">
                                        <iconify-icon icon="solar:buildings-outline"></iconify-icon>
                                    </span>
                                    <input type="text" name="company_name"
                                        value="{{ old('company_name', $settings['company_name'] ?? '') }}"
                                        class="form-control" placeholder="e.g. NutriBuddy Kids Pvt. Ltd." required>
                                </div>
                                @error('company_name')
                                    <span class="text-danger small">{{ $message }}</span>
                                @enderror
                            </div>

                            <div class="col-md-6">
                                <label class="form-label">Store / Supplier State (Place of Supply) *</label>
                                <div class="icon-field">
                                    <span class="icon">
                                        <iconify-icon icon="solar:map-point-outline"></iconify-icon>
                                    </span>
                                    <select name="store_state" class="form-select form-control" required>
                                        @foreach ($states as $st)
                                            @php $stateName = is_array($st) ? ($st['name'] ?? '') : (string) $st; @endphp
                                            @if ($stateName !== '')
                                                <option value="{{ $stateName }}"
                                                    {{ old('store_state', $settings['store_state'] ?? '') === $stateName ? 'selected' : '' }}>
                                                    {{ $stateName }}</option>
                                            @endif
                                        @endforeach
                                    </select>
                                </div>
                                @error('store_state')
                                    <span class="text-danger small">{{ $message }}</span>
                                @enderror
                            </div>

                            <div class="col-12">
                                <div
                                    class="p-3 rounded-3 bg-neutral-50 border d-flex flex-wrap align-items-start justify-content-between gap-3">
                                    <div>
                                        <div class="fw-semibold text-dark text-sm mb-1">Inherited Contact &amp; Site Details
                                            (Single Source)</div>
                                        <div class="text-xs text-secondary-light d-flex flex-wrap gap-3">
                                            <span><strong>Phone:</strong> {{ $inheritedContact['phone'] ?? '' }}</span>
                                            <span><strong>Email:</strong> {{ $inheritedContact['email'] ?? '' }}</span>
                                            <span><strong>Website:</strong> {{ $inheritedContact['website'] ?? '' }}</span>
                                            <span><strong>Address:</strong> {{ $inheritedContact['address'] ?? '' }}</span>
                                        </div>
                                    </div>
                                    <div class="d-flex gap-2">
                                        <a href="{{ route('admin.ecommerce.side-section.index') }}"
                                            class="btn btn-sm btn-outline-primary-600">Edit Contact &amp; Address</a>
                                    </div>
                                </div>
                            </div>

                            <hr class="my-3">

                            <div class="col-12">
                                <h6 class="mb-1">GST &amp; Invoice Numbering</h6>
                            </div>

                            @include('admin.system.settings.partials.invoice-fields')

                            <div class="col-12 mt-4">
                                <button type="submit" class="btn btn-primary-600 px-32">Save Company &amp; Invoice
                                    Settings</button>
                            </div>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </div>
@endsection
