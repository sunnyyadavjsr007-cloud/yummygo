@extends('layouts.panel')
@section('panel', 'service')
@section('title', 'Reports')
@section('header', 'Reports')
@section('subtitle', 'How the marketplace is doing')

@php
    $mk = 'admin.service-panel.market.';
    $max = max(1, (int) $perDay->max());
    $icons = ['Bookings made' => 'fa-calendar-check', 'Completed' => 'fa-circle-check', 'Cancelled' => 'fa-ban', 'Completion rate' => 'fa-gauge-high',
        'Value of completed jobs' => 'fa-indian-rupee-sign', 'Paid online' => 'fa-credit-card', 'Refunded' => 'fa-rotate-left', 'Commission earned' => 'fa-percent',
        'Disputes raised' => 'fa-triangle-exclamation', 'Average rating' => 'fa-star'];
    $statusTone = ['completed' => 'ok', 'closed' => 'ok', 'cancelled' => 'bad', 'no_show' => 'bad', 'disputed' => 'bad'];
    $days = \Carbon\Carbon::parse($from)->diffInDays(\Carbon\Carbon::parse($to)) + 1;
@endphp

@section('styles') @include('panels.service.market._ui') @endsection

@section('content')
<div class="sv-shell">
    <div class="sv-hero">
        <h2>Marketplace reports</h2>
        <p>Bookings, money and provider performance for the dates you choose. Every number comes from the same records as the booking and finance pages, so they always agree.</p>
        <div class="sv-chips">
            <span class="sv-chip"><i class="fas fa-calendar-days"></i>{{ \Carbon\Carbon::parse($from)->format('d M Y') }} – {{ \Carbon\Carbon::parse($to)->format('d M Y') }}</span>
            <span class="sv-chip"><i class="fas fa-clock"></i>{{ $days }} day{{ $days === 1 ? '' : 's' }}</span>
            <a class="sv-chip" href="{{ route($mk . 'finance') }}"><i class="fas fa-wallet"></i>Finance</a>
            <a class="sv-chip" href="{{ route($mk . 'bookings') }}"><i class="fas fa-list-check"></i>Bookings</a>
        </div>
    </div>

    <div class="sv-surface sv-filter">
        <div class="sv-body">
            <form method="GET" class="row g-3 align-items-end">
                <div class="col-sm-6 col-lg-3"><label class="form-label">From</label><input type="date" name="from" value="{{ $from }}" class="form-control"></div>
                <div class="col-sm-6 col-lg-3"><label class="form-label">To</label><input type="date" name="to" value="{{ $to }}" class="form-control"></div>
                <div class="col-lg-3"><button class="btn btn-pc w-100" style="min-height:44px;border-radius:13px"><i class="fas fa-filter me-1"></i> Show report</button></div>
                <div class="col-lg-3">
                    <label class="form-label">Quick ranges</label>
                    <div class="d-flex gap-1 flex-wrap">
                        @foreach(['Today' => [now()->toDateString(), now()->toDateString()], '7 days' => [now()->subDays(6)->toDateString(), now()->toDateString()], '30 days' => [now()->subDays(29)->toDateString(), now()->toDateString()], 'This month' => [now()->startOfMonth()->toDateString(), now()->toDateString()]] as $label => [$f, $t])
                            <a class="btn btn-sm btn-soft rounded-pill" href="{{ route($mk . 'reports', ['from' => $f, 'to' => $t]) }}">{{ $label }}</a>
                        @endforeach
                    </div>
                </div>
            </form>
        </div>
    </div>

    <div class="sv-kpis">
        @foreach($summary as $label => $value)
            <div class="sv-kpi"><span class="ic"><i class="fas {{ $icons[$label] ?? 'fa-chart-simple' }}"></i></span><div class="l">{{ $label }}</div><div class="v">{{ $value }}</div></div>
        @endforeach
    </div>

    <div class="row g-3">
        <div class="col-lg-7"><div class="sv-surface h-100">
            <div class="sv-head"><div><h5>Bookings per day</h5><div class="sub">New bookings created each day</div></div></div>
            <div class="sv-body">
                @forelse($perDay as $d => $n)
                    <div class="d-flex align-items-center gap-3 small mb-2"><span style="width:62px" class="text-muted fw-semibold">{{ \Carbon\Carbon::parse($d)->format('d M') }}</span>
                        <div class="flex-grow-1"><div class="sv-bar" style="width:{{ max(2, round($n / $max * 100)) }}%"></div></div><b style="width:30px" class="text-end">{{ $n }}</b></div>
                @empty
                    <div class="sv-empty"><i class="fas fa-chart-simple"></i>No bookings in this period.</div>
                @endforelse
            </div>
        </div></div>
        <div class="col-lg-5"><div class="sv-surface h-100">
            <div class="sv-head"><div><h5>By status</h5><div class="sub">Where the bookings ended up</div></div></div>
            <div class="sv-body">
                @forelse($byStatus as $s => $n)
                    <div class="d-flex justify-content-between align-items-center border-bottom py-2"><span class="badge-st {{ $statusTone[$s] ?? '' }}">{{ ucwords(str_replace('_', ' ', $s)) }}</span><b>{{ $n }}</b></div>
                @empty
                    <div class="sv-empty"><i class="fas fa-inbox"></i>Nothing yet.</div>
                @endforelse
                @if($cancelledBy->isNotEmpty())
                    <div class="small fw-bold text-muted text-uppercase mt-3 mb-1">Cancelled by</div>
                    @foreach($cancelledBy as $who => $n)<div class="d-flex justify-content-between small border-bottom py-1"><span>{{ ucfirst($who) }}</span><b>{{ $n }}</b></div>@endforeach
                @endif
            </div>
        </div></div>
    </div>

    <div class="sv-surface">
        <div class="sv-head"><div><h5>Services</h5><div class="sub">Top 15 by bookings</div></div></div>
        <div class="table-responsive"><table class="table sv-table align-middle"><thead><tr><th>Service</th><th>Bookings</th><th>Completed</th><th class="text-end">Value of completed</th></tr></thead><tbody>
            @forelse($byService as $s)<tr><td class="fw-semibold">{{ $s->name }}</td><td>{{ $s->bookings }}</td><td>{{ $s->completed }}</td><td class="text-end">{{ \App\Support\Currency::symbol() }}{{ number_format((float) $s->revenue, \App\Models\AppSetting::currencyDecimals()) }}</td></tr>
            @empty<tr><td colspan="4"><div class="sv-empty"><i class="fas fa-screwdriver-wrench"></i>No service activity yet.</div></td></tr>@endforelse
        </tbody></table></div>
    </div>

    <div class="sv-surface">
        <div class="sv-head"><div><h5>Providers</h5><div class="sub">Reliability and earnings in this period</div></div></div>
        <div class="table-responsive"><table class="table sv-table align-middle"><thead><tr><th>Provider</th><th>Requests</th><th>Accepted</th><th>Acceptance</th><th>Completed</th><th>Handed back</th><th>No-shows</th><th>Rating</th><th class="text-end">Earned (net)</th></tr></thead><tbody>
            @forelse($providers as $p)
                <tr><td class="fw-semibold">{{ $p['name'] }}</td><td>{{ $p['offered'] }}</td><td>{{ $p['accepted'] }}</td><td>{{ $p['acceptance'] }}</td><td>{{ $p['completed'] }}</td><td>{{ $p['handed_back'] }}</td>
                    <td class="{{ $p['no_shows'] ? 'text-danger fw-bold' : '' }}">{{ $p['no_shows'] }}</td><td>{{ $p['rating'] }}</td><td class="text-end {{ $p['earned'] < 0 ? 'text-danger' : '' }}">{{ \App\Support\Currency::symbol() }}{{ number_format($p['earned'] / 100, \App\Models\AppSetting::currencyDecimals()) }}</td></tr>
            @empty<tr><td colspan="9"><div class="sv-empty"><i class="fas fa-user-gear"></i>No provider activity in this period.</div></td></tr>@endforelse
        </tbody></table></div>
    </div>

    @if($coupons->isNotEmpty())
    <div class="sv-surface">
        <div class="sv-head"><div><h5>Discount codes used</h5><div class="sub">Uses and discount given</div></div></div>
        <div class="table-responsive"><table class="table sv-table"><thead><tr><th>Code</th><th>Uses</th><th class="text-end">Discount given</th></tr></thead><tbody>
            @foreach($coupons as $c)<tr><td class="fw-semibold">{{ $c->code }}</td><td>{{ $c->uses }}</td><td class="text-end">{{ \App\Support\Currency::symbol() }}{{ number_format($c->discount / 100, \App\Models\AppSetting::currencyDecimals()) }}</td></tr>@endforeach
        </tbody></table></div>
    </div>
    @endif

    <div class="sv-surface">
        <div class="sv-head"><div><h5>Download for accounting</h5><div class="sub">CSV files for the dates above</div></div></div>
        <div class="sv-body"><div class="sv-actions">
            @foreach($exports as $e)<a class="btn btn-soft rounded-pill" href="{{ route($mk . 'reports.export', ['type' => $e, 'from' => $from, 'to' => $to]) }}"><i class="fas fa-file-csv me-1"></i>{{ ucfirst($e) }}</a>@endforeach
        </div></div>
    </div>
</div>
@endsection
