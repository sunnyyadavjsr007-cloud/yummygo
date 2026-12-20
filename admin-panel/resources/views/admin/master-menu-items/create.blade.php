@extends('layouts.admin')

@section('title', 'Create Global Menu Item')

@section('content')
<div class="page-header">
    <div class="d-flex justify-content-end align-items-center">
        <a href="{{ route('admin.master-menu-items.index', ['service_type' => $serviceType ?? 'grocery']) }}" class="btn btn-light">Back</a>
    </div>
</div>

@include('admin.master-menu-items.partials.form', [
    'action' => route('admin.master-menu-items.store'),
    'method' => 'POST',
])
@endsection
