@extends('layouts.admin')
@php
    $img = fn ($p) => $p ? \App\Services\MediaStorage::url($p) : null;
    $cur = App\Models\AppSetting::sanitizedCurrencySymbol();
    $dec = App\Models\AppSetting::currencyDecimals();
@endphp
@section('title', $category->name)
@section('header', $category->name)
@section('styles') @include('admin.driver-requests._style')<style>.cat-banner{width:100%;max-height:180px;object-fit:cover;border-radius:18px}.cat-th{width:64px;height:64px;border-radius:16px;object-fit:cover;border:1px solid #e5e7eb}</style>@endsection

@section('content')
<div class="sv-shell">
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2">
        <a href="{{ route('admin.global-menu-categories.index', ['service_type' => $category->service_type]) }}" class="btn btn-light btn-sm"><i class="fas fa-arrow-left me-1"></i> Categories</a>
        <div class="d-flex gap-2">
            @unless($category->parent_id)<a href="{{ route('admin.global-menu-categories.create', ['service_type' => $category->service_type, 'parent_id' => $category->id]) }}" class="btn btn-light btn-sm">+ Subcategory</a>@endunless
            <a href="{{ route('admin.global-menu-categories.edit', $category) }}" class="btn btn-pc btn-sm"><i class="fas fa-pen me-1"></i> Edit</a>
        </div>
    </div>

    @if($img($category->banner))<img class="cat-banner" src="{{ $img($category->banner) }}" alt="">@endif

    <div class="sv-kpis">
        <div class="sv-kpi"><span class="ic"><i class="fas fa-layer-group"></i></span><div class="l">Service</div><div class="v" style="font-size:1.1rem">{{ $service?->name ?? ucfirst($category->service_type) }}</div></div>
        <div class="sv-kpi"><span class="ic"><i class="fas fa-box-open"></i></span><div class="l">Products</div><div class="v">{{ $counts[$category->id] ?? 0 }}</div></div>
        <div class="sv-kpi"><span class="ic"><i class="fas fa-sitemap"></i></span><div class="l">Subcategories</div><div class="v">{{ $category->children->count() }}</div></div>
        <div class="sv-kpi"><span class="ic"><i class="fas fa-eye"></i></span><div class="l">Status</div><div class="v"><span class="badge-st {{ $category->is_active ? 'ok' : '' }}">{{ $category->is_active ? 'Shown' : 'Hidden' }}</span></div>@if($category->is_featured)<div class="n">Featured</div>@endif</div>
    </div>

    <div class="row g-3">
        <div class="col-lg-5">
            <div class="sv-surface mb-3"><div class="sv-head"><h5>Details</h5></div><div class="sv-body">
                <div class="d-flex gap-3 mb-3">@if($img($category->image))<img class="cat-th" src="{{ $img($category->image) }}" alt="">@endif @if($img($category->icon))<img class="cat-th" src="{{ $img($category->icon) }}" alt="">@endif</div>
                <dl class="sv-kv mb-0">
                    <dt>Sits under</dt><dd>{{ $category->parent?->name ?? 'Top level' }}</dd>
                    <dt>Position</dt><dd>{{ $category->display_order }}</dd>
                    @if($category->service_type === 'food')<dt>Cuisine</dt><dd>{{ $category->cuisine?->name ?? '–' }}</dd>@endif
                    @if($category->service_type === 'grocery')<dt>Tax rate</dt><dd>{{ $category->tax_rate !== null ? $category->tax_rate . '%' : '–' }}</dd><dt>Commission</dt><dd>{{ $category->commission_rate !== null ? $category->commission_rate . '%' : '–' }}</dd>@endif
                    @if($category->service_type !== 'food')<dt>Attribute set</dt><dd>{{ $attributeSet?->name ?? '–' }}</dd><dt>Header</dt><dd>{{ $category->header_bg_color ?: '–' }}</dd>@endif
                    <dt>Description</dt><dd>{{ $category->description ?: '–' }}</dd>
                    @if($category->search_hints)<dt>Search phrases</dt><dd>{{ implode(' · ', $category->search_hints) }}</dd>@endif
                </dl></div></div>
            <div class="sv-surface"><div class="sv-head"><h5>Search listing</h5></div><div class="sv-body"><div class="small text-muted">/category/{{ $category->slug }}</div><div class="fw-bold" style="color:#1a0dab">{{ $category->seo_title ?: $category->name }}</div><div class="small">{{ $category->seo_description ?: \Illuminate\Support\Str::limit((string) $category->description, 150) }}</div></div></div>
        </div>
        <div class="col-lg-7">
            @if($category->children->isNotEmpty())
                <div class="sv-surface mb-3"><div class="sv-head"><h5>Subcategories</h5></div><div class="table-responsive"><table class="table sv-table align-middle mb-0"><tbody>
                    @foreach($category->children as $child)<tr><td><a class="fw-semibold text-decoration-none" href="{{ route('admin.global-menu-categories.show', $child) }}">{{ $child->name }}</a></td><td>{{ $counts[$child->id] ?? 0 }} products</td><td><span class="badge-st {{ $child->is_active ? 'ok' : '' }}">{{ $child->is_active ? 'Shown' : 'Hidden' }}</span></td><td class="text-end"><a href="{{ route('admin.global-menu-categories.edit', $child) }}" class="btn btn-sm btn-light">Edit</a></td></tr>@endforeach
                </tbody></table></div></div>
            @endif
            <div class="sv-surface"><div class="sv-head d-flex justify-content-between"><h5>Latest products</h5><a href="{{ route('admin.products.create', ['service_type' => $category->service_type]) }}" class="btn btn-pc btn-sm">+ Add product</a></div><div class="table-responsive"><table class="table sv-table align-middle mb-0"><tbody>
                @forelse($products as $p)<tr><td><a class="fw-semibold text-decoration-none" href="{{ route('admin.products.show', $p) }}">{{ $p->name }}</a><div class="small text-muted">{{ $p->restaurant?->name }}</div></td><td class="text-end">{{ $cur }}{{ number_format((float) $p->final_price, $dec) }}</td></tr>
                @empty<tr><td><div class="sv-empty py-3">No products in this category yet.</div></td></tr>@endforelse
            </tbody></table></div></div>
        </div>
    </div>
</div>
@endsection
