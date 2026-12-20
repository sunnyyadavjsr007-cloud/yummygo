@extends('layouts.panel')
@section('panel', 'service')
@section('title', 'Payouts')
@section('header', 'Payouts')
@section('subtitle', 'Paying providers what they are owed')

@php
    $mk = 'admin.service-panel.market.';
    $m = fn ($minor) => number_format(\App\Modules\ServiceBooking\Support\Money::fromMinor((int) $minor), \App\Models\AppSetting::currencyDecimals());
    $tone = ['paid' => 'ok', 'requested' => 'warn', 'processing' => 'warn', 'failed' => 'bad', 'cancelled' => ''];
@endphp
@section('styles') @include('panels.service.market._ui') @endsection
@section('actions')
    <form method="POST" action="{{ route($mk . 'finance.payouts.generate') }}" onsubmit="return confirm('Create a payout for every provider who is owed the minimum?')">@csrf<button class="btn btn-pc btn-sm"><i class="fas fa-plus me-1"></i> Create payouts for everyone owed</button></form>
@endsection

@section('content')
<div class="sv-shell">
    @include('panels.service.market._finance-nav')
    <div class="sv-kpis">
        <div class="sv-kpi"><span class="ic"><i class="fas fa-hourglass-half"></i></span><div class="l">Waiting to be paid</div><div class="v">{{ $waiting }}</div><div class="n">{{ \App\Support\Currency::symbol() }}{{ number_format($waiting_amount, \App\Models\AppSetting::currencyDecimals()) }} in total</div></div>
        <div class="sv-kpi"><span class="ic"><i class="fas fa-flag"></i></span><div class="l">Smallest payout</div><div class="v">{{ \App\Support\Currency::symbol() }}{{ number_format($minimum, \App\Models\AppSetting::currencyDecimals()) }}</div><div class="n">after the waiting period</div></div>
    </div>
    <div class="alert alert-light border small mb-0">Transfer the money from your bank yourself, then enter the bank reference (UTR) and mark it paid. A failed or cancelled payout returns the earnings to the provider.</div>

    <div class="sv-surface sv-filter"><div class="sv-body"><form method="GET" class="row g-3 align-items-end">
        <div class="col-md-3"><label class="form-label">Status</label><select name="status" class="form-select"><option value="">All</option>@foreach(['requested', 'paid', 'failed', 'cancelled'] as $s)<option value="{{ $s }}" @selected($status === $s)>{{ ucfirst($s) }}</option>@endforeach</select></div>
        <div class="col-md-2"><button class="btn btn-pc w-100" style="min-height:44px;border-radius:13px">Filter</button></div>
        <div class="col-md-2"><a href="{{ route($mk . 'finance.payouts') }}" class="btn btn-light w-100" style="min-height:44px;border-radius:13px">Reset</a></div>
    </form></div></div>

    @forelse($rows as $r)
        <div class="sv-surface"><div class="sv-body">
            <div class="d-flex flex-wrap justify-content-between gap-3">
                <div>
                    <a class="fw-bold text-decoration-none" href="{{ route($mk . 'finance.payouts.show', $r) }}">{{ $r->provider?->display_name }}</a> · {{ \App\Support\Currency::symbol() }}{{ $m($r->amount_minor) }} <span class="badge-st {{ $tone[$r->status] ?? '' }}">{{ ucfirst($r->status) }}</span>
                    <div class="small text-muted">Requested {{ $r->created_at->format('d M Y H:i') }} by {{ $r->requested_by }}@if($r->reference) · Ref {{ $r->reference }}@endif @if($r->note) · {{ $r->note }}@endif</div>
                    @if($r->bank_snapshot)<div class="small">{{ $r->bank_snapshot['account_holder'] ?? '' }} · {{ $r->bank_snapshot['bank_name'] ?? '' }} · {{ $r->bank_snapshot['account_number'] ?? '' }} · {{ $r->bank_snapshot['ifsc'] ?? '' }}</div>@endif
                </div>
                @if($r->status === 'requested')
                    <div style="min-width:320px">@include('panels.service.market._payout-actions', ['r' => $r])</div>
                @else
                    <a href="{{ route($mk . 'finance.payouts.show', $r) }}" class="btn btn-sm btn-soft align-self-start">View</a>
                @endif
            </div>
        </div></div>
    @empty
        <div class="sv-surface"><div class="sv-empty"><i class="fas fa-building-columns"></i>No payouts {{ $status ? 'with this status' : 'yet' }}.</div></div>
    @endforelse
    <div class="sv-pager">{{ $rows->links() }}</div>
</div>
@endsection
