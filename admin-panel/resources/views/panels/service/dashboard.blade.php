@extends('layouts.panel')
@section('panel', 'service')
@section('title', 'Dashboard')
@section('header', 'Service Booking Dashboard')
@section('subtitle', 'Home & professional services at a glance')

@section('styles') @include('panels.service.market._ui') @endsection

@section('content')
<div class="sv-shell">
    <div class="sv-kpis">
        @foreach([
            ['Scheduled today', $stats['today']],
            ['Upcoming', $stats['upcoming']],
            ['Needs a professional', $stats['unassigned']],
            ['In progress', $stats['in_progress']],
            ['Completed', $stats['completed']],
            ['Revenue', \App\Support\Currency::symbol() . number_format($stats['revenue'], \App\Models\AppSetting::currencyDecimals())],
            ['Active professionals', $stats['pros']],
            ['Services in catalogue', $stats['catalog']],
        ] as [$label, $value])
            <div class="sv-kpi"><div class="l">{{ $label }}</div><div class="v">{{ $value }}</div></div>
        @endforeach
    </div>

    <div class="sv-surface">
        <div class="sv-head"><div><h5>Latest bookings</h5><div class="sub">Most recent first</div></div><a class="btn btn-sm btn-soft" href="{{ route('admin.service-panel.bookings') }}">View all</a></div>
        <div class="table-responsive"><table class="table sv-table align-middle mb-0">
            <thead><tr><th>Booking</th><th>Service</th><th>Customer</th><th>When</th><th>Professional</th><th>Status</th></tr></thead>
            <tbody>
            @forelse($recent as $b)
                <tr>
                    <td class="fw-semibold">{{ $b->booking_number }}</td>
                    <td>{{ $b->item?->name ?? '-' }}</td>
                    <td>{{ $b->user?->name ?? '-' }}</td>
                    <td>{{ $b->scheduled_date?->format('d M') }}, {{ substr($b->slot_start, 0, 5) }}</td>
                    <td>{{ $b->professional?->name ?? '-' }}</td>
                    <td><span class="badge-st {{ $b->status === 'completed' ? 'ok' : ($b->status === 'cancelled' ? 'bad' : 'info') }}">{{ ucwords(str_replace('_', ' ', $b->status)) }}</span></td>
                </tr>
            @empty
                <tr><td colspan="6"><div class="sv-empty">No bookings yet.</div></td></tr>
            @endforelse
            </tbody></table></div>
    </div>
</div>
@endsection
