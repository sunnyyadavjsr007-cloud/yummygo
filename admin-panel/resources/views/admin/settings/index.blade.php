@extends('layouts.admin')

@section('title', 'General Settings')
@section('header', 'General Settings')
@section('subtitle', 'Manage platform identity, contact details, and system configuration groups.')

@section('content')
@php
    $settingGroups = [
        'Platform' => [
            ['title' => 'Branding', 'description' => 'Names, logos, colors, and customer app assets.', 'route' => route('admin.settings.branding'), 'icon' => 'fas fa-palette'],
            ['title' => 'Invoice Template', 'description' => 'Customize invoice heading, contact details, accent color, and footer.', 'route' => route('admin.settings.invoice-template'), 'icon' => 'fas fa-file-invoice'],
            ['title' => 'Homepage Content', 'description' => 'Hero text, partner copy, footer links, and storefront content.', 'route' => route('admin.settings.homepage'), 'icon' => 'fas fa-house-chimney'],
            ['title' => 'Home Layouts', 'description' => 'Per-service HyperCom Home Layout Builder & section order.', 'route' => route('admin.home-layouts.index'), 'icon' => 'fas fa-layer-group'],
            ['title' => 'Product Card Builder', 'description' => 'Design reusable product cards for Quick Commerce & Food.', 'route' => route('admin.product-cards.index'), 'icon' => 'fas fa-id-card'],
            ['title' => 'Privacy and Legal', 'description' => 'Terms, privacy policy, refund policy, and legal documents.', 'route' => route('admin.settings.privacy'), 'icon' => 'fas fa-shield-alt'],
        ],
        'Operations' => [
            ['title' => 'Driver Assignment', 'description' => 'Delivery matching, active order limits, route radius, and wallet rules.', 'route' => route('admin.settings.driver_assignment'), 'icon' => 'fas fa-user-check'],
            ['title' => 'Parcel Delivery', 'description' => 'Parcel availability, distance charges, weight charges, and service fees.', 'route' => route('admin.settings.parcel'), 'icon' => 'fas fa-box-open'],
            ['title' => 'Payments', 'description' => 'Customer payment methods, currency, gateway credentials, and app links.', 'route' => route('admin.settings.payment'), 'icon' => 'fas fa-credit-card'],
            ['title' => 'Payout Gateway', 'description' => 'Seller and driver payout provider, schedule, and settlement credentials.', 'route' => route('admin.payout-settings.edit'), 'icon' => 'fas fa-money-bill-transfer'],
        ],
        'Infrastructure' => [
            ['title' => 'Communication', 'description' => 'Email, OTP, SMS, voice calls, and social sign-in providers.', 'route' => route('admin.settings.communication'), 'icon' => 'fas fa-envelope-open-text'],
            ['title' => 'Notifications', 'description' => 'Firebase push, Pusher realtime events, and support escalation alerts.', 'route' => route('admin.settings.notifications'), 'icon' => 'fas fa-bell'],
            ['title' => 'Map and Location', 'description' => 'Google Maps keys, default location, delivery radius, and map behavior.', 'route' => route('admin.settings.map'), 'icon' => 'fas fa-map-location-dot'],
            ['title' => 'Media Storage', 'description' => 'Local or S3 storage for uploads and public media URLs.', 'route' => route('admin.settings.storage'), 'icon' => 'fas fa-cloud-arrow-up'],
            ['title' => 'Cron Jobs', 'description' => 'Scheduler command, installed task status, and queue maintenance.', 'route' => route('admin.settings.cron'), 'icon' => 'fas fa-clock'],
            ['title' => 'Language Setting', 'description' => 'Create supported languages and maintain translation JSON files.', 'route' => route('admin.settings.language'), 'icon' => 'fas fa-language'],
            ['title' => 'AI Assistant', 'description' => 'Voice assistant availability, usage limits, tools, prompts, and Gemini keys.', 'route' => route('admin.settings.assistant'), 'icon' => 'fas fa-robot'],
        ],
    ];
@endphp

@if(session('success'))
    <div class="alert alert-success">{{ session('success') }}</div>
@endif
@if(session('error'))
    <div class="alert alert-danger">{{ session('error') }}</div>
@endif

<div class="settings-directory mb-4">
    @foreach($settingGroups as $group => $items)
        <section class="settings-directory__group">
            <div class="settings-directory__heading"><h2>{{ $group }}</h2></div>
            <div class="row g-3">
                @foreach($items as $item)
                    <div class="col-sm-6 col-xl-3">
                        <a href="{{ $item['route'] }}" class="settings-directory__card h-100">
                            <span><i class="{{ $item['icon'] }}"></i></span>
                            <strong>{{ $item['title'] }}</strong>
                            <small>{{ $item['description'] }}</small>
                        </a>
                    </div>
                @endforeach
            </div>
        </section>
    @endforeach
</div>

<div class="table-card">
    <div class="card-header bg-transparent">
        <h5 class="mb-0 fw-bold">Platform Contact</h5>
    </div>
    <div class="p-4">
        <form action="{{ route('admin.settings.update') }}" method="POST">
            @csrf
            <input type="hidden" name="redirect_to" value="admin.settings.index">
            <div class="row g-3">
                <div class="col-md-6">
                    <label class="form-label fw-semibold">Site Name</label>
                    <input type="text" name="site_name" class="form-control" value="{{ old('site_name', $settings['site_name'] ?? ($settings['app_name'] ?? config('app.name'))) }}">
                </div>
                <div class="col-md-6">
                    <label class="form-label fw-semibold">Contact Email</label>
                    <input type="email" name="contact_email" class="form-control" value="{{ old('contact_email', $settings['contact_email'] ?? config('mail.from.address')) }}">
                </div>
                <div class="col-md-6">
                    <label class="form-label fw-semibold">Contact Phone</label>
                    <input type="text" name="contact_phone" class="form-control" value="{{ old('contact_phone', $settings['contact_phone'] ?? '') }}">
                </div>
                <div class="col-md-6">
                    <label class="form-label fw-semibold">Currency Decimals</label>
                    <input type="number" name="currency_decimals" class="form-control" min="2" max="5" value="{{ old('currency_decimals', max(2, min(5, (int) ($settings['currency_decimals'] ?? 2)))) }}">
                </div>
                <div class="col-12">
                    <label class="form-label fw-semibold">Site Description</label>
                    <textarea name="site_description" class="form-control" rows="3">{{ old('site_description', $settings['site_description'] ?? '') }}</textarea>
                </div>
            </div>
            <button type="submit" class="btn btn-primary mt-4">Save Platform Contact</button>
        </form>
    </div>
</div>

<style>
.settings-directory { display: grid; gap: 24px; }
.settings-directory__heading h2 { font-size: .86rem; font-weight: 800; text-transform: uppercase; color: var(--text-muted, #6b7280); margin: 0 0 10px; letter-spacing: 0; }
.settings-directory__card { min-height: 150px; display: flex; flex-direction: column; gap: 10px; padding: 18px; border: 1px solid var(--border-color, #e5e7eb); border-radius: 8px; background: var(--card-bg, #fff); color: var(--text-primary, #111827); text-decoration: none; box-shadow: 0 8px 24px rgba(15, 23, 42, .05); transition: transform .18s ease, border-color .18s ease, box-shadow .18s ease; }
.settings-directory__card:hover { transform: translateY(-2px); border-color: var(--primary, #ff6b35); box-shadow: 0 12px 30px rgba(15, 23, 42, .08); color: var(--text-primary, #111827); }
.settings-directory__card span { width: 40px; height: 40px; border-radius: 8px; display: inline-flex; align-items: center; justify-content: center; color: var(--primary, #ff6b35); background: rgba(255, 107, 53, .12); }
.settings-directory__card strong { font-size: .98rem; line-height: 1.25; }
.settings-directory__card small { color: var(--text-muted, #6b7280); line-height: 1.45; }
html[data-theme="dark"] .settings-directory__card { background: var(--card-bg, #111827); border-color: rgba(148, 163, 184, .24); color: var(--text-primary, #f8fafc); }
html[data-theme="dark"] .settings-directory__card small,
html[data-theme="dark"] .settings-directory__heading h2 { color: var(--text-muted, #cbd5e1); }
@media (max-width: 575.98px) { .settings-directory__card { min-height: auto; } }
</style>
@endsection
