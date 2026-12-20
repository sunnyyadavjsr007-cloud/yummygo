@extends('layouts.admin')

@section('title', 'Edit Brand')
@section('subtitle', $brand->name)

@section('content')
<div class="page-header">
    <div class="d-flex flex-wrap justify-content-end align-items-center gap-3">
        <a href="{{ route('admin.brands.index', ['service_type' => $serviceType ?? $brand->service_type ?? 'grocery']) }}" class="btn btn-outline-primary rounded-3">Back</a>
    </div>
</div>

<form action="{{ route('admin.brands.update', $brand) }}" method="POST" enctype="multipart/form-data">
    @csrf
    @method('PUT')
    @include('admin.brands._form')
    <div class="mt-4 text-end">
        <button class="btn btn-primary rounded-3 btn-lg">Update Brand</button>
    </div>
</form>
@endsection