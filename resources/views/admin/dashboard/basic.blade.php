@extends('layouts.admin')

@php
    $title = 'Dashboard';
    $subTitle = 'Welcome';
@endphp

{{-- Shown to admin users without dashboard permission. Keep sales, orders and customer figures off this page. --}}
@section('content')
    <div class="card bg-base border-0 radius-12 shadow-sm mb-24">
        <div class="card-body p-24">
            <h5 class="mb-1">Welcome, {{ $admin->name }}</h5>
            <p class="mb-0 text-secondary-light">
                Role: {{ $roleNames->isNotEmpty() ? $roleNames->implode(', ') : 'Not assigned' }}
            </p>
        </div>
    </div>

    <div class="row gy-4">
        @foreach ($shortcuts as $section => $items)
            <div class="col-xxl-4 col-md-6">
                <div class="card bg-base border-0 radius-12 shadow-sm h-100">
                    <div class="card-header bg-base border-bottom py-16 px-24">
                        <h6 class="mb-0">{{ $section }}</h6>
                    </div>
                    <div class="card-body p-24 d-flex flex-wrap gap-2">
                        @foreach ($items as $item)
                            <a href="{{ $item['url'] }}" class="btn btn-sm btn-outline-primary-600 radius-8">{{ $item['label'] }}</a>
                        @endforeach
                    </div>
                </div>
            </div>
        @endforeach
    </div>
@endsection
