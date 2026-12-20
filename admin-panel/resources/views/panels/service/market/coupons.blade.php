@extends('layouts.panel')
@section('panel', 'service')
@section('title', 'Promotions')
@section('header', 'Promotions')
@section('subtitle', 'Discount codes for service bookings')

@php $mk = 'admin.service-panel.market.'; @endphp
@section('styles') @include('panels.service.market._ui') @endsection
@section('actions')<a href="{{ route($mk . 'coupons.create') }}" class="btn btn-pc btn-sm"><i class="fas fa-plus me-1"></i> New code</a>@endsection

@section('content')
<div class="sv-shell">
    <div class="sv-kpis">
        <div class="sv-kpi"><span class="ic"><i class="fas fa-ticket"></i></span><div class="l">Codes</div><div class="v">{{ $kpi['total'] }}</div><div class="n">{{ $kpi['live'] }} live now</div></div>
        <div class="sv-kpi"><span class="ic"><i class="fas fa-users"></i></span><div class="l">Times used</div><div class="v">{{ $kpi['uses'] }}</div></div>
        <div class="sv-kpi"><span class="ic"><i class="fas fa-indian-rupee-sign"></i></span><div class="l">Discount given</div><div class="v">{{ \App\Support\Currency::symbol() }}{{ number_format($kpi['given'], \App\Models\AppSetting::currencyDecimals()) }}</div></div>
    </div>

    <div class="sv-surface sv-filter"><div class="sv-body">
        <form method="GET" class="row g-3 align-items-end">
            <div class="col-md-4"><label class="form-label">Search</label><input name="q" value="{{ $q }}" class="form-control" placeholder="Code or title"></div>
            <div class="col-md-2"><label class="form-label">Status</label><select name="status" class="form-select"><option value="">All</option><option value="on" @selected($status === 'on')>Live</option><option value="off" @selected($status === 'off')>Off</option><option value="expired" @selected($status === 'expired')>Expired</option></select></div>
            <div class="col-md-2"><label class="form-label">Paid by</label><select name="funded_by" class="form-select"><option value="">Anyone</option><option value="platform" @selected($funded_by === 'platform')>Platform</option><option value="provider" @selected($funded_by === 'provider')>Provider</option></select></div>
            <div class="col-md-2"><button class="btn btn-pc w-100" style="min-height:44px;border-radius:13px">Filter</button></div>
            <div class="col-md-2"><a href="{{ route($mk . 'coupons') }}" class="btn btn-light w-100" style="min-height:44px;border-radius:13px">Reset</a></div>
        </form>
    </div></div>

    <div class="sv-surface">
        <div class="table-responsive"><table class="table sv-table align-middle">
            <thead><tr><th>Code</th><th>Discount</th><th>Rules</th><th>Used</th><th>Paid by</th><th>Status</th><th class="text-end">Actions</th></tr></thead><tbody>
            @forelse($coupons as $c)
                @php $expired = $c->ends_at && $c->ends_at->isPast(); @endphp
                <tr>
                    <td><a href="{{ route($mk . 'coupons.show', $c) }}" class="fw-bold text-decoration-none">{{ $c->code }}</a><div class="small text-muted">{{ $c->title }}</div></td>
                    <td>{{ $c->discount_type === 'percent' ? rtrim(rtrim(number_format($c->value, 2), '0'), '.') . '%' : \App\Support\Currency::symbol() . number_format($c->value, \App\Models\AppSetting::currencyDecimals()) }}@if($c->max_discount_minor)<div class="small text-muted">up to {{ \App\Support\Currency::symbol() }}{{ number_format($c->max_discount_minor / 100, \App\Models\AppSetting::currencyDecimals()) }}</div>@endif</td>
                    <td class="small">
                        @if($c->min_order_minor) Min {{ \App\Support\Currency::symbol() }}{{ number_format($c->min_order_minor / 100, \App\Models\AppSetting::currencyDecimals()) }} · @endif
                        {{ $c->per_user_limit }} per customer
                        @if($c->first_booking_only) · first booking only @endif
                        @if($c->service_ids) · {{ count($c->service_ids) }} service(s) @endif
                        @if($c->starts_at || $c->ends_at)<div class="text-muted">{{ $c->starts_at?->format('d M Y') ?? 'now' }} → {{ $c->ends_at?->format('d M Y') ?? 'no end' }}</div>@endif
                    </td>
                    <td>{{ $c->used }}@if($c->usage_limit) / {{ $c->usage_limit }}@endif</td>
                    <td class="small">{{ ucfirst($c->funded_by) }}</td>
                    <td><span class="badge-st {{ $expired ? 'bad' : ($c->is_active ? 'ok' : '') }}">{{ $expired ? 'Expired' : ($c->is_active ? 'On' : 'Off') }}</span></td>
                    <td class="text-end text-nowrap">
                        <a href="{{ route($mk . 'coupons.show', $c) }}" class="btn btn-sm btn-soft">View</a>
                        <a href="{{ route($mk . 'coupons.edit', $c) }}" class="btn btn-sm btn-light">Edit</a>
                        <form method="POST" action="{{ route($mk . 'coupons.toggle', $c) }}" class="d-inline">@csrf<button class="btn btn-sm btn-outline-secondary">{{ $c->is_active ? 'Turn off' : 'Turn on' }}</button></form>
                    </td>
                </tr>
            @empty
                <tr><td colspan="7"><div class="sv-empty"><i class="fas fa-ticket"></i>No codes {{ $q || $status || $funded_by ? 'match these filters' : 'yet' }}.<div class="mt-2"><a href="{{ route($mk . 'coupons.create') }}" class="btn btn-pc btn-sm">Create a code</a></div></div></td></tr>
            @endforelse
            </tbody></table></div>
        <div class="sv-body sv-pager">{{ $coupons->links() }}</div>
    </div>
</div>
@endsection
