@extends('layouts.provider')
@section('title', 'Booking requests')
@section('header', 'Booking requests')
@section('subtitle', 'New jobs offered to you. The first provider to accept gets the job.')

@section('content')
@forelse($offers as $o)
    @php $b = $o->booking; $secs = max(0, now()->diffInSeconds($o->expires_at, false)); @endphp
    <div class="card mb-3"><div class="card-body">
        <div class="d-flex flex-wrap justify-content-between gap-3">
            <div>
                <div class="fw-bold fs-5">{{ $b->offering?->name }}</div>
                <div>{{ $b->scheduled_at->format('D d M Y, H:i') }} – {{ $b->ends_at->format('H:i') }}</div>
                <div class="text-muted small">Area: {{ ($b->address_snapshot['city'] ?? '—') }} {{ $b->address_snapshot['pincode'] ?? '' }} · the exact address is shown once you accept</div>
                @if($b->notes)<div class="small mt-1"><b>Customer note:</b> {{ $b->notes }}</div>@endif
                <div class="fw-semibold mt-1">{{ \App\Support\Currency::symbol() }}{{ number_format((float) $b->total, \App\Models\AppSetting::currencyDecimals()) }} <span class="badge-st">{{ $b->payment_method === 'cod' ? 'Pay after service' : 'Paid online' }}</span></div>
            </div>
            <div class="text-end">
                <div class="small text-muted mb-2">Answer within <b data-countdown="{{ $secs }}">{{ gmdate('i:s', $secs) }}</b></div>
                <form method="POST" action="{{ route('provider.requests.accept', $o->id) }}" class="d-inline">@csrf<button class="btn btn-pc">Accept job</button></form>
                <form method="POST" action="{{ route('provider.requests.reject', $o->id) }}" class="d-inline">@csrf<button class="btn btn-outline-secondary">Decline</button></form>
            </div>
        </div>
    </div></div>
@empty
    <div class="card"><div class="card-body text-center text-muted py-5">No requests right now. New jobs appear here when customers book services you offer.</div></div>
@endforelse
@endsection

@section('scripts')
<script>
    document.querySelectorAll('[data-countdown]').forEach(function (el) {
        var left = parseInt(el.dataset.countdown, 10);
        var t = setInterval(function () {
            left--;
            if (left <= 0) { clearInterval(t); location.reload(); return; }
            el.textContent = String(Math.floor(left / 60)).padStart(2, '0') + ':' + String(left % 60).padStart(2, '0');
        }, 1000);
    });
</script>
@endsection
