@extends('layouts.panel')
@section('panel', 'service')
@section('title', 'Reviews')
@section('header', 'Reviews')
@section('subtitle', 'What customers say about completed jobs')

@php $mk = 'admin.service-panel.market.'; @endphp
@section('styles') @include('panels.service.market._ui') @endsection

@section('content')
<div class="sv-shell">
    <div class="sv-kpis">
        <div class="sv-kpi"><span class="ic"><i class="fas fa-comments"></i></span><div class="l">Reviews</div><div class="v">{{ $kpi['total'] }}</div></div>
        <div class="sv-kpi"><span class="ic"><i class="fas fa-star"></i></span><div class="l">Average rating</div><div class="v">{{ $kpi['avg'] ? number_format((float) $kpi['avg'], 2) : '–' }}</div></div>
        <div class="sv-kpi"><span class="ic"><i class="fas fa-face-frown"></i></span><div class="l">1–2 stars</div><div class="v">{{ $kpi['low'] }}</div></div>
        <div class="sv-kpi"><span class="ic"><i class="fas fa-eye-slash"></i></span><div class="l">Hidden</div><div class="v">{{ $kpi['hidden'] }}</div></div>
    </div>

    <div class="sv-surface sv-filter"><div class="sv-body"><form method="GET" class="row g-3 align-items-end">
        <div class="col-md-3"><label class="form-label">Search comment</label><input name="q" value="{{ $q }}" class="form-control"></div>
        <div class="col-md-3"><label class="form-label">Provider</label><select name="provider" class="form-select"><option value="">All</option>@foreach($providers as $p)<option value="{{ $p->id }}" @selected((string) ($f['provider'] ?? '') === (string) $p->id)>{{ $p->display_name }}</option>@endforeach</select></div>
        <div class="col-md-2"><label class="form-label">Stars</label><select name="rating" class="form-select"><option value="">Any</option>@foreach([5, 4, 3, 2, 1] as $n)<option value="{{ $n }}" @selected((string) ($f['rating'] ?? '') === (string) $n)>{{ $n }} ★</option>@endforeach</select></div>
        <div class="col-md-2"><label class="form-label">Status</label><select name="status" class="form-select"><option value="">All</option><option value="published" @selected(($f['status'] ?? '') === 'published')>Published</option><option value="hidden" @selected(($f['status'] ?? '') === 'hidden')>Hidden</option></select></div>
        <div class="col-md-1"><button class="btn btn-pc w-100" style="min-height:44px;border-radius:13px">Go</button></div>
        <div class="col-md-1"><a href="{{ route($mk . 'reviews') }}" class="btn btn-light w-100" style="min-height:44px;border-radius:13px">Reset</a></div>
    </form></div></div>

    <div class="sv-surface">
        <div class="table-responsive"><table class="table sv-table align-middle">
            <thead><tr><th>Rating</th><th>Review</th><th>Provider</th><th>Booking</th><th>Date</th><th>Status</th><th class="text-end">Actions</th></tr></thead><tbody>
            @forelse($rows as $r)
                <tr>
                    <td class="text-nowrap" style="color:#f59e0b">{{ str_repeat('★', $r->rating) }}<span class="text-muted opacity-25">{{ str_repeat('★', 5 - $r->rating) }}</span></td>
                    <td style="max-width:340px"><div class="small text-muted">{{ $r->displayName() }}</div>{{ \Illuminate\Support\Str::limit($r->comment, 110) ?: '—' }}</td>
                    <td>{{ $r->provider?->display_name }}</td>
                    <td>@if($r->booking)<a class="text-decoration-none" href="{{ route($mk . 'bookings.show', $r->booking_id) }}">{{ $r->booking->booking_number }}</a>@endif</td>
                    <td class="small">{{ $r->created_at->format('d M Y') }}</td>
                    <td><span class="badge-st {{ $r->status === 'published' ? 'ok' : 'bad' }}">{{ ucfirst($r->status) }}</span></td>
                    <td class="text-end"><a href="{{ route($mk . 'reviews.show', $r) }}" class="btn btn-sm btn-soft">Open</a></td>
                </tr>
            @empty
                <tr><td colspan="7"><div class="sv-empty"><i class="fas fa-star"></i>No reviews {{ array_filter($f) || $q ? 'match these filters' : 'yet' }}.</div></td></tr>
            @endforelse
            </tbody></table></div>
        <div class="sv-body sv-pager">{{ $rows->links() }}</div>
    </div>
</div>
@endsection
