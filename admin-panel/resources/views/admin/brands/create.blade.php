@extends('layouts.admin')

@section('title', 'Create Brand')

@section('content')
<div class="page-header">
    <div class="d-flex flex-wrap justify-content-end align-items-center gap-3">
        <a href="{{ route('admin.brands.index', ['service_type' => $serviceType ?? $brand->service_type ?? 'grocery']) }}" class="btn btn-outline-primary rounded-3">Back</a>
    </div>
</div>

<form action="{{ route('admin.brands.store') }}" method="POST" enctype="multipart/form-data">
    @csrf
    @include('admin.brands._form')
    <div class="mt-4 text-end">
        <button class="btn btn-primary rounded-3 btn-lg">Create Brand</button>
    </div>
</form>
@endsection