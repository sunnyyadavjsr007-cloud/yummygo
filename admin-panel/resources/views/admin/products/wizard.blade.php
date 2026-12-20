@extends('layouts.admin')
@php
    $isEdit = $product->exists;
    $isFood = $serviceType === 'food';
    $title = $isEdit ? 'Edit ' . ($isFood ? 'menu item' : 'product') : 'Add ' . ($isFood ? 'menu item' : 'product');
    $formAction = $isEdit ? route('admin.products.update', $product) : route('admin.products.store');
    $backUrl = $isEdit ? route('admin.products.show', $product) : route('admin.products.index', ['service_type' => $serviceType]);
@endphp
@section('title', $title)
@section('header', $title)
@section('styles') @include('admin.driver-requests._style') @include('catalog._product-wizard-css') @endsection

@section('content')
@include('catalog._product-wizard', ['mode' => 'admin'])
@endsection

@section('scripts')
@include('catalog._product-wizard-js')
@endsection
