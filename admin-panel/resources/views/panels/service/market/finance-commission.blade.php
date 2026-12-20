@extends('layouts.panel')
@section('panel', 'service')
@section('title', 'Commission')
@section('header', 'Commission')
@section('subtitle', 'What the platform keeps from each job')

@php
    $mk = 'admin.service-panel.market.';
    $m = fn ($minor) => number_format(\App\Modules\ServiceBooking\Support\Money::fromMinor((int) $minor), \App\Models\AppSetting::currencyDecimals());
@endphp
@section('styles') @include('panels.service.market._ui') @endsection
@section('actions')<a href="{{ route($mk . 'finance.rules.create') }}" class="btn btn-pc btn-sm"><i class="fas fa-plus me-1"></i> New rule</a>@endsection

@section('content')
<div class="sv-shell">
    @include('panels.service.market._finance-nav')
    <div class="sv-kpis">
        <div class="sv-kpi"><span class="ic"><i class="fas fa-percent"></i></span><div class="l">Platform default</div><div class="v">{{ rtrim(rtrim(number_format($default, 2), '0'), '.') }}%</div><div class="n">setting service_default_commission_percent</div></div>
        <div class="sv-kpi"><span class="ic"><i class="fas fa-sliders"></i></span><div class="l">Special rules</div><div class="v">{{ $rows->count() }}</div></div>
    </div>
    <div class="alert alert-light border small mb-0">Taken from the price of the work, before tax. The most specific rule wins: provider + service, then provider, then service, then the platform default. Changes apply to jobs completed from now on.</div>
    <div class="sv-surface">
        <div class="table-responsive"><table class="table sv-table align-middle">
            <thead><tr><th>Provider</th><th>Service</th><th>Percent</th><th>Plus fixed ({{ \App\Support\Currency::symbol() }})</th><th>Note</th><th class="text-end">Actions</th></tr></thead><tbody>
            @forelse($rows as $r)
                <tr><td class="fw-semibold">{{ $r->provider?->display_name ?? 'All providers' }}</td><td>{{ $r->offering?->name ?? 'All services' }}</td><td>{{ rtrim(rtrim(number_format($r->percent, 2), '0'), '.') }}%</td><td>{{ $m($r->fixed_minor) }}</td>
                    <td class="small text-muted">{{ $r->note }}@if(! $r->is_active) <span class="badge-st">Off</span>@endif</td>
                    <td class="text-end text-nowrap"><a href="{{ route($mk . 'finance.rules.edit', $r) }}" class="btn btn-sm btn-light">Edit</a>
                        <form method="POST" action="{{ route($mk . 'finance.rules.delete', $r) }}" class="d-inline" onsubmit="return confirm('Remove this rule?')">@csrf @method('DELETE')<button class="btn btn-sm btn-outline-danger">Remove</button></form></td></tr>
            @empty
                <tr><td colspan="6"><div class="sv-empty"><i class="fas fa-percent"></i>No rules: the platform default applies to everyone.<div class="mt-2"><a href="{{ route($mk . 'finance.rules.create') }}" class="btn btn-pc btn-sm">Add a rule</a></div></div></td></tr>
            @endforelse
            </tbody></table></div>
    </div>
</div>
@endsection
