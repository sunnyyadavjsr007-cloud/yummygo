@extends('layouts.panel')
@section('panel', 'service')
@section('title', 'Services Catalogue')
@section('header', 'Services Catalogue')
@section('subtitle', 'Bookable services customers see in the app')

@section('content')
<div class="card mb-4"><div class="card-body">
    <h6 class="fw-bold mb-3">Add a service</h6>
    <form method="POST" action="{{ route('admin.service-panel.catalog.store') }}" enctype="multipart/form-data" class="row g-2">
        @csrf
        <div class="col-md-3"><label class="form-label small mb-1">Category</label>
            <select name="service_category_id" class="form-select form-select-sm" required>@foreach($categories as $c)<option value="{{ $c->id }}">{{ $c->name }}</option>@endforeach</select></div>
        <div class="col-md-4"><label class="form-label small mb-1">Name</label><input name="name" class="form-control form-control-sm" required placeholder="e.g. Split AC deep clean"></div>
        <div class="col-md-1"><label class="form-label small mb-1">Mins</label><input name="duration_mins" type="number" min="10" class="form-control form-control-sm" required value="60"></div>
        <div class="col-md-1"><label class="form-label small mb-1">Price {{ \App\Support\Currency::symbol() }}</label><input name="price" type="number" step="0.01" min="0" class="form-control form-control-sm" required></div>
        <div class="col-md-1"><label class="form-label small mb-1">MRP {{ \App\Support\Currency::symbol() }}</label><input name="mrp" type="number" step="0.01" min="0" class="form-control form-control-sm"></div>
        <div class="col-md-2"><label class="form-label small mb-1">Warranty (days)</label><input name="warranty_days" type="number" min="0" class="form-control form-control-sm" value="30"></div>
        <div class="col-md-5"><label class="form-label small mb-1">Description</label><input name="description" class="form-control form-control-sm"></div>
        <div class="col-md-4"><label class="form-label small mb-1">Inclusions (comma / new line)</label><input name="inclusions" class="form-control form-control-sm" placeholder="Foam wash, Gas check"></div>
        <div class="col-md-3"><label class="form-label small mb-1">Image</label><input name="image" type="file" accept="image/*" class="form-control form-control-sm"></div>
        <div class="col-12 d-flex gap-3 align-items-center">
            <div class="form-check"><input class="form-check-input" type="checkbox" name="is_popular" value="1" id="np"><label for="np" class="form-check-label small">Most booked</label></div>
            <input type="hidden" name="is_active" value="1">
            <button class="btn btn-pc btn-sm ms-auto">Add service</button>
        </div>
    </form>
</div></div>

<div class="card"><div class="card-body">
    <div class="d-flex gap-2 mb-3 flex-wrap">
        <a class="btn btn-sm {{ request('category') ? 'btn-outline-secondary' : 'btn-pc' }}" href="{{ route('admin.service-panel.catalog') }}">All</a>
        @foreach($categories as $c)<a class="btn btn-sm {{ request('category') == $c->id ? 'btn-pc' : 'btn-outline-secondary' }}" href="{{ route('admin.service-panel.catalog', ['category' => $c->id]) }}">{{ $c->name }}</a>@endforeach
    </div>
    <div class="table-responsive"><table class="table align-middle mb-0">
        <thead><tr><th>Service</th><th>Category</th><th>Mins</th><th>Price</th><th>MRP</th><th>Warranty</th><th>Popular</th><th>Active</th><th></th></tr></thead>
        <tbody>
        @forelse($items as $i)
            <tr>
                
                    <td style="min-width:240px"><form id="rowform{{ $loop->index }}_1" method="POST" action="{{ route('admin.service-panel.catalog.update', $i) }}" enctype="multipart/form-data">@csrf @method('PUT')</form><input form="rowform{{ $loop->index }}_1" name="name" class="form-control form-control-sm mb-1" value="{{ $i->name }}">
                        <input form="rowform{{ $loop->index }}_1" name="description" class="form-control form-control-sm mb-1" value="{{ $i->description }}" placeholder="Description">
                        <input form="rowform{{ $loop->index }}_1" name="inclusions" class="form-control form-control-sm mb-1" value="{{ implode(', ', (array) $i->inclusions) }}" placeholder="Inclusions">
                        @if($i->image_url)<img src="{{ $i->image_url }}" style="height:28px" class="rounded me-1">@endif<input form="rowform{{ $loop->index }}_1" name="image" type="file" accept="image/*" class="form-control form-control-sm d-inline-block" style="width:170px"></td>
                    <td><select form="rowform{{ $loop->index }}_1" name="service_category_id" class="form-select form-select-sm" style="width:150px">@foreach($categories as $c)<option value="{{ $c->id }}" @selected($i->service_category_id == $c->id)>{{ $c->name }}</option>@endforeach</select></td>
                    <td><input form="rowform{{ $loop->index }}_1" name="duration_mins" type="number" class="form-control form-control-sm" style="width:72px" value="{{ $i->duration_mins }}"></td>
                    <td><input form="rowform{{ $loop->index }}_1" name="price" type="number" step="0.01" class="form-control form-control-sm" style="width:90px" value="{{ $i->price }}"></td>
                    <td><input form="rowform{{ $loop->index }}_1" name="mrp" type="number" step="0.01" class="form-control form-control-sm" style="width:90px" value="{{ $i->mrp }}"></td>
                    <td><input form="rowform{{ $loop->index }}_1" name="warranty_days" type="number" class="form-control form-control-sm" style="width:72px" value="{{ $i->warranty_days }}"></td>
                    <td><div class="form-check form-switch"><input form="rowform{{ $loop->index }}_1" class="form-check-input" type="checkbox" name="is_popular" value="1" @checked($i->is_popular)></div></td>
                    <td><div class="form-check form-switch"><input form="rowform{{ $loop->index }}_1" class="form-check-input" type="checkbox" name="is_active" value="1" @checked($i->is_active)></div></td>
                    <td><button form="rowform{{ $loop->index }}_1" class="btn btn-sm btn-pc">Save</button></td>
                
                <td><form method="POST" action="{{ route('admin.service-panel.catalog.destroy', $i) }}" onsubmit="return confirm('Remove {{ $i->name }}?')">@csrf @method('DELETE')<button class="btn btn-sm btn-outline-danger"><i class="fas fa-trash"></i></button></form></td>
            </tr>
        @empty
            <tr><td colspan="9" class="text-center text-muted py-5">No services yet — add your first one above.</td></tr>
        @endforelse
        </tbody>
    </table></div>
    {{ $items->links() }}
</div></div>
@endsection
