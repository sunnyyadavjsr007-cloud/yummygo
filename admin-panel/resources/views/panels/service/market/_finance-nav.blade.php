@php
    $fm = 'admin.service-panel.market.';
    $items = ['finance' => ['Overview', 'fa-gauge-high'], 'finance.payments' => ['Payments', 'fa-credit-card'], 'finance.refunds' => ['Refunds', 'fa-rotate-left'], 'finance.payouts' => ['Payouts', 'fa-building-columns'],
        'finance.earnings' => ['Earnings', 'fa-coins'], 'finance.ledger' => ['Ledger', 'fa-book'], 'finance.commission' => ['Commission', 'fa-percent']];
@endphp
<div class="d-flex flex-wrap gap-2 mb-3">
    @foreach($items as $r => [$label, $icon])
        @php $on = $r === 'finance' ? request()->routeIs($fm . 'finance') : request()->routeIs($fm . $r . '*') || ($r === 'finance.commission' && request()->routeIs($fm . 'finance.rules*')); @endphp
        <a href="{{ route($fm . $r) }}" class="btn btn-sm rounded-pill {{ $on ? 'btn-pc' : 'btn-soft' }}"><i class="fas {{ $icon }} me-1"></i>{{ $label }}</a>
    @endforeach
</div>
