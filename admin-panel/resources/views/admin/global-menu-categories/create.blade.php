@extends('layouts.admin')

@php($selectedParentId = old('parent_id', $category->parent_id))
@php($isSubcategoryForm = filled($selectedParentId))
@php($pageTitle = $isSubcategoryForm ? 'Create Global Subcategory' : 'Create Global Category')

@section('title', $pageTitle)
@section('header', $pageTitle)
@section('subtitle', (old('service_type', $category->service_type) ? ucfirst(old('service_type', $category->service_type)) : 'Service') . ' catalog structure')

@section('content')
<div class="page-header">
    <div class="d-flex justify-content-end align-items-center">
        <a href="{{ route('admin.global-menu-categories.index', ['service_type' => old('service_type', $category->service_type)]) }}" class="btn btn-light">Back</a>
    </div>
</div>

@include('admin.global-menu-categories._form', [
    'action' => route('admin.global-menu-categories.store'),
    'method' => 'POST',
    'submitLabel' => $isSubcategoryForm ? 'Create Subcategory' : 'Create Category',
])
@endsection