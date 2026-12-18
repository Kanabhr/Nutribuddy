@extends('layouts.admin')

@php
    $title = 'Edit Pediatrician Endorsement';
    $subTitle = 'Content & Reviews / Pediatricians Say / Edit';
    $formAction = route('admin.expert-endorsements.update', $endorsement);
    $submitLabel = 'Update Endorsement';
@endphp

@section('content')
    @include('admin.content.expert-endorsements._form', ['endorsement' => $endorsement])
@endsection
