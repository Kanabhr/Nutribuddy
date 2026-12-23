@extends('layouts.admin')

@php
    $title = 'Dashboard';
    $subTitle = 'Welcome';
@endphp

{{-- Shown until an admin grants "dashboard" in Access Control. Keep sales, orders and customer figures off this page. --}}
@section('content')
    <div class="card bg-base border-0 radius-12 shadow-sm">
        <div class="card-body p-24 text-center">
            <h4 class="mb-0 py-40">Welcome to the NutriBuddy Panel</h4>
        </div>
    </div>
@endsection
