@extends('layouts.admin')

@section('title', 'Edit Home Section')
@section('header', 'Edit Home Section')

@section('content')
@include('admin.home-sections._builder_form_styles')
<div class="home-section-editor-page">
<div class="page-header">
    <div class="d-flex justify-content-end align-items-center">
        <a href="{{ route('admin.home-sections.index', ['service_type' => $serviceType ?? 'food']) }}" class="btn btn-outline-secondary">Back</a>
    </div>
</div>

<form method="POST" action="{{ route('admin.home-sections.update', $homeSection) }}" enctype="multipart/form-data">
    @csrf
    @method('PUT')
    @include('admin.home-sections._form')
    <div class="mt-4">
        <button type="submit" class="btn btn-primary">Save Changes</button>
    </div>
</form>
</div>
@endsection
