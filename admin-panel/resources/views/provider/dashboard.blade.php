@extends('layouts.provider')
@section('title', 'Dashboard')
@section('header', 'Welcome, ' . $p->display_name)
@section('subtitle', ucfirst($p->provider_type) . ' provider')

@php
    $st = $p->status->value;
    $msg = [
        'draft' => ['info', 'Finish your details below, then submit them for verification.'],
        'submitted' => ['warn', 'Your details are with our team. We will review them shortly.'],
        'under_review' => ['warn', 'Our team is reviewing your documents.'],
        'approved' => ['ok', 'You are approved. Your approved services are open for bookings.'],
        'rejected' => ['bad', 'Your application needs changes: ' . ($p->status_reason ?: 'see the notes on your documents') . '. Fix them and submit again.'],
        'suspended' => ['bad', 'Your account is suspended' . ($p->status_reason ? ': ' . $p->status_reason : '') . '. Contact support.'],
        'inactive' => ['bad', 'Your account is inactive. Contact support to reactivate it.'],
    ][$st];
@endphp

@section('content')
<div class="card mb-3"><div class="card-body d-flex flex-wrap justify-content-between align-items-center gap-3">
    <div><span class="badge-st {{ $msg[0] }} fs-6">{{ ucwords(str_replace('_', ' ', $st)) }}</span><div class="mt-2">{{ $msg[1] }}</div></div>
    @if(in_array($st, ['draft', 'rejected']) && \App\Modules\ServiceBooking\Support\ProviderAccess::allows($role, 'submit'))
        <form method="POST" action="{{ route('provider.submit') }}">@csrf<button class="btn btn-pc" @disabled($steps)>Submit for verification</button></form>
    @endif
</div></div>

@if($steps)
<div class="card mb-3"><div class="card-body">
    <h5 class="fw-bold">Before you can submit</h5>
    <ul class="mb-0">@foreach($steps as $s)<li>{{ $s }}</li>@endforeach</ul>
</div></div>
@endif

<div class="row g-3">
    @foreach([['Services listed', $stats['listings'], 'fa-screwdriver-wrench'], ['Approved', $stats['approved'], 'fa-circle-check'], ['Awaiting approval', $stats['pending'], 'fa-hourglass-half'], ['Areas served', $stats['areas'], 'fa-location-dot'], ['Team members', $stats['staff'], 'fa-users']] as [$label, $value, $icon])
        <div class="col-6 col-lg"><div class="card stat h-100"><div class="d-flex justify-content-between align-items-start">
            <div><div class="v">{{ $value }}</div><div class="l">{{ $label }}</div></div>
            <span class="rounded-3 d-grid" style="width:40px;height:40px;place-items:center;background:var(--pc-soft);color:var(--pc)"><i class="fas {{ $icon }}"></i></span>
        </div></div></div>
    @endforeach
</div>
@endsection
