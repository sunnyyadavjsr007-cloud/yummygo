@php
    $parcel = $order->parcelOrder ?? null;
    $pickup = data_get($parcel, 'pickup_address.city') ?: 'Pickup';
    $drop = data_get($parcel, 'drop_address.city') ?: 'Drop';
    $status = \Illuminate\Support\Str::headline($order->status ?? 'pending');
@endphp
<a href="{{ route('pwa.parcel.track', $order) }}" class="fm-parcel-booking-card">
    <span>
        <strong>#{{ $order->order_number ?? $order->id }}</strong>
        <small>{{ $pickup }} to {{ $drop }}</small>
        <small>{{ data_get($parcel, 'weight_kg', 0) }} kg - {{ \Illuminate\Support\Str::headline(data_get($parcel, 'delivery_option', 'standard')) }}</small>
    </span>
    <b>{{ $status }}</b>
</a>
