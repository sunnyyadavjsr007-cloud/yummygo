@extends('layouts.panel')
@section('panel', 'service')
@section('title', 'Payments')
@section('header', 'Payments')
@section('subtitle', 'Online payments from customers')

@php
    $mk = 'admin.service-panel.market.';
    $m = fn ($minor) => number_format(\App\Modules\ServiceBooking\Support\Money::fromMinor((int) $minor), \App\Models\AppSetting::currencyDecimals());
    $tone = ['paid' => 'ok', 'captured' => 'ok', 'pending' => 'warn', 'failed' => 'bad', 'expired' => '', 'cancelled' => ''];
@endphp
@section('styles') @include('panels.service.market._ui') @endsection

@section('content')
<div class="sv-shell">
    @include('panels.service.market._finance-nav')
    <div class="sv-surface sv-filter"><div class="sv-body"><form method="GET" class="row g-3 align-items-end">
        <div class="col-md-3"><label class="form-label">Status</label><select name="status" class="form-select"><option value="">All</option>@foreach($statuses as $s)<option value="{{ $s }}" @selected($status === $s)>{{ ucfirst($s) }}</option>@endforeach</select></div>
        <div class="col-md-3"><label class="form-label">Booking id</label><input name="booking" value="{{ request('booking') }}" class="form-control"></div>
        <div class="col-md-2"><button class="btn btn-pc w-100" style="min-height:44px;border-radius:13px">Filter</button></div>
        <div class="col-md-2"><a href="{{ route($mk . 'finance.payments') }}" class="btn btn-light w-100" style="min-height:44px;border-radius:13px">Reset</a></div>
    </form></div></div>
    <div class="sv-surface">
        <div class="table-responsive"><table class="table sv-table align-middle">
            <thead><tr><th>When</th><th>Booking</th><th>Gateway</th><th>Amount</th><th>Status</th><th>Gateway reference</th></tr></thead><tbody>
            @forelse($rows as $r)
                <tr><td class="small">{{ $r->created_at->format('d M H:i') }}</td>
                    <td>@if($r->booking)<a class="text-decoration-none fw-semibold" href="{{ route($mk . 'bookings.show', $r->booking_id) }}">{{ $r->booking->booking_number }}</a>@endif</td>
                    <td>{{ $r->gateway }}</td><td>{{ \App\Support\Currency::symbol() }}{{ $m($r->amount_minor) }}</td>
                    <td><span class="badge-st {{ $tone[$r->status] ?? '' }}">{{ ucfirst($r->status) }}</span></td>
                    <td class="small text-muted">{{ $r->gateway_payment_id ?: $r->gateway_order_id }}</td></tr>
            @empty
                <tr><td colspan="6"><div class="sv-empty"><i class="fas fa-credit-card"></i>No online payments yet.</div></td></tr>
            @endforelse
            </tbody></table></div>
        <div class="sv-body sv-pager">{{ $rows->links() }}</div>
    </div>
</div>
@endsection
