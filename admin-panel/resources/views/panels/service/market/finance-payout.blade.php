@extends('layouts.panel')
@section('panel', 'service')
@section('title', 'Payout #' . $payout->id)
@section('header', 'Payout #' . $payout->id)
@section('subtitle', $payout->provider?->display_name)

@php
    $mk = 'admin.service-panel.market.';
    $m = fn ($minor) => number_format(\App\Modules\ServiceBooking\Support\Money::fromMinor((int) $minor), \App\Models\AppSetting::currencyDecimals());
    $tone = ['paid' => 'ok', 'requested' => 'warn', 'processing' => 'warn', 'failed' => 'bad', 'cancelled' => ''];
@endphp
@section('styles') @include('panels.service.market._ui') @endsection
@section('actions')<a href="{{ route($mk . 'finance.payouts') }}" class="btn btn-light btn-sm"><i class="fas fa-arrow-left me-1"></i> Payouts</a>@endsection

@section('content')
<div class="row g-3">
    <div class="col-lg-5">
        <div class="sv-surface mb-3"><div class="sv-head"><h5>Details</h5></div><div class="sv-body">
            <dl class="sv-kv mb-0">
                <dt>Provider</dt><dd><a href="{{ route($mk . 'providers.show', $payout->provider_id) }}" class="text-decoration-none">{{ $payout->provider?->display_name }}</a></dd>
                <dt>Amount</dt><dd>{{ \App\Support\Currency::symbol() }}{{ $m($payout->amount_minor) }}</dd>
                <dt>Status</dt><dd><span class="badge-st {{ $tone[$payout->status] ?? '' }}">{{ ucfirst($payout->status) }}</span></dd>
                <dt>Requested</dt><dd>{{ $payout->created_at->format('d M Y H:i') }} by {{ $payout->requested_by }}</dd>
                @if($payout->reference)<dt>Bank reference</dt><dd>{{ $payout->reference }}</dd>@endif
                @if($payout->note)<dt>Note</dt><dd>{{ $payout->note }}</dd>@endif
                @if($payout->bank_snapshot)<dt>Bank account</dt><dd>{{ $payout->bank_snapshot['account_holder'] ?? '' }}<div class="small text-muted fw-normal">{{ $payout->bank_snapshot['bank_name'] ?? '' }} · {{ $payout->bank_snapshot['account_number'] ?? '' }} · {{ $payout->bank_snapshot['ifsc'] ?? '' }}</div></dd>@endif
            </dl>
        </div></div>
        @if($payout->status === 'requested')
            <div class="sv-surface"><div class="sv-head"><h5>Settle this payout</h5></div><div class="sv-body">@include('panels.service.market._payout-actions', ['r' => $payout])</div></div>
        @endif
    </div>
    <div class="col-lg-7"><div class="sv-surface"><div class="sv-head"><div><h5>Earnings in this payout</h5><div class="sub">{{ $earnings->count() }} item(s)</div></div></div>
        <div class="table-responsive"><table class="table sv-table align-middle mb-0"><thead><tr><th>Booking</th><th>Price</th><th>Commission</th><th class="text-end">Provider gets</th></tr></thead><tbody>
            @forelse($earnings as $e)
                <tr><td>@if($e->booking)<a class="text-decoration-none fw-semibold" href="{{ route($mk . 'bookings.show', $e->booking_id) }}">{{ $e->booking->booking_number }}</a>@endif <span class="small text-muted">{{ $e->kind }}</span></td>
                    <td>{{ \App\Support\Currency::symbol() }}{{ $m($e->gross_minor) }}</td><td>{{ \App\Support\Currency::symbol() }}{{ $m($e->commission_minor) }}</td><td class="text-end {{ $e->net_minor < 0 ? 'text-danger' : '' }}">{{ \App\Support\Currency::symbol() }}{{ $m($e->net_minor) }}</td></tr>
            @empty
                <tr><td colspan="4"><div class="sv-empty"><i class="fas fa-coins"></i>No earnings are attached to this payout.</div></td></tr>
            @endforelse
        </tbody></table></div>
    </div></div>
</div>
@endsection
