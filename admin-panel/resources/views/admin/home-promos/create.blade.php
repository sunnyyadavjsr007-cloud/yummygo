@extends('layouts.admin')

@section('title', 'Create Home Promo')
@section('header', 'Create Home Promo')

@section('content')
<div class="page-header">
    <div class="d-flex justify-content-end align-items-center flex-wrap gap-3">
        <a href="{{ route('admin.home-promos.index', ['service_type' => $serviceType ?? 'grocery']) }}" class="btn btn-outline-secondary">Back</a>
    </div>
</div>

<form method="POST" action="{{ route('admin.home-promos.store') }}" enctype="multipart/form-data">
    @csrf
    @include('admin.home-promos._form')
    <div class="mt-4 d-flex gap-2">
        <button type="submit" class="btn btn-primary">Create Promo</button>
        <a href="{{ route('admin.home-promos.index', ['service_type' => $serviceType ?? 'grocery']) }}" class="btn btn-outline-secondary">Cancel</a>
    </div>
</form>
@endsection