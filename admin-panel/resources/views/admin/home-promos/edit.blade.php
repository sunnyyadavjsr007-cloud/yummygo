@extends('layouts.admin')

@section('title', 'Edit Home Promo')
@section('header', 'Edit Home Promo')

@section('content')
<div class="page-header">
    <div class="d-flex justify-content-end align-items-center flex-wrap gap-3">
        <a href="{{ route('admin.home-promos.index', ['service_type' => $serviceType ?? 'grocery']) }}" class="btn btn-outline-secondary">Back</a>
    </div>
</div>

<form method="POST" action="{{ route('admin.home-promos.update', $homePromo) }}" enctype="multipart/form-data">
    @csrf
    @method('PUT')
    @include('admin.home-promos._form')
    <div class="mt-4 d-flex gap-2">
        <button type="submit" class="btn btn-primary">Save Changes</button>
        <a href="{{ route('admin.home-promos.index', ['service_type' => $serviceType ?? 'grocery']) }}" class="btn btn-outline-secondary">Cancel</a>
    </div>
</form>
@endsection