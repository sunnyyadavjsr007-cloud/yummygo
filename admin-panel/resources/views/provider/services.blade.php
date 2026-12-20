@extends('layouts.provider')
@section('title', 'My services')
@section('header', 'My services & pricing')
@section('subtitle', 'Choose what you offer and set your price. Each offer is approved before customers can book it.')

@php $canEdit = \App\Modules\ServiceBooking\Support\ProviderAccess::allows($role, 'services'); @endphp

@section('content')
<div class="card mb-3"><div class="card-body">
    <h5 class="fw-bold mb-3">Services you offer</h5>
    <div class="table-responsive"><table class="table align-middle mb-0">
        <thead><tr><th>Service</th><th>Allowed range</th><th>Your price ({{ \App\Support\Currency::symbol() }})</th><th>Status</th><th>On</th><th></th></tr></thead><tbody>
        @forelse($mine as $l)
            @php $ls = $l->approval_status->value; @endphp
            <tr>
                <td class="fw-semibold">{{ $l->offering?->name }}<div class="small text-muted">{{ ucfirst($l->offering?->booking_type ?? '') }} @if($l->offering?->booking_type === 'quotation')· price = inspection fee @elseif($l->offering?->booking_type === 'hourly')· price per hour @endif</div></td>
                <td class="small text-muted">{{ $l->offering?->min_price !== null ? \App\Support\Currency::symbol() . number_format((float) $l->offering->min_price) : 'any' }} – {{ $l->offering?->max_price !== null ? \App\Support\Currency::symbol() . number_format((float) $l->offering->max_price) : 'any' }}</td>
                <td><form id="l{{ $l->id }}" method="POST" action="{{ route('provider.services.update', $l->id) }}">@csrf @method('PUT')</form><input form="l{{ $l->id }}" name="provider_price" type="number" step="0.01" min="0" class="form-control form-control-sm" style="width:120px" value="{{ $l->provider_price }}" @disabled(! $canEdit)></td>
                <td><span class="badge-st {{ ['approved' => 'ok', 'rejected' => 'bad', 'suspended' => 'bad', 'pending' => 'warn'][$ls] ?? '' }}">{{ ucfirst($ls) }}</span>@if($l->rejection_reason)<div class="small text-danger">{{ $l->rejection_reason }}</div>@endif</td>
                <td><input form="l{{ $l->id }}" class="form-check-input" type="checkbox" name="is_active" value="1" @checked($l->is_active) @disabled(! $canEdit)></td>
                <td class="text-nowrap">
                    @if($canEdit)
                        <button form="l{{ $l->id }}" class="btn btn-sm btn-pc">Save</button>
                        <form method="POST" action="{{ route('provider.services.remove', $l->id) }}" class="d-inline" onsubmit="return confirm('Remove this service?')">@csrf @method('DELETE')<button class="btn btn-sm btn-outline-danger"><i class="fas fa-trash"></i></button></form>
                    @endif
                </td>
            </tr>
        @empty
            <tr><td colspan="6" class="text-center text-muted py-4">You have not added any services yet.</td></tr>
        @endforelse
        </tbody></table></div>
</div></div>

@if($canEdit)
<div class="card mb-4"><div class="card-body">
    <h5 class="fw-bold mb-3">Add a service</h5>
    @if($listable->isEmpty())
        <p class="text-muted mb-0">There are no more services available to add right now.</p>
    @else
        <form method="POST" action="{{ route('provider.services.add') }}" class="row g-2 align-items-end">
            @csrf
            <div class="col-md-6"><label class="form-label small mb-1">Service</label>
                <select name="service_id" class="form-select" required>
                    <option value="">Choose…</option>
                    @foreach($listable as $s)<option value="{{ $s->id }}">{{ $s->name }} ({{ $s->booking_type }}){{ $s->min_price !== null || $s->max_price !== null ? ' · ' . \App\Support\Currency::symbol() . number_format((float) ($s->min_price ?? 0)) . '–' . ($s->max_price !== null ? \App\Support\Currency::symbol() . number_format((float) $s->max_price) : 'any') : '' }}</option>@endforeach
                </select></div>
            <div class="col-md-3"><label class="form-label small mb-1">Your price ({{ \App\Support\Currency::symbol() }})</label><input name="provider_price" type="number" step="0.01" min="0" class="form-control" required></div>
            <div class="col-md-3"><button class="btn btn-pc w-100">Add service</button></div>
        </form>
    @endif
</div></div>
@endif
@endsection
