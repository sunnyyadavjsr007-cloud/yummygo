@extends('layouts.panel')
@section('panel', 'service')
@section('title', 'Review #' . $r->id)
@section('header', 'Review #' . $r->id)
@section('subtitle', $r->provider?->display_name)

@php $mk = 'admin.service-panel.market.'; @endphp
@section('styles') @include('panels.service.market._ui') @endsection
@section('actions')<a href="{{ route($mk . 'reviews') }}" class="btn btn-light btn-sm"><i class="fas fa-arrow-left me-1"></i> Reviews</a>@endsection

@section('content')
<div class="row g-3">
    <div class="col-lg-7"><div class="sv-surface"><div class="sv-body">
        <div class="fs-4" style="color:#f59e0b">{{ str_repeat('★', $r->rating) }}<span class="text-muted opacity-25">{{ str_repeat('★', 5 - $r->rating) }}</span>
            <span class="badge-st {{ $r->status === 'published' ? 'ok' : 'bad' }} align-middle ms-2">{{ ucfirst($r->status) }}</span></div>
        <p class="mt-3 mb-2 fs-6">{{ $r->comment ?: 'No comment written.' }}</p>
        @if($r->provider_reply)<div class="small mt-3 ps-3 border-start border-3"><b>Provider replied:</b> {{ $r->provider_reply }}</div>@endif
        @if($r->moderation_note)<div class="alert alert-light border small mt-3 mb-0"><b>Moderation:</b> {{ $r->moderation_note }}</div>@endif
    </div></div></div>
    <div class="col-lg-5">
        <div class="sv-surface mb-3"><div class="sv-head"><h5>About</h5></div><div class="sv-body">
            <dl class="sv-kv mb-0">
                <dt>Customer</dt><dd>{{ $r->displayName() }}</dd>
                <dt>Provider</dt><dd><a class="text-decoration-none" href="{{ route($mk . 'providers.show', $r->provider_id) }}">{{ $r->provider?->display_name }}</a></dd>
                @if($r->booking)<dt>Booking</dt><dd><a class="text-decoration-none" href="{{ route($mk . 'bookings.show', $r->booking_id) }}">{{ $r->booking->booking_number }}</a></dd>@endif
                @if($r->technician_rating)<dt>Technician</dt><dd>{{ $r->technician_rating }} ★</dd>@endif
                <dt>Written</dt><dd>{{ $r->created_at->format('d M Y H:i') }}</dd>
            </dl>
        </div></div>
        <div class="sv-surface"><div class="sv-head"><h5>Moderation</h5></div><div class="sv-body">
            <form method="POST" action="{{ route($mk . 'reviews.moderate', $r) }}" class="d-grid gap-2">@csrf
                @if($r->status === 'published')
                    <input type="hidden" name="status" value="hidden">
                    <label class="form-label small text-muted fw-bold text-uppercase mb-0">Reason for hiding</label>
                    <input name="note" class="form-control" placeholder="e.g. Abusive language" required minlength="3">
                    <button class="btn btn-outline-danger">Hide this review</button>
                    <div class="small text-muted">Hiding removes it from the provider's rating and from the app.</div>
                @else
                    <input type="hidden" name="status" value="published"><button class="btn btn-pc">Restore this review</button>
                @endif
            </form>
        </div></div>
    </div>
</div>
@endsection
