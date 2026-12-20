@extends('layouts.provider')
@section('title', 'Earnings & payouts')
@section('header', 'Earnings & payouts')
@section('subtitle', 'What you have earned, and when it is paid')

@php
    $m = fn ($minor) => number_format(\App\Modules\ServiceBooking\Support\Money::fromMinor((int) $minor), \App\Models\AppSetting::currencyDecimals());
    $tone = ['paid' => 'ok', 'available' => 'info', 'pending' => 'warn', 'in_payout' => 'warn', 'requested' => 'warn', 'failed' => 'bad', 'cancelled' => ''];
@endphp

@section('content')
<div class="row g-3 mb-3">
    <div class="col-6 col-lg-3"><div class="card h-100"><div class="card-body"><div class="small text-muted">Ready to be paid</div><div class="fs-4 fw-bold {{ $balance['available'] < 0 ? 'text-danger' : '' }}">{{ \App\Support\Currency::symbol() }}{{ $m($balance['available']) }}</div></div></div></div>
    <div class="col-6 col-lg-3"><div class="card h-100"><div class="card-body"><div class="small text-muted">Waiting period</div><div class="fs-4 fw-bold">{{ \App\Support\Currency::symbol() }}{{ $m($balance['pending']) }}</div><div class="small text-muted">becomes ready a couple of days after each job</div></div></div></div>
    <div class="col-6 col-lg-3"><div class="card h-100"><div class="card-body"><div class="small text-muted">In a payout</div><div class="fs-4 fw-bold">{{ \App\Support\Currency::symbol() }}{{ $m($balance['in_payout']) }}</div></div></div></div>
    <div class="col-6 col-lg-3"><div class="card h-100"><div class="card-body"><div class="small text-muted">Paid so far</div><div class="fs-4 fw-bold">{{ \App\Support\Currency::symbol() }}{{ $m($balance['paid']) }}</div></div></div></div>
</div>

<div class="card mb-3"><div class="card-body">
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2">
        <div class="small">
            @if(! $bank || $bank->status !== 'verified')
                <b>Add your bank account</b> under "Profile &amp; bank" and wait for it to be verified before you can be paid.
            @else
                Paid to <b>{{ $bank->bank_name }}</b> {{ $bank->maskedNumber() }}. Smallest payout: {{ \App\Support\Currency::symbol() }}{{ $m($minimum) }}.
            @endif
            @if($balance['available'] < 0)<div class="text-danger mt-1">You owe {{ \App\Support\Currency::symbol() }}{{ $m(-$balance['available']) }} in commission on cash jobs. It is taken from your next earnings.</div>@endif
        </div>
        <form method="POST" action="{{ route('provider.payouts.request') }}">@csrf<button class="btn btn-pc" @disabled($balance['available'] < $minimum || ! $bank || $bank->status !== 'verified')>Request payout</button></form>
    </div>
</div></div>

<h5 class="fw-bold mb-2">Payouts</h5>
<div class="card mb-4"><div class="card-body table-responsive"><table class="table align-middle mb-0">
    <thead><tr><th>Requested</th><th>Amount</th><th>Status</th><th>Bank reference</th></tr></thead><tbody>
    @forelse($payouts as $o)
        <tr><td>{{ $o->created_at->format('d M Y') }}</td><td>{{ \App\Support\Currency::symbol() }}{{ $m($o->amount_minor) }}</td><td><span class="badge-st {{ $tone[$o->status] ?? '' }}">{{ ucfirst($o->status) }}</span></td><td class="small">{{ $o->reference }} {{ $o->note }}</td></tr>
    @empty
        <tr><td colspan="4" class="text-center text-muted py-3">No payouts yet.</td></tr>
    @endforelse
</tbody></table></div></div>

<h5 class="fw-bold mb-2">Each job</h5>
<div class="card mb-4"><div class="card-body table-responsive"><table class="table align-middle mb-0">
    <thead><tr><th>Booking</th><th>Type</th><th>Paid by customer</th><th>Our commission</th><th>You get</th><th>Status</th></tr></thead><tbody>
    @forelse($items as $e)
        <tr><td>{{ $e->booking?->booking_number }}</td>
            <td class="small">{{ ['booking' => 'Job', 'fee' => 'Cancellation fee', 'adjustment' => 'Refund taken back'][$e->kind] ?? $e->kind }} · {{ $e->collected_as === 'cash' ? 'cash to you' : 'paid online' }}</td>
            <td>{{ \App\Support\Currency::symbol() }}{{ $m($e->gross_minor) }}</td><td>{{ \App\Support\Currency::symbol() }}{{ $m($e->commission_minor) }}</td>
            <td class="{{ $e->net_minor < 0 ? 'text-danger' : '' }}">{{ \App\Support\Currency::symbol() }}{{ $m($e->net_minor) }}@if($e->collected_as === 'cash' && $e->kind === 'booking')<div class="small text-muted">commission owed on cash</div>@endif</td>
            <td><span class="badge-st {{ $tone[$e->status] ?? '' }}">{{ str_replace('_', ' ', ucfirst($e->status)) }}</span></td></tr>
    @empty
        <tr><td colspan="6" class="text-center text-muted py-3">Nothing yet. Your earnings appear here when a job is completed.</td></tr>
    @endforelse
</tbody></table>{{ $items->links() }}</div></div>
@endsection
