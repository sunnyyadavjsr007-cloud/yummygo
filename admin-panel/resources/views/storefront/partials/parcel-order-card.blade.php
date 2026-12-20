@php
    $pickup = is_array($order->pickup_address) ? $order->pickup_address : [];
    $drop = is_array($order->delivery_address) ? $order->delivery_address : [];
    $status = str_replace('_', ' ', (string) $order->status);
@endphp

<article class="sf-parcel-order-card" data-parcel-order-id="{{ $order->id }}">
    <div class="sf-parcel-order-card__head">
        <div>
            <strong>{{ $order->parcel_number ?? ('#'.$order->id) }}</strong>
            <small>{{ ucfirst($order->parcel_type ?? trans_key('storefront.fallbacks.package')) }} · {{ rtrim(rtrim(number_format((float) $order->weight_kg, 2), '0'), '.') }} kg</small>
        </div>
        <span>{{ ucfirst($status ?: 'created') }}</span>
    </div>
    <div class="sf-parcel-order-card__route">
        <p><i class="fas fa-dot-circle"></i><span>{{ data_get($pickup, 'address', 'Pickup address pending') }}</span></p>
        <p><i class="fas fa-map-marker-alt"></i><span>{{ data_get($drop, 'address', 'Drop address pending') }}</span></p>
    </div>
    <div class="sf-parcel-order-card__meta">
        <span>{{ $order->currency_code ?: 'INR' }} {{ number_format((float) $order->grand_total, \App\Models\AppSetting::currencyDecimals()) }}</span>
        <span>Pickup OTP {{ $order->pickup_otp ?: '-' }}</span>
        <span>Delivery OTP {{ $order->delivery_otp ?: '-' }}</span>
    </div>
</article>
