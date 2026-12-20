@extends('layouts.panel')
@section('panel', 'service')
@section('title', 'Ledger')
@section('header', 'Ledger')
@section('subtitle', 'Every money movement, never edited')

@php
    $mk = 'admin.service-panel.market.';
    $m = fn ($minor) => number_format(\App\Modules\ServiceBooking\Support\Money::fromMinor((int) $minor), \App\Models\AppSetting::currencyDecimals());
@endphp
@section('styles') @include('panels.service.market._ui') @endsection

@section('content')
<div class="sv-shell">
    @include('panels.service.market._finance-nav')
    <div class="sv-surface sv-filter"><div class="sv-body"><form method="GET" class="row g-3 align-items-end">
        <div class="col-md-3"><label class="form-label">Booking id</label><input name="booking" value="{{ $booking }}" class="form-control"></div>
        <div class="col-md-3"><label class="form-label">Account</label><select name="account" class="form-select"><option value="">All</option>@foreach($accounts as $a)<option value="{{ $a }}" @selected($account === $a)>{{ ucfirst($a) }}</option>@endforeach</select></div>
        <div class="col-md-2"><button class="btn btn-pc w-100" style="min-height:44px;border-radius:13px">Filter</button></div>
        <div class="col-md-2"><a href="{{ route($mk . 'finance.ledger') }}" class="btn btn-light w-100" style="min-height:44px;border-radius:13px">Reset</a></div>
    </form></div></div>
    <div class="sv-surface">
        <div class="table-responsive"><table class="table sv-table table-sm align-middle">
            <thead><tr><th>#</th><th>When</th><th>Booking</th><th>Account</th><th>Type</th><th class="text-end">Credit</th><th class="text-end">Debit</th><th>Note</th></tr></thead><tbody>
            @forelse($rows as $r)
                <tr><td class="small text-muted">{{ $r->id }}</td><td class="small">{{ $r->created_at->format('d M H:i') }}</td>
                    <td class="small">@if($r->booking_id)<a class="text-decoration-none" href="{{ route($mk . 'bookings.show', $r->booking_id) }}">{{ $r->booking_id }}</a>@endif</td>
                    <td class="small">{{ $r->account }}@if($r->account_id) #{{ $r->account_id }}@endif</td><td class="small">{{ str_replace('_', ' ', $r->entry_type) }}</td>
                    <td class="text-end">{{ $r->direction === 'credit' ? $m($r->amount_minor) : '' }}</td><td class="text-end">{{ $r->direction === 'debit' ? $m($r->amount_minor) : '' }}</td><td class="small text-muted">{{ $r->note }}</td></tr>
            @empty
                <tr><td colspan="8"><div class="sv-empty"><i class="fas fa-book"></i>No entries match.</div></td></tr>
            @endforelse
            </tbody></table></div>
        <div class="sv-body sv-pager">{{ $rows->links() }}</div>
    </div>
    <div class="small text-muted">The ledger only ever grows: nothing in it can be edited or deleted. A mistake is corrected by a new entry.</div>
</div>
@endsection
