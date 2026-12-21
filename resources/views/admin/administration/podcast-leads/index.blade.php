@extends('layouts.admin')

@php
    $title = 'Podcast Leads';
    $subTitle = 'Administration / Podcast Leads';
@endphp

@section('content')

    <div class="row g-3 mb-24">
        <div class="col-sm-6 col-xl-3">
            <div class="card border-0 radius-12 h-100">
                <div class="card-body p-20">
                    <span class="text-secondary small fw-semibold d-block mb-1">Total Podcast Leads</span>
                    <h4 class="mb-0 fw-bold">{{ $counts['total'] }}</h4>
                </div>
            </div>
        </div>
        <div class="col-sm-6 col-xl-3">
            <div class="card border-0 radius-12 h-100">
                <div class="card-body p-20">
                    <span class="text-secondary small fw-semibold d-block mb-1">Expert Questions</span>
                    <h4 class="mb-0 fw-bold text-primary-600">{{ $counts['questions'] }}</h4>
                </div>
            </div>
        </div>
        <div class="col-sm-6 col-xl-3">
            <div class="card border-0 radius-12 h-100">
                <div class="card-body p-20">
                    <span class="text-secondary small fw-semibold d-block mb-1">Guest Applications</span>
                    <h4 class="mb-0 fw-bold text-purple">{{ $counts['guests'] }}</h4>
                </div>
            </div>
        </div>
        <div class="col-sm-6 col-xl-3">
            <div class="card border-0 radius-12 h-100">
                <div class="card-body p-20">
                    <span class="text-secondary small fw-semibold d-block mb-1">New </span>
                    <h4 class="mb-0 fw-bold text-warning-main">{{ $counts['new'] }}</h4>
                </div>
            </div>
        </div>
    </div>

    <div class="card basic-data-table border-0 radius-12 mb-24">
        <div
            class="card-header bg-base border-bottom d-flex flex-wrap align-items-center justify-content-between gap-3 py-16 px-24">
            <div class="d-flex flex-wrap align-items-center gap-2">
                <h5 class="card-title mb-0 me-2">Podcast Leads Inbox</h5>
                <a href="{{ route('admin.ecommerce.podcast-leads.index') }}"
                    class="btn btn-sm {{ $selectedType === '' ? 'btn-primary-600' : 'btn-outline-primary-600' }}">
                    All ({{ $counts['total'] }})
                </a>
                <a href="{{ route('admin.ecommerce.podcast-leads.index', ['type' => 'question']) }}"
                    class="btn btn-sm {{ $selectedType === 'question' ? 'btn-primary-600' : 'btn-outline-primary-600' }}">
                    Expert Questions ({{ $counts['questions'] }})
                </a>
                <a href="{{ route('admin.ecommerce.podcast-leads.index', ['type' => 'guest']) }}"
                    class="btn btn-sm {{ $selectedType === 'guest' ? 'btn-primary-600' : 'btn-outline-primary-600' }}">
                    Guest Applications ({{ $counts['guests'] }})
                </a>
            </div>
        </div>

        <div class="card-body p-24">
            <div class="table-responsive">
                <table class="table bordered-table mb-0 align-middle">
                    <thead>
                        <tr>
                            <th>Type</th>
                            <th>Name &amp; Profile</th>
                            <th>Contact Info</th>
                            <th>Question / Discussion Topic</th>
                            <th>Status</th>
                            <th>Submitted</th>
                            <th class="text-end">Manage</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($leads as $lead)
                            @php
                                $statusBadge = match ($lead->status) {
                                    'new' => 'bg-info-100 text-info-600',
                                    'reviewed' => 'bg-warning-100 text-warning-600',
                                    'scheduled' => 'bg-primary-100 text-primary-600',
                                    'closed' => 'bg-success-100 text-success-600',
                                    default => 'bg-secondary-100 text-secondary-600',
                                };
                                $typeBadge = $lead->isGuest()
                                    ? 'bg-primary-100 text-primary-600'
                                    : 'bg-warning-100 text-warning-600';
                            @endphp
                            <tr>
                                <td>
                                    <span class="badge {{ $typeBadge }} px-10 py-6 text-nowrap">{{ $lead->typeLabel() }}</span>
                                </td>
                                <td>
                                    <div class="fw-semibold text-dark">{{ $lead->name ?: 'Anonymous Parent' }}</div>
                                    @if ($lead->isGuest() && $lead->expertise)
                                        <small class="text-secondary d-block">{{ $lead->expertise }}</small>
                                    @elseif (!$lead->isGuest() && $lead->child_age)
                                        <small class="text-secondary d-block">Child Age: {{ $lead->child_age }}</small>
                                    @endif
                                </td>
                                <td>
                                    @if ($lead->email || $lead->phone)
                                        @if ($lead->email)
                                            <div class="small fw-medium text-dark">{{ $lead->email }}</div>
                                        @endif
                                        @if ($lead->phone)
                                            <small class="text-secondary d-block">{{ $lead->phone }}</small>
                                        @endif
                                    @else
                                        <span class="text-secondary small">—</span>
                                    @endif
                                </td>
                                <td style="max-width: 340px;">
                                    <div class="text-dark small" style="white-space: pre-wrap;">{{ $lead->message }}</div>
                                    @if ($lead->admin_note)
                                        <small class="text-secondary d-block mt-1"><strong>Note:</strong>
                                            {{ $lead->admin_note }}</small>
                                    @endif
                                </td>
                                <td>
                                    <span class="badge {{ $statusBadge }} px-10 py-6">{{ $lead->statusLabel() }}</span>
                                </td>
                                <td>
                                    <small class="text-secondary">{{ $lead->created_at?->format('d M Y, h:i A') }}</small>
                                </td>
                                <td class="text-end">
                                    @can('manage administration')
                                        <form method="POST" action="{{ route('admin.ecommerce.podcast-leads.destroy', $lead) }}"
                                            class="d-inline" onsubmit="return confirm('Delete this podcast lead?');">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit" class="btn btn-sm btn-outline-danger-600">Delete</button>
                                        </form>
                                    @else
                                        <span class="text-secondary small">View only</span>
                                    @endcan
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="7" class="text-center text-secondary py-32">No podcast questions or guest
                                    applications submitted yet.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            @if ($leads->hasPages())
                <div class="mt-24">{{ $leads->links() }}</div>
            @endif
        </div>
    </div>
@endsection