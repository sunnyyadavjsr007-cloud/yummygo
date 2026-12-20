@extends('layouts.panel')
@section('panel', 'service')
@section('title', $b->booking_number)
@section('header', 'Booking ' . $b->booking_number)
@section('subtitle', ($b->offering?->name ?? '') . ' · ' . $b->scheduled_at?->format('D d M Y, H:i'))

@php
    $mk = 'admin.service-panel.market.';
    $st = $b->status->value;
    $canAssign = in_array($st, ['confirmed', 'provider_assigned', 'accepted'], true);
    $canCancel = ! $b->status->isTerminal() && ! in_array($st, ['completed', 'awaiting_customer_confirmation'], true);
@endphp

@section('content')
<div class="card mb-3"><div class="card-body d-flex flex-wrap justify-content-between gap-3">
    <div>
        <span class="badge-st info fs-6">{{ ucwords(str_replace('_', ' ', $st)) }}</span>
        <span class="badge-st ms-1">Payment: {{ $b->payment_status->value }}</span>
        @if($b->needs_ops)<div class="text-danger small mt-2">Needs attention: {{ $b->ops_reason }}</div>@endif
    </div>
    @if($st === 'confirmed' && ! $b->activeAssignment)
        <form method="POST" action="{{ route($mk . 'bookings.restart', $b) }}">@csrf<button class="btn btn-outline-primary btn-sm">Restart provider search</button></form>
    @endif
</div></div>

<div class="row g-3 mb-3">
    <div class="col-lg-6"><div class="card h-100"><div class="card-body">
        <h5 class="fw-bold mb-3">Customer &amp; job</h5>
        <dl class="row small mb-0">
            <dt class="col-4">Customer</dt><dd class="col-8">{{ $b->customer?->name }} · {{ $b->customer?->phone }}</dd>
            <dt class="col-4">Address</dt><dd class="col-8">{{ collect($b->address_snapshot)->only(['address', 'city', 'state', 'pincode'])->filter()->implode(', ') }}</dd>
            <dt class="col-4">When</dt><dd class="col-8">{{ $b->scheduled_at?->format('d M Y H:i') }} → {{ $b->ends_at?->format('H:i') }} ({{ $b->duration_minutes }} min)</dd>
            <dt class="col-4">Notes</dt><dd class="col-8">{{ $b->notes ?: '—' }}</dd>
            <dt class="col-4">Dispatch</dt><dd class="col-8">{{ $b->dispatch_mode === 'customer_selected' ? 'Customer chose a provider' . ($b->allow_fallback ? ' (others allowed)' : ' (no fallback)') : 'Automatic' }}</dd>
            <dt class="col-4">Provider</dt><dd class="col-8">{{ $b->provider?->display_name ?? '—' }} {{ $b->provider?->phone }}</dd>
        </dl>
    </div></div></div>
    <div class="col-lg-6"><div class="card h-100"><div class="card-body">
        <h5 class="fw-bold mb-3">Price</h5>
        <table class="table table-sm mb-2"><tbody>
        @foreach($b->items as $i)<tr><td>{{ $i->name_snapshot }} @if($i->quantity != 1)<span class="text-muted">× {{ rtrim(rtrim((string) $i->quantity, '0'), '.') }}</span>@endif</td><td class="text-end">{{ \App\Support\Currency::symbol() }}{{ number_format((float) $i->total, \App\Models\AppSetting::currencyDecimals()) }}</td></tr>@endforeach
        <tr class="text-muted"><td>Discount</td><td class="text-end">−{{ \App\Support\Currency::symbol() }}{{ number_format((float) $b->discount, \App\Models\AppSetting::currencyDecimals()) }}</td></tr>
        <tr class="text-muted"><td>Tax {{ $b->tax_inclusive ? '(included)' : '' }}</td><td class="text-end">{{ \App\Support\Currency::symbol() }}{{ number_format((float) $b->tax, \App\Models\AppSetting::currencyDecimals()) }}</td></tr>
        <tr class="fw-bold"><td>Total</td><td class="text-end">{{ \App\Support\Currency::symbol() }}{{ number_format((float) $b->total, \App\Models\AppSetting::currencyDecimals()) }}</td></tr>
        </tbody></table>
        @foreach($b->answers as $a)<div class="small"><span class="text-muted">{{ $a->question_snapshot }}</span> — {{ $a->answer }}</div>@endforeach
        @if($b->cancellation)<hr><div class="small">Cancelled by <b>{{ $b->cancellation->actor_type }}</b>@if($b->cancellation->reason): {{ $b->cancellation->reason }}@endif · fee {{ \App\Support\Currency::symbol() }}{{ number_format((float) $b->cancellation->cancellation_fee, \App\Models\AppSetting::currencyDecimals()) }} · owed back {{ \App\Support\Currency::symbol() }}{{ number_format((float) $b->cancellation->refund_amount, \App\Models\AppSetting::currencyDecimals()) }}</div>@endif
    </div></div></div>
</div>

@if($canAssign)
<div class="card mb-3"><div class="card-body">
    <h5 class="fw-bold mb-1">{{ $b->activeAssignment ? 'Reassign' : 'Assign a provider' }}</h5>
    <p class="small text-muted">The provider is asked to accept. A reason is required and is recorded. Providers marked busy are already booked at that time; tick “override” only when you are sure.</p>
    <form method="POST" action="{{ route($mk . 'bookings.assign', $b) }}" class="row g-2 align-items-end">
        @csrf
        <div class="col-md-4"><label class="form-label small mb-1">Provider</label>
            <select name="provider_id" class="form-select form-select-sm" required>
                <option value="">Choose…</option>
                @if($candidates->isNotEmpty())<optgroup label="Cover this address">@foreach($candidates as $c)<option value="{{ $c['id'] }}">{{ $c['name'] }} — {{ $c['free'] ? 'free' : 'busy' }}</option>@endforeach</optgroup>@endif
                @if($others->isNotEmpty())<optgroup label="Other approved providers (outside coverage)">@foreach($others as $o)<option value="{{ $o->id }}">{{ $o->display_name }}</option>@endforeach</optgroup>@endif
            </select></div>
        <div class="col-md-4"><label class="form-label small mb-1">Reason</label><input name="reason" class="form-control form-control-sm" required minlength="3" placeholder="Why this provider?"></div>
        <div class="col-md-2"><div class="form-check mt-3"><input class="form-check-input" type="checkbox" name="override_capacity" value="1" id="oc"><label class="form-check-label small" for="oc">Override capacity</label></div></div>
        <div class="col-md-2"><button class="btn btn-pc btn-sm w-100">Assign</button></div>
    </form>
</div></div>
@endif

<div class="row g-3 mb-3">
    <div class="col-lg-6"><div class="card h-100"><div class="card-body">
        <h6 class="fw-bold">Provider offers</h6>
        @forelse($b->offers as $o)
            <div class="small border-bottom py-1">Round {{ optional($b->rounds->firstWhere('id', $o->round_id))->round_number }} · <b>{{ $o->provider?->display_name }}</b> — {{ $o->response_status->value }}@if($o->response_reason) ({{ $o->response_reason }})@endif <span class="text-muted">{{ $o->offered_at?->format('d M H:i') }}</span></div>
        @empty
            <span class="text-muted small">No offers sent.</span>
        @endforelse
        <h6 class="fw-bold mt-3">Assignments</h6>
        @forelse($b->assignments as $a)
            <div class="small border-bottom py-1"><b>{{ $a->provider?->display_name }}</b> via {{ $a->assigned_via }} — {{ $a->status }}@if($a->released_reason) ({{ $a->released_reason }})@endif</div>
        @empty
            <span class="text-muted small">Nobody assigned yet.</span>
        @endforelse
    </div></div></div>
    <div class="col-lg-6"><div class="card h-100"><div class="card-body">
        <h6 class="fw-bold">Timeline</h6>
        @foreach($b->logs as $l)
            <div class="small border-bottom py-1"><span class="text-muted">{{ $l->created_at->format('d M H:i') }}</span> · {{ $l->from_status === $l->to_status ? '' : ucwords(str_replace('_', ' ', $l->to_status)) . ' — ' }}{{ $l->reason }} <span class="text-muted">({{ $l->actor_type }})</span></div>
        @endforeach
    </div></div></div>
</div>

@php $money = fn ($minor) => number_format(\App\Modules\ServiceBooking\Support\Money::fromMinor((int) $minor), \App\Models\AppSetting::currencyDecimals()); @endphp
@if($payments->isNotEmpty() || $b->payment_method === 'online')
<div class="card mb-3"><div class="card-body">
    <h6 class="fw-bold">Payment <span class="badge-st ms-1">{{ ucwords(str_replace('_', ' ', $b->payment_status->value)) }}</span></h6>
    @foreach($payments as $p)
        <div class="small border-bottom py-1">{{ $p->created_at->format('d M H:i') }} · {{ $p->gateway }} · {{ \App\Support\Currency::symbol() }}{{ $money($p->amount_minor) }} · <b>{{ ucfirst($p->status) }}</b> <span class="text-muted">{{ $p->gateway_payment_id ?: $p->gateway_order_id }}</span></div>
    @endforeach
    @foreach($refunds as $r)
        <div class="small border-bottom py-1">Refund {{ $r->created_at->format('d M H:i') }} · {{ \App\Support\Currency::symbol() }}{{ $money($r->amount_minor) }} · <b>{{ ucfirst($r->status->value) }}</b> · {{ $r->reason }}@if($r->failure_reason) <span class="text-danger">({{ $r->failure_reason }})</span>@endif</div>
    @endforeach
    @foreach($earnings as $e)
        <div class="small border-bottom py-1">Provider {{ $e->kind }}: price {{ \App\Support\Currency::symbol() }}{{ $money($e->gross_minor) }}, commission {{ \App\Support\Currency::symbol() }}{{ $money($e->commission_minor) }}, provider gets {{ \App\Support\Currency::symbol() }}{{ $money($e->net_minor) }} · {{ str_replace('_', ' ', $e->status) }}</div>
    @endforeach
    @if($payments->where('status', 'paid')->isNotEmpty())
        <form method="POST" action="{{ route($mk . 'bookings.refund', $b) }}" class="row g-2 mt-2" onsubmit="return confirm('Send this refund to the customer?')">@csrf
            <div class="col-md-2"><input name="amount" type="number" step="0.01" min="0.01" class="form-control form-control-sm" placeholder="Amount {{ \App\Support\Currency::symbol() }}" required></div>
            <div class="col-md-7"><input name="reason" class="form-control form-control-sm" placeholder="Reason (kept on the record)" required minlength="3"></div>
            <div class="col-md-3"><button class="btn btn-sm btn-outline-danger w-100">Refund customer</button></div>
        </form>
        <div class="small text-muted mt-1">The amount is capped at what is still refundable. If the job was already earned, the provider's share of the refund is taken back from them.</div>
    @endif
</div></div>
@endif

@if($b->technician)
<div class="card mb-3"><div class="card-body small">Technician: <b>{{ $b->technician->name }}</b>@if(!empty(((array) $b->meta)['completion_summary'])) · Work note: {{ ((array) $b->meta)['completion_summary'] }}@endif</div></div>
@endif

@if($b->evidence->isNotEmpty())
<div class="card mb-3"><div class="card-body">
    <h6 class="fw-bold">Photos from the job</h6>
    <div class="d-flex flex-wrap gap-3">
        @foreach($b->evidence as $e)
            <a href="{{ route($mk . 'bookings.evidence', [$b, $e]) }}" target="_blank" rel="noopener" class="text-decoration-none small text-center">
                <img src="{{ route($mk . 'bookings.evidence', [$b, $e]) }}" alt="{{ $e->type }} photo" style="width:120px;height:120px;object-fit:cover;border-radius:10px;border:1px solid #e5e7eb"><br>
                {{ ucfirst($e->type) }}@if($e->caption) · {{ \Illuminate\Support\Str::limit($e->caption, 24) }}@endif
            </a>
        @endforeach
    </div>
</div></div>
@endif

@foreach($b->issues as $issue)
<div class="card mb-3 {{ $issue->isOpen() ? 'border-danger' : '' }}"><div class="card-body">
    <h6 class="fw-bold">{{ ['dispute' => 'Customer dispute', 'customer_no_show' => 'Customer no-show (reported by the technician)', 'provider_no_show' => 'Provider no-show (reported by the customer)'][$issue->type] ?? $issue->type }}
        <span class="badge-st {{ $issue->isOpen() ? 'danger' : '' }} ms-2">{{ ucfirst($issue->status) }}</span></h6>
    <div class="small mb-2">{{ $issue->reason }} <span class="text-muted">· {{ $issue->created_at->format('d M H:i') }}</span></div>
    @if($issue->isOpen())
        <form method="POST" action="{{ route($mk . 'bookings.issues.resolve', [$b, $issue]) }}" class="row g-2" onsubmit="return confirm('Resolve this and update the booking?')">
            @csrf
            <div class="col-md-3">
                <select name="outcome" class="form-select form-select-sm" required>
                    @if($st === 'disputed')<option value="complete">Work was done: mark completed</option>@endif
                    @if($st === 'disputed')<option value="cancel">Cancel the booking</option>@endif
                    <option value="close">Close without completing</option>
                </select>
            </div>
            <div class="col-md-7"><input name="note" class="form-control form-control-sm" required minlength="3" placeholder="Note (kept on the audit trail)"></div>
            <div class="col-md-2"><button class="btn btn-sm btn-primary w-100">Resolve</button></div>
        </form>
    @else
        <div class="small text-muted">Resolved: {{ $issue->resolution }} — {{ $issue->resolution_note }}</div>
    @endif
</div></div>
@endforeach

@if($canCancel)
<div class="card mb-4"><div class="card-body">
    <h6 class="fw-bold">Cancel this booking</h6>
    <form method="POST" action="{{ route($mk . 'bookings.cancel', $b) }}" class="d-flex gap-2" onsubmit="return confirm('Cancel booking {{ $b->booking_number }}?')">
        @csrf
        <input name="reason" class="form-control form-control-sm" required minlength="3" placeholder="Reason (recorded)">
        <button class="btn btn-sm btn-outline-danger">Cancel booking</button>
    </form>
    <div class="small text-muted mt-2">Cancelling on the business's behalf is never charged to the customer.</div>
</div></div>
@endif
@endsection
