@extends('layouts.admin')

@php
    $title = 'Add Pediatrician Endorsement';
    $subTitle = 'Content & Reviews / Pediatricians Say / Create';
    $formAction = route('admin.expert-endorsements.store');
    $submitLabel = 'Create Endorsement';
@endphp

@section('content')
    @include('admin.content.expert-endorsements._form')
@endsection
