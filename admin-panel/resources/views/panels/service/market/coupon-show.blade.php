@extends('layouts.panel')
@section('panel', 'service')
@section('title', $coupon->code)
@section('header', $coupon->code)
@section('subtitle', $coupon->title)

@php $mk = 'admin.service-panel.market.'; $expired = $coupon->ends_at && $coupon->ends_at->isPast(); @endphp
@section('styles') @include('panels.service.market._ui') @endsection
@section('actions')
    <a href="{{ route($mk . 'coupons') }}" class="btn btn-light btn-sm"><i class="fas fa-arrow-left me-1"></i> Promotions</a>
    <a href="{{ route($mk . 'coupons.edit', $coupon) }}" class="btn btn-pc btn-sm">Edit</a>
@endsection

@section('content')
<div class="sv-shell">
    <div class="sv-kpis">
        <div class="sv-kpi"><span class="ic"><i class="fas fa-users"></i></span><div class="l">Times used</div><div class="v">{{ $used }}@if($coupon->usage_limit)<span class="fs-6 text-muted"> / {{ $coupon->usage_limit }}</span>@endif</div></div>
        <div class="sv-kpi"><span class="ic"><i class="fas fa-indian-rupee-sign"></i></span><div class="l">Discount given</div><div class="v">{{ \App\Support\Currency::symbol() }}{{ number_format($given, \App\Models\AppSetting::currencyDecimals()) }}</div></div>
        <div class="sv-kpi"><span class="ic"><i class="fas fa-toggle-on"></i></span><div class="l">Status</div><div class="v fs-5"><span class="badge-st {{ $expired ? 'bad' : ($coupon->is_active ? 'ok' : '') }}">{{ $expired ? 'Expired' : ($coupon->is_active ? 'On' : 'Off') }}</span></div>
            <form method="POST" action="{{ route($mk . 'coupons.toggle', $coupon) }}" class="mt-2">@csrf<button class="btn btn-sm btn-outline-secondary">{{ $coupon->is_active ? 'Turn off' : 'Turn on' }}</button></form></div>
    </div>

    <div class="row g-3">
        <div class="col-lg-5"><div class="sv-surface h-100"><div class="sv-head"><h5>Rules</h5></div><div class="sv-body">
            <dl class="sv-kv mb-0">
                <dt>Discount</dt><dd>{{ $coupon->discount_type === 'percent' ? rtrim(rtrim(number_format($coupon->value, 2), '0'), '.') . '%' : \App\Support\Currency::symbol() . number_format($coupon->value, \App\Models\AppSetting::currencyDecimals()) }}@if($coupon->max_discount_minor) (up to {{ \App\Support\Currency::symbol() }}{{ number_format($coupon->max_discount_minor / 100, \App\Models\AppSetting::currencyDecimals()) }})@endif</dd>
                <dt>Minimum order</dt><dd>{{ $coupon->min_order_minor ? \App\Support\Currency::symbol() . number_format($coupon->min_order_minor / 100, \App\Models\AppSetting::currencyDecimals()) : 'None' }}</dd>
                <dt>Per customer</dt><dd>{{ $coupon->per_user_limit }}{{ $coupon->first_booking_only ? ', first booking only' : '' }}</dd>
                <dt>Valid</dt><dd>{{ $coupon->starts_at?->format('d M Y H:i') ?? 'Now' }} → {{ $coupon->ends_at?->format('d M Y H:i') ?? 'No end' }}</dd>
                <dt>Paid by</dt><dd>{{ ucfirst($coupon->funded_by) }}</dd>
                <dt>Services</dt><dd>{{ $services ? implode(', ', $services) : 'All services' }}</dd>
                @if($coupon->description)<dt>Description</dt><dd>{{ $coupon->description }}</dd>@endif
            </dl>
        </div></div></div>
        <div class="col-lg-7"><div class="sv-surface h-100"><div class="sv-head"><div><h5>Recent uses</h5><div class="sub">Latest 100</div></div></div>
            <div class="table-responsive"><table class="table sv-table align-middle mb-0"><thead><tr><th>When</th><th>Customer</th><th>Booking</th><th class="text-end">Discount</th></tr></thead><tbody>
                @forelse($rows as $r)
                    <tr><td class="small">{{ \Carbon\Carbon::parse($r->created_at)->format('d M H:i') }}</td><td>{{ $r->customer ?? '–' }}</td>
                        <td>@if($r->booking_id)<a href="{{ route($mk . 'bookings.show', $r->booking_id) }}" class="text-decoration-none">{{ $r->booking_number }}</a>@endif @if($r->status !== 'reserved')<span class="badge-st">released</span>@endif</td>
                        <td class="text-end">{{ \App\Support\Currency::symbol() }}{{ number_format($r->discount_minor / 100, \App\Models\AppSetting::currencyDecimals()) }}</td></tr>
                @empty
                    <tr><td colspan="4"><div class="sv-empty"><i class="fas fa-ticket"></i>Nobody has used this code yet.</div></td></tr>
                @endforelse
            </tbody></table></div>
        </div></div>
    </div>
</div>
@endsection
