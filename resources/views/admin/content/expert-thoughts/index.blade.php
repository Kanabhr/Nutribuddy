@extends('layouts.admin')

@php
    $title = 'Expert Thoughts';
    $subTitle = 'Content / Expert Thoughts';
@endphp

@section('content')
    <div class="card basic-data-table border-0 radius-12 mb-24">
        <div class="card-header bg-base border-bottom d-flex align-items-center justify-content-between py-16 px-24">
            <h5 class="card-title mb-0">Expert Thoughts</h5>
            @can('manage content', 'admin')
                <a href="{{ route('admin.expert-thoughts.create') }}" class="btn btn-sm btn-primary-600">Add Expert Thought</a>
            @endcan
        </div>
        <div class="card-body p-24">
            <div class="table-responsive">
                <table class="table bordered-table mb-0">
                    <thead>
                        <tr>
                            <th>Avatar</th>
                            <th>Expert Name</th>
                            <th>Role</th>
                            <th>Quote</th>
                            <th>Status</th>
                            <th>Order</th>
                            <th class="text-end">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($thoughts as $thought)
                            <tr>
                                <td>
                                    <img src="{{ $thought->image_url }}" alt="{{ $thought->name }}"
                                        class="w-48-px h-48-px rounded-circle border object-fit-cover">
                                </td>
                                <td class="fw-semibold">{{ $thought->name }}</td>
                                <td>
                                    <span class="badge bg-primary-100 text-primary-600">{{ $thought->role }}</span>
                                    <small class="text-secondary d-block mt-1">
                                        {{ \App\Models\ExpertThought::ICON_LABELS[$thought->role_icon_key] ?? ucfirst((string) $thought->role_icon_key) }}
                                    </small>
                                </td>
                                <td style="max-width: 340px;">{{ \Illuminate\Support\Str::limit($thought->quote, 110) }}</td>
                                <td>
                                    @if ($thought->status)
                                        <span class="badge bg-success-100 text-success-600">Active</span>
                                    @else
                                        <span class="badge bg-danger-100 text-danger-600">Inactive</span>
                                    @endif
                                </td>
                                <td>{{ $thought->sort_order }}</td>
                                <td class="text-end">
                                    @can('manage content', 'admin')
                                        <div class="d-flex justify-content-end gap-2">
                                            <a href="{{ route('admin.expert-thoughts.edit', $thought) }}" class="btn btn-sm btn-outline-success-600">Edit</a>
                                            <form method="POST" action="{{ route('admin.expert-thoughts.destroy', $thought) }}" class="d-inline"
                                                onsubmit="return confirm('Delete this expert thought?');">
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
                                <td colspan="7" class="text-center text-secondary py-32">No expert thoughts found. Add your first expert thought to show on the Podcast page.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            @if ($thoughts->hasPages())
                <div class="mt-24">{{ $thoughts->links() }}</div>
            @endif
        </div>
    </div>
@endsection
