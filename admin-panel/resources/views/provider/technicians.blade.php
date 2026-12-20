@extends('layouts.provider')
@section('title', 'Technicians')
@section('header', 'Technicians')
@section('subtitle', 'The people who do the jobs')

@php
    $days = [1 => 'Monday', 2 => 'Tuesday', 3 => 'Wednesday', 4 => 'Thursday', 5 => 'Friday', 6 => 'Saturday', 0 => 'Sunday'];
@endphp

@section('content')
@if($isOwner && ! $selfAdded)
<div class="card mb-3"><div class="card-body d-flex flex-wrap justify-content-between align-items-center gap-2">
    <div class="small">Doing the jobs yourself? Add yourself as a technician so jobs can be given to you, and use the technician app to work on them.</div>
    <form method="POST" action="{{ route('provider.technicians.self') }}">@csrf<button class="btn btn-pc btn-sm">Add me as a technician</button></form>
</div></div>
@endif

@foreach($technicians as $t)
<div class="card mb-3"><div class="card-body">
    <div class="d-flex flex-wrap justify-content-between gap-2 mb-2">
        <div>
            <div class="fw-bold">{{ $t->name }} <span class="badge-st {{ $t->status === 'active' ? 'ok' : 'bad' }}">{{ ucfirst($t->status) }}</span></div>
            <div class="small text-muted">{{ $t->user?->email }} {{ $t->phone }} · {{ $t->experience_years }} yrs · {{ $t->jobs_completed }} jobs done</div>
        </div>
    </div>

    <form method="POST" action="{{ route('provider.technicians.update', $t->id) }}" class="row g-2 mb-3">
        @csrf @method('PUT')
        <div class="col-md-3"><label class="form-label small mb-1">Name</label><input name="name" class="form-control form-control-sm" value="{{ $t->name }}" required></div>
        <div class="col-md-3"><label class="form-label small mb-1">Phone</label><input name="phone" class="form-control form-control-sm" value="{{ $t->phone }}"></div>
        <div class="col-md-2"><label class="form-label small mb-1">Experience (yrs)</label><input type="number" min="0" max="60" name="experience_years" class="form-control form-control-sm" value="{{ $t->experience_years }}"></div>
        <div class="col-md-2"><label class="form-label small mb-1">Status</label>
            <select name="status" class="form-select form-select-sm">@foreach(['active', 'inactive', 'suspended'] as $s)<option value="{{ $s }}" @selected($t->status === $s)>{{ ucfirst($s) }}</option>@endforeach</select></div>
        <div class="col-12">
            <label class="form-label small mb-1">Services this technician can do</label>
            <div class="d-flex flex-wrap gap-3">
                @forelse($offered as $o)
                    <label class="small"><input type="checkbox" name="service_ids[]" value="{{ $o->id }}" @checked($t->services->contains('id', $o->id))> {{ $o->name }}</label>
                @empty
                    <span class="small text-muted">Add services under "My services &amp; pricing" first.</span>
                @endforelse
            </div>
        </div>
        <div class="col-12"><button class="btn btn-pc btn-sm">Save</button></div>
    </form>

    <details>
        <summary class="small fw-semibold">Weekly working hours</summary>
        <form method="POST" action="{{ route('provider.technicians.hours', $t->id) }}" class="mt-2">
            @csrf @method('PUT')
            <p class="small text-muted mb-2">Leave a day blank if {{ $t->name }} does not work. With no hours at all, your own business hours apply.</p>
            @php $i = 0; $byDay = $t->availability->groupBy('weekday'); @endphp
            @foreach($days as $wd => $name)
                @php $w = ($byDay[$wd] ?? collect())->first(); @endphp
                <div class="row g-2 align-items-center mb-1">
                    <div class="col-4 col-md-2 small fw-semibold">{{ $name }}</div>
                    <input type="hidden" name="windows[{{ $i }}][weekday]" value="{{ $wd }}">
                    <div class="col-4 col-md-2"><input type="time" name="windows[{{ $i }}][start_time]" class="form-control form-control-sm" value="{{ $w ? substr($w->start_time, 0, 5) : '' }}"></div>
                    <div class="col-4 col-md-2"><input type="time" name="windows[{{ $i }}][end_time]" class="form-control form-control-sm" value="{{ $w ? substr($w->end_time, 0, 5) : '' }}"></div>
                    @php $i++; @endphp
                </div>
            @endforeach
            <button class="btn btn-outline-primary btn-sm mt-2">Save hours</button>
        </form>
    </details>
</div></div>
@endforeach

<div class="card mb-4"><div class="card-body">
    <h6 class="fw-bold">Add a technician</h6>
    <p class="small text-muted">The person must already have an account in the app. They sign in to the technician app with it (no new password is created here).</p>
    <form method="POST" action="{{ route('provider.technicians.add') }}" class="row g-2">
        @csrf
        <div class="col-md-4"><label class="form-label small mb-1">Email or mobile</label><input name="identifier" class="form-control" required></div>
        <div class="col-md-3"><label class="form-label small mb-1">Experience (yrs)</label><input type="number" min="0" max="60" name="experience_years" class="form-control" value="0"></div>
        <div class="col-12">
            <label class="form-label small mb-1">Services they can do</label>
            <div class="d-flex flex-wrap gap-3">
                @foreach($offered as $o)<label class="small"><input type="checkbox" name="service_ids[]" value="{{ $o->id }}"> {{ $o->name }}</label>@endforeach
            </div>
        </div>
        <div class="col-12"><button class="btn btn-pc">Add technician</button></div>
    </form>
</div></div>
@endsection
