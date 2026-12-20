@extends('layouts.panel')
@section('panel', 'service')
@section('title', $p->display_name)
@section('header', $p->display_name)
@section('subtitle', ucfirst($p->provider_type) . ' provider · account of ' . ($p->user?->name ?? '—'))

@php
    $mk = 'admin.service-panel.market.';
    $st = $p->status->value;
    $tone = ['approved' => 'ok', 'rejected' => 'bad', 'suspended' => 'bad', 'inactive' => 'bad', 'submitted' => 'warn', 'under_review' => 'warn', 'draft' => 'info'];
    $docTone = ['verified' => 'ok', 'rejected' => 'bad', 'pending' => 'warn'];
@endphp

@section('content')
{{-- ── status and decisions ── --}}
<div class="card mb-3"><div class="card-body">
    <div class="d-flex flex-wrap justify-content-between gap-3">
        <div>
            <span class="badge-st {{ $tone[$st] ?? '' }} fs-6">{{ ucwords(str_replace('_', ' ', $st)) }}</span>
            @if($p->status_reason)<div class="small text-danger mt-2">Reason: {{ $p->status_reason }}</div>@endif
            @if(in_array($st, ['submitted', 'under_review']) && $approveErrors)<div class="small text-muted mt-2">To approve: {{ implode(' ', $approveErrors) }}</div>@endif
        </div>
        <form method="POST" class="d-flex flex-wrap align-items-start gap-2" id="decide">
            @csrf
            <input name="reason" class="form-control form-control-sm" style="width:260px" placeholder="Reason (required to reject / suspend / deactivate)">
            @if($st === 'submitted')<button formaction="{{ route($mk . 'providers.decide', [$p, 'review']) }}" class="btn btn-sm btn-outline-primary">Start review</button>@endif
            @if($st === 'under_review')<button formaction="{{ route($mk . 'providers.decide', [$p, 'approve']) }}" class="btn btn-sm btn-pc">Approve</button>@endif
            @if(in_array($st, ['submitted', 'under_review']))<button formaction="{{ route($mk . 'providers.decide', [$p, 'reject']) }}" class="btn btn-sm btn-outline-danger">Reject</button>@endif
            @if($st === 'approved')<button formaction="{{ route($mk . 'providers.decide', [$p, 'suspend']) }}" class="btn btn-sm btn-outline-danger">Suspend</button><button formaction="{{ route($mk . 'providers.decide', [$p, 'deactivate']) }}" class="btn btn-sm btn-outline-secondary">Deactivate</button>@endif
            @if(in_array($st, ['suspended', 'inactive']))<button formaction="{{ route($mk . 'providers.decide', [$p, 'reactivate']) }}" class="btn btn-sm btn-pc">Reactivate</button>@endif
        </form>
    </div>
</div></div>

<div class="row g-3 mb-3">
    <div class="col-lg-6"><div class="card h-100"><div class="card-body">
        <h5 class="fw-bold mb-3">Profile</h5>
        <dl class="row small mb-0">
            <dt class="col-4">Name</dt><dd class="col-8">{{ $p->display_name }}</dd>
            <dt class="col-4">Owner</dt><dd class="col-8">{{ $p->owner_name ?: '—' }}</dd>
            <dt class="col-4">Phone</dt><dd class="col-8">{{ $p->phone ?: '—' }}</dd>
            <dt class="col-4">Email</dt><dd class="col-8">{{ $p->email ?: '—' }}</dd>
            <dt class="col-4">Address</dt><dd class="col-8">{{ collect([$p->address_line, $p->city, $p->state, $p->postal_code])->filter()->implode(', ') ?: '—' }}</dd>
            <dt class="col-4">Experience</dt><dd class="col-8">{{ $p->experience_years !== null ? $p->experience_years . ' years' : '—' }}</dd>
            <dt class="col-4">Qualifications</dt><dd class="col-8">{{ $p->qualifications ?: '—' }}</dd>
            <dt class="col-4">Submitted</dt><dd class="col-8">{{ $p->submitted_at?->format('d M Y H:i') ?? '—' }}</dd>
        </dl>
        @if($p->business)
            <hr><h6 class="fw-bold">Business</h6>
            <dl class="row small mb-0">
                <dt class="col-4">Legal name</dt><dd class="col-8">{{ $p->business->legal_name }}</dd>
                <dt class="col-4">Registration</dt><dd class="col-8">{{ $p->business->registration_number ?: '—' }}</dd>
                <dt class="col-4">GSTIN</dt><dd class="col-8">{{ $p->business->gst_number ?: '—' }}</dd>
                <dt class="col-4">PAN</dt><dd class="col-8">{{ $p->business->pan_number ?: '—' }}</dd>
            </dl>
        @endif
    </div></div></div>

    <div class="col-lg-6"><div class="card h-100"><div class="card-body">
        <h5 class="fw-bold mb-3">Bank account</h5>
        @if($p->bank)
            <dl class="row small">
                <dt class="col-4">Holder</dt><dd class="col-8">{{ $p->bank->account_holder }}</dd>
                <dt class="col-4">Account</dt><dd class="col-8">{{ $p->bank->maskedNumber() }}</dd>
                <dt class="col-4">IFSC</dt><dd class="col-8">{{ $p->bank->ifsc }} @if($p->bank->bank_name)· {{ $p->bank->bank_name }}@endif</dd>
                <dt class="col-4">Status</dt><dd class="col-8"><span class="badge-st {{ $docTone[$p->bank->status] ?? '' }}">{{ ucfirst($p->bank->status) }}</span> @if($p->bank->rejection_reason)<span class="text-danger small">{{ $p->bank->rejection_reason }}</span>@endif</dd>
            </dl>
            <form method="POST" class="d-flex gap-2">@csrf
                <input name="reason" class="form-control form-control-sm" placeholder="Reason (to reject)">
                <button formaction="{{ route($mk . 'bank.decide', [$p->bank, 'verify']) }}" class="btn btn-sm btn-pc">Verify</button>
                <button formaction="{{ route($mk . 'bank.decide', [$p->bank, 'reject']) }}" class="btn btn-sm btn-outline-danger">Reject</button>
            </form>
        @else
            <p class="text-muted small mb-0">No bank details yet.</p>
        @endif
    </div></div></div>
</div>

{{-- ── documents ── --}}
<div class="card mb-3"><div class="card-body">
    <h5 class="fw-bold mb-1">KYC documents</h5>
    <p class="small text-muted">Files are private. “View” opens a link that expires in 10 minutes.</p>
    @php $required = \App\Modules\ServiceBooking\Enums\DocumentType::requiredFor($p->provider_type); @endphp
    <div class="table-responsive"><table class="table align-middle mb-0">
        <thead><tr><th>Document</th><th>Number</th><th>Status</th><th>File</th><th style="min-width:340px">Decision</th></tr></thead><tbody>
        @foreach($required as $t)
            @if(! $p->documents->contains('document_type', $t->value))
                <tr><td>{{ $t->label() }} <span class="badge-st bad">required</span></td><td colspan="4" class="text-muted small">Not uploaded</td></tr>
            @endif
        @endforeach
        @foreach($p->documents as $d)
            <tr>
                <td>{{ $d->type()?->label() ?? $d->document_type }} @if(in_array($d->type(), $required, true))<span class="badge-st info">required</span>@endif</td>
                <td class="small">{{ $d->maskedNumber() ?: '—' }}</td>
                <td><span class="badge-st {{ $docTone[$d->status] ?? '' }}">{{ ucfirst($d->status) }}</span>@if($d->rejection_reason)<div class="small text-danger">{{ $d->rejection_reason }}</div>@endif</td>
                <td><a target="_blank" rel="noopener" href="{{ URL::temporarySignedRoute($mk . 'documents.file', now()->addMinutes(10), $d) }}" class="btn btn-sm btn-outline-secondary">View</a></td>
                <td><form method="POST" class="d-flex gap-2">@csrf
                    <input name="reason" class="form-control form-control-sm" placeholder="Reason (to reject)">
                    <button formaction="{{ route($mk . 'documents.decide', [$d, 'verify']) }}" class="btn btn-sm btn-pc">Verify</button>
                    <button formaction="{{ route($mk . 'documents.decide', [$d, 'reject']) }}" class="btn btn-sm btn-outline-danger">Reject</button>
                </form></td>
            </tr>
        @endforeach
        </tbody></table></div>
</div></div>

{{-- ── listings ── --}}
<div class="card mb-3"><div class="card-body">
    <h5 class="fw-bold mb-1">Service listings</h5>
    <p class="small text-muted">Each offer and its price is approved separately from the provider account.</p>
    <div class="table-responsive"><table class="table align-middle mb-0">
        <thead><tr><th>Service</th><th>Type</th><th>Allowed range</th><th>Provider price</th><th>Status</th><th style="min-width:340px">Decision</th></tr></thead><tbody>
        @forelse($p->listings as $l)
            @php $ls = $l->approval_status->value; @endphp
            <tr>
                <td>{{ $l->offering?->name ?? '—' }}</td>
                <td>{{ ucfirst($l->offering?->booking_type ?? '') }}</td>
                <td class="small text-muted">{{ $l->offering?->min_price !== null ? \App\Support\Currency::symbol() . number_format((float) $l->offering->min_price) : '—' }} – {{ $l->offering?->max_price !== null ? \App\Support\Currency::symbol() . number_format((float) $l->offering->max_price) : '—' }}</td>
                <td class="fw-semibold">{{ \App\Support\Currency::symbol() }}{{ number_format((float) $l->provider_price, \App\Models\AppSetting::currencyDecimals()) }}@unless($l->is_active) <span class="badge-st bad">off</span>@endunless</td>
                <td><span class="badge-st {{ ['approved' => 'ok', 'rejected' => 'bad', 'suspended' => 'bad', 'pending' => 'warn'][$ls] ?? '' }}">{{ ucfirst($ls) }}</span>@if($l->rejection_reason)<div class="small text-danger">{{ $l->rejection_reason }}</div>@endif</td>
                <td><form method="POST" class="d-flex gap-2">@csrf
                    <input name="reason" class="form-control form-control-sm" placeholder="Reason (reject / suspend)">
                    @if($ls === 'pending' || $ls === 'suspended')<button formaction="{{ route($mk . 'listings.decide', [$l, 'approve']) }}" class="btn btn-sm btn-pc">Approve</button>@endif
                    @if($ls === 'pending')<button formaction="{{ route($mk . 'listings.decide', [$l, 'reject']) }}" class="btn btn-sm btn-outline-danger">Reject</button>@endif
                    @if($ls === 'approved')<button formaction="{{ route($mk . 'listings.decide', [$l, 'suspend']) }}" class="btn btn-sm btn-outline-danger">Suspend</button>@endif
                </form></td>
            </tr>
        @empty
            <tr><td colspan="6" class="text-muted text-center py-3">No services listed yet.</td></tr>
        @endforelse
        </tbody></table></div>
</div></div>

<div class="row g-3 mb-4">
    <div class="col-lg-6"><div class="card h-100"><div class="card-body">
        <h6 class="fw-bold">Service areas</h6>
        @forelse($p->serviceAreas as $sa)<span class="badge-st me-1 mb-1">{{ $sa->area?->name }}@if($sa->area?->city) · {{ $sa->area->city->name }}@endif</span>@empty<span class="text-muted small">None chosen.</span>@endforelse
    </div></div></div>
    <div class="col-lg-6"><div class="card h-100"><div class="card-body">
        <h6 class="fw-bold">Team</h6>
        @forelse($p->staff as $m)<div class="small">{{ $m->user?->name }} <span class="badge-st">{{ $m->staff_role }}</span></div>@empty<span class="text-muted small">Works alone.</span>@endforelse
    </div></div></div>
</div>

<div class="card mb-4"><div class="card-body">
    <h6 class="fw-bold">Decision history</h6>
    @forelse($log as $row)
        <div class="small border-bottom py-1"><span class="text-muted">{{ \Carbon\Carbon::parse($row->created_at)->format('d M H:i') }}</span> · <b>{{ $row->action }}</b>@if($row->reason) — {{ $row->reason }}@endif</div>
    @empty
        <span class="text-muted small">Nothing recorded yet.</span>
    @endforelse
</div></div>
@endsection
