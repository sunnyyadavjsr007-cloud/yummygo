@extends('layouts.panel')
@section('panel', 'service')
@section('title', 'Bookings')
@section('header', request('view') === 'ops' ? 'Dispatch center' : 'Marketplace bookings')
@section('subtitle', request('view') === 'ops' ? 'Bookings that no provider has accepted: assign one or restart the search' : 'Every booking made through the marketplace')

@php
    $mk = 'admin.service-panel.market.';
    $tone = ['confirmed' => 'info', 'provider_assigned' => 'info', 'accepted' => 'ok', 'on_the_way' => 'ok', 'arrived' => 'ok', 'in_progress' => 'ok', 'completed' => 'ok', 'closed' => 'ok', 'cancelled' => 'bad', 'rejected' => 'bad', 'expired' => 'bad', 'failed' => 'bad', 'no_show' => 'bad', 'disputed' => 'warn', 'pending_confirmation' => 'warn', 'awaiting_customer_confirmation' => 'warn'];
@endphp

@section('content')
<div class="d-flex gap-2 mb-3">
    <a href="{{ route($mk . 'bookings') }}" class="btn btn-sm {{ request('view') === 'ops' ? 'btn-outline-secondary' : 'btn-pc' }}">All bookings</a>
    <a href="{{ route($mk . 'bookings', ['view' => 'ops']) }}" class="btn btn-sm {{ request('view') === 'ops' ? 'btn-pc' : 'btn-outline-secondary' }}">Needs attention @if($opsCount)<span class="badge bg-danger ms-1">{{ $opsCount }}</span>@endif</a>
</div>
<div class="card"><div class="card-body">
    <form method="GET" class="row g-2 align-items-end mb-3">
        @if(request('view'))<input type="hidden" name="view" value="{{ request('view') }}">@endif
        <div class="col-md-3"><input name="q" value="{{ request('q') }}" class="form-control form-control-sm" placeholder="Booking number"></div>
        <div class="col-md-3"><select name="status" class="form-select form-select-sm"><option value="">Any status</option>@foreach($statuses as $s)<option value="{{ $s }}" @selected(request('status') === $s)>{{ ucwords(str_replace('_', ' ', $s)) }}</option>@endforeach</select></div>
        <div class="col-md-2"><input type="date" name="from" value="{{ request('from') }}" class="form-control form-control-sm"></div>
        <div class="col-md-2"><input type="date" name="to" value="{{ request('to') }}" class="form-control form-control-sm"></div>
        <div class="col-md-2"><button class="btn btn-sm btn-outline-secondary w-100">Filter</button></div>
    </form>
    <div class="table-responsive"><table class="table align-middle mb-0">
        <thead><tr><th>Booking</th><th>Service</th><th>Customer</th><th>When</th><th>Provider</th><th>Total</th><th>Status</th><th></th></tr></thead>
        <tbody>
        @forelse($bookings as $b)
            <tr @if($b->needs_ops) class="table-warning" @endif>
                <td class="fw-semibold">{{ $b->booking_number }}@if($b->needs_ops)<div class="small text-danger">{{ $b->ops_reason }}</div>@endif</td>
                <td>{{ $b->offering?->name ?? '—' }}</td>
                <td>{{ $b->customer?->name ?? '—' }}</td>
                <td>{{ $b->scheduled_at?->format('d M, H:i') }}</td>
                <td>{{ $b->provider?->display_name ?? '—' }}</td>
                <td>{{ \App\Support\Currency::symbol() }}{{ number_format((float) $b->total, \App\Models\AppSetting::currencyDecimals()) }}</td>
                <td><span class="badge-st {{ $tone[$b->status->value] ?? '' }}">{{ ucwords(str_replace('_', ' ', $b->status->value)) }}</span></td>
                <td class="text-end"><a href="{{ route($mk . 'bookings.show', $b) }}" class="btn btn-sm btn-outline-secondary">Open</a></td>
            </tr>
        @empty
            <tr><td colspan="8" class="text-center text-muted py-4">{{ request('view') === 'ops' ? 'Nothing needs attention. ' : 'No bookings yet.' }}</td></tr>
        @endforelse
        </tbody>
    </table></div>
    <div class="mt-3">{{ $bookings->links() }}</div>
</div></div>
@endsection
