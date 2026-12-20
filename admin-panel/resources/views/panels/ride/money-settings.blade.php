@extends('layouts.panel')
@section('panel', 'ride')
@section('title', 'Commission Settings')
@section('header', 'Commission Settings')
@section('subtitle', 'What the platform keeps from each ride, and the cash limit for drivers')

@php $rp = 'admin.ride-panel.'; $cur = \App\Support\Currency::symbol(); @endphp
@section('styles') @include('panels.ride._ui') @endsection

@section('content')
<div class="sv-shell"><div class="row"><div class="col-lg-7">
    <form method="POST" action="{{ route($rp . 'money-settings.save') }}" class="sv-surface">@csrf @method('PUT')
        <div class="sv-head"><h5>Ride money rules</h5></div>
        <div class="sv-body row g-3">
            <div class="col-md-6"><label class="form-label">Default platform commission %</label><input name="ride_admin_commission_percent" type="number" step="0.01" min="0" max="100" required class="form-control @error('ride_admin_commission_percent') is-invalid @enderror" value="{{ old('ride_admin_commission_percent', $commission) }}"><div class="form-text">Taken from every ride fare. A ride vehicle type can set its own rate on its edit page.</div>@error('ride_admin_commission_percent')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
            <div class="col-md-6"><label class="form-label">Cash commission limit {{ $cur }}</label><input name="ride_cash_due_limit" type="number" step="0.01" min="0" class="form-control" value="{{ old('ride_cash_due_limit', $limit) }}"><div class="form-text">A driver who owes more than this cannot accept new rides until it is cleared. 0 means no limit.</div></div>
            <div class="col-md-6"><label class="form-label">Smallest withdrawal {{ $cur }}</label><input name="ride_min_withdrawal" type="number" step="0.01" min="0" class="form-control" value="{{ old('ride_min_withdrawal', $min) }}"></div>
            <div class="col-12"><div class="sv-kv small text-muted">
                <b>Cash ride:</b> the driver keeps the fare, so the commission is a due they owe. <b>Online ride:</b> the platform holds the fare, so the driver's share is added to their balance. A withdrawal pays the balance, with dues taken off first.
            </div></div>
        </div>
        <div class="sv-body"><button class="btn btn-pc">Save settings</button></div>
    </form>
</div></div></div>
@endsection
