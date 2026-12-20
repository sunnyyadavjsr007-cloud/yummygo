@php
    $current = $current ?? 'pending';
    $steps = $steps ?? [
        'pending' => 'Searching driver',
        'assigned' => 'Driver assigned',
        'arriving' => 'Driver arriving',
        'picked_up' => 'Parcel picked',
        'in_transit' => 'In transit',
        'delivered' => 'Completed',
    ];
    $keys = array_keys($steps);
    $currentIndex = max(0, array_search($current, $keys, true) ?: 0);
@endphp
<div class="fm-parcel-timeline">
    @foreach($steps as $key => $label)
        @php $index = $loop->index; @endphp
        <div class="fm-parcel-timeline__item {{ $index <= $currentIndex ? 'is-done' : '' }} {{ $key === $current ? 'is-active' : '' }}">
            <span>{{ $index < $currentIndex ? 'OK' : $loop->iteration }}</span>
            <strong>{{ $label }}</strong>
        </div>
    @endforeach
</div>
