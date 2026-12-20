@extends('layouts.provider')
@section('title', 'My bookings')
@section('header', 'My bookings')
@section('subtitle', 'Jobs you hold, and your history')

@php $tone = ['accepted' => 'ok', 'provider_assigned' => 'warn', 'completed' => 'ok', 'closed' => 'ok', 'cancelled' => 'bad']; @endphp

@section('content')
<h5 class="fw-bold mb-2">Upcoming</h5>
@forelse($upcoming as $b)
    @php $accepted = $b->status->value !== 'provider_assigned'; $addr = (array) $b->address_snapshot; @endphp
    <div class="card mb-3"><div class="card-body">
        <div class="d-flex flex-wrap justify-content-between gap-3">
            <div>
                <div class="fw-bold">{{ $b->offering?->name }} <span class="badge-st {{ $tone[$b->status->value] ?? 'info' }}">{{ ucwords(str_replace('_', ' ', $b->status->value)) }}</span></div>
                <div>{{ $b->scheduled_at->format('D d M Y, H:i') }} – {{ $b->ends_at->format('H:i') }} · {{ $b->booking_number }}</div>
                @if($accepted)
                    <div class="small mt-1"><b>{{ $b->customer?->name }}</b> · {{ $b->customer?->phone }}</div>
                    <div class="small">{{ collect($addr)->only(['address', 'city', 'pincode'])->filter()->implode(', ') }}</div>
                @else
                    <div class="small text-muted mt-1">Assigned to you by our team. Accept to see the customer's details.</div>
                @endif
                <div class="small mt-1"><b>Technician:</b> {{ $b->technician?->name ?? 'not chosen yet' }}</div>
                @if($b->notes)<div class="small mt-1"><b>Note:</b> {{ $b->notes }}</div>@endif
                <div class="small mt-1">@foreach($b->items as $i){{ $i->name_snapshot }}@if(! $loop->last), @endif @endforeach · {{ \App\Support\Currency::symbol() }}{{ number_format((float) $b->total, \App\Models\AppSetting::currencyDecimals()) }}</div>
            </div>
            <div style="min-width:280px">
                @if(! $accepted)
                    <form method="POST" action="{{ route('provider.bookings.accept', $b->id) }}" class="mb-2">@csrf<button class="btn btn-pc w-100">Accept job</button></form>
                @endif
                @if($canAssign && $accepted && ! empty($options[$b->id]))
                    <form method="POST" action="{{ route('provider.bookings.technician', $b->id) }}" class="mb-2">@csrf
                        <label class="form-label small mb-1">Who will do this job?</label>
                        <select name="technician_id" class="form-select form-select-sm mb-1" required>
                            @foreach($options[$b->id] as $o)
                                <option value="{{ $o['id'] }}" @selected($o['selected']) @disabled(! $o['can_take'] && ! $o['selected'])>{{ $o['name'] }}@if(! $o['can_take'] && ! $o['selected']) — {{ $o['reason'] }}@endif</option>
                            @endforeach
                        </select>
                        @if($b->technician_id)<input name="reason" class="form-control form-control-sm mb-1" placeholder="Why change the technician?" minlength="3">@endif
                        <button class="btn btn-sm btn-pc w-100">{{ $b->technician_id ? 'Change technician' : 'Assign technician' }}</button>
                    </form>
                @endif
                @if(in_array($b->status->value, ['provider_assigned', 'accepted']))
                    <form method="POST" action="{{ route('provider.bookings.handback', $b->id) }}" onsubmit="return confirm('Hand this job back?')">@csrf
                        <div class="input-group input-group-sm"><input name="reason" class="form-control" placeholder="Why can't you do it?" required minlength="3"><button class="btn btn-outline-danger">Hand back</button></div>
                    </form>
                @endif
            </div>
        </div>
    </div></div>
@empty
    <div class="card mb-3"><div class="card-body text-muted text-center py-4">You have no upcoming jobs.</div></div>
@endforelse

<h5 class="fw-bold mt-4 mb-2">History</h5>
<div class="card mb-4"><div class="card-body">
    <div class="table-responsive"><table class="table align-middle mb-0">
        <thead><tr><th>Booking</th><th>Service</th><th>When</th><th>Total</th><th>Status</th></tr></thead><tbody>
        @forelse($past as $b)
            <tr><td>{{ $b->booking_number }}</td><td>{{ $b->offering?->name }}</td><td>{{ $b->scheduled_at->format('d M Y, H:i') }}</td><td>{{ \App\Support\Currency::symbol() }}{{ number_format((float) $b->total, \App\Models\AppSetting::currencyDecimals()) }}</td>
                <td><span class="badge-st {{ $tone[$b->status->value] ?? '' }}">{{ ucwords(str_replace('_', ' ', $b->status->value)) }}</span>@if((int) $b->provider_id !== $p->id && ! $b->status->isTerminal()) <span class="small text-muted">(reassigned)</span>@endif</td></tr>
        @empty
            <tr><td colspan="5" class="text-center text-muted py-3">Nothing yet.</td></tr>
        @endforelse
        </tbody></table></div>
</div></div>
@endsection
