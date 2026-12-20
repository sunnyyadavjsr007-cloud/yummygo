@extends('layouts.panel')
@section('panel', 'ride')
@section('title', 'Withdrawal #' . $w->id)
@section('header', 'Withdrawal #' . $w->id)
@section('subtitle', ($w->driver?->name ?? 'Driver') . ' · ' . ucfirst($w->status))

@php $rp = 'admin.ride-panel.'; $cur = \App\Support\Currency::symbol(); $acc = $w->payout_account ?? []; @endphp
@section('styles') @include('panels.ride._ui') @endsection
@section('actions')<a href="{{ route($rp . 'withdrawals') }}" class="btn btn-light btn-sm"><i class="fas fa-arrow-left me-1"></i> Withdrawals</a>@endsection

@section('content')
<div class="sv-shell">
    <div class="row g-3">
        <div class="col-lg-5">
            <div class="sv-surface mb-3"><div class="sv-head"><h5>Pay this</h5></div><div class="sv-body">
                <div class="fs-2 fw-bold">{{ $cur }}{{ number_format((float) $w->amount, \App\Models\AppSetting::currencyDecimals()) }}</div>
                <dl class="sv-kv mb-0 mt-3">
                    <dt>Account holder</dt><dd>{{ $acc['account_holder_name'] ?? '—' }}</dd>
                    @if(!empty($acc['account_number']))<dt>Bank</dt><dd>{{ $acc['bank_name'] ?? '—' }}</dd><dt>Account number</dt><dd>{{ $acc['account_number'] }}</dd><dt>IFSC</dt><dd>{{ $acc['ifsc_code'] ?? '—' }}</dd>@endif
                    @if(!empty($acc['upi_id']))<dt>UPI ID</dt><dd>{{ $acc['upi_id'] }}</dd>@endif
                    <dt>Requested</dt><dd>{{ $w->created_at->format('d M Y, H:i') }}</dd>
                    @if($w->requested_note)<dt>Driver note</dt><dd>{{ $w->requested_note }}</dd>@endif
                    @if($w->status !== 'pending')<dt>Handled by</dt><dd>{{ $w->reviewer?->name ?? '—' }} · {{ $w->reviewed_at?->format('d M Y, H:i') }}</dd>@endif
                    @if($w->reference)<dt>Reference</dt><dd>{{ $w->reference }}</dd>@endif
                    @if($w->admin_note)<dt>Admin note</dt><dd>{{ $w->admin_note }}</dd>@endif
                </dl>
            </div></div>
            @if($w->status === 'pending')
                <div class="sv-surface mb-3"><div class="sv-head"><h5>Mark as paid</h5><div class="sub">Send the money to the account above, then record the transaction reference</div></div><div class="sv-body">
                    <form method="POST" action="{{ route($rp . 'withdrawals.pay', $w) }}">@csrf
                        <label class="form-label">Bank / UPI reference</label><input name="reference" class="form-control mb-2 @error('reference') is-invalid @enderror" required maxlength="120" placeholder="e.g. UTR 4231...">
                        <label class="form-label">Note (optional)</label><input name="admin_note" class="form-control mb-3" maxlength="500">
                        <button class="btn btn-pc w-100" onclick="return confirm('Confirm you have paid {{ $cur }}{{ number_format((float) $w->amount, \App\Models\AppSetting::currencyDecimals()) }}?')">Mark paid</button>
                    </form></div></div>
                <div class="sv-surface"><div class="sv-head"><h5>Reject</h5></div><div class="sv-body">
                    <form method="POST" action="{{ route($rp . 'withdrawals.reject', $w) }}">@csrf
                        <label class="form-label">Reason shown to the driver</label><input name="admin_note" class="form-control mb-3" required maxlength="500" placeholder="e.g. Bank details do not match">
                        <button class="btn btn-outline-danger w-100">Reject request</button>
                    </form></div></div>
            @endif
        </div>
        <div class="col-lg-7">
            <div class="sv-surface"><div class="sv-head"><h5>Rides in this withdrawal</h5><div class="sub">Online earnings add, cash commission owed takes off</div></div>
                <div class="table-responsive"><table class="table sv-table align-middle mb-0">
                    <thead><tr><th>Ride</th><th>Paid by</th><th class="text-end">Effect</th></tr></thead><tbody>
                    @forelse($w->settlements as $s)
                        <tr><td><a class="fw-semibold text-decoration-none" href="{{ $s->booking ? route($rp . 'rides.show', $s->booking) : '#' }}">{{ $s->booking?->ride_number ?? '#' . $s->ride_booking_id }}</a></td><td>{{ $s->payment_method === 'cash' ? 'Cash' : ucfirst($s->payment_method) }}</td>
                            <td class="text-end {{ $s->netEffect() < 0 ? 'text-danger' : '' }}">{{ $s->netEffect() < 0 ? '−' : '+' }}{{ $cur }}{{ number_format(abs($s->netEffect()), \App\Models\AppSetting::currencyDecimals()) }}</td></tr>
                    @empty
                        <tr><td colspan="3"><div class="sv-empty py-3">No rides are linked to this request.</div></td></tr>
                    @endforelse
                    </tbody></table></div></div>
        </div>
    </div>
</div>
@endsection
