<section class="fm-parcel-card fm-parcel-bottom-sheet">
    <h2>{{ $title ?? 'Live tracking' }}</h2>
    <p>{{ $subtitle ?? 'Your parcel status updates will appear here.' }}</p>
    @include('services.parcel.components.status-timeline', ['current' => $current ?? 'pending'])
</section>
