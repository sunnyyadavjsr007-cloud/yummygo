@php
    $currency = \App\Support\StorefrontPresenter::currencySymbol();
    $rows = [
        'Base fare' => $pricing['base_fare'] ?? 0,
        'Weight charge' => $pricing['weight_charge'] ?? 0,
        'Distance charge'.(isset($pricing['distance_km']) ? ' ('.$pricing['distance_km'].' km)' : '') => $pricing['distance_charge'] ?? 0,
        'Delivery speed' => $pricing['delivery_option_charge'] ?? 0,
        'Insurance' => $pricing['insurance'] ?? 0,
        'Platform fee' => $pricing['platform_fee'] ?? 0,
        'Tax' => $pricing['tax'] ?? 0,
    ];
@endphp
<div class="fm-parcel-review">
    @foreach($rows as $label => $amount)
        @if((float) $amount > 0 || in_array($label, ['Base fare', 'Platform fee', 'Tax'], true))
            <div class="fm-parcel-review-row">
                <span>{{ $label }}</span>
                <strong>{{ $currency }}{{ number_format((float) $amount, \App\Models\AppSetting::currencyDecimals()) }}</strong>
            </div>
        @endif
    @endforeach
</div>
<div class="fm-parcel-total">
    <span>Total</span>
    <strong>{{ $currency }}{{ number_format((float) ($pricing['total'] ?? 0), \App\Models\AppSetting::currencyDecimals()) }}</strong>
</div>
