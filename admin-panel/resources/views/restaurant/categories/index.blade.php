@extends('layouts.restaurant')

@php
    $canManageMenu = auth()->user()->hasRestaurantPermission('manage_menu');
    $isFood = $serviceType === 'food';
    $items = $isFood ? 'Menu items' : 'Products';
@endphp

@section('title', 'My Categories')

@section('styles')
@include('admin.driver-requests._style')
@include('restaurant.partials._catalog-parity')
<style>.cat-th{width:46px;height:46px;border-radius:12px;object-fit:cover;background:#f1f5f9;border:1px solid #e5e7eb}.cat-sub-row td:first-child{padding-left:2.4rem}.cat-sub-row{background:#fafbfd}</style>
@endsection

@section('content')
<div class="sv-shell">
    @if(session('success'))<div class="alert alert-success border-0 rounded-3"><i class="fas fa-check-circle me-2"></i>{{ session('success') }}</div>@endif
    @if(session('error'))<div class="alert alert-danger border-0 rounded-3"><i class="fas fa-exclamation-circle me-2"></i>{{ session('error') }}</div>@endif

    <div class="sv-crumb">
        <div class="path">{{ $restaurant->name }} / My categories <span class="text-muted fw-normal">· shown only inside your store</span></div>
        @if($canManageMenu)<a href="{{ route('restaurant.categories.create') }}" class="btn btn-pc btn-sm"><i class="fas fa-plus me-1"></i> Add category</a>@endif
    </div>

    <div class="sv-kpis">
        <div class="sv-kpi"><span class="ic"><i class="fas fa-table-cells-large"></i></span><div class="l">Categories</div><div class="v">{{ $totals['main'] }}</div></div>
        <div class="sv-kpi"><span class="ic"><i class="fas fa-sitemap"></i></span><div class="l">Subcategories</div><div class="v">{{ $totals['sub'] }}</div></div>
        <div class="sv-kpi"><span class="ic"><i class="fas fa-eye-slash"></i></span><div class="l">Hidden</div><div class="v">{{ $totals['off'] }}</div></div>
    </div>

    <div class="sv-surface sv-filter"><div class="sv-body"><form method="GET" class="row g-3 align-items-end">
        <div class="col-md-5"><label class="form-label">Search</label><input name="search" value="{{ $search }}" class="form-control" placeholder="Category or subcategory"></div>
        <div class="col-md-3"><label class="form-label">Status</label><select name="status" class="form-select"><option value="">All</option><option value="active" @selected($status === 'active')>Shown</option><option value="off" @selected($status === 'off')>Hidden</option></select></div>
        <div class="col-md-2"><button class="btn btn-pc w-100" style="min-height:44px;border-radius:13px">Filter</button></div>
        <div class="col-md-2"><a href="{{ route('restaurant.categories.index') }}" class="btn btn-light w-100" style="min-height:44px;border-radius:13px">Reset</a></div>
    </form></div></div>

    <div class="sv-surface"><div class="table-responsive"><table class="table sv-table align-middle">
        <thead><tr><th>My category</th><th>Admin category</th>@if($isFood)<th>Cuisine</th>@else<th>Tax / Commission</th>@endif<th>{{ $items }}</th><th>Position</th><th>Status</th><th class="text-end">Actions</th></tr></thead><tbody>
        @forelse($rows as $row)
            <tr class="{{ $row->parent_id ? 'cat-sub-row' : '' }}">
                <td><a href="{{ route('restaurant.categories.show', $row->id) }}" class="d-flex align-items-center gap-3 text-decoration-none text-reset">
                    @if($row->parent_id)<i class="fas fa-turn-up fa-rotate-90 text-muted small"></i>@endif
                    @if($row->image)<img src="{{ \App\Services\MediaStorage::url($row->image) }}" class="cat-th" alt="">@else<span class="cat-th d-grid" style="place-items:center;color:#94a3b8"><i class="fas fa-image"></i></span>@endif
                    <span class="fw-bold">{{ $row->name }}@if($row->parent_id)<div class="small text-muted fw-normal">Under {{ $row->parent?->name }}</div>@endif</span></a></td>
                <td>{{ $global[$row->global_category_id] ?? '–' }}@if($row->global_subcategory_id)<div class="small text-muted">{{ $global[$row->global_subcategory_id] ?? '' }}</div>@endif</td>
                @if($isFood)<td>{{ $cuisines[$row->cuisine_id] ?? '–' }}</td>
                @else<td class="small">{{ $row->tax_rate !== null ? $row->tax_rate . '%' : '–' }} / {{ $row->commission_rate !== null ? $row->commission_rate . '%' : '–' }}</td>@endif
                <td>{{ $counts[$row->id] ?? 0 }}</td>
                <td>{{ $row->display_order }}</td>
                <td><span class="badge-st {{ $row->is_active ? 'ok' : '' }}">{{ $row->is_active ? 'Shown' : 'Hidden' }}</span></td>
                <td class="text-end text-nowrap">
                    <a href="{{ route('restaurant.categories.show', $row->id) }}" class="btn btn-sm btn-soft">View</a>
                    @if($canManageMenu)
                        @unless($row->parent_id)<a href="{{ route('restaurant.categories.create', ['parent_id' => $row->id]) }}" class="btn btn-sm btn-light" title="Add a subcategory">+ Sub</a>@endunless
                        <a href="{{ route('restaurant.categories.edit', $row->id) }}" class="btn btn-sm btn-light">Edit</a>
                        <form action="{{ route('restaurant.categories.destroy', $row->id) }}" method="POST" class="d-inline" onsubmit="return confirm('Delete {{ addslashes($row->name) }}?')">@csrf @method('DELETE')<button class="btn btn-sm btn-light"><i class="fas fa-trash"></i></button></form>
                    @endif
                </td>
            </tr>
        @empty
            <tr><td colspan="8"><div class="sv-empty"><i class="fas fa-table-cells-large"></i>No categories {{ $search || $status ? 'match these filters' : 'yet' }}.@if($canManageMenu)<div class="mt-2"><a href="{{ route('restaurant.categories.create') }}" class="btn btn-pc btn-sm">Add your first category</a></div>@endif</div></td></tr>
        @endforelse
        </tbody></table></div>
    </div>
</div>
@endsection
