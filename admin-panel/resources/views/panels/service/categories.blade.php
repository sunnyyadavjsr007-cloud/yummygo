@extends('layouts.panel')
@section('panel', 'service')
@section('title', 'Service Categories')
@section('header', 'Service Categories')
@section('subtitle', 'AC & Appliances, Cleaning, Salon… (independent of the shopping category tree)')

@section('content')
<div class="card"><div class="card-body">
    <form method="POST" action="{{ route('admin.service-panel.categories.store') }}" enctype="multipart/form-data" class="row g-2 align-items-end mb-4 pb-3 border-bottom">
        @csrf
        <div class="col-md-3"><label class="form-label small mb-1">Name</label><input name="name" class="form-control form-control-sm" required placeholder="e.g. Pest Control"></div>
        <div class="col-md-2"><label class="form-label small mb-1">Icon key</label><input name="icon" class="form-control form-control-sm" placeholder="cleaning_services"></div>
        <div class="col-md-1"><label class="form-label small mb-1">Colour</label><input name="card_color" type="color" class="form-control form-control-sm form-control-color w-100" value="#EDE9FE"></div>
        <div class="col-md-3"><label class="form-label small mb-1">Image</label><input name="image" type="file" accept="image/*" class="form-control form-control-sm"></div>
        <div class="col-md-2"><label class="form-label small mb-1">Parent (optional)</label><select name="parent_id" class="form-select form-select-sm"><option value="">Top level</option>@foreach($categories->whereNull('parent_id') as $p)<option value="{{ $p->id }}">{{ $p->name }}</option>@endforeach</select></div>
        <div class="col-md-1"><label class="form-label small mb-1">Sort</label><input name="sort_order" type="number" min="0" class="form-control form-control-sm" value="0"></div>
        <input type="hidden" name="is_active" value="1">
        <div class="col-md-2"><button class="btn btn-pc btn-sm w-100">Add category</button></div>
    </form>
    <div class="table-responsive"><table class="table align-middle mb-0">
        <thead><tr><th>Name</th><th>Icon</th><th>Colour</th><th>Image</th><th>Parent</th><th>Sort</th><th>Services</th><th>Featured</th><th>Active</th><th></th></tr></thead>
        <tbody>
        @foreach($categories as $c)
            <tr>
                
                    <td><form id="rowform{{ $loop->index }}_1" method="POST" action="{{ route('admin.service-panel.categories.update', $c) }}" enctype="multipart/form-data">@csrf @method('PUT')</form><input form="rowform{{ $loop->index }}_1" name="name" class="form-control form-control-sm" value="{{ $c->name }}"></td>
                    <td><input form="rowform{{ $loop->index }}_1" name="icon" class="form-control form-control-sm" style="width:150px" value="{{ $c->icon }}"></td>
                    <td><input form="rowform{{ $loop->index }}_1" name="card_color" type="color" class="form-control form-control-sm form-control-color" value="{{ $c->card_color ?: '#EDE9FE' }}"></td>
                    <td>@if($c->image_url)<img src="{{ $c->image_url }}" style="height:34px" class="rounded me-1">@endif<input form="rowform{{ $loop->index }}_1" name="image" type="file" accept="image/*" class="form-control form-control-sm" style="width:170px"></td>
                    <td><select form="rowform{{ $loop->index }}_1" name="parent_id" class="form-select form-select-sm" style="width:140px"><option value="">Top level</option>@foreach($categories->whereNull('parent_id')->where('id', '!=', $c->id) as $p)<option value="{{ $p->id }}" @selected($c->parent_id === $p->id)>{{ $p->name }}</option>@endforeach</select></td>
                    <td><input form="rowform{{ $loop->index }}_1" name="sort_order" type="number" class="form-control form-control-sm" style="width:70px" value="{{ $c->sort_order }}"></td>
                    <td>{{ $c->items_count }}</td>
                    <td><div class="form-check form-switch"><input form="rowform{{ $loop->index }}_1" class="form-check-input" type="checkbox" name="is_featured" value="1" @checked($c->is_featured)></div></td>
                    <td><div class="form-check form-switch"><input form="rowform{{ $loop->index }}_1" class="form-check-input" type="checkbox" name="is_active" value="1" @checked($c->is_active)></div></td>
                    <td><button form="rowform{{ $loop->index }}_1" class="btn btn-sm btn-pc">Save</button></td>
                
                <td><form method="POST" action="{{ route('admin.service-panel.categories.destroy', $c) }}" onsubmit="return confirm('Delete {{ $c->name }}?')">@csrf @method('DELETE')<button class="btn btn-sm btn-outline-danger"><i class="fas fa-trash"></i></button></form></td>
            </tr>
        @endforeach
        </tbody>
    </table></div>
</div></div>
@endsection
