@extends('layouts.restaurant')

@php
    $cur = App\Models\AppSetting::sanitizedCurrencySymbol();
    $dec = App\Models\AppSetting::currencyDecimals();
    $canManageMenu = auth()->user()->hasRestaurantPermission('manage_menu');
    $isProductService = $restaurant->service_type !== 'food';
    $noun = $isProductService ? 'product' : 'menu item';
    $tone = ['approved' => 'ok', 'pending' => 'warn', 'rejected' => 'bad'];
@endphp

@section('title', $isProductService ? 'Products' : 'Menu Items')

@section('styles')
@include('admin.driver-requests._style')
@include('restaurant.partials._catalog-parity')
<style>.pw-th{width:46px;height:46px;border-radius:12px;object-fit:cover;background:#f1f5f9;border:1px solid #e5e7eb}</style>
@endsection

@section('content')
<div class="sv-shell">
    @if(session('success'))<div class="alert alert-success border-0 rounded-3"><i class="fas fa-check-circle me-2"></i>{{ session('success') }}</div>@endif
    @if(session('error'))<div class="alert alert-danger border-0 rounded-3">{{ session('error') }}</div>@endif
    @if(session('upload_errors'))<div class="alert alert-warning border-0 rounded-3"><strong>Some rows were skipped:</strong><ul class="mb-0 mt-2">@foreach(session('upload_errors') as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif

    <div class="sv-crumb">
        <div class="path">{{ $restaurant->name }} / {{ $isProductService ? 'Products' : 'Menu' }}</div>
        @if($canManageMenu)
            <div class="d-flex gap-2">
                <button class="btn btn-light btn-sm" data-bs-toggle="modal" data-bs-target="#bulkUploadModal"><i class="fas fa-file-arrow-up me-1"></i> Bulk upload</button>
                <a href="{{ route('restaurant.menu.create') }}" class="btn btn-pc btn-sm"><i class="fas fa-plus me-1"></i> Add {{ $noun }}</a>
            </div>
        @endif
    </div>

    <div class="sv-kpis">
        @foreach([['Total', $stats['total'], 'fa-boxes-stacked'], ['Available', $stats['available'], 'fa-circle-check'], ['Unavailable', $stats['unavailable'], 'fa-circle-pause'], [$isProductService ? 'Waiting for admin' : 'Pending', $stats['pending'], 'fa-clock']] as [$label, $value, $icon])
            <div class="sv-kpi"><span class="ic"><i class="fas {{ $icon }}"></i></span><div class="l">{{ $label }}</div><div class="v">{{ number_format($value) }}</div></div>
        @endforeach
    </div>

    <div class="sv-surface sv-filter"><div class="sv-body"><form method="GET" action="{{ route('restaurant.menu.index') }}" class="row g-3 align-items-end">
        <div class="col-md-4"><label class="form-label">Search</label><input type="search" name="search" value="{{ $search }}" class="form-control" placeholder="{{ $isProductService ? 'Product, SKU or brand' : 'Dish or menu item' }}"></div>
        <div class="col-md-3"><label class="form-label">Category</label><select name="category_id" class="form-select"><option value="">All categories</option>@foreach($categories as $category)<option value="{{ $category->id }}" @selected($categoryId === $category->id)>{{ $category->parent_id ? '— ' : '' }}{{ $category->path_name }}</option>@endforeach</select></div>
        <div class="col-md-2"><label class="form-label">Availability</label><select name="availability" class="form-select">@foreach(['all' => 'All', 'available' => 'Available', 'unavailable' => 'Unavailable'] as $value => $label)<option value="{{ $value }}" @selected($availability === $value)>{{ $label }}</option>@endforeach</select></div>
        <div class="col-md-1"><button class="btn btn-pc w-100" style="min-height:44px;border-radius:13px">Go</button></div>
        <div class="col-md-2"><a href="{{ route('restaurant.menu.index') }}" class="btn btn-light w-100" style="min-height:44px;border-radius:13px">Reset</a></div>
    </form></div></div>

    <div class="sv-surface"><div class="table-responsive"><table class="table sv-table align-middle">
        <thead><tr><th>{{ $isProductService ? 'Product' : 'Item' }}</th><th>Category</th><th>{{ $isProductService ? 'Brand' : 'Type' }}</th><th>{{ $isProductService ? 'Stock' : 'Preparation' }}</th><th>Price</th><th>Status</th><th class="text-end">Actions</th></tr></thead><tbody>
        @forelse($menuItems as $item)
            @php $img = $item->image_url ?? null; @endphp
            <tr>
                <td><a href="{{ route('restaurant.menu.show', $item->id) }}" class="d-flex align-items-center gap-3 text-decoration-none text-reset">
                    @if($img)<img src="{{ $img }}" class="pw-th" alt="">@else<span class="pw-th d-grid" style="place-items:center;color:#94a3b8"><i class="fas {{ $isProductService ? 'fa-box' : 'fa-bowl-food' }}"></i></span>@endif
                    <span class="fw-bold">{{ $item->name }}<div class="small text-muted fw-normal">@if($isProductService)SKU: {{ $item->sku ?: 'Not set' }}@else{{ Str::limit($item->description ?: 'No description', 48) }}@endif</div></span></a></td>
                <td>{{ $item->category?->name ?? 'Uncategorized' }}</td>
                <td>{{ $isProductService ? ($item->brand?->name ?? 'Unbranded') : $item->diet_label }}</td>
                <td>@if($isProductService)@if($item->track_inventory)<span class="badge-st {{ ($item->stock_quantity ?? 0) > 0 ? 'ok' : 'bad' }}">{{ $item->stock_quantity ?? 0 }} left</span>@else<span class="badge-st">Not tracked</span>@endif @else{{ ($item->preparation_time ?? 0) }} min @endif</td>
                <td><div class="fw-bold">{{ $cur }}{{ number_format((float) $item->final_price, $dec) }}</div>@if($item->discounted_price)<div class="small text-muted text-decoration-line-through">{{ $cur }}{{ number_format((float) $item->price, $dec) }}</div>@endif</td>
                <td><span class="badge-st {{ $tone[$item->approval_status] ?? '' }}">{{ ucfirst($item->approval_status ?? 'approved') }}</span><div class="small text-muted">{{ $item->is_available ? 'Available' : 'Unavailable' }}</div></td>
                <td class="text-end text-nowrap">
                    <a href="{{ route('restaurant.menu.show', $item->id) }}" class="btn btn-sm btn-soft">View</a>
                    @if($canManageMenu)
                        <a href="{{ route('restaurant.menu.edit', $item->id) }}" class="btn btn-sm btn-light">Edit</a>
                        <button type="button" class="btn btn-sm btn-light" onclick="toggleAvailability({{ $item->id }})" title="Turn {{ $item->is_available ? 'off' : 'on' }}"><i class="fas fa-power-off"></i></button>
                        <form action="{{ route('restaurant.menu.destroy', $item->id) }}" method="POST" class="d-inline" onsubmit="return confirm('Delete {{ addslashes($item->name) }}?')">@csrf @method('DELETE')<button class="btn btn-sm btn-light"><i class="fas fa-trash"></i></button></form>
                    @endif
                </td>
            </tr>
        @empty
            <tr><td colspan="7"><div class="sv-empty"><i class="fas fa-box-open"></i>No {{ $isProductService ? 'products' : 'menu items' }} found.@if($canManageMenu)<div class="mt-2"><a href="{{ route('restaurant.menu.create') }}" class="btn btn-pc btn-sm">Add {{ $noun }}</a></div>@endif</div></td></tr>
        @endforelse
        </tbody></table></div>
        <div class="sv-body sv-pager">{{ $menuItems->links() }}</div>
    </div>
</div>

@if($canManageMenu)
<div class="modal fade" id="bulkUploadModal" tabindex="-1"><div class="modal-dialog modal-dialog-centered modal-lg"><div class="modal-content"><form action="{{ route('restaurant.menu.bulk-upload') }}" method="POST" enctype="multipart/form-data">@csrf
    <div class="modal-header"><div><h5 class="modal-title">Bulk upload {{ $isProductService ? 'products' : 'menu items' }}</h5><small class="text-muted">Use the template so the columns match.</small></div><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
    <div class="modal-body"><label class="form-label fw-semibold">CSV or Excel file</label><input type="file" name="csv_file" class="form-control" accept=".csv,.txt,.xlsx,.xls" required><div class="alert alert-light mt-3 mb-0">{{ $isProductService ? 'The product template uses brand, SKU, inventory and stock fields.' : 'The food template includes food type and preparation time.' }}</div></div>
    <div class="modal-footer"><a href="{{ route('restaurant.menu.template') }}" class="btn btn-outline-secondary me-auto"><i class="fas fa-download me-2"></i>Download template</a><button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button><button class="btn btn-success">Upload</button></div>
</form></div></div></div>
@endif
@endsection

@section('scripts')
<script>
function toggleAvailability(id){fetch(`/restaurant/menu/${id}/toggle-availability`,{method:'POST',headers:{'X-CSRF-TOKEN':document.querySelector('meta[name="csrf-token"]').content,'Accept':'application/json'}}).then(r=>r.json()).then(data=>{if(data.success)location.reload();else alert(data.message||'Unable to update item');}).catch(()=>alert('Unable to update item'));}
</script>
@endsection
