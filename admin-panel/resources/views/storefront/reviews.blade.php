{{-- resources/views/storefront/reviews.blade.php --}}
@extends('storefront.layout')

@section('title', ($pageTitle ?? 'Reviews').' - '.config('app.name', 'FreshMart'))
@section('body_class', 'sf-store-reviews-page')

@section('content')
@php
    $reviewSummary = $reviewSummary ?? [
        'average' => 0,
        'total_ratings' => 0,
        'total_reviews' => 0,
        'distribution' => [5 => 0, 4 => 0, 3 => 0, 2 => 0, 1 => 0],
        'max_count' => 0,
    ];
    $averageRating = number_format((float) data_get($reviewSummary, 'average', 0), 1);
    $reviewsCount = (int) data_get($reviewSummary, 'total_ratings', 0);
    $writtenReviewsCount = (int) data_get($reviewSummary, 'total_reviews', 0);
    $ratingDistribution = data_get($reviewSummary, 'distribution', [5 => 0, 4 => 0, 3 => 0, 2 => 0, 1 => 0]);
    $maxRatingCount = max(1, (int) data_get($reviewSummary, 'max_count', 0));
    $ratingFillPercent = max(0, min(100, ((float) data_get($reviewSummary, 'average', 0) / 5) * 100));
    $storeUrl = route('storefront.stores.show', ['store' => $store->slug ?: $store->id] + ($storefrontQuery ?? []));
@endphp

<style>
.fm-reviews-page {
    min-height: 100vh;
    padding: 12px 12px calc(80px + var(--fm-safe-bottom, 0px));
    background: var(--fm-bg, #f5f7f8);
}

.fm-reviews-shell {
    width: min(720px, 100%);
    margin: 0 auto;
}

.fm-reviews-top {
    display: grid;
    gap: 12px;
    margin-bottom: 14px;
}

.fm-reviews-back {
    display: inline-flex;
    width: max-content;
    align-items: center;
    gap: 6px;
    color: var(--fm-primary, #2daa37);
    font-size: 13px;
    font-weight: 800;
    text-decoration: none;
}

.fm-reviews-title {
    display: grid;
    gap: 4px;
}

.fm-reviews-title h1 {
    margin: 0;
    color: var(--fm-text, #1a1a2e);
    font-size: 22px;
    font-weight: 900;
    line-height: 1.1;
}

.fm-reviews-title p {
    margin: 0;
    color: var(--fm-text-secondary, #6b7280);
    font-size: 13px;
}

.fm-store-rating-card {
    display: grid;
    grid-template-columns: minmax(0, .9fr) minmax(0, 1.25fr);
    gap: 18px;
    align-items: center;
    margin-bottom: 14px;
    padding: 18px 16px;
    border: 1px solid var(--fm-border, #e5e7eb);
    border-radius: var(--fm-radius, 10px);
    background: var(--fm-card-bg, #ffffff);
    box-shadow: var(--fm-shadow, 0 2px 8px rgba(0,0,0,0.06));
}

.fm-store-rating-card__score {
    display: grid;
    justify-items: center;
    gap: 7px;
    padding-right: 18px;
    border-right: 1px solid var(--fm-border, #e5e7eb);
    text-align: center;
}

.fm-store-rating-stars {
    --rating-fill: 0%;
    position: relative;
    display: inline-block;
    color: #d8dde3;
    font-size: 30px;
    font-weight: 900;
    letter-spacing: 1px;
    line-height: 1;
}

.fm-store-rating-stars::before {
    content: "★★★★★";
    position: absolute;
    inset: 0;
    width: var(--rating-fill);
    overflow: hidden;
    color: #059b22;
    white-space: nowrap;
}

.fm-store-rating-card__score strong {
    color: var(--fm-text, #1a1a2e);
    font-size: 15px;
    font-weight: 800;
}

.fm-store-rating-card__score span {
    color: var(--fm-text-secondary, #6b7280);
    font-size: 13px;
    line-height: 1.35;
}

.fm-store-rating-card__bars {
    display: grid;
    gap: 8px;
}

.fm-store-rating-row {
    display: grid;
    grid-template-columns: 30px minmax(0, 1fr) 42px;
    gap: 9px;
    align-items: center;
    color: var(--fm-text-secondary, #6b7280);
    font-size: 13px;
    font-weight: 700;
}

.fm-store-rating-row b {
    color: var(--fm-text, #1a1a2e);
    font-weight: 800;
}

.fm-store-rating-row__track {
    height: 8px;
    overflow: hidden;
    border-radius: 999px;
    background: #e5e7eb;
}

.fm-store-rating-row__fill {
    display: block;
    width: var(--rating-width);
    height: 100%;
    border-radius: inherit;
    background: #059b22;
}

.fm-reviews-list {
    display: grid;
    gap: 8px;
}

.fm-store-review {
    display: grid;
    gap: 6px;
    padding: 14px 16px;
    border-radius: var(--fm-radius, 10px);
    background: var(--fm-card-bg, #ffffff);
    box-shadow: var(--fm-shadow, 0 2px 8px rgba(0,0,0,0.06));
}

.fm-store-review__head {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 12px;
}

.fm-store-review strong {
    color: var(--fm-text, #1a1a2e);
    font-size: 14px;
    font-weight: 800;
}

.fm-review-rating {
    color: #059b22;
    font-size: 12px;
    font-weight: 900;
}

.fm-store-review p {
    margin: 0;
    color: var(--fm-text-secondary, #6b7280);
    font-size: 13px;
    line-height: 1.45;
}

.fm-store-review time {
    color: var(--fm-text-light, #9ca3af);
    font-size: 11px;
    font-weight: 700;
}

.fm-reviews-pagination {
    margin-top: 14px;
}

@media (max-width: 480px) {
    .fm-store-rating-card {
        grid-template-columns: 1fr;
        gap: 14px;
    }

    .fm-store-rating-card__score {
        padding-right: 0;
        padding-bottom: 14px;
        border-right: 0;
        border-bottom: 1px solid var(--fm-border, #e5e7eb);
    }
}
</style>

<main class="fm-reviews-page">
    <div class="fm-reviews-shell">
        <div class="fm-reviews-top">
            <a href="{{ $storeUrl }}" class="fm-reviews-back">← Back to store</a>
            <div class="fm-reviews-title">
                <h1>Ratings & Reviews</h1>
                <p>{{ $store->name }}</p>
            </div>
        </div>

        <section class="fm-store-rating-card" aria-label="Rating summary">
            <div class="fm-store-rating-card__score">
                <span class="fm-store-rating-stars" style="--rating-fill: {{ $ratingFillPercent }}%;">★★★★★</span>
                <strong>{{ number_format($reviewsCount) }} ratings and {{ number_format($writtenReviewsCount) }} reviews</strong>
                <span>{{ $averageRating }} average rating</span>
            </div>
            <div class="fm-store-rating-card__bars" aria-label="Rating distribution">
                @foreach([5, 4, 3, 2, 1] as $ratingValue)
                    @php
                        $ratingBarCount = (int) ($ratingDistribution[$ratingValue] ?? 0);
                        $ratingBarWidth = $maxRatingCount > 0 ? max(4, ($ratingBarCount / $maxRatingCount) * 100) : 0;
                    @endphp
                    <div class="fm-store-rating-row">
                        <b>{{ $ratingValue }} ★</b>
                        <span class="fm-store-rating-row__track">
                            <span class="fm-store-rating-row__fill" style="--rating-width: {{ $ratingBarCount > 0 ? $ratingBarWidth : 0 }}%;"></span>
                        </span>
                        <span>{{ number_format($ratingBarCount) }}</span>
                    </div>
                @endforeach
            </div>
        </section>

        <section class="fm-reviews-list" aria-label="All reviews">
            @forelse($reviews as $review)
                <article class="fm-store-review">
                    <div class="fm-store-review__head">
                        <strong>{{ $review->user?->name ?? trans_key('storefront.fallbacks.customer') }}</strong>
                        <span class="fm-review-rating">{{ number_format((float) $review->rating, 1) }} ★</span>
                    </div>
                    @if($review->comment)
                        <p>{{ $review->comment }}</p>
                    @endif
                    <time datetime="{{ optional($review->created_at)->toDateString() }}">{{ optional($review->created_at)->format('M d, Y') }}</time>
                </article>
            @empty
                <article class="fm-store-review">
                    <strong>No reviews yet</strong>
                    <p>Reviews will appear here once customers share their feedback.</p>
                </article>
            @endforelse
        </section>

        @if(method_exists($reviews, 'links'))
            <div class="fm-reviews-pagination">
                {{ $reviews->links() }}
            </div>
        @endif
    </div>
</main>
@endsection
