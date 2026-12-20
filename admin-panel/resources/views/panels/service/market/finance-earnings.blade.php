@extends('layouts.panel')
@section('panel', 'service')
@section('title', 'Earnings')
@section('header', 'Earnings')
@section('subtitle', 'What each job earned the provider')

@php
    $mk = 'admin.service-panel.market.';
    $m = fn ($minor) => number_format(\App\Modules\ServiceBooking\Support\Money::fromMinor((int) $minor), \App\Models\AppSetting::currencyDecimals());
    $tone = ['paid' => 'ok', 'available' => 'info', 'pending' => 'warn', 'in_payout' => 'warn', 'cancelled' => ''];
@endphp
@section('styles') @include('panels.service.market._ui') @endsection

@section('content')
<div class="sv-shell">
    @include('panels.service.market._finance-nav')
    <div class="sv-surface sv-filter"><div class="sv-body"><form method="GET" class="row g-3 align-items-end">
        <div class="col-md-4"><label class="form-label">Provider</label><select name="provider" class="form-select"><option value="">All</option>@foreach($providers as $p)<option value="{{ $p->id }}" @selected($f['provider'] === (string) $p->id)>{{ $p->display_name }}</option>@endforeach</select></div>
        <div class="col-md-3"><label class="form-label">Status</label><select name="status" class="form-select"><option value="">All</option>@foreach($statuses as $s)<option value="{{ $s }}" @selected($f['status'] === $s)>{{ str_replace('_', ' ', ucfirst($s)) }}</option>@endforeach</select></div>
        <div class="col-md-2"><button class="btn btn-pc w-100" style="min-height:44px;border-radius:13px">Filter</button></div>
        <div class="col-md-2"><a href="{{ route($mk . 'finance.earnings') }}" class="btn btn-light w-100" style="min-height:44px;border-radius:13px">Reset</a></div>
    </form></div></div>
    <div class="sv-surface">
        <div class="table-responsive"><table class="table sv-table align-middle">
            <thead><tr><th>Booking</th><th>Provider</th><th>Type</th><th>Collected</th><th>Price</th><th>Commission</th><th>Provider gets</th><th>Status</th></tr></thead><tbody>
            @forelse($rows as $r)
                <tr><td>@if($r->booking)<a class="text-decoration-none fw-semibold" href="{{ route($mk . 'bookings.show', $r->booking_id) }}">{{ $r->booking->booking_number }}</a>@endif</td>
                    <td>{{ $r->provider?->display_name }}</td><td class="small">{{ $r->kind }}</td><td class="small">{{ $r->collected_as }}</td>
                    <td>{{ \App\Support\Currency::symbol() }}{{ $m($r->gross_minor) }}</td><td>{{ \App\Support\Currency::symbol() }}{{ $m($r->commission_minor) }}@if($r->commission_percent) <span class="small text-muted">({{ rtrim(rtrim(number_format($r->commission_percent, 2), '0'), '.') }}%)</span>@endif</td>
                    <td class="{{ $r->net_minor < 0 ? 'text-danger' : '' }}">{{ \App\Support\Currency::symbol() }}{{ $m($r->net_minor) }}</td>
                    <td><span class="badge-st {{ $tone[$r->status] ?? '' }}">{{ str_replace('_', ' ', ucfirst($r->status)) }}</span></td></tr>
            @empty
                <tr><td colspan="8"><div class="sv-empty"><i class="fas fa-coins"></i>No earnings yet. They appear when a job is completed.</div></td></tr>
            @endforelse
            </tbody></table></div>
        <div class="sv-body sv-pager">{{ $rows->links() }}</div>
    </div>
</div>
@endsection
