@extends('layouts.admin')

@php
    $title = 'Add Expert Thought';
    $subTitle = 'Content / Expert Thoughts / Create';
    $formAction = route('admin.expert-thoughts.store');
    $submitLabel = 'Create Expert Thought';
@endphp

@section('content')
    @include('admin.content.expert-thoughts._form')
@endsection
