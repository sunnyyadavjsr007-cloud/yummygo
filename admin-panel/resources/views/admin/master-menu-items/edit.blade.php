@extends('layouts.admin')

@section('title', 'Edit Global Menu Item')
@section('subtitle', $item->name)

@section('content')
<div class="page-header">
    <div class="d-flex justify-content-end align-items-center">
        <a href="{{ route('admin.master-menu-items.index', ['service_type' => $serviceType ?? $item->service_type ?? 'grocery']) }}" class="btn btn-light">Back</a>
    </div>
</div>

@include('admin.master-menu-items.partials.form', [
    'action' => route('admin.master-menu-items.update', $item),
    'method' => 'PUT',
])
@endsection
