@extends('layouts.provider')
@section('title', 'Reviews')
@section('header', 'Reviews')
@section('subtitle', 'What customers say about your work')

@section('content')
<div class="card mb-3"><div class="card-body d-flex gap-4 align-items-center">
    <div class="fs-1 fw-bold">{{ $p->rating_avg !== null ? number_format($p->rating_avg, 1) : '–' }}</div>
    <div><div class="fs-5">{{ str_repeat('★', (int) round($p->rating_avg ?? 0)) }}<span class="text-muted">{{ str_repeat('★', 5 - (int) round($p->rating_avg ?? 0)) }}</span></div>
        <div class="small text-muted">{{ $p->rating_count }} review{{ $p->rating_count === 1 ? '' : 's' }}</div></div>
</div></div>

@forelse($reviews as $r)
    <div class="card mb-2"><div class="card-body">
        <div class="fw-bold">{{ str_repeat('★', $r->rating) }}<span class="text-muted">{{ str_repeat('★', 5 - $r->rating) }}</span>
            @if($r->status === 'hidden')<span class="badge-st bad ms-1">Hidden by our team</span>@endif</div>
        <div class="small text-muted">{{ $r->displayName() }} · {{ $r->booking?->booking_number }} · {{ $r->created_at->format('d M Y') }}</div>
        @if($r->comment)<div class="mt-1">{{ $r->comment }}</div>@else<div class="small text-muted mt-1">No comment.</div>@endif
        @if($r->status === 'published')
            <form method="POST" action="{{ route('provider.reviews.reply', $r->id) }}" class="mt-2">@csrf
                <div class="input-group input-group-sm"><input name="reply" class="form-control" maxlength="500" required minlength="2" placeholder="Reply to this review" value="{{ $r->provider_reply }}"><button class="btn btn-pc">{{ $r->provider_reply ? 'Update reply' : 'Reply' }}</button></div>
            </form>
        @endif
    </div></div>
@empty
    <div class="card"><div class="card-body text-center text-muted py-4">No reviews yet. They appear after customers rate completed jobs.</div></div>
@endforelse
{{ $reviews->links() }}
@endsection
