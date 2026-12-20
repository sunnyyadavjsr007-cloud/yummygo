@php
    $accent = $accent ?? '#138A36';
    $accentDark = $accentDark ?? $accent;
@endphp
<meta name="theme-color" content="{{ $accent }}">
<meta name="mobile-web-app-capable" content="yes">
<meta name="mobile-web-app-capable" content="yes">
<meta name="apple-mobile-web-app-capable" content="yes">
<meta name="apple-mobile-web-app-status-bar-style" content="default">
<meta name="apple-mobile-web-app-title" content="{{ config('app.name', 'Hyperlocal') }}">
<link rel="manifest" href="{{ asset('manifest.webmanifest') }}">
<link rel="icon" href="{{ asset('favicon.ico') }}" sizes="any">
<link rel="apple-touch-icon" href="{{ asset('pwa-icon-512.png') }}">
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;600;700;800;900&display=swap" rel="stylesheet">
<style>
    :root { --svc-accent: {{ $accent }}; --svc-accent-dark: {{ $accentDark }}; --svc-text:#111827; --svc-muted:#667085; --svc-line:#E5E7EB; --svc-bg:#F8FAFC; }
    * { box-sizing: border-box; }
    body { margin:0; background:var(--svc-bg); color:var(--svc-text); font-family:Inter,system-ui,-apple-system,BlinkMacSystemFont,"Segoe UI",sans-serif; }
    a { color:inherit; text-decoration:none; }
    button,input,select,textarea { font:inherit; }
    .svc-shell { width:min(100%,430px); min-height:100vh; margin:0 auto; background:#fff; padding:14px 16px 92px; box-shadow:0 18px 60px rgba(15,23,42,.08); }
    .svc-top { display:flex; align-items:center; justify-content:space-between; gap:12px; min-height:42px; margin-bottom:14px; }
    .svc-loc { display:flex; align-items:center; gap:10px; min-width:0; font-weight:800; font-size:16px; }
    .svc-loc span { overflow:hidden; text-overflow:ellipsis; white-space:nowrap; }
    .svc-icon { width:38px; height:38px; border-radius:12px; border:1px solid var(--svc-line); background:#fff; display:grid; place-items:center; color:var(--svc-accent); font-weight:900; }
    .svc-title { margin:0; font-size:22px; line-height:1.08; font-weight:900; letter-spacing:0; }
    .svc-sub { margin:5px 0 0; color:var(--svc-muted); font-size:12px; font-weight:700; }
    .svc-search { display:flex; align-items:center; gap:10px; min-height:44px; padding:0 12px; border:1px solid var(--svc-line); border-radius:8px; background:#fff; color:#98A2B3; }
    .svc-search input { width:100%; border:0; outline:0; color:var(--svc-text); }
    .svc-hero { position:relative; overflow:hidden; border-radius:12px; min-height:154px; margin:16px 0 16px; padding:18px; color:#fff; background:linear-gradient(135deg,var(--svc-accent),var(--svc-accent-dark)); }
    .svc-hero img { position:absolute; right:8px; bottom:0; width:46%; max-height:138px; object-fit:contain; filter:drop-shadow(0 18px 24px rgba(0,0,0,.18)); }
    .svc-hero h1,.svc-hero h2 { position:relative; z-index:1; margin:0; max-width:58%; font-size:24px; line-height:1.12; font-weight:900; }
    .svc-hero p { position:relative; z-index:1; max-width:58%; margin:9px 0 16px; color:rgba(255,255,255,.9); font-size:13px; line-height:1.25; font-weight:800; }
    .svc-btn { display:inline-flex; align-items:center; justify-content:center; gap:8px; min-height:42px; padding:0 18px; border:0; border-radius:8px; background:var(--svc-accent); color:#fff; font-weight:900; cursor:pointer; }
    .svc-btn.light { background:#fff; color:var(--svc-accent); }
    .svc-btn.block { width:100%; }
    .svc-section { display:flex; align-items:center; justify-content:space-between; margin:20px 0 12px; }
    .svc-section h2 { margin:0; font-size:18px; font-weight:900; }
    .svc-section a { color:var(--svc-accent); font-size:13px; font-weight:900; }
    .svc-card { border:1px solid var(--svc-line); border-radius:12px; background:#fff; box-shadow:0 8px 24px rgba(15,23,42,.04); }
    .svc-row { display:flex; gap:12px; padding:12px; align-items:center; }
    .svc-thumb { width:68px; height:68px; border-radius:10px; object-fit:cover; background:#EEF8F0; flex:0 0 auto; }
    .svc-fallback { width:68px; height:68px; border-radius:10px; display:grid; place-items:center; background:#EEF8F0; color:var(--svc-accent); font-size:25px; font-weight:900; flex:0 0 auto; }
    .svc-name { margin:0 0 4px; font-size:15px; line-height:1.2; font-weight:900; }
    .svc-meta { margin:0; color:var(--svc-muted); font-size:12px; line-height:1.35; font-weight:700; }
    .svc-grid4 { display:grid; grid-template-columns:repeat(4,1fr); gap:9px; }
    .svc-action { min-height:96px; padding:10px 6px; text-align:center; border:1px solid var(--svc-line); border-radius:12px; background:#fff; display:flex; flex-direction:column; justify-content:center; gap:10px; font-size:12px; font-weight:900; }
    .svc-action b { color:var(--svc-accent); font-size:24px; line-height:1; }
    .svc-scroll { display:grid; grid-auto-flow:column; grid-auto-columns:118px; gap:10px; overflow:auto; padding-bottom:6px; }
    .svc-chip { display:flex; align-items:center; justify-content:center; min-height:38px; padding:0 12px; border:1px solid var(--svc-line); border-radius:999px; color:#344054; font-size:12px; font-weight:900; white-space:nowrap; }
    .svc-product { padding:10px; }
    .svc-product img,.svc-product .svc-fallback { width:100%; height:82px; margin-bottom:9px; }
    .svc-price { font-weight:900; }
    .svc-price del { color:#98A2B3; font-size:11px; font-weight:700; margin-left:4px; }
    .svc-form { display:grid; gap:12px; }
    .svc-field { display:grid; gap:6px; }
    .svc-field label { font-size:12px; font-weight:900; }
    .svc-field input,.svc-field select,.svc-field textarea { width:100%; border:1px solid var(--svc-line); border-radius:10px; padding:12px; outline:0; background:#fff; }
    .svc-stepper { display:grid; grid-template-columns:repeat(4,1fr); gap:8px; margin:10px 0 20px; }
    .svc-step { text-align:center; color:#98A2B3; font-size:10px; font-weight:900; }
    .svc-dot { margin:0 auto 5px; width:22px; height:22px; border-radius:50%; display:grid; place-items:center; background:#EAECF0; color:#667085; }
    .svc-step.active { color:var(--svc-accent); }
    .svc-step.active .svc-dot,.svc-step.done .svc-dot { background:var(--svc-accent); color:#fff; }
    .svc-bottom { position:fixed; left:50%; bottom:0; transform:translateX(-50%); width:min(100%,430px); height:72px; display:grid; grid-template-columns:repeat(5,1fr); align-items:center; background:#fff; border-top:1px solid var(--svc-line); box-shadow:0 -10px 28px rgba(15,23,42,.06); z-index:20; }
    .svc-bottom a { text-align:center; color:#51443F; font-size:11px; font-weight:800; }
    .svc-bottom b { display:block; color:inherit; font-size:21px; line-height:1.1; }
    .svc-bottom a.active { color:var(--svc-accent); }
    .svc-empty { padding:26px 18px; text-align:center; color:var(--svc-muted); font-weight:700; }
    @media (min-width:700px) { body { padding:18px 0; } .svc-shell { border-radius:24px; min-height:calc(100vh - 36px); } .svc-bottom { bottom:18px; border-radius:0 0 24px 24px; } }
</style>
<script>
    if ('serviceWorker' in navigator) {
        window.addEventListener('load', () => {
            navigator.serviceWorker.register('{{ asset('service-worker.js') }}', { scope: '/', updateViaCache: 'none' });
        });
    }
</script>
