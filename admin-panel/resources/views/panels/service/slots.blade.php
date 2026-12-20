@extends('layouts.panel')
@section('panel', 'service')
@section('title', 'Time Slots')
@section('header', 'Booking Time Slots')
@section('subtitle', 'Daily slot windows and how many bookings each can take')

@section('content')
<div class="card"><div class="card-body">
    <form method="POST" action="{{ route('admin.service-panel.slots.store') }}" class="row g-2 align-items-end mb-4 pb-3 border-bottom">
        @csrf
        <div class="col-md-2"><label class="form-label small mb-1">Starts</label><input name="start_time" type="time" class="form-control form-control-sm" required value="08:00"></div>
        <div class="col-md-2"><label class="form-label small mb-1">Ends</label><input name="end_time" type="time" class="form-control form-control-sm" required value="10:00"></div>
        <div class="col-md-2"><label class="form-label small mb-1">Capacity / day</label><input name="capacity" type="number" min="1" class="form-control form-control-sm" required value="5"></div>
        <input type="hidden" name="is_active" value="1">
        <div class="col-md-2"><button class="btn btn-pc btn-sm w-100">Add slot</button></div>
    </form>
    <div class="table-responsive"><table class="table align-middle mb-0">
        <thead><tr><th>Label</th><th>Starts</th><th>Ends</th><th>Capacity / day</th><th>Active</th><th></th></tr></thead>
        <tbody>
        @forelse($slots as $s)
            <tr>
                
                    <td class="fw-semibold"><form id="rowform{{ $loop->index }}_1" method="POST" action="{{ route('admin.service-panel.slots.update', $s) }}">@csrf @method('PUT')</form>{{ $s->label }}</td>
                    <td><input form="rowform{{ $loop->index }}_1" name="start_time" type="time" class="form-control form-control-sm" style="width:130px" value="{{ substr($s->start_time, 0, 5) }}"></td>
                    <td><input form="rowform{{ $loop->index }}_1" name="end_time" type="time" class="form-control form-control-sm" style="width:130px" value="{{ substr($s->end_time, 0, 5) }}"></td>
                    <td><input form="rowform{{ $loop->index }}_1" name="capacity" type="number" class="form-control form-control-sm" style="width:100px" value="{{ $s->capacity }}"></td>
                    <td><div class="form-check form-switch"><input form="rowform{{ $loop->index }}_1" class="form-check-input" type="checkbox" name="is_active" value="1" @checked($s->is_active)></div></td>
                    <td><button form="rowform{{ $loop->index }}_1" class="btn btn-sm btn-pc">Save</button></td>
                
                <td><form method="POST" action="{{ route('admin.service-panel.slots.destroy', $s) }}" onsubmit="return confirm('Remove slot?')">@csrf @method('DELETE')<button class="btn btn-sm btn-outline-danger"><i class="fas fa-trash"></i></button></form></td>
            </tr>
        @empty
            <tr><td colspan="6" class="text-center text-muted py-4">No slots — customers cannot book until you add some.</td></tr>
        @endforelse
        </tbody>
    </table></div>
</div></div>
@endsection
