@extends('layouts.panel')
@section('panel', 'ride')
@section('title', 'Driver Earnings')
@section('header', 'Driver Earnings')
@section('subtitle', 'How every completed ride was split between the platform and the driver')

@php $rp = 'admin.ride-panel.'; $cur = \App\Support\Currency::symbol(); @endphp
@section('styles') @include('panels.ride._ui') @endsection
@section('actions')<a href="{{ route($rp . 'money-settings') }}" class="btn btn-light btn-sm"><i class="fas fa-percent me-1"></i> Commission settings</a>@endsection

@section('content')
<div class="sv-shell">
    <div class="sv-kpis">
        <div class="sv-kpi"><span class="ic"><i class="fas fa-building-columns"></i></span><div class="l">Platform commission</div><div class="v">{{ $cur }}{{ number_format($kpi['commission'], \App\Models\AppSetting::currencyDecimals()) }}</div></div>
        <div class="sv-kpi"><span class="ic"><i class="fas fa-wallet"></i></span><div class="l">Driver earnings</div><div class="v">{{ $cur }}{{ number_format($kpi['driver_earning'], \App\Models\AppSetting::currencyDecimals()) }}</div></div>
        <div class="sv-kpi"><span class="ic"><i class="fas fa-hand-holding-dollar"></i></span><div class="l">Cash commission owed</div><div class="v">{{ $cur }}{{ number_format($kpi['cash_due'], \App\Models\AppSetting::currencyDecimals()) }}</div><div class="n">Drivers hold the fare</div></div>
        <div class="sv-kpi"><span class="ic"><i class="fas fa-money-bill-transfer"></i></span><div class="l">Payable to drivers</div><div class="v">{{ $cur }}{{ number_format($kpi['payable'], \App\Models\AppSetting::currencyDecimals()) }}</div><div class="n">Online rides, not yet paid out</div></div>
    </div>
    <div class="sv-surface sv-filter"><div class="sv-body"><form method="GET" class="row g-3 align-items-end">
        <div class="col-md-4"><label class="form-label">Search</label><input name="q" value="{{ $q }}" class="form-control" placeholder="Driver name, phone or ride number"></div>
        <div class="col-md-2"><label class="form-label">Paid by</label><select name="method" class="form-select"><option value="">All</option><option value="cash" @selected($method === 'cash')>Cash</option><option value="online" @selected($method === 'online')>Online</option></select></div>
        <div class="col-md-2"><label class="form-label">Status</label><select name="status" class="form-select"><option value="">All</option>@foreach(['pending' => 'Open', 'requested' => 'In a withdrawal', 'settled' => 'Settled'] as $k => $l)<option value="{{ $k }}" @selected($status === $k)>{{ $l }}</option>@endforeach</select></div>
        <div class="col-md-2"><button class="btn btn-pc w-100" style="min-height:44px;border-radius:13px">Filter</button></div>
        <div class="col-md-2"><a href="{{ route($rp . 'earnings') }}" class="btn btn-light w-100" style="min-height:44px;border-radius:13px">Reset</a></div>
    </form></div></div>
    <div class="sv-surface">
        <div class="table-responsive"><table class="table sv-table align-middle">
            <thead><tr><th>Ride</th><th>Driver</th><th>Paid by</th><th>Fare</th><th>Commission</th><th>Driver earns</th><th>Status</th><th class="text-end">Actions</th></tr></thead><tbody>
            @forelse($rows as $s)
                <tr>
                    <td><a class="fw-semibold text-decoration-none" href="{{ $s->booking ? route($rp . 'rides.show', $s->booking) : '#' }}">{{ $s->booking?->ride_number ?? '#' . $s->ride_booking_id }}</a><div class="small text-muted">{{ $s->created_at->format('d M, H:i') }}</div></td>
                    <td>{{ $s->driver?->name ?? '—' }}<div class="small text-muted">{{ $s->driver?->phone }}</div></td>
                    <td>{{ $s->payment_method === 'cash' ? 'Cash' : ucfirst($s->payment_method) }}</td>
                    <td>{{ $cur }}{{ number_format((float) $s->gross_fare, \App\Models\AppSetting::currencyDecimals()) }}</td>
                    <td>{{ $cur }}{{ number_format((float) $s->admin_commission, \App\Models\AppSetting::currencyDecimals()) }}<div class="small text-muted">{{ rtrim(rtrim($s->commission_percent, '0'), '.') }}%</div></td>
                    <td>{{ $cur }}{{ number_format((float) $s->driver_earning, \App\Models\AppSetting::currencyDecimals()) }}</td>
                    <td>
                        <span class="badge-st {{ $s->status === 'settled' ? 'ok' : '' }}">{{ ['pending' => 'Open', 'requested' => 'In a withdrawal', 'settled' => 'Settled'][$s->status] ?? $s->status }}</span>
                        @if($s->payment_method === 'cash' && $s->status === 'pending')<div class="small text-danger">Owes {{ $cur }}{{ number_format((float) $s->owed_to_platform, \App\Models\AppSetting::currencyDecimals()) }}</div>@endif
                    </td>
                    <td class="text-end text-nowrap">
                        @if($s->payment_method === 'cash' && $s->status === 'pending')
                            <form method="POST" action="{{ route($rp . 'earnings.collected', $s) }}" class="d-inline" onsubmit="return confirm('Mark this commission as collected from the driver?')">@csrf<button class="btn btn-sm btn-soft">Mark collected</button></form>
                        @endif
                    </td>
                </tr>
            @empty
                <tr><td colspan="8"><div class="sv-empty"><i class="fas fa-receipt"></i>No ride earnings {{ $q || $status || $method ? 'match these filters' : 'yet. They appear when a ride is completed' }}.</div></td></tr>
            @endforelse
            </tbody></table></div>
        <div class="sv-body sv-pager">{{ $rows->links() }}</div>
    </div>
</div>
@endsection
