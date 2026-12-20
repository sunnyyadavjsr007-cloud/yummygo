@extends('layouts.restaurant')

@php
    $appName = \App\Models\AppSetting::getValue('app_name', config('app.name'));
    $email = \App\Models\AppSetting::getValue('support_email', \App\Models\AppSetting::getValue('contact_email', config('mail.from.address')));
    $phone = \App\Models\AppSetting::getValue('support_phone', \App\Models\AppSetting::getValue('contact_phone', ''));
    $hours = \App\Models\AppSetting::getValue('support_hours', '');
@endphp

@section('title', 'Contact Support')

@section('styles')
@include('admin.driver-requests._style')
@include('restaurant.partials._catalog-parity')
@endsection

@section('content')
<div class="sv-shell">
    <div class="sv-crumb">
        <div class="path">Help &amp; Support / Contact</div>
        <a href="{{ route('restaurant.support.index') }}" class="btn btn-light btn-sm"><i class="fas fa-arrow-left me-1"></i> Back</a>
    </div>

    <div class="row g-3">
        <div class="col-lg-7">
            <div class="sv-surface"><div class="sv-head"><h5>Reach the {{ $appName }} team</h5><div class="sub">We usually reply within one working day</div></div>
                <div class="sv-body">
                    <dl class="sv-kv mb-0">
                        @if($email)<dt>Email</dt><dd><a href="mailto:{{ $email }}">{{ $email }}</a></dd>@endif
                        @if($phone)<dt>Phone</dt><dd><a href="tel:{{ preg_replace('/\s+/', '', $phone) }}">{{ $phone }}</a></dd>@endif
                        @if($hours)<dt>Hours</dt><dd>{{ $hours }}</dd>@endif
                        @unless($email || $phone)<dt>Contact</dt><dd>Raise a ticket below and the team will answer there.</dd>@endunless
                    </dl>
                </div>
            </div>
        </div>
        <div class="col-lg-5">
            <div class="sv-surface"><div class="sv-head"><h5>Prefer a ticket?</h5><div class="sub">Keeps the whole conversation in one place</div></div>
                <div class="sv-body">
                    <a href="{{ route('restaurant.support.create') }}" class="btn btn-pc w-100"><i class="fas fa-ticket me-2"></i> Raise a support ticket</a>
                    <a href="{{ route('restaurant.support.faq') }}" class="btn btn-light w-100 mt-2"><i class="fas fa-book me-2"></i> Browse the FAQs</a>
                </div>
            </div>
        </div>
    </div>
</div>
@endsection
