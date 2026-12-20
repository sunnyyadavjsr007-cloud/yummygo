@extends('layouts.provider')
@section('title', 'Hours & areas')
@section('header', 'Working hours & service areas')
@section('subtitle', 'When you take jobs and where you travel')

@php
    use App\Modules\ServiceBooking\Support\ProviderAccess as Access;
    $days = ['Sunday', 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday'];
    $byDay = $windows->groupBy('weekday');
    $canHours = Access::allows($role, 'availability');
    $canAreas = Access::allows($role, 'areas');
@endphp

@section('content')
<div class="card mb-3"><div class="card-body">
    <h5 class="fw-bold mb-1">Weekly working hours</h5>
    <p class="small text-muted">Up to two windows per day (for example a lunch break). Leave a day blank if you do not work.</p>
    <form method="POST" action="{{ route('provider.availability.save') }}">
        @csrf @method('PUT')
        <fieldset @disabled(! $canHours)>
        @php $i = 0; @endphp
        @foreach($days as $wd => $name)
            <div class="row g-2 align-items-center mb-2">
                <div class="col-md-2 fw-semibold">{{ $name }}</div>
                @foreach([0, 1] as $slot)
                    @php $w = ($byDay[$wd] ?? collect())->values()[$slot] ?? null; @endphp
                    <input type="hidden" name="windows[{{ $i }}][weekday]" value="{{ $wd }}">
                    <div class="col-6 col-md-2"><input type="time" name="windows[{{ $i }}][start_time]" class="form-control form-control-sm" value="{{ $w ? substr($w->start_time, 0, 5) : '' }}"></div>
                    <div class="col-6 col-md-2"><input type="time" name="windows[{{ $i }}][end_time]" class="form-control form-control-sm" value="{{ $w ? substr($w->end_time, 0, 5) : '' }}"></div>
                    @php $i++; @endphp
                @endforeach
            </div>
        @endforeach
        @if($canHours)<button class="btn btn-pc btn-sm mt-2">Save working hours</button>@endif
        </fieldset>
    </form>
</div></div>

<div class="card mb-3"><div class="card-body">
    <h5 class="fw-bold mb-2">Time off</h5>
    @forelse($holidays as $h)
        <div class="d-flex justify-content-between align-items-center border-bottom py-1 small">
            <span>{{ $h->start_at->format('d M Y H:i') }} → {{ $h->end_at->format('d M Y H:i') }} @if($h->reason)· {{ $h->reason }}@endif</span>
            @if($canHours)<form method="POST" action="{{ route('provider.holidays.remove', $h->id) }}">@csrf @method('DELETE')<button class="btn btn-sm btn-outline-danger py-0">Remove</button></form>@endif
        </div>
    @empty
        <p class="text-muted small">No time off planned.</p>
    @endforelse
    @if($canHours)
    <form method="POST" action="{{ route('provider.holidays.add') }}" class="row g-2 align-items-end mt-2">
        @csrf
        <div class="col-md-3"><label class="form-label small mb-1">From</label><input type="datetime-local" name="start_at" class="form-control form-control-sm" required></div>
        <div class="col-md-3"><label class="form-label small mb-1">To</label><input type="datetime-local" name="end_at" class="form-control form-control-sm" required></div>
        <div class="col-md-4"><label class="form-label small mb-1">Reason</label><input name="reason" class="form-control form-control-sm"></div>
        <div class="col-md-2"><button class="btn btn-outline-secondary btn-sm w-100">Add time off</button></div>
    </form>
    @endif
</div></div>

<div class="card mb-4"><div class="card-body">
    <h5 class="fw-bold mb-1">Areas you serve</h5>
    @if($areas->isEmpty())
        <p class="text-muted small mb-0">No service areas are set up yet. Our team adds them; check back soon.</p>
    @else
        <form method="POST" action="{{ route('provider.areas.save') }}">
            @csrf @method('PUT')
            <fieldset @disabled(! $canAreas)>
            <div class="row g-2">
                @foreach($areas as $a)
                    <div class="col-md-4"><div class="d-flex align-items-center gap-2 border rounded-3 p-2">
                        <input class="form-check-input mt-0" type="checkbox" name="areas[]" value="{{ $a->id }}" id="a{{ $a->id }}" @checked($mine->has($a->id))>
                        <label class="small flex-grow-1" for="a{{ $a->id }}">{{ $a->name }}@if($a->city) <span class="text-muted">· {{ $a->city->name }}</span>@endif</label>
                        <input type="number" min="1" max="200" name="radius[{{ $a->id }}]" class="form-control form-control-sm" style="width:72px" placeholder="km" value="{{ $mine[$a->id] ?? '' }}" title="Travel radius (km)">
                    </div></div>
                @endforeach
            </div>
            @if($canAreas)<button class="btn btn-pc btn-sm mt-3">Save areas</button>@endif
            </fieldset>
        </form>
    @endif
</div></div>
@endsection
