@extends('layouts.panel')
@section('panel', 'service')
@section('title', 'Refunds')
@section('header', 'Refunds')
@section('subtitle', 'Money going back to customers')

@php
    $mk = 'admin.service-panel.market.';
    $m = fn ($minor) => number_format(\App\Modules\ServiceBooking\Support\Money::fromMinor((int) $minor), \App\Models\AppSetting::currencyDecimals());
    $tone = ['processed' => 'ok', 'pending' => 'warn', 'requested' => 'warn', 'processing' => 'warn', 'approved' => 'warn', 'failed' => 'bad', 'cancelled' => '', 'rejected' => 'bad'];
@endphp
@section('styles') @include('panels.service.market._ui') @endsection

@section('content')
<div class="sv-shell">
    @include('panels.service.market._finance-nav')
    <div class="sv-surface sv-filter"><div class="sv-body"><form method="GET" class="row g-3 align-items-end">
        <div class="col-md-3"><label class="form-label">Status</label><select name="status" class="form-select"><option value="">All</option>@foreach($statuses as $s)<option value="{{ $s }}" @selected($status === $s)>{{ ucfirst($s) }}</option>@endforeach</select></div>
        <div class="col-md-2"><button class="btn btn-pc w-100" style="min-height:44px;border-radius:13px">Filter</button></div>
        <div class="col-md-2"><a href="{{ route($mk . 'finance.refunds') }}" class="btn btn-light w-100" style="min-height:44px;border-radius:13px">Reset</a></div>
    </form></div></div>
    <div class="sv-surface">
        <div class="table-responsive"><table class="table sv-table align-middle">
            <thead><tr><th>When</th><th>Booking</th><th>Amount</th><th>Reason</th><th>By</th><th>Status</th><th></th></tr></thead><tbody>
            @forelse($rows as $r)
                <tr><td class="small">{{ $r->created_at->format('d M H:i') }}</td>
                    <td>@if($r->booking)<a class="text-decoration-none fw-semibold" href="{{ route($mk . 'bookings.show', $r->booking_id) }}">{{ $r->booking->booking_number }}</a>@endif</td>
                    <td>{{ \App\Support\Currency::symbol() }}{{ $m($r->amount_minor) }}</td><td class="small">{{ $r->reason }}@if($r->failure_reason)<div class="text-danger">{{ $r->failure_reason }}</div>@endif</td>
                    <td class="small">{{ $r->initiated_by }}</td>
                    <td><span class="badge-st {{ $tone[$r->status->value] ?? '' }}">{{ ucfirst($r->status->value) }}</span> @if($r->attempts)<span class="small text-muted">· {{ $r->attempts }} tr{{ $r->attempts === 1 ? 'y' : 'ies' }}</span>@endif</td>
                    <td class="text-end">@if(in_array($r->status->value, ['failed', 'approved']))<form method="POST" action="{{ route($mk . 'finance.refunds.retry', $r) }}">@csrf<button class="btn btn-sm btn-outline-primary">Send again</button></form>@endif</td></tr>
            @empty
                <tr><td colspan="7"><div class="sv-empty"><i class="fas fa-rotate-left"></i>No refunds.</div></td></tr>
            @endforelse
            </tbody></table></div>
        <div class="sv-body sv-pager">{{ $rows->links() }}</div>
    </div>
</div>
@endsection
