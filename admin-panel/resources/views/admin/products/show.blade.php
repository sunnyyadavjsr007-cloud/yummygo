@extends('layouts.admin')
@php
    $isFood = $serviceType === 'food';
    $cur = App\Models\AppSetting::sanitizedCurrencySymbol();
    $dec = App\Models\AppSetting::currencyDecimals();
    $money = fn ($v) => $cur . number_format((float) $v, $dec);
    $imgs = collect($product->images ?? [])->map(fn ($i) => \Illuminate\Support\Str::startsWith($i, 'http') ? $i : App\Services\MediaStorage::url($i));
    $tone = ['approved' => 'ok', 'pending' => 'warn', 'rejected' => 'bad'];
@endphp
@section('title', $product->name)
@section('header', $product->name)
@section('styles') @include('admin.driver-requests._style')<style>.pw-thumb{width:96px;height:96px;object-fit:cover;border-radius:14px;border:1px solid #e5e7eb}.pw-main{width:100%;max-height:320px;object-fit:cover;border-radius:18px;background:#f1f5f9}</style>@endsection

@section('content')
<div class="sv-shell">
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2">
        <a href="{{ route('admin.products.index', ['service_type' => $serviceType]) }}" class="btn btn-light btn-sm"><i class="fas fa-arrow-left me-1"></i> Products</a>
        <div class="d-flex gap-2"><a href="{{ route('admin.products.edit', $product) }}" class="btn btn-pc btn-sm"><i class="fas fa-pen me-1"></i> Edit</a>
            <form method="POST" action="{{ route('admin.products.destroy', $product) }}" onsubmit="return confirm('Delete {{ addslashes($product->name) }}?')">@csrf @method('DELETE')<button class="btn btn-outline-danger btn-sm"><i class="fas fa-trash me-1"></i> Delete</button></form></div>
    </div>

    <div class="sv-kpis">
        <div class="sv-kpi"><span class="ic"><i class="fas fa-tag"></i></span><div class="l">Price</div><div class="v">{{ $money($product->discounted_price ?: $product->price) }}</div>@if($product->discounted_price)<div class="n"><s>{{ $money($product->price) }}</s></div>@endif</div>
        <div class="sv-kpi"><span class="ic"><i class="fas fa-cubes"></i></span><div class="l">{{ $isFood ? 'Orders' : 'Stock' }}</div><div class="v">{{ $isFood ? (int) $product->total_orders : ($product->track_inventory ? (int) $product->stock_quantity : 'Not tracked') }}</div></div>
        <div class="sv-kpi"><span class="ic"><i class="fas fa-star"></i></span><div class="l">Rating</div><div class="v">{{ number_format((float) $product->rating, 1) }}</div><div class="n"><a href="{{ route('admin.reviews.index', ['menu_item_id' => $product->id]) }}">{{ $reviewCount }} review(s)</a></div></div>
        <div class="sv-kpi"><span class="ic"><i class="fas fa-circle-check"></i></span><div class="l">Status</div><div class="v"><span class="badge-st {{ $tone[$product->approval_status] ?? '' }}">{{ ucfirst($product->approval_status ?? 'approved') }}</span></div><div class="n">{{ $product->is_available ? 'Available' : 'Hidden' }}</div></div>
    </div>

    <div class="row g-3">
        <div class="col-lg-7">
            <div class="sv-surface mb-3"><div class="sv-body">
                @if($imgs->isNotEmpty())<img class="pw-main mb-3" src="{{ $imgs->first() }}" alt="{{ $product->name }}">@if($imgs->count() > 1)<div class="d-flex flex-wrap gap-2">@foreach($imgs->slice(1) as $i)<img class="pw-thumb" src="{{ $i }}" alt="">@endforeach</div>@endif
                @else<div class="sv-empty"><i class="fas fa-image"></i>No pictures yet. <a href="{{ route('admin.products.edit', $product) }}">Add some</a>.</div>@endif
            </div></div>
            @if($product->description)<div class="sv-surface mb-3"><div class="sv-head"><h5>Description</h5></div><div class="sv-body">{!! nl2br(e($product->description)) !!}</div></div>@endif
            @if(! empty($product->variants) || ! empty($product->add_ons) || ! empty($product->color_variants))
                <div class="sv-surface"><div class="sv-head"><h5>Variants &amp; options</h5></div><div class="sv-body">
                    @foreach(['variants' => 'Variants', 'add_ons' => 'Add-ons'] as $k => $l)
                        @if(! empty($product->{$k}))<div class="fw-bold small mb-1">{{ $l }}</div><ul class="small">@foreach($product->{$k} as $o)<li>{{ $o['name'] ?? '' }}@if(isset($o['price']) && $o['price'] !== '' && $o['price'] !== null) · {{ $money($o['price']) }}@endif</li>@endforeach</ul>@endif
                    @endforeach
                    @if(! empty($product->color_variants))<div class="fw-bold small mb-1">Colours</div><div class="d-flex flex-wrap gap-2">@foreach($product->color_variants as $c)<span class="badge-st">{{ $c['name'] ?? '' }}</span>@endforeach</div>@endif
                </div></div>
            @endif
        </div>
        <div class="col-lg-5">
            <div class="sv-surface mb-3"><div class="sv-head"><h5>Details</h5></div><div class="sv-body"><dl class="sv-kv mb-0">
                <dt>Service</dt><dd>{{ ucfirst($serviceType) }}</dd>
                <dt>Store</dt><dd>{{ $product->restaurant?->name ?? '–' }}</dd>
                <dt>Category</dt><dd>{{ $product->category?->name ?? '–' }}</dd>
                @if($isFood)<dt>Cuisine</dt><dd>{{ $product->cuisine?->name ?? '–' }}</dd><dt>Food type</dt><dd>{{ ucfirst(str_replace('_', '-', $product->food_type ?? 'veg')) }}</dd><dt>Preparation</dt><dd>{{ $product->preparation_time }} min</dd>
                @else<dt>Brand</dt><dd>{{ $product->brand?->name ?? '–' }}</dd><dt>Unit</dt><dd>{{ $product->unit ?: '–' }}</dd><dt>Barcode</dt><dd>{{ $product->barcode ?: '–' }}</dd>@endif
                <dt>SKU</dt><dd>{{ $product->sku ?: '–' }}</dd>
                <dt>Tags</dt><dd>{{ $product->tags ? implode(', ', $product->tags) : '–' }}</dd>
            </dl></div></div>
            @if(! empty($product->custom_fields))
                <div class="sv-surface mb-3"><div class="sv-head"><h5>Attributes</h5></div><div class="sv-body"><dl class="sv-kv mb-0">@foreach($product->custom_fields as $k => $v)<dt>{{ $k }}</dt><dd>{{ $v }}</dd>@endforeach</dl></div></div>
            @endif
            <div class="sv-surface"><div class="sv-head"><h5>Search listing</h5></div><div class="sv-body"><div class="small text-muted">/products/{{ $product->slug ?: \Illuminate\Support\Str::slug($product->name) }}</div><div class="fw-bold" style="color:#1a0dab">{{ $product->seo_title ?: $product->name }}</div><div class="small">{{ $product->seo_description ?: \Illuminate\Support\Str::limit(strip_tags((string) $product->description), 150) }}</div></div></div>
        </div>
    </div>
</div>
@endsection
