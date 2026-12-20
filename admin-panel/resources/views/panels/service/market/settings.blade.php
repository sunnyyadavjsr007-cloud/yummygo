@extends('layouts.panel')
@section('panel', 'service')
@section('title', 'Marketplace settings')
@section('header', 'Marketplace settings')
@section('subtitle', 'The rules behind bookings, visits and money. Changes apply from now on.')

@section('content')
<div class="card mb-3 border-0" style="background:var(--pc-soft)"><div class="card-body d-flex flex-wrap justify-content-between align-items-center gap-3">
    <div>
        <div class="fw-bold mb-1"><i class="fas fa-link me-1"></i> Payments and currency come from the main settings</div>
        <div class="small">{{ $payments['message'] }}</div>
        <div class="small text-muted mt-1">Currency: <b>{{ $currency['symbol'] }}</b> ({{ $currency['code'] }}), {{ $currency['decimals'] }} decimals.</div>
    </div>
    <a href="{{ route('admin.settings.payment') }}" class="btn btn-sm btn-pc">Open Settings &gt; Payment</a>
</div></div>
<form method="POST" action="{{ route('admin.service-panel.market.settings.save') }}">
    @csrf
    @foreach($groups as $group => $items)
        <div class="card mb-3"><div class="card-body">
            <h6 class="fw-bold mb-3">{{ $group }}</h6>
            <div class="row g-3">
                @foreach($items as $s)
                    <div class="col-md-6">
                        @if($s['type'] === 'bool')
                            <div class="form-check">
                                <input class="form-check-input" type="checkbox" id="{{ $s['key'] }}" name="{{ $s['key'] }}" value="1" @checked(old($s['key'], $s['value']))>
                                <label class="form-check-label fw-semibold" for="{{ $s['key'] }}">{{ $s['label'] }}</label>
                            </div>
                        @else
                            <label class="form-label small fw-semibold mb-1" for="{{ $s['key'] }}">{{ $s['label'] }}</label>
                            <input class="form-control form-control-sm @error($s['key']) is-invalid @enderror" id="{{ $s['key'] }}" name="{{ $s['key'] }}" type="number" step="{{ $s['type'] === 'int' ? 1 : 0.01 }}" min="{{ $s['min'] }}" max="{{ $s['max'] }}" value="{{ old($s['key'], $s['value']) }}">
                            @error($s['key'])<div class="invalid-feedback">{{ $message }}</div>@enderror
                        @endif
                        <div class="small text-muted mt-1">{{ $s['help'] }} <span class="text-nowrap">(usual: {{ $s['type'] === 'bool' ? ($s['default'] ? 'on' : 'off') : $s['default'] }})</span></div>
                    </div>
                @endforeach
            </div>
        </div></div>
    @endforeach
    <button class="btn btn-primary mb-4">Save settings</button>
</form>
@endsection
