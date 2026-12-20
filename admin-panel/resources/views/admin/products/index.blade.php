@extends('layouts.admin')

@section('title', 'Manage Products')
@section('header', 'Manage Products')
@section('styles') @include('admin.driver-requests._style')<style>.pw-th{width:46px;height:46px;border-radius:12px;object-fit:cover;background:#f1f5f9;border:1px solid #e5e7eb}</style>@endsection

@section('content')
@php
    $cur = App\Models\AppSetting::sanitizedCurrencySymbol();
    $dec = App\Models\AppSetting::currencyDecimals();
    $tone = ['approved' => 'ok', 'pending' => 'warn', 'rejected' => 'bad'];
    $tab = fn ($svc) => route('admin.products.index', ['service_type' => $svc, 'approval_status' => $approval, 'search' => $search]);
    $addService = $serviceType === 'all' ? null : $serviceType;
@endphp
<div class="sv-shell">
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2">
        <div class="d-flex flex-wrap gap-2">
            <a class="btn btn-sm rounded-pill {{ $serviceType === 'all' ? 'btn-pc' : 'btn-soft' }}" href="{{ $tab('all') }}">All services</a>
            @foreach($services as $s)<a class="btn btn-sm rounded-pill {{ $serviceType === $s->slug ? 'btn-pc' : 'btn-soft' }}" href="{{ $tab($s->slug) }}">{{ $s->name }}</a>@endforeach
        </div>
        <a href="{{ route('admin.products.create', array_filter(['service_type' => $addService])) }}" class="btn btn-pc btn-sm"><i class="fas fa-plus me-1"></i> Add {{ $serviceType === 'food' ? 'menu item' : 'product' }}</a>
    </div>

    <div class="sv-surface sv-filter"><div class="sv-body"><form method="GET" class="row g-3 align-items-end">
        <input type="hidden" name="service_type" value="{{ $serviceType }}">
        <div class="col-md-3"><label class="form-label">Store</label><select name="store_id" class="form-select"><option value="">All stores</option>@foreach($stores as $store)<option value="{{ $store->id }}" @selected($storeId === $store->id)>{{ $store->name }}@if($serviceType === 'all' && $store->service_type) ({{ Illuminate\Support\Str::headline($store->service_type) }})@endif</option>@endforeach</select></div>
        <div class="col-md-2"><label class="form-label">Approval</label><select name="approval_status" class="form-select">@foreach(['approved' => 'Approved', 'pending' => 'Pending', 'rejected' => 'Rejected', 'all' => 'All'] as $k => $l)<option value="{{ $k }}" @selected($approval === $k)>{{ $l }}</option>@endforeach</select></div>
        <div class="col-md-4"><label class="form-label">Search</label><input type="search" name="search" value="{{ $search }}" class="form-control" placeholder="Product, SKU, brand, store"></div>
        <div class="col-md-1"><button class="btn btn-pc w-100" style="min-height:44px;border-radius:13px">Go</button></div>
        <div class="col-md-2"><a href="{{ route('admin.products.index') }}" class="btn btn-light w-100" style="min-height:44px;border-radius:13px">Reset</a></div>
    </form></div></div>

    <div class="sv-surface"><div class="table-responsive"><table class="table sv-table align-middle">
        <thead><tr><th>Product</th><th>Store</th>@if($serviceType === 'all')<th>Service</th>@endif<th>Category</th><th>{{ $serviceType === 'food' ? 'Cuisine' : 'Brand' }}</th><th>Stock</th><th>Price</th><th>Status</th><th class="text-end">Actions</th></tr></thead><tbody>
        @forelse($products as $product)
            @php $img = $product->image_url ?? null; @endphp
            <tr>
                <td><a href="{{ route('admin.products.show', $product) }}" class="d-flex align-items-center gap-3 text-decoration-none text-reset">
                    @if($img)<img src="{{ $img }}" class="pw-th" alt="">@else<span class="pw-th d-grid" style="place-items:center;color:#94a3b8"><i class="fas fa-image"></i></span>@endif
                    <span class="fw-bold">{{ $product->name }}<div class="small text-muted fw-normal">SKU: {{ $product->sku ?: 'Not set' }}</div></span></a></td>
                <td>{{ $product->restaurant?->name ?? '–' }}</td>
                @if($serviceType === 'all')<td>{{ $product->restaurant?->service_type ? Illuminate\Support\Str::headline($product->restaurant->service_type) : '–' }}</td>@endif
                <td>{{ $product->category?->name ?? '–' }}</td>
                <td>{{ ($product->restaurant?->service_type === 'food' ? $product->cuisine?->name : $product->brand?->name) ?? '–' }}</td>
                <td>@if($product->track_inventory)<span class="badge-st {{ ($product->stock_quantity ?? 0) > 0 ? 'ok' : 'bad' }}">{{ $product->stock_quantity ?? 0 }} left</span>@else<span class="badge-st">Not tracked</span>@endif</td>
                <td><div class="fw-bold">{{ $cur }}{{ number_format((float) $product->final_price, $dec) }}</div>@if($product->discounted_price)<div class="small text-muted text-decoration-line-through">{{ $cur }}{{ number_format((float) $product->price, $dec) }}</div>@endif</td>
                <td><span class="badge-st {{ $tone[$product->approval_status] ?? '' }}">{{ ucfirst($product->approval_status ?? 'approved') }}</span><div class="small text-muted">{{ $product->is_available ? 'Available' : 'Unavailable' }}</div></td>
                <td class="text-end text-nowrap"><a href="{{ route('admin.products.show', $product) }}" class="btn btn-sm btn-soft">View</a> <a href="{{ route('admin.products.edit', $product) }}" class="btn btn-sm btn-light">Edit</a></td>
            </tr>
        @empty
            <tr><td colspan="{{ $serviceType === 'all' ? 9 : 8 }}"><div class="sv-empty"><i class="fas fa-box-open"></i>No products found.<div class="mt-2"><a href="{{ route('admin.products.create', array_filter(['service_type' => $addService])) }}" class="btn btn-pc btn-sm">Add a product</a></div></div></td></tr>
        @endforelse
        </tbody></table></div>
        <div class="sv-body sv-pager">{{ $products->links() }}</div>
    </div>
</div>
@endsection
