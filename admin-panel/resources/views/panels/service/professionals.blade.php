@extends('layouts.panel')
@section('panel', 'service')
@section('title', 'Professionals')
@section('header', 'Service Professionals')
@section('subtitle', 'Technicians who fulfil bookings')

@section('content')
<div class="card mb-4"><div class="card-body">
    <h6 class="fw-bold mb-3">Add a professional</h6>
    <form method="POST" action="{{ route('admin.service-panel.professionals.store') }}" enctype="multipart/form-data" class="row g-2 align-items-end">
        @csrf
        <div class="col-md-3"><label class="form-label small mb-1">Name</label><input name="name" class="form-control form-control-sm" required></div>
        <div class="col-md-2"><label class="form-label small mb-1">Phone</label><input name="phone" class="form-control form-control-sm"></div>
        <div class="col-md-4"><label class="form-label small mb-1">Skills (none = all)</label>
            <select name="category_ids[]" multiple class="form-select form-select-sm" size="3">@foreach($categories as $c)<option value="{{ $c->id }}">{{ $c->name }}</option>@endforeach</select></div>
        <div class="col-md-2"><label class="form-label small mb-1">Photo</label><input name="photo" type="file" accept="image/*" class="form-control form-control-sm"></div>
        <input type="hidden" name="is_active" value="1">
        <div class="col-md-1"><button class="btn btn-pc btn-sm w-100">Add</button></div>
    </form>
</div></div>
<div class="card"><div class="card-body"><div class="table-responsive"><table class="table align-middle mb-0">
    <thead><tr><th>Name</th><th>Phone</th><th>Skills</th><th>Photo</th><th>Jobs</th><th>Rating</th><th>Active</th><th></th></tr></thead>
    <tbody>
    @forelse($pros as $p)
        <tr>
            
                <td><form id="rowform{{ $loop->index }}_1" method="POST" action="{{ route('admin.service-panel.professionals.update', $p) }}" enctype="multipart/form-data">@csrf @method('PUT')</form><input form="rowform{{ $loop->index }}_1" name="name" class="form-control form-control-sm" value="{{ $p->name }}"></td>
                <td><input form="rowform{{ $loop->index }}_1" name="phone" class="form-control form-control-sm" style="width:130px" value="{{ $p->phone }}"></td>
                <td><select form="rowform{{ $loop->index }}_1" name="category_ids[]" multiple class="form-select form-select-sm" size="3" style="min-width:170px">@foreach($categories as $c)<option value="{{ $c->id }}" @selected(in_array($c->id, (array) $p->category_ids))>{{ $c->name }}</option>@endforeach</select></td>
                <td>@if($p->photo_url)<img src="{{ $p->photo_url }}" style="height:30px;width:30px;object-fit:cover" class="rounded-circle me-1">@endif<input form="rowform{{ $loop->index }}_1" name="photo" type="file" accept="image/*" class="form-control form-control-sm d-inline-block" style="width:150px"></td>
                <td>{{ $p->jobs_completed }} <span class="text-muted small">({{ $p->bookings_count }} total)</span></td>
                <td>{{ number_format($p->rating, 1) }} ★</td>
                <td><div class="form-check form-switch"><input form="rowform{{ $loop->index }}_1" class="form-check-input" type="checkbox" name="is_active" value="1" @checked($p->is_active)></div></td>
                <td><button form="rowform{{ $loop->index }}_1" class="btn btn-sm btn-pc">Save</button></td>
            
            <td><form method="POST" action="{{ route('admin.service-panel.professionals.destroy', $p) }}" onsubmit="return confirm('Remove {{ $p->name }}?')">@csrf @method('DELETE')<button class="btn btn-sm btn-outline-danger"><i class="fas fa-trash"></i></button></form></td>
        </tr>
    @empty
        <tr><td colspan="9" class="text-center text-muted py-5">No professionals yet.</td></tr>
    @endforelse
    </tbody>
</table></div></div></div>
@endsection
