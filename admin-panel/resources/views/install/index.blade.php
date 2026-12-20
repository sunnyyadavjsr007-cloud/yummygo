@php
    $appName = config('app.name', 'Application');
    $steps = [
        ['key' => 'Requirements', 'title' => 'System check', 'text' => 'Server and folder requirements'],
        ['key' => 'License', 'title' => 'License', 'text' => 'Verify your purchase code'],
        ['key' => 'Database', 'title' => 'Database', 'text' => 'Connect and create the tables'],
        ['key' => 'Finish', 'title' => 'Finish', 'text' => 'Sign in and start building'],
    ];
    $extensionsOk = collect($requirements['extensions'])->every(fn ($e) => $e['loaded']);
    $allOk = $requirements['php_ok'] && $extensionsOk && $requirements['writable_storage'] && $requirements['writable_bootstrap_cache'];
    $headings = [
        0 => ['System check', 'We check that this server can run the application.'],
        1 => ['Verify your license', 'Enter the purchase code from your CodeCanyon download page.'],
        2 => ['Connect your database', 'Create an empty MySQL database first, then enter its details below.'],
        3 => ['You are all set', 'The application is installed and ready to use.'],
    ];
    $fieldError = fn ($name) => $errors->first($name);
@endphp
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="robots" content="noindex, nofollow">
    <title>{{ $appName }} · Installer</title>
    <link rel="preconnect" href="https://fonts.bunny.net">
    <link href="https://fonts.bunny.net/css?family=poppins:400,500,600,700&display=swap" rel="stylesheet">
    <style>
        :root {
            --ink: #0f172a;
            --ink-soft: #334155;
            --muted: #64748b;
            --line: #e5e9f0;
            --surface: #ffffff;
            --canvas: #f4f6fa;
            --brand: #ff6b35;
            --brand-dark: #e8561f;
            --brand-soft: #fff1ea;
            --ok: #12a150;
            --ok-soft: #e8f8ef;
            --bad: #dc2626;
            --bad-soft: #fdecec;
            --warn: #b45309;
            --warn-soft: #fff6e5;
        }
        * { box-sizing: border-box; }
        html, body { margin: 0; min-height: 100%; }
        body {
            font-family: 'Poppins', system-ui, -apple-system, 'Segoe UI', Roboto, sans-serif;
            color: var(--ink);
            background: var(--canvas);
            -webkit-font-smoothing: antialiased;
            line-height: 1.5;
        }
        .shell {
            min-height: 100vh;
            display: grid;
            grid-template-columns: minmax(320px, 420px) 1fr;
        }

        /* ---------- left brand panel ---------- */
        .side {
            position: relative;
            overflow: hidden;
            padding: 44px 40px;
            color: #e2e8f0;
            background:
                radial-gradient(900px 500px at -10% -10%, rgba(255, 107, 53, .55), transparent 55%),
                radial-gradient(700px 500px at 110% 110%, rgba(255, 159, 28, .28), transparent 55%),
                linear-gradient(160deg, #0b1220 0%, #111a2e 60%, #162038 100%);
            display: flex;
            flex-direction: column;
        }
        .side::before {
            content: "";
            position: absolute; inset: 0; pointer-events: none;
            background-image:
                linear-gradient(rgba(255,255,255,.04) 1px, transparent 1px),
                linear-gradient(90deg, rgba(255,255,255,.04) 1px, transparent 1px);
            background-size: 36px 36px;
            mask-image: linear-gradient(to bottom, rgba(0,0,0,.7), transparent 80%);
        }
        .side > * { position: relative; }
        .brand { display: flex; align-items: center; gap: 12px; }
        .brand-mark {
            width: 44px; height: 44px; border-radius: 14px;
            display: grid; place-items: center; color: #fff;
            background: linear-gradient(135deg, var(--brand), #ff9f1c);
            box-shadow: 0 10px 28px rgba(255, 107, 53, .45);
        }
        .brand-name { font-weight: 700; font-size: 19px; letter-spacing: -.01em; color: #fff; }
        .brand-sub { font-size: 12px; color: #94a3b8; margin-top: -2px; }
        .pitch { margin: 44px 0 36px; }
        .pitch h1 { font-size: 27px; line-height: 1.25; margin: 0 0 10px; color: #fff; letter-spacing: -.02em; }
        .pitch p { margin: 0; color: #a8b3c7; font-size: 14px; }

        .stepper { list-style: none; margin: 0; padding: 0; }
        .stepper li { display: flex; gap: 14px; position: relative; padding-bottom: 26px; }
        .stepper li:last-child { padding-bottom: 0; }
        .stepper li::before {
            content: ""; position: absolute; left: 17px; top: 38px; bottom: 4px; width: 2px;
            background: rgba(255,255,255,.12);
        }
        .stepper li:last-child::before { display: none; }
        .stepper li.done::before { background: linear-gradient(var(--brand), rgba(255,107,53,.25)); }
        .dot {
            flex: 0 0 36px; height: 36px; border-radius: 50%;
            display: grid; place-items: center; font-weight: 600; font-size: 14px;
            color: #94a3b8; border: 2px solid rgba(255,255,255,.18); background: rgba(255,255,255,.04);
        }
        .done .dot { background: var(--brand); border-color: var(--brand); color: #fff; }
        .current .dot { border-color: var(--brand); color: #fff; background: rgba(255,107,53,.18); box-shadow: 0 0 0 6px rgba(255,107,53,.16); }
        .st-title { font-weight: 600; font-size: 15px; color: #cbd5e1; margin-top: 5px; }
        .st-text { font-size: 12.5px; color: #8493ab; }
        .current .st-title, .done .st-title { color: #fff; }
        .side-foot { margin-top: auto; padding-top: 34px; font-size: 12px; color: #6f7f99; }

        /* ---------- right content ---------- */
        .main { display: flex; justify-content: center; align-items: flex-start; padding: 48px 28px; }
        .panel { width: 100%; max-width: 640px; }
        .eyebrow { font-size: 12px; font-weight: 600; letter-spacing: .12em; text-transform: uppercase; color: var(--brand); }
        .panel h2 { margin: 6px 0 6px; font-size: 28px; letter-spacing: -.02em; line-height: 1.2; }
        .lead { margin: 0 0 26px; color: var(--muted); font-size: 15px; }
        .card {
            background: var(--surface); border: 1px solid var(--line); border-radius: 22px; padding: 28px;
            box-shadow: 0 1px 2px rgba(15, 23, 42, .04), 0 18px 44px rgba(15, 23, 42, .06);
        }
        .alert {
            display: flex; gap: 12px; align-items: flex-start; border-radius: 14px; padding: 14px 16px;
            font-size: 14px; margin-bottom: 18px; border: 1px solid transparent;
        }
        .alert svg { flex: 0 0 20px; margin-top: 1px; }
        .alert.ok { background: var(--ok-soft); color: #0b6b36; border-color: #bfe9d1; }
        .alert.bad { background: var(--bad-soft); color: #9b1c1c; border-color: #f6c6c6; }
        .alert.warn { background: var(--warn-soft); color: var(--warn); border-color: #f6dca8; }
        .alert b { display: block; font-weight: 600; }

        .group-title { font-size: 12px; font-weight: 600; letter-spacing: .1em; text-transform: uppercase; color: var(--muted); margin: 22px 0 10px; }
        .group-title:first-of-type { margin-top: 4px; }
        .checks { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 10px; }
        .check {
            display: flex; align-items: center; gap: 11px; padding: 11px 14px;
            border: 1px solid var(--line); border-radius: 13px; background: #fbfcfe; font-size: 14px;
        }
        .check .ic { flex: 0 0 24px; height: 24px; border-radius: 50%; display: grid; place-items: center; }
        .check.pass .ic { background: var(--ok-soft); color: var(--ok); }
        .check.fail { border-color: #f3b9b9; background: var(--bad-soft); }
        .check.fail .ic { background: #fff; color: var(--bad); }
        .check .name { font-weight: 500; color: var(--ink-soft); }
        .check .val { margin-left: auto; font-size: 12.5px; font-weight: 600; }
        .pass .val { color: var(--ok); }
        .fail .val { color: var(--bad); }
        .check.wide { grid-column: 1 / -1; }

        .field { margin-bottom: 18px; }
        .field label { display: block; font-weight: 600; font-size: 13.5px; margin-bottom: 7px; color: var(--ink); }
        .field .hint { font-size: 12.5px; color: var(--muted); margin-top: 6px; }
        .field .err { font-size: 12.5px; color: var(--bad); margin-top: 6px; font-weight: 500; }
        .input-wrap { position: relative; }
        .input-wrap > svg.lead-ic { position: absolute; left: 14px; top: 50%; transform: translateY(-50%); color: #94a3b8; pointer-events: none; }
        input[type=text], input[type=url], input[type=number], input[type=password] {
            width: 100%; height: 50px; border-radius: 13px; border: 1.5px solid #d6dce6; background: #fff;
            padding: 0 16px; font: inherit; font-size: 15px; color: var(--ink); transition: border-color .15s, box-shadow .15s;
        }
        .has-icon input { padding-left: 44px; }
        input:hover { border-color: #b8c2d2; }
        input:focus { outline: none; border-color: var(--brand); box-shadow: 0 0 0 4px rgba(255, 107, 53, .16); }
        input.invalid { border-color: var(--bad); }
        .eye { position: absolute; right: 8px; top: 50%; transform: translateY(-50%); border: 0; background: transparent; padding: 8px; color: #94a3b8; cursor: pointer; border-radius: 8px; }
        .eye:hover { color: var(--ink); background: #f1f5f9; }
        .grid2 { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 0 16px; }
        .grid2 .full { grid-column: 1 / -1; }
        .section-label { display: flex; align-items: center; gap: 10px; font-size: 12px; font-weight: 600; letter-spacing: .1em; text-transform: uppercase; color: var(--muted); margin: 6px 0 16px; }
        .section-label::after { content: ""; height: 1px; background: var(--line); flex: 1; }

        .actions { display: flex; align-items: center; justify-content: space-between; gap: 12px; margin-top: 26px; }
        .btn {
            display: inline-flex; align-items: center; justify-content: center; gap: 9px; height: 50px; padding: 0 26px;
            border-radius: 13px; font: inherit; font-weight: 600; font-size: 15px; cursor: pointer; text-decoration: none;
            border: 1.5px solid transparent; transition: transform .1s, box-shadow .15s, background .15s;
        }
        .btn-primary { color: #fff; background: linear-gradient(135deg, var(--brand), #ff8a3d); box-shadow: 0 10px 24px rgba(255, 107, 53, .35); }
        .btn-primary:hover { background: linear-gradient(135deg, var(--brand-dark), #ff7a2b); box-shadow: 0 12px 28px rgba(255, 107, 53, .45); }
        .btn-primary:active { transform: translateY(1px); }
        .btn-ghost { color: var(--ink-soft); background: transparent; border-color: var(--line); }
        .btn-ghost:hover { background: #f1f5f9; }
        .btn[disabled], .btn.loading { opacity: .75; cursor: progress; pointer-events: none; }
        .spinner { width: 18px; height: 18px; border: 2.5px solid rgba(255,255,255,.4); border-top-color: #fff; border-radius: 50%; animation: spin .8s linear infinite; display: none; }
        .loading .spinner { display: inline-block; }
        @keyframes spin { to { transform: rotate(360deg); } }
        .note { display: none; margin-top: 16px; font-size: 13px; color: var(--muted); text-align: center; }
        .note.show { display: block; }

        .success { text-align: center; padding: 6px 0 4px; }
        .success .badge {
            width: 84px; height: 84px; margin: 0 auto 16px; border-radius: 50%; display: grid; place-items: center;
            color: #fff; background: linear-gradient(135deg, #16a34a, #34d399); box-shadow: 0 14px 34px rgba(22, 163, 74, .35);
            animation: pop .5s cubic-bezier(.2, 1.4, .4, 1) both;
        }
        @keyframes pop { from { transform: scale(.4); opacity: 0; } to { transform: scale(1); opacity: 1; } }
        .accounts { margin: 22px 0 0; border: 1px solid var(--line); border-radius: 16px; overflow: hidden; text-align: left; }
        .accounts-head { padding: 12px 18px; background: #f8fafc; font-size: 12px; font-weight: 600; letter-spacing: .1em; text-transform: uppercase; color: var(--muted); }
        .acct { display: flex; align-items: center; gap: 12px; padding: 12px 18px; border-top: 1px solid var(--line); font-size: 14px; }
        .acct .role { font-weight: 600; min-width: 120px; }
        .acct .who { color: var(--ink-soft); word-break: break-all; }
        .acct .pw { margin-left: auto; font-family: ui-monospace, Menlo, Consolas, monospace; font-size: 12.5px; background: #f1f5f9; border-radius: 8px; padding: 3px 9px; color: var(--ink-soft); }
        .help { margin-top: 18px; font-size: 13px; color: var(--muted); text-align: center; }

        @media (max-width: 900px) {
            .shell { grid-template-columns: 1fr; }
            .side { padding: 26px 22px 22px; }
            .pitch { margin: 22px 0 18px; }
            .pitch p, .st-text { display: none; }
            .pitch h1 { font-size: 21px; }
            .stepper { display: flex; justify-content: space-between; gap: 6px; }
            .stepper li { flex-direction: column; align-items: center; text-align: center; padding: 0; flex: 1; gap: 6px; }
            .stepper li::before { left: calc(50% + 24px); right: calc(-50% + 24px); top: 17px; bottom: auto; width: auto; height: 2px; }
            .st-title { font-size: 12px; margin: 0; }
            .side-foot { display: none; }
            .main { padding: 24px 16px 40px; }
            .panel h2 { font-size: 23px; }
            .card { padding: 20px; border-radius: 18px; }
        }
        @media (max-width: 560px) {
            .checks, .grid2 { grid-template-columns: 1fr; }
            .acct { flex-wrap: wrap; }
            .acct .pw { margin-left: 0; }
            .actions { flex-direction: column-reverse; align-items: stretch; }
            .btn { width: 100%; }
        }
    </style>
</head>
<body>
<div class="shell">
    {{-- ================= brand + progress ================= --}}
    <aside class="side">
        <div class="brand">
            <div class="brand-mark">
                <svg width="24" height="24" viewBox="0 0 24 24" fill="currentColor"><path d="M13.2 2 4.5 13.4c-.4.5 0 1.2.6 1.2h5.1L9 21.6c-.1.7.8 1.1 1.3.5l8.8-11.5c.4-.5 0-1.2-.6-1.2h-5.2l1.2-6.9c.1-.7-.8-1-1.3-.5Z"/></svg>
            </div>
            <div>
                <div class="brand-name">{{ $appName }}</div>
                <div class="brand-sub">Installation wizard</div>
            </div>
        </div>

        <div class="pitch">
            <h1>Set up your platform in just a few minutes.</h1>
            <p>Four quick steps and your admin panel, apps and storefront are ready to run.</p>
        </div>

        <ol class="stepper">
            @foreach ($steps as $i => $s)
                <li class="{{ $i < $step ? 'done' : ($i === $step ? 'current' : '') }}">
                    <span class="dot">
                        @if ($i < $step)
                            <svg width="16" height="16" viewBox="0 0 20 20" fill="currentColor"><path fill-rule="evenodd" d="M16.7 5.3a1 1 0 0 1 0 1.4l-7.1 7.1a1 1 0 0 1-1.4 0L3.3 9.9a1 1 0 1 1 1.4-1.4l3.5 3.5 6.4-6.4a1 1 0 0 1 1.4 0Z" clip-rule="evenodd"/></svg>
                        @else
                            {{ $i + 1 }}
                        @endif
                    </span>
                    <span>
                        <div class="st-title">{{ $s['title'] }}</div>
                        <div class="st-text">{{ $s['text'] }}</div>
                    </span>
                </li>
            @endforeach
        </ol>

        <div class="side-foot">&copy; {{ date('Y') }} {{ $appName }}. All rights reserved.</div>
    </aside>

    {{-- ================= content ================= --}}
    <main class="main">
        <div class="panel">
            <div class="eyebrow">Step {{ $step + 1 }} of {{ count($steps) }}</div>
            <h2>{{ $headings[$step][0] }}</h2>
            <p class="lead">{{ $headings[$step][1] }}</p>

            <div class="card">
                @if ($errors->any() && $step !== 1 && $step !== 2)
                    <div class="alert bad" role="alert">
                        <svg width="20" height="20" viewBox="0 0 20 20" fill="currentColor"><path fill-rule="evenodd" d="M10 18a8 8 0 1 0 0-16 8 8 0 0 0 0 16Zm1-11a1 1 0 1 0-2 0v4a1 1 0 1 0 2 0V7Zm-1 8a1.2 1.2 0 1 0 0-2.4A1.2 1.2 0 0 0 10 15Z" clip-rule="evenodd"/></svg>
                        <div>{{ $errors->first() }}</div>
                    </div>
                @endif

                {{-- ---------------- step 0: requirements ---------------- --}}
                @if ($step === 0)
                    @if ($allOk)
                        <div class="alert ok">
                            <svg width="20" height="20" viewBox="0 0 20 20" fill="currentColor"><path fill-rule="evenodd" d="M10 18a8 8 0 1 0 0-16 8 8 0 0 0 0 16Zm3.7-9.3a1 1 0 0 0-1.4-1.4L9 10.6 7.7 9.3a1 1 0 0 0-1.4 1.4l2 2a1 1 0 0 0 1.4 0l4-4Z" clip-rule="evenodd"/></svg>
                            <div><b>Everything looks good</b>Your server meets all the requirements.</div>
                        </div>
                    @else
                        <div class="alert bad">
                            <svg width="20" height="20" viewBox="0 0 20 20" fill="currentColor"><path fill-rule="evenodd" d="M8.3 3.2a2 2 0 0 1 3.4 0l6 10.4A2 2 0 0 1 16 16.6H4a2 2 0 0 1-1.7-3L8.3 3.2ZM10 7a1 1 0 0 0-1 1v3a1 1 0 1 0 2 0V8a1 1 0 0 0-1-1Zm0 7.5a1.1 1.1 0 1 0 0-2.2 1.1 1.1 0 0 0 0 2.2Z" clip-rule="evenodd"/></svg>
                            <div><b>Some requirements are not met</b>Fix the items marked in red (ask your hosting provider if needed), then reload this page.</div>
                        </div>
                    @endif

                    @php
                        $tick = '<svg width="14" height="14" viewBox="0 0 20 20" fill="currentColor"><path fill-rule="evenodd" d="M16.7 5.3a1 1 0 0 1 0 1.4l-7.1 7.1a1 1 0 0 1-1.4 0L3.3 9.9a1 1 0 1 1 1.4-1.4l3.5 3.5 6.4-6.4a1 1 0 0 1 1.4 0Z" clip-rule="evenodd"/></svg>';
                        $cross = '<svg width="14" height="14" viewBox="0 0 20 20" fill="currentColor"><path d="M5.3 5.3a1 1 0 0 1 1.4 0L10 8.6l3.3-3.3a1 1 0 1 1 1.4 1.4L11.4 10l3.3 3.3a1 1 0 0 1-1.4 1.4L10 11.4l-3.3 3.3a1 1 0 0 1-1.4-1.4L8.6 10 5.3 6.7a1 1 0 0 1 0-1.4Z"/></svg>';
                    @endphp

                    <div class="group-title">PHP</div>
                    <div class="checks">
                        <div class="check wide {{ $requirements['php_ok'] ? 'pass' : 'fail' }}">
                            <span class="ic">{!! $requirements['php_ok'] ? $tick : $cross !!}</span>
                            <span class="name">PHP version</span>
                            <span class="val">{{ $requirements['php_version'] }}</span>
                        </div>
                    </div>

                    <div class="group-title">PHP extensions</div>
                    <div class="checks">
                        @foreach ($requirements['extensions'] as $extension)
                            <div class="check {{ $extension['loaded'] ? 'pass' : 'fail' }}">
                                <span class="ic">{!! $extension['loaded'] ? $tick : $cross !!}</span>
                                <span class="name">{{ strtoupper($extension['name']) }}</span>
                                <span class="val">{{ $extension['loaded'] ? 'Loaded' : 'Missing' }}</span>
                            </div>
                        @endforeach
                    </div>

                    <div class="group-title">Folder permissions</div>
                    <div class="checks">
                        <div class="check {{ $requirements['writable_storage'] ? 'pass' : 'fail' }}">
                            <span class="ic">{!! $requirements['writable_storage'] ? $tick : $cross !!}</span>
                            <span class="name">storage/</span>
                            <span class="val">{{ $requirements['writable_storage'] ? 'Writable' : 'Not writable' }}</span>
                        </div>
                        <div class="check {{ $requirements['writable_bootstrap_cache'] ? 'pass' : 'fail' }}">
                            <span class="ic">{!! $requirements['writable_bootstrap_cache'] ? $tick : $cross !!}</span>
                            <span class="name">bootstrap/cache/</span>
                            <span class="val">{{ $requirements['writable_bootstrap_cache'] ? 'Writable' : 'Not writable' }}</span>
                        </div>
                    </div>

                    <div class="actions" style="justify-content:flex-end">
                        <a href="{{ route('install.show', ['step' => 1]) }}" class="btn btn-primary">
                            Continue
                            <svg width="18" height="18" viewBox="0 0 20 20" fill="currentColor"><path fill-rule="evenodd" d="M10.3 3.3a1 1 0 0 1 1.4 0l6 6a1 1 0 0 1 0 1.4l-6 6a1 1 0 0 1-1.4-1.4L14.6 11H3a1 1 0 1 1 0-2h11.6l-4.3-4.3a1 1 0 0 1 0-1.4Z" clip-rule="evenodd"/></svg>
                        </a>
                    </div>

                {{-- ---------------- step 1: license ---------------- --}}
                @elseif ($step === 1)
                    <form method="POST" action="{{ route('install.license') }}" data-loading-form>
                        @csrf
                        <div class="field">
                            <label for="activation_code">Purchase code</label>
                            <div class="input-wrap has-icon">
                                <svg class="lead-ic" width="20" height="20" viewBox="0 0 20 20" fill="currentColor"><path fill-rule="evenodd" d="M18 8a6 6 0 0 1-7.7 5.7L9 15H7v2H5v2H2a1 1 0 0 1-1-1v-2.6a1 1 0 0 1 .3-.7l5.99-6A6 6 0 1 1 18 8Zm-6-2a1 1 0 1 0 2 0 1 1 0 0 0-2 0Z" clip-rule="evenodd"/></svg>
                                <input id="activation_code" type="text" name="activation_code" value="{{ old('activation_code') }}" class="{{ $fieldError('activation_code') ? 'invalid' : '' }}" placeholder="xxxxxxxx-xxxx-xxxx-xxxx-xxxxxxxxxxxx" required autofocus autocomplete="off" spellcheck="false">
                            </div>
                            @if ($fieldError('activation_code'))<div class="err">{{ $fieldError('activation_code') }}</div>@endif
                            <div class="hint">Find it on CodeCanyon under Downloads &rarr; “License certificate &amp; purchase code”. It is checked once with the license server.</div>
                        </div>
                        <div class="actions">
                            <a href="{{ route('install.show', ['step' => 0]) }}" class="btn btn-ghost">Back</a>
                            <button type="submit" class="btn btn-primary">
                                <span class="spinner"></span><span class="label">Verify &amp; continue</span>
                            </button>
                        </div>
                    </form>

                {{-- ---------------- step 2: database ---------------- --}}
                @elseif ($step === 2)
                    <div class="alert ok" style="background:#eef6ff;border-color:#cfe2fb;color:#1e4f8f">
                        <svg width="20" height="20" viewBox="0 0 20 20" fill="currentColor"><path fill-rule="evenodd" d="M18 10a8 8 0 1 1-16 0 8 8 0 0 1 16 0ZM9 9a1 1 0 0 0 0 2v3a1 1 0 0 0 1 1h1a1 1 0 1 0 0-2v-3a1 1 0 0 0-1-1H9Zm1-4a1.2 1.2 0 1 0 0 2.4A1.2 1.2 0 0 0 10 5Z" clip-rule="evenodd"/></svg>
                        <div>License verified. Use an <b style="display:inline">empty database</b> &mdash; tables and starter data are created for you.</div>
                    </div>

                    @if ($errors->any())
                        <div class="alert bad" role="alert">
                            <svg width="20" height="20" viewBox="0 0 20 20" fill="currentColor"><path fill-rule="evenodd" d="M10 18a8 8 0 1 0 0-16 8 8 0 0 0 0 16Zm1-11a1 1 0 1 0-2 0v4a1 1 0 1 0 2 0V7Zm-1 8a1.2 1.2 0 1 0 0-2.4A1.2 1.2 0 0 0 10 15Z" clip-rule="evenodd"/></svg>
                            <div><b>Could not set up the database</b>{{ $errors->first() }}</div>
                        </div>
                    @endif

                    <form method="POST" action="{{ route('install.database') }}" data-loading-form data-slow="1">
                        @csrf
                        <div class="section-label">Application</div>
                        <div class="field">
                            <label for="app_url">App URL</label>
                            <input id="app_url" type="url" name="app_url" value="{{ old('app_url', request()->getSchemeAndHttpHost()) }}" required>
                            @if ($fieldError('app_url'))<div class="err">{{ $fieldError('app_url') }}</div>@endif
                        </div>

                        <div class="section-label">MySQL connection</div>
                        <div class="grid2">
                            <div class="field">
                                <label for="db_host">Host</label>
                                <input id="db_host" type="text" name="db_host" value="{{ old('db_host', '127.0.0.1') }}" required>
                                <div class="hint">Usually <code>localhost</code> or <code>127.0.0.1</code>.</div>
                                @if ($fieldError('db_host'))<div class="err">{{ $fieldError('db_host') }}</div>@endif
                            </div>
                            <div class="field">
                                <label for="db_port">Port</label>
                                <input id="db_port" type="number" name="db_port" value="{{ old('db_port', 3306) }}" required>
                                @if ($fieldError('db_port'))<div class="err">{{ $fieldError('db_port') }}</div>@endif
                            </div>
                            <div class="field full">
                                <label for="db_name">Database name</label>
                                <input id="db_name" type="text" name="db_name" value="{{ old('db_name') }}" class="{{ $fieldError('db_name') ? 'invalid' : '' }}" required autocomplete="off">
                            </div>
                            <div class="field">
                                <label for="db_user">Username</label>
                                <input id="db_user" type="text" name="db_user" value="{{ old('db_user') }}" required autocomplete="off">
                                @if ($fieldError('db_user'))<div class="err">{{ $fieldError('db_user') }}</div>@endif
                            </div>
                            <div class="field">
                                <label for="db_pass">Password</label>
                                <div class="input-wrap">
                                    <input id="db_pass" type="password" name="db_pass" value="{{ old('db_pass') }}" autocomplete="new-password" style="padding-right:48px">
                                    <button type="button" class="eye" aria-label="Show password" data-toggle-pass="db_pass">
                                        <svg width="20" height="20" viewBox="0 0 20 20" fill="currentColor"><path d="M10 12a2 2 0 1 0 0-4 2 2 0 0 0 0 4Z"/><path fill-rule="evenodd" d="M.5 10C1.8 6.1 5.5 3.5 10 3.5s8.2 2.6 9.5 6.5c-1.3 3.9-5 6.5-9.5 6.5S1.8 13.9.5 10ZM14 10a4 4 0 1 1-8 0 4 4 0 0 1 8 0Z" clip-rule="evenodd"/></svg>
                                    </button>
                                </div>
                                @if ($fieldError('db_pass'))<div class="err">{{ $fieldError('db_pass') }}</div>@endif
                            </div>
                        </div>

                        <div class="actions">
                            <a href="{{ route('install.show', ['step' => 1]) }}" class="btn btn-ghost">Back</a>
                            <button type="submit" class="btn btn-primary">
                                <span class="spinner"></span><span class="label">Install now</span>
                            </button>
                        </div>
                        <div class="note" id="slow-note">Creating tables and loading starter data. This can take up to a minute &mdash; please don't close this page.</div>
                    </form>

                {{-- ---------------- step 3: finish ---------------- --}}
                @else
                    <div class="success">
                        <div class="badge">
                            <svg width="42" height="42" viewBox="0 0 20 20" fill="currentColor"><path fill-rule="evenodd" d="M16.7 5.3a1 1 0 0 1 0 1.4l-7.1 7.1a1 1 0 0 1-1.4 0L3.3 9.9a1 1 0 1 1 1.4-1.4l3.5 3.5 6.4-6.4a1 1 0 0 1 1.4 0Z" clip-rule="evenodd"/></svg>
                        </div>
                        <h3 style="margin:0 0 4px;font-size:22px">Installation complete</h3>
                        <p style="margin:0;color:var(--muted)">{{ $appName }} is configured.</p>
                    </div>

                    <div class="actions" style="justify-content:center">
                        <a href="{{ route('login') }}" class="btn btn-primary">
                            Continue to login
                            <svg width="18" height="18" viewBox="0 0 20 20" fill="currentColor"><path fill-rule="evenodd" d="M10.3 3.3a1 1 0 0 1 1.4 0l6 6a1 1 0 0 1 0 1.4l-6 6a1 1 0 0 1-1.4-1.4L14.6 11H3a1 1 0 1 1 0-2h11.6l-4.3-4.3a1 1 0 0 1 0-1.4Z" clip-rule="evenodd"/></svg>
                        </a>
                    </div>
                @endif
            </div>

            <div class="help">Need help? Open the Documentation folder that came with your download.</div>
        </div>
    </main>
</div>

<script>
    // show / hide password
    document.querySelectorAll('[data-toggle-pass]').forEach(function (btn) {
        btn.addEventListener('click', function () {
            var input = document.getElementById(btn.getAttribute('data-toggle-pass'));
            input.type = input.type === 'password' ? 'text' : 'password';
        });
    });
    // busy state so the slow database step doesn't look frozen or get submitted twice
    document.querySelectorAll('form[data-loading-form]').forEach(function (form) {
        form.addEventListener('submit', function () {
            var btn = form.querySelector('button[type=submit]');
            if (!btn || btn.classList.contains('loading')) return;
            btn.classList.add('loading');
            var label = btn.querySelector('.label');
            if (label) label.textContent = form.dataset.slow ? 'Installing…' : 'Verifying…';
            var note = document.getElementById('slow-note');
            if (note && form.dataset.slow) note.classList.add('show');
        });
    });
</script>
</body>
</html>
