@extends('layouts.restaurant')

@php
    $canManageMenu = auth()->user()->hasRestaurantPermission('manage_menu');
    $isFood = $serviceType === 'food';
    $cur = App\Models\AppSetting::sanitizedCurrencySymbol();
    $dec = App\Models\AppSetting::currencyDecimals();
    $img = $category->image ? \App\Services\MediaStorage::url($category->image) : null;
@endphp

@section('title', $category->name)

@section('styles')
@include('admin.driver-requests._style')
@include('restaurant.partials._catalog-parity')
<style>.cat-th{width:64px;height:64px;border-radius:16px;object-fit:cover;border:1px solid #e5e7eb}</style>
@endsection

@section('content')
<div class="sv-shell">
    @if(session('success'))<div class="alert alert-success border-0 rounded-3"><i class="fas fa-check-circle me-2"></i>{{ session('success') }}</div>@endif

    <div class="sv-crumb">
        <a href="{{ route('restaurant.categories.index') }}" class="btn btn-light btn-sm"><i class="fas fa-arrow-left me-1"></i> My categories</a>
        @if($canManageMenu)
            <div class="d-flex gap-2">
                @unless($category->parent_id)<a href="{{ route('restaurant.categories.create', ['parent_id' => $category->id]) }}" class="btn btn-light btn-sm">+ Subcategory</a>@endunless
                <a href="{{ route('restaurant.categories.edit', $category->id) }}" class="btn btn-pc btn-sm"><i class="fas fa-pen me-1"></i> Edit</a>
            </div>
        @endif
    </div>

    <div class="sv-kpis">
        <div class="sv-kpi"><span class="ic"><i class="fas fa-box-open"></i></span><div class="l">{{ $isFood ? 'Menu items' : 'Products' }}</div><div class="v">{{ $category->menu_items_count }}</div></div>
        <div class="sv-kpi"><span class="ic"><i class="fas fa-sitemap"></i></span><div class="l">Subcategories</div><div class="v">{{ $category->children->count() }}</div></div>
        <div class="sv-kpi"><span class="ic"><i class="fas fa-eye"></i></span><div class="l">Status</div><div class="v"><span class="badge-st {{ $category->is_active ? 'ok' : '' }}">{{ $category->is_active ? 'Shown' : 'Hidden' }}</span></div></div>
    </div>

    <div class="row g-3">
        <div class="col-lg-4">
            <div class="sv-surface"><div class="sv-head"><h5>Details</h5></div><div class="sv-body">
                @if($img)<img class="cat-th mb-3" src="{{ $img }}" alt="">@endif
                <dl class="sv-kv mb-0">
                    <dt>Name</dt><dd>{{ $category->name }}</dd>
                    <dt>Sits under</dt><dd>{{ $category->parent?->name ?? 'Main category' }}</dd>
                    <dt>Admin category</dt><dd>{{ $category->globalCategory?->name ?? '–' }}</dd>
                    <dt>Admin subcategory</dt><dd>{{ $category->globalSubcategory?->name ?? '–' }}</dd>
                    @if($isFood)<dt>Cuisine</dt><dd>{{ $category->cuisine?->name ?? '–' }}</dd>
                    @else<dt>Tax rate</dt><dd>{{ $category->tax_rate !== null ? $category->tax_rate . '%' : '–' }}</dd><dt>Commission</dt><dd>{{ $category->commission_rate !== null ? $category->commission_rate . '%' : '–' }}</dd>@endif
                    <dt>Position</dt><dd>{{ $category->display_order }}</dd>
                </dl>
            </div></div>
        </div>
        <div class="col-lg-8">
            @if($category->children->isNotEmpty())
                <div class="sv-surface mb-3"><div class="sv-head"><h5>Subcategories</h5></div><div class="table-responsive"><table class="table sv-table align-middle mb-0"><tbody>
                    @foreach($category->children as $child)<tr><td><a class="fw-semibold text-decoration-none" href="{{ route('restaurant.categories.show', $child->id) }}">{{ $child->name }}</a></td><td><span class="badge-st {{ $child->is_active ? 'ok' : '' }}">{{ $child->is_active ? 'Shown' : 'Hidden' }}</span></td>@if($canManageMenu)<td class="text-end"><a href="{{ route('restaurant.categories.edit', $child->id) }}" class="btn btn-sm btn-light">Edit</a></td>@endif</tr>@endforeach
                </tbody></table></div></div>
            @endif
            <div class="sv-surface"><div class="sv-head d-flex justify-content-between align-items-center"><h5>{{ $isFood ? 'Menu items' : 'Products' }} in this category</h5>@if($canManageMenu)<a href="{{ route('restaurant.menu.create') }}" class="btn btn-pc btn-sm">+ Add {{ $isFood ? 'item' : 'product' }}</a>@endif</div>
                <div class="table-responsive"><table class="table sv-table align-middle mb-0"><tbody>
                @forelse($products as $p)
                    <tr><td><a class="fw-semibold text-decoration-none" href="{{ route('restaurant.menu.show', $p->id) }}">{{ $p->name }}</a></td><td class="text-end">{{ $cur }}{{ number_format((float) $p->final_price, $dec) }}</td><td><span class="badge-st {{ $p->is_available ? 'ok' : '' }}">{{ $p->is_available ? 'Available' : 'Unavailable' }}</span></td></tr>
                @empty
                    <tr><td><div class="sv-empty py-3">Nothing in this category yet.</div></td></tr>
                @endforelse
                </tbody></table></div>
            </div>
        </div>
    </div>
</div>
@endsection
