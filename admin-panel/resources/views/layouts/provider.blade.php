@php
    $theme = ['name' => 'Provider Portal', 'color' => '#0F766E', 'icon' => 'fa-briefcase'];
    $appName = \App\Models\AppSetting::getValue('app_name', config('app.name', 'App'));
    $ctx = \App\Modules\ServiceBooking\Support\ProviderAccess::resolve(auth()->user());
@endphp
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title') | {{ $theme['name'] }}</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <style>
        :root { --pc: {{ $theme['color'] }}; --pc-soft: {{ $theme['color'] }}14; }
        body { font-family: 'Plus Jakarta Sans', system-ui, sans-serif; background: #f6f7fb; color: #0f172a; }
        .pn-side { position: fixed; inset: 0 auto 0 0; width: 252px; background: #fff; border-right: 1px solid #e5e7eb; display: flex; flex-direction: column; z-index: 1030; transition: transform .2s; }
        .pn-brand { padding: 18px 18px 14px; display: flex; gap: 12px; align-items: center; border-bottom: 1px solid #f1f5f9; }
        .pn-brand .ic { width: 40px; height: 40px; border-radius: 12px; background: var(--pc); color: #fff; display: grid; place-items: center; }
        .pn-nav { padding: 12px; overflow-y: auto; flex: 1; }
        .pn-nav .t { font-size: 11px; font-weight: 700; letter-spacing: .08em; color: #94a3b8; text-transform: uppercase; padding: 12px 10px 6px; }
        .pn-nav a { display: flex; gap: 10px; align-items: center; padding: 9px 12px; border-radius: 10px; color: #334155; text-decoration: none; font-weight: 600; font-size: 14px; }
        .pn-nav a i { width: 18px; text-align: center; color: #94a3b8; }
        .pn-nav a:hover { background: #f8fafc; }
        .pn-nav a.active { background: var(--pc-soft); color: var(--pc); }
        .pn-nav a.active i { color: var(--pc); }
        .pn-foot { padding: 12px; border-top: 1px solid #f1f5f9; }
        .pn-main { margin-left: 252px; min-height: 100vh; }
        .pn-top { position: sticky; top: 0; z-index: 1020; background: rgba(246,247,251,.92); backdrop-filter: blur(8px); padding: 14px 24px; display: flex; align-items: center; justify-content: space-between; gap: 12px; border-bottom: 1px solid #e5e7eb; }
        .pn-top h1 { font-size: 20px; font-weight: 800; margin: 0; }
        .pn-body { padding: 24px; }
        .card { border: 0; border-radius: 16px; box-shadow: 0 1px 2px rgba(15,23,42,.06), 0 4px 16px rgba(15,23,42,.04); }
        .stat { padding: 18px; }
        .stat .v { font-size: 26px; font-weight: 800; }
        .stat .l { color: #64748b; font-size: 13px; font-weight: 600; }
        .btn-pc { background: var(--pc); color: #fff; border: 0; }
        .btn-pc:hover { filter: brightness(.92); color: #fff; }
        .table > :not(caption) > * > * { padding: .75rem .9rem; }
        .badge-st { padding: 4px 10px; border-radius: 99px; font-size: 12px; font-weight: 700; background: #e2e8f0; color: #334155; white-space: nowrap; }
        .badge-st.ok { background: #dcfce7; color: #166534; } .badge-st.warn { background: #fef3c7; color: #92400e; }
        .badge-st.bad { background: #fee2e2; color: #991b1b; } .badge-st.info { background: #dbeafe; color: #1e40af; }
        @media (max-width: 991px) { .pn-side { transform: translateX(-100%); } .pn-side.open { transform: none; } .pn-main { margin-left: 0; } }
    </style>
    @yield('styles')
</head>
<body>
<aside class="pn-side" id="pnSide">
    <div class="pn-brand">
        <div class="ic"><i class="fas {{ $theme['icon'] }}"></i></div>
        <div><div class="fw-bold lh-1">{{ $theme['name'] }}</div><small class="text-muted">{{ $appName }}</small></div>
    </div>
    <nav class="pn-nav">@include('provider._nav')</nav>
    <div class="pn-foot d-grid gap-2">
        <form method="POST" action="{{ route('logout') }}">@csrf<button class="btn btn-light btn-sm w-100 text-muted"><i class="fas fa-arrow-right-from-bracket me-1"></i> Log out</button></form>
    </div>
</aside>
<main class="pn-main">
    <div class="pn-top">
        <div class="d-flex align-items-center gap-3">
            <button class="btn btn-light d-lg-none" onclick="document.getElementById('pnSide').classList.toggle('open')"><i class="fas fa-bars"></i></button>
            <div><h1>@yield('header')</h1><div class="text-muted small">@yield('subtitle')</div></div>
        </div>
        <div class="d-flex align-items-center gap-2">@yield('actions')
            <span class="badge rounded-pill text-bg-light border"><i class="fas fa-user me-1"></i>{{ auth()->user()->name ?? 'Provider' }}</span>
        </div>
    </div>
    <div class="pn-body">
        @if(session('success'))<div class="alert alert-success alert-dismissible fade show"><i class="fas fa-check-circle me-2"></i>{{ session('success') }}<button type="button" class="btn-close" data-bs-dismiss="alert"></button></div>@endif
        @if(session('error'))<div class="alert alert-danger alert-dismissible fade show"><i class="fas fa-exclamation-circle me-2"></i>{{ session('error') }}<button type="button" class="btn-close" data-bs-dismiss="alert"></button></div>@endif
        @if($errors->any())<div class="alert alert-danger"><ul class="mb-0">@foreach($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul></div>@endif
        @yield('content')
    </div>
</main>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    @include('partials.responsive-fix')
@yield('scripts')
</body>
</html>
