@extends('layouts.restaurant')
@php
    $isEdit = $product->exists;
    $isFood = $serviceType === 'food';
    $title = $isEdit ? 'Edit ' . ($isFood ? 'menu item' : 'product') : 'Add ' . ($isFood ? 'menu item' : 'product');
    $formAction = $isEdit ? route('restaurant.menu.update', $product->id) : route('restaurant.menu.store');
    $backUrl = $isEdit ? route('restaurant.menu.show', $product->id) : route('restaurant.menu.index');
    $services = collect();
    $stores = collect();
@endphp
@section('title', $title)
@section('styles')
@include('admin.driver-requests._style')
@include('catalog._product-wizard-css')
@include('restaurant.partials._catalog-parity')
@endsection

@section('content')
<div class="sv-shell">
@if(session('error'))<div class="alert alert-danger rounded-3">{{ session('error') }}</div>@endif
@unless($isEdit)
    @if($globalMenuItems->isNotEmpty())
    <div class="sv-surface"><div class="sv-head"><h5>Start from the master catalogue</h5><div class="sub">Pick a ready-made {{ $isFood ? 'dish' : 'product' }}, set your price and you are done. Or fill the form below to make your own.</div></div>
        <div class="sv-body"><form action="{{ route('restaurant.menu.from-global') }}" method="POST" class="row g-3 align-items-end">@csrf
            <div class="col-lg-3"><label class="form-label">My category</label>
                <select name="category_id" class="form-select" required><option value="">Select</option>@foreach($categories as $c)<option value="{{ $c->id }}">{{ $c->parent_id ? '— ' : '' }}{{ $c->path_name }}</option>@endforeach</select></div>
            <div class="col-lg-3"><label class="form-label">{{ $isFood ? 'Menu item' : 'Product' }}</label>
                <select name="master_menu_item_id" class="form-select" required><option value="">Select {{ $isFood ? 'a dish' : 'a product' }}</option>@foreach($globalMenuItems as $g)<option value="{{ $g->id }}">{{ $g->name }}@if($g->subcategory_name) · {{ $g->subcategory_name }}@elseif($g->category_name) · {{ $g->category_name }}@endif @if($isFood)({{ $g->diet_label }})@endif</option>@endforeach</select></div>
            <div class="col-lg-1 col-6"><label class="form-label">Price</label><input type="number" name="price" min="0" step="any" class="form-control" required></div>
            <div class="col-lg-2 col-6"><label class="form-label">Offer price</label><input type="number" name="discounted_price" min="0" step="any" class="form-control"></div>
            @unless($isFood)<div class="col-lg-2 col-6"><label class="form-label">Stock</label><input type="number" name="stock_quantity" min="0" value="0" class="form-control"><input type="hidden" name="track_inventory" value="1"></div>@endunless
            <div class="col-lg-1 col-6"><input type="hidden" name="is_available" value="1"><button class="btn btn-pc w-100">Add</button></div>
        </form></div></div>
    @endif
@endunless
@include('catalog._product-wizard', ['mode' => 'store'])
</div>
@endsection

@section('scripts')
@include('catalog._product-wizard-js')
@endsection
