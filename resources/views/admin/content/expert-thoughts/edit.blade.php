@extends('layouts.admin')

@php
    $title = 'Edit Expert Thought';
    $subTitle = 'Content / Expert Thoughts / Edit';
    $formAction = route('admin.expert-thoughts.update', $thought);
    $submitLabel = 'Update Expert Thought';
@endphp

@section('content')
    @include('admin.content.expert-thoughts._form', ['thought' => $thought])
@endsection
