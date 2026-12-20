@extends('layouts.admin')

@section('title', 'Manage Categories')
@section('header', 'Manage Categories')
@section('styles') @include('admin.driver-requests._style')<style>.cat-th{width:46px;height:46px;border-radius:12px;object-fit:cover;background:#f1f5f9;border:1px solid #e5e7eb}.cat-sub{display:flex;flex-wrap:wrap;gap:6px}.cat-sub a{padding:3px 10px;border-radius:99px;background:#f1f5f9;color:#334155;font-size:12px;font-weight:600;text-decoration:none}.cat-sub a.off{opacity:.5;text-decoration:line-through}</style>@endsection

@section('content')
@php
    $svcName = $services->pluck('name', 'slug');
    $tab = fn ($slug) => route('admin.global-menu-categories.index', array_filter(['service_type' => $slug, 'q' => $q, 'status' => $status]));
    $addService = $selectedService ?: ($services->first()?->slug ?? 'grocery');
@endphp
<div class="sv-shell">
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2">
        <div class="d-flex flex-wrap gap-2">
            <a class="btn btn-sm rounded-pill {{ $selectedService === '' ? 'btn-pc' : 'btn-soft' }}" href="{{ $tab('') }}">All services · {{ $perService->sum() }}</a>
            @foreach($services as $s)<a class="btn btn-sm rounded-pill {{ $selectedService === $s->slug ? 'btn-pc' : 'btn-soft' }}" href="{{ $tab($s->slug) }}">{{ $s->name }} · {{ $perService[$s->slug] ?? 0 }}</a>@endforeach
        </div>
        <a href="{{ route('admin.global-menu-categories.create', ['service_type' => $addService]) }}" class="btn btn-pc btn-sm"><i class="fas fa-plus me-1"></i> Add category{{ $selectedService ? ' to ' . ($svcName[$selectedService] ?? $selectedService) : '' }}</a>
    </div>

    <div class="sv-kpis">
        <div class="sv-kpi"><span class="ic"><i class="fas fa-table-cells-large"></i></span><div class="l">Main categories</div><div class="v">{{ $totals['main'] }}</div></div>
        <div class="sv-kpi"><span class="ic"><i class="fas fa-sitemap"></i></span><div class="l">Subcategories</div><div class="v">{{ $totals['sub'] }}</div></div>
        <div class="sv-kpi"><span class="ic"><i class="fas fa-eye-slash"></i></span><div class="l">Hidden</div><div class="v">{{ $totals['off'] }}</div></div>
    </div>

    <div class="sv-surface sv-filter"><div class="sv-body"><form method="GET" class="row g-3 align-items-end">
        <input type="hidden" name="service_type" value="{{ $selectedService }}">
        <div class="col-md-5"><label class="form-label">Search</label><input name="q" value="{{ $q }}" class="form-control" placeholder="Category or subcategory"></div>
        <div class="col-md-3"><label class="form-label">Status</label><select name="status" class="form-select"><option value="">All</option><option value="active" @selected($status === 'active')>Shown</option><option value="off" @selected($status === 'off')>Hidden</option></select></div>
        <div class="col-md-2"><button class="btn btn-pc w-100" style="min-height:44px;border-radius:13px">Filter</button></div>
        <div class="col-md-2"><a href="{{ route('admin.global-menu-categories.index', array_filter(['service_type' => $selectedService])) }}" class="btn btn-light w-100" style="min-height:44px;border-radius:13px">Reset</a></div>
    </form></div></div>

    <div class="sv-surface"><div class="table-responsive"><table class="table sv-table align-middle">
        <thead><tr><th>Category</th>@if($selectedService === '')<th>Service</th>@endif<th>Subcategories</th><th>Products</th><th>Status</th><th class="text-end">Actions</th></tr></thead><tbody>
        @forelse($categories as $category)
            <tr>
                <td><a href="{{ route('admin.global-menu-categories.show', $category) }}" class="d-flex align-items-center gap-3 text-decoration-none text-reset">
                    @if($category->image)<img src="{{ \App\Services\MediaStorage::url($category->image) }}" class="cat-th" alt="">@else<span class="cat-th d-grid" style="place-items:center;color:#94a3b8"><i class="fas fa-image"></i></span>@endif
                    <span class="fw-bold">{{ $category->name }}@if($category->is_featured) <i class="fas fa-star text-warning small"></i>@endif<div class="small text-muted fw-normal">{{ \Illuminate\Support\Str::limit($category->description, 70) ?: '#' . $category->display_order }}</div></span></a></td>
                @if($selectedService === '')<td>{{ $svcName[$category->service_type] ?? ucfirst($category->service_type) }}</td>@endif
                <td><div class="cat-sub">@forelse($category->children as $child)<a href="{{ route('admin.global-menu-categories.show', $child) }}" class="{{ $child->is_active ? '' : 'off' }}">{{ $child->name }}</a>@empty<span class="text-muted small">None</span>@endforelse</div></td>
                <td>{{ $counts[$category->id] ?? 0 }}</td>
                <td><span class="badge-st {{ $category->is_active ? 'ok' : '' }}">{{ $category->is_active ? 'Shown' : 'Hidden' }}</span></td>
                <td class="text-end text-nowrap">
                    <a href="{{ route('admin.global-menu-categories.show', $category) }}" class="btn btn-sm btn-soft">View</a>
                    <a href="{{ route('admin.global-menu-categories.create', ['service_type' => $category->service_type, 'parent_id' => $category->id]) }}" class="btn btn-sm btn-light" title="Add a subcategory">+ Sub</a>
                    <a href="{{ route('admin.global-menu-categories.edit', $category) }}" class="btn btn-sm btn-light">Edit</a>
                    <form action="{{ route('admin.global-menu-categories.destroy', $category) }}" method="POST" class="d-inline" onsubmit="return confirm('Delete {{ addslashes($category->name) }}? Its subcategories become top-level categories.')">@csrf @method('DELETE')<button class="btn btn-sm btn-light"><i class="fas fa-trash"></i></button></form>
                </td>
            </tr>
        @empty
            <tr><td colspan="{{ $selectedService === '' ? 6 : 5 }}"><div class="sv-empty"><i class="fas fa-table-cells-large"></i>No categories {{ $q || $status ? 'match these filters' : 'yet' }}.<div class="mt-2"><a href="{{ route('admin.global-menu-categories.create', ['service_type' => $addService]) }}" class="btn btn-pc btn-sm">Add a category</a></div></div></td></tr>
        @endforelse
        </tbody></table></div>
        <div class="sv-body sv-pager">{{ $categories->links() }}</div>
    </div>
</div>
@endsection
