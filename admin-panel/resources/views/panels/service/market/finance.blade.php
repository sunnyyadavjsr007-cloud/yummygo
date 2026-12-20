@extends('layouts.panel')
@section('panel', 'service')
@section('title', 'Finance')
@section('header', 'Finance')
@section('subtitle', 'Payments, refunds, provider earnings and payouts')

@php $mk = 'admin.service-panel.market.'; $icons = ['Paid in (online)' => 'fa-credit-card', 'Refunded' => 'fa-rotate-left', 'Money we hold' => 'fa-vault', 'Owed to providers' => 'fa-hand-holding-dollar', 'Our income (commission and fees)' => 'fa-chart-line']; @endphp
@section('styles') @include('panels.service.market._ui') @endsection

@section('content')
<div class="sv-shell">
    <div class="sv-hero">
        <h2>Money</h2>
        <p>What came in, what went back, what providers are owed and what we keep. "Money we hold" should equal "Owed to providers" plus "Our income" once every booking is settled; a gap means something is mid-way, such as a payment not yet confirmed or a refund still processing.</p>
        <div class="sv-chips">
            <a class="sv-chip" href="{{ route($mk . 'finance.payouts') }}"><i class="fas fa-building-columns"></i>Payouts</a>
            <a class="sv-chip" href="{{ route($mk . 'finance.commission') }}"><i class="fas fa-percent"></i>Commission rules</a>
            <a class="sv-chip" href="{{ route($mk . 'reports') }}"><i class="fas fa-chart-simple"></i>Reports</a>
        </div>
    </div>
    @include('panels.service.market._finance-nav')

    <div class="sv-kpis">
        @foreach($stats as $label => $value)
            <div class="sv-kpi"><span class="ic"><i class="fas {{ $icons[$label] ?? 'fa-indian-rupee-sign' }}"></i></span><div class="l">{{ $label }}</div><div class="v">{{ \App\Support\Currency::symbol() }}{{ number_format($value, \App\Models\AppSetting::currencyDecimals()) }}</div></div>
        @endforeach
    </div>

    <div class="sv-surface">
        <div class="sv-head"><div><h5>Needs attention</h5><div class="sub">Open the list to act</div></div></div>
        <div class="sv-body">
            @foreach($attention as $label => $a)
                <a href="{{ route($mk . $a['route']) }}" class="d-flex justify-content-between align-items-center border-bottom py-2 text-decoration-none text-reset">
                    <span>{{ $label }}</span><span class="badge-st {{ $a['n'] > 0 ? (str_contains($label, 'failed') ? 'bad' : 'warn') : 'ok' }}">{{ $a['n'] }}</span></a>
            @endforeach
        </div>
    </div>
</div>
@endsection
