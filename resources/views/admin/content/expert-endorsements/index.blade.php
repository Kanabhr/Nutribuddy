@extends('layouts.admin')

@php
    $title = 'Pediatricians Say';
    $subTitle = 'Content & Reviews / Pediatricians Say';
    $canManage = auth('admin')->user()?->can('manage content');
    $statsRows = old('stats', $sectionSettings['stats_form_rows']);
@endphp

@section('content')
    <div class="card border-0 radius-12 mb-24">
        <div class="card-header bg-base border-bottom py-16 px-24 d-flex align-items-center justify-content-between">
            <div>
                <h5 class="card-title mb-1">Section Heading &amp; Highlight Stats</h5>
                <small class="text-secondary">Configure the "What Pediatricians Say" heading and the 3 metric counters displayed below the video on Product Detail pages.</small>
            </div>
        </div>
        <div class="card-body p-24">
            <form method="POST" action="{{ route('admin.expert-endorsements.settings.update') }}">
                @csrf
                @method('PUT')

                <div class="row g-3 mb-20">
                    <div class="col-md-4">
                        <label class="form-label">Section Eyebrow</label>
                        <input type="text" name="eyebrow" class="form-control" maxlength="120"
                            placeholder="{{ __('product.endorsements.eyebrow') }}"
                            value="{{ old('eyebrow', $sectionSettings['raw_eyebrow']) }}"
                            {{ $canManage ? '' : 'disabled' }}>
                        @error('eyebrow')<span class="text-danger small d-block">{{ $message }}</span>@enderror
                    </div>
                    <div class="col-md-8">
                        <label class="form-label">Section Heading <small class="text-secondary">(supports <code>&lt;span class="acc"&gt;...&lt;/span&gt;</code> for yellow highlight)</small></label>
                        <input type="text" name="title" class="form-control" maxlength="255"
                            placeholder='What &lt;span class="acc"&gt;Pediatricians&lt;/span&gt; Say'
                            value="{{ old('title', $sectionSettings['raw_title']) }}"
                            {{ $canManage ? '' : 'disabled' }}>
                        @error('title')<span class="text-danger small d-block">{{ $message }}</span>@enderror
                    </div>
                    <div class="col-12">
                        <label class="form-label">Section Subtitle</label>
                        <input type="text" name="subtitle" class="form-control" maxlength="500"
                            placeholder="{{ __('product.endorsements.subtitle', ['brand' => config('app.name')]) }}"
                            value="{{ old('subtitle', $sectionSettings['raw_subtitle']) }}"
                            {{ $canManage ? '' : 'disabled' }}>
                        @error('subtitle')<span class="text-danger small d-block">{{ $message }}</span>@enderror
                    </div>
                </div>

                <div class="border-top pt-20">
                    <label class="form-label fw-semibold mb-12 d-block">Metric Stats (Below Video Card)</label>
                    <div class="row g-3">
                        @foreach ($statsRows as $idx => $statRow)
                            <div class="col-md-4">
                                <div class="border rounded-3 p-16 bg-light h-100">
                                    <div class="fw-semibold small text-secondary mb-2">Stat #{{ $idx + 1 }}</div>
                                    <div class="mb-2">
                                        <input type="text" name="stats[{{ $idx }}][value]" class="form-control form-control-sm"
                                            maxlength="40" placeholder="e.g. 50+"
                                            value="{{ $statRow['value'] ?? '' }}"
                                            {{ $canManage ? '' : 'disabled' }}>
                                    </div>
                                    <div class="mb-2">
                                        <input type="text" name="stats[{{ $idx }}][label]" class="form-control form-control-sm"
                                            maxlength="80" placeholder="e.g. Pediatricians"
                                            value="{{ $statRow['label'] ?? '' }}"
                                            {{ $canManage ? '' : 'disabled' }}>
                                    </div>
                                    <div>
                                        <select name="stats[{{ $idx }}][color]" class="form-select form-select-sm" {{ $canManage ? '' : 'disabled' }}>
                                            @foreach ($colorOptions as $colorVal => $colorName)
                                                <option value="{{ $colorVal }}" @selected(($statRow['color'] ?? 'var(--pk)') === $colorVal)>{{ $colorName }}</option>
                                            @endforeach
                                        </select>
                                    </div>
                                </div>
                            </div>
                        @endforeach
                    </div>
                    @error('stats')<span class="text-danger small d-block mt-2">{{ $message }}</span>@enderror
                </div>

                @if ($canManage)
                    <div class="text-end mt-20">
                        <button type="submit" class="btn btn-primary-600 px-24">Save Section Settings</button>
                    </div>
                @endif
            </form>
        </div>
    </div>

    <div class="card basic-data-table border-0 radius-12 mb-24">
        <div class="card-header bg-base border-bottom d-flex flex-wrap align-items-center justify-content-between gap-3 py-16 px-24">
            <h5 class="card-title mb-0">Pediatricians Say Endorsements</h5>
            <div class="d-flex flex-wrap align-items-center gap-2">
                <form method="GET" action="{{ route('admin.expert-endorsements.index') }}" class="d-flex flex-wrap align-items-center gap-2">
                    <select name="scope" class="form-select form-select-sm" style="width: auto; min-width: 190px;" onchange="this.form.submit()">
                        <option value="">All Scopes</option>
                        <option value="global" @selected($selectedScope === 'global')>All Products (Global)</option>
                        @foreach ($products as $prod)
                            <option value="{{ $prod->id }}" @selected($selectedScope === (string) $prod->id)>{{ $prod->name }}</option>
                        @endforeach
                    </select>
                    <input type="text" name="search" class="form-control form-control-sm" style="width: 190px;"
                        placeholder="Search doctor or quote..." value="{{ $search }}">
                    <button type="submit" class="btn btn-sm btn-outline-primary-600">Filter</button>
                    @if ($selectedScope !== '' || $search !== '')
                        <a href="{{ route('admin.expert-endorsements.index') }}" class="btn btn-sm btn-light">Reset</a>
                    @endif
                </form>

                @can('manage content', 'admin')
                    <a href="{{ route('admin.expert-endorsements.create') }}" class="btn btn-sm btn-primary-600">Add Endorsement</a>
                @endcan
            </div>
        </div>
        <div class="card-body p-24">
            <div class="table-responsive">
                <table class="table bordered-table mb-0">
                    <thead>
                        <tr>
                            <th>Doctor / Expert</th>
                            <th>Applies To</th>
                            <th>Quote</th>
                            <th>Video Card</th>
                            <th>Status</th>
                            <th>Order</th>
                            <th class="text-end">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($endorsements as $endorsement)
                            <tr>
                                <td>
                                    <div class="fw-semibold">{{ $endorsement->name }}</div>
                                    @if (filled($endorsement->credentials))
                                        <small class="text-secondary d-block">{{ $endorsement->credentials }}</small>
                                    @endif
                                </td>
                                <td>
                                    @if ($endorsement->product)
                                        <span class="badge bg-primary-100 text-primary-600">{{ $endorsement->product->name }}</span>
                                    @else
                                        <span class="badge bg-info-100 text-info-600">All Products (Global)</span>
                                    @endif
                                </td>
                                <td style="max-width: 320px;">{{ \Illuminate\Support\Str::limit($endorsement->quote, 110) }}</td>
                                <td>
                                    @if (filled($endorsement->video_label) || filled($endorsement->video_url))
                                        <div class="small fw-medium">{{ $endorsement->video_label ?: 'Featured Video' }}</div>
                                        @if (filled($endorsement->video_url))
                                            <span class="badge bg-success-100 text-success-600 mt-1">
                                                {{ $endorsement->is_uploaded_video ? 'Uploaded Video' : 'Video URL Linked' }}
                                            </span>
                                        @else
                                            <span class="badge bg-warning-100 text-warning-600 mt-1">Preview Label Only</span>
                                        @endif
                                    @else
                                        <span class="text-secondary small">—</span>
                                    @endif
                                </td>
                                <td>
                                    @if ($endorsement->is_active)
                                        <span class="badge bg-success-100 text-success-600">Active</span>
                                    @else
                                        <span class="badge bg-danger-100 text-danger-600">Inactive</span>
                                    @endif
                                </td>
                                <td>{{ $endorsement->sort_order }}</td>
                                <td class="text-end">
                                    @can('manage content', 'admin')
                                        <div class="d-flex justify-content-end gap-2">
                                            <a href="{{ route('admin.expert-endorsements.edit', $endorsement) }}" class="btn btn-sm btn-outline-success-600">Edit</a>
                                            <form method="POST" action="{{ route('admin.expert-endorsements.destroy', $endorsement) }}" class="d-inline"
                                                onsubmit="return confirm('Delete this pediatrician endorsement?');">
                                                @csrf
                                                @method('DELETE')
                                                <button type="submit" class="btn btn-sm btn-outline-danger-600">Delete</button>
                                            </form>
                                        </div>
                                    @endcan
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="7" class="text-center text-secondary py-32">No pediatrician endorsements found. Add endorsements to display the "What Pediatricians Say" section on product pages.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            @if ($endorsements->hasPages())
                <div class="mt-24">{{ $endorsements->links() }}</div>
            @endif
        </div>
    </div>
@endsection
