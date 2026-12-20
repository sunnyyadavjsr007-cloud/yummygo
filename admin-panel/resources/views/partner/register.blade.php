<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    @php
        $appName = \App\Models\AppSetting::getValue('app_name', config('app.name', 'App'));
        $appLogo = \App\Models\AppSetting::getValue('app_logo', null);
        $appFavicon = \App\Models\AppSetting::getValue('app_favicon', null);
        $headerBrandingType = \App\Models\AppSetting::getValue('header_branding_type', 'text');
        $primary = \App\Models\AppSetting::getValue('primary_color', '#4f46e5');
        $primaryDark = \App\Models\AppSetting::getValue('primary_color_dark', '#4338ca');
        $logoUrl = $appLogo ? \App\Services\MediaStorage::url($appLogo) : asset('images/logo.png');
        $faviconUrl = $appFavicon ? \App\Services\MediaStorage::url($appFavicon) : asset('favicon.ico');
        $showLogo = in_array($headerBrandingType, ['logo', 'logo_text'], true);
        $showName = in_array($headerBrandingType, ['text', 'logo_text'], true);
    @endphp
    <title>Become a partner - {{ $appName }}</title>
    <link rel="icon" href="{{ $faviconUrl }}">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css">
    <style>
        :root {
            --primary: {{ $primary }};
            --primary-dark: {{ $primaryDark }};
            --primary-subtle: color-mix(in srgb, var(--primary) 10%, transparent);
            --primary-glow: color-mix(in srgb, var(--primary) 26%, transparent);
            --dark: #0F172A; --gray: #64748B; --gray-light: #94A3B8; --border: #E2E8F0; --light: #F8FAFC;
            --success: #10B981; --danger: #F43F5E; --warning: #F59E0B;
        }
        * { box-sizing: border-box; margin: 0; padding: 0; }
        body { font-family: 'Inter', system-ui, sans-serif; color: var(--dark); background: var(--light); min-height: 100vh; }
        .pr-wrap { display: grid; grid-template-columns: 400px 1fr; min-height: 100vh; }

        /* brand panel */
        .pr-brand { position: sticky; top: 0; height: 100vh; padding: 40px 36px; color: #fff; display: flex; flex-direction: column; justify-content: space-between; background: linear-gradient(155deg, var(--primary) 0%, var(--primary-dark) 100%); overflow: hidden; }
        .pr-brand::before, .pr-brand::after { content: ''; position: absolute; border-radius: 50%; background: rgba(255,255,255,.08); }
        .pr-brand::before { width: 340px; height: 340px; right: -120px; top: -90px; }
        .pr-brand::after { width: 260px; height: 260px; left: -90px; bottom: -80px; }
        .pr-logo { display: flex; align-items: center; gap: 12px; font-size: 22px; font-weight: 800; position: relative; z-index: 1; }
        .pr-logo img { height: 40px; max-width: 160px; object-fit: contain; }
        .pr-brand h1 { font-size: 30px; line-height: 1.2; font-weight: 800; margin-bottom: 12px; }
        .pr-brand p { opacity: .85; font-size: 14px; line-height: 1.6; }
        .pr-points { list-style: none; margin-top: 26px; display: grid; gap: 14px; }
        .pr-points li { display: flex; gap: 12px; align-items: flex-start; font-size: 14px; }
        .pr-points i { width: 32px; height: 32px; border-radius: 10px; background: rgba(255,255,255,.18); display: grid; place-items: center; flex: none; font-size: 14px; }
        .pr-points b { display: block; font-weight: 700; }
        .pr-points span { opacity: .8; font-size: 13px; }
        .pr-brand-mid, .pr-brand-foot { position: relative; z-index: 1; }
        .pr-brand-foot { font-size: 13px; opacity: .85; }
        .pr-brand-foot a { color: #fff; font-weight: 700; }

        /* form side */
        .pr-main { padding: 40px 24px 60px; display: flex; justify-content: center; }
        .pr-card { width: 100%; max-width: 820px; }
        .pr-top { display: flex; justify-content: space-between; align-items: center; margin-bottom: 22px; }
        .pr-top h2 { font-size: 24px; font-weight: 800; }
        .pr-top a { color: var(--gray); font-size: 13px; text-decoration: none; font-weight: 600; }
        .pr-top a:hover { color: var(--primary); }
        .pr-mobile-logo { display: none; margin-bottom: 18px; }
        .pr-mobile-logo img { height: 36px; }

        .pr-panel { background: #fff; border: 1px solid var(--border); border-radius: 18px; box-shadow: 0 8px 30px rgba(15,23,42,.05); padding: 28px; }
        .pr-sub { color: var(--gray); font-size: 14px; margin-bottom: 20px; }

        /* role chooser + option cards */
        .pr-choices { display: grid; grid-template-columns: repeat(2, 1fr); gap: 14px; }
        .pr-choice { position: relative; display: flex; gap: 14px; align-items: flex-start; text-align: left; border: 1.5px solid var(--border); background: #fff; border-radius: 14px; padding: 18px; cursor: pointer; transition: .15s; font: inherit; color: inherit; }
        .pr-choice:hover { border-color: var(--primary); box-shadow: 0 6px 18px var(--primary-glow); transform: translateY(-1px); }
        .pr-choice.is-on { border-color: var(--primary); background: var(--primary-subtle); }
        .pr-choice .ic { width: 46px; height: 46px; border-radius: 12px; background: var(--primary-subtle); color: var(--primary); display: grid; place-items: center; font-size: 19px; flex: none; }
        .pr-choice b { display: block; font-size: 15px; font-weight: 700; }
        .pr-choice span { display: block; color: var(--gray); font-size: 12.5px; margin-top: 3px; line-height: 1.45; }
        .pr-choice small { display: inline-block; margin-top: 6px; font-size: 11.5px; color: var(--primary-dark); font-weight: 600; }
        .pr-choices.three { grid-template-columns: repeat(3, 1fr); }

        /* stepper */
        .pr-stepper { display: flex; gap: 6px; margin-bottom: 24px; overflow-x: auto; padding-bottom: 2px; }
        .pr-step { flex: 1; min-width: 92px; display: flex; flex-direction: column; gap: 7px; font-size: 12px; font-weight: 600; color: var(--gray-light); }
        .pr-step i { height: 4px; border-radius: 4px; background: var(--border); display: block; }
        .pr-step.done { color: var(--success); } .pr-step.done i { background: var(--success); }
        .pr-step.now { color: var(--primary); } .pr-step.now i { background: var(--primary); }

        .pr-sec { display: none; animation: prIn .25s ease; }
        .pr-sec.on { display: block; }
        @keyframes prIn { from { opacity: 0; transform: translateY(10px); } to { opacity: 1; transform: none; } }
        .pr-sec h3 { font-size: 18px; font-weight: 800; margin-bottom: 4px; }

        .pr-grid { display: grid; grid-template-columns: repeat(2, 1fr); gap: 16px; margin-top: 16px; }
        .pr-grid .full { grid-column: 1 / -1; }
        .pr-f label { display: block; font-size: 13px; font-weight: 600; margin-bottom: 6px; }
        .pr-f label em { color: var(--danger); font-style: normal; }
        .pr-f label small { color: var(--gray); font-weight: 500; }
        .pr-in { width: 100%; font: inherit; font-size: 14px; padding: 11px 13px; border: 1.5px solid var(--border); border-radius: 10px; background: #fff; color: var(--dark); transition: .15s; }
        .pr-in:focus { outline: none; border-color: var(--primary); box-shadow: 0 0 0 3px var(--primary-subtle); }
        .pr-in.bad { border-color: var(--danger); background: #FFF7F8; }
        textarea.pr-in { resize: vertical; min-height: 78px; }
        .pr-err { color: var(--danger); font-size: 12px; margin-top: 4px; display: none; }
        .pr-err.on { display: block; }
        .pr-hint { color: var(--gray); font-size: 12px; margin-top: 4px; }
        .pr-check { display: flex; gap: 10px; align-items: flex-start; font-size: 13.5px; }
        .pr-check input { margin-top: 3px; accent-color: var(--primary); width: 16px; height: 16px; }

        /* files */
        .pr-file { display: flex; align-items: center; gap: 12px; border: 1.5px dashed var(--border); border-radius: 12px; padding: 12px 14px; cursor: pointer; background: #FCFDFE; transition: .15s; }
        .pr-file:hover { border-color: var(--primary); background: var(--primary-subtle); }
        .pr-file i { color: var(--primary); font-size: 18px; }
        .pr-file .nm { font-size: 13px; color: var(--gray); overflow: hidden; text-overflow: ellipsis; white-space: nowrap; flex: 1; }
        .pr-file.has { border-style: solid; border-color: var(--success); background: #F0FDF8; }
        .pr-file.has i { color: var(--success); } .pr-file.has .nm { color: var(--dark); font-weight: 600; }
        .pr-file input { display: none; }
        .pr-doc { border: 1px solid var(--border); border-radius: 14px; padding: 16px; background: #fff; }
        .pr-doc + .pr-doc { margin-top: 12px; }
        .pr-doc h4 { font-size: 14px; font-weight: 700; margin-bottom: 2px; }
        .pr-doc .help { color: var(--gray); font-size: 12px; margin-bottom: 10px; }
        .pr-doc .row { display: grid; grid-template-columns: repeat(2, 1fr); gap: 12px; margin-top: 10px; }

        /* map */
        #pMap { height: 280px; border-radius: 12px; border: 1px solid var(--border); margin-top: 8px; z-index: 0; }
        .pr-loc-bar { display: flex; gap: 8px; align-items: center; flex-wrap: wrap; }
        .pr-loc-ok { font-size: 12.5px; color: var(--success); font-weight: 600; }

        /* buttons */
        .pr-actions { display: flex; justify-content: space-between; gap: 12px; margin-top: 26px; padding-top: 20px; border-top: 1px solid var(--border); }
        .pr-btn { font: inherit; font-weight: 700; font-size: 14px; border: 0; border-radius: 10px; padding: 12px 22px; cursor: pointer; display: inline-flex; align-items: center; gap: 8px; transition: .15s; }
        .pr-btn.primary { background: var(--primary); color: #fff; }
        .pr-btn.primary:hover { background: var(--primary-dark); box-shadow: 0 6px 16px var(--primary-glow); }
        .pr-btn.ghost { background: #fff; color: var(--dark); border: 1.5px solid var(--border); }
        .pr-btn.ghost:hover { border-color: var(--primary); color: var(--primary); }
        .pr-btn.sm { padding: 8px 14px; font-size: 13px; }
        .pr-btn:disabled { opacity: .6; cursor: not-allowed; }

        .pr-note { display: flex; gap: 10px; background: var(--primary-subtle); border-radius: 12px; padding: 12px 14px; font-size: 13px; margin-top: 16px; }
        .pr-note i { color: var(--primary); margin-top: 2px; }
        .pr-loading { text-align: center; padding: 40px 0; color: var(--gray); }
        .pr-done { text-align: center; padding: 20px 0; }
        .pr-done .tick { width: 76px; height: 76px; border-radius: 50%; background: #ECFDF5; color: var(--success); display: grid; place-items: center; font-size: 34px; margin: 0 auto 16px; }
        .pr-done h3 { font-size: 22px; margin-bottom: 6px; }
        .pr-appno { display: inline-block; margin: 14px 0; padding: 8px 16px; border-radius: 10px; background: var(--light); border: 1px dashed var(--gray-light); font-weight: 800; letter-spacing: .5px; }
        .pr-toast { position: fixed; right: 20px; bottom: 20px; max-width: 360px; background: var(--dark); color: #fff; padding: 12px 16px; border-radius: 12px; font-size: 13.5px; box-shadow: 0 10px 30px rgba(0,0,0,.25); z-index: 9999; }
        .pr-toast.err { background: #BE123C; } .pr-toast.ok { background: #047857; }

        @media (max-width: 992px) {
            .pr-wrap { grid-template-columns: 1fr; }
            .pr-brand { display: none; }
            .pr-mobile-logo { display: block; }
            .pr-main { padding: 22px 14px 50px; }
        }
        @media (max-width: 640px) {
            .pr-choices, .pr-choices.three, .pr-grid, .pr-doc .row { grid-template-columns: 1fr; }
            .pr-panel { padding: 18px; }
        }
    </style>
</head>
<body>
<div class="pr-wrap">
    <aside class="pr-brand">
        <div class="pr-logo">
            @if($showLogo)<img src="{{ $logoUrl }}" alt="{{ $appName }}">@endif
            @if($showName || ! $showLogo)<span>{{ $appName }}</span>@endif
        </div>
        <div class="pr-brand-mid">
            <h1>Grow with {{ $appName }}</h1>
            <p>Open a store or start earning as a delivery partner. Tell us about yourself and our team reviews your application.</p>
            <ul class="pr-points">
                <li><i class="fas fa-store"></i><div><b>Sell to nearby customers</b><span>Food, groceries and daily essentials from your own store.</span></div></li>
                <li><i class="fas fa-motorcycle"></i><div><b>Earn on your schedule</b><span>Deliver orders, take rides or carry parcels with your own vehicle.</span></div></li>
                <li><i class="fas fa-wallet"></i><div><b>Simple payouts</b><span>Earnings go straight to your bank account or UPI.</span></div></li>
            </ul>
        </div>
        <div class="pr-brand-foot">Already a partner? <a href="{{ route('login') }}">Sign in</a></div>
    </aside>

    <main class="pr-main">
        <div class="pr-card">
            <div class="pr-mobile-logo">@if($showLogo)<img src="{{ $logoUrl }}" alt="{{ $appName }}">@else<b style="font-size:20px">{{ $appName }}</b>@endif</div>
            <div class="pr-top">
                <h2>Become a partner</h2>
                <a href="{{ route('login') }}"><i class="fas fa-arrow-left"></i> Back to sign in</a>
            </div>

            <div class="pr-panel" id="panel">
                {{-- 0. what do you want to do --}}
                <div id="chooser">
                    <h3 style="font-size:18px;font-weight:800">How do you want to work with us?</h3>
                    <p class="pr-sub">Pick one. The questions that follow are only the ones that apply to you.</p>
                    <div class="pr-choices">
                        <button type="button" class="pr-choice" data-role="restaurant" id="chooseStore">
                            <div class="ic"><i class="fas fa-store"></i></div>
                            <div><b>Store partner</b><span>List your restaurant or shop and receive orders.</span></div>
                        </button>
                        <button type="button" class="pr-choice" data-role="driver" id="chooseDriver">
                            <div class="ic"><i class="fas fa-motorcycle"></i></div>
                            <div><b>Delivery &amp; ride partner</b><span>Deliver orders, take rides or carry parcels.</span></div>
                        </button>
                    </div>
                </div>

                {{-- the wizard --}}
                <form id="pf" novalidate style="display:none" autocomplete="off">
                    <div class="pr-stepper" id="stepper"></div>

                    {{-- STORE 1 --}}
                    <section class="pr-sec" data-flow="restaurant" data-title="Your store">
                        <h3>About your store</h3>
                        <p class="pr-sub">What do you sell, and how can customers and we reach you?</p>
                        <div class="pr-f">
                            <label>What will you sell? <em>*</em></label>
                            <div class="pr-choices {{ count($services) > 2 ? 'three' : '' }}" id="storeServices">
                                @forelse($services as $svc)
                                    <button type="button" class="pr-choice" data-service="{{ $svc->slug }}">
                                        <div class="ic" style="background:{{ $svc->header_color }}1f;color:{{ $svc->header_color }}"><i class="fas {{ $svc->slug === 'food' ? 'fa-utensils' : 'fa-basket-shopping' }}"></i></div>
                                        <div><b>{{ $svc->name }}</b><span>{{ $svc->slug === 'food' ? 'Restaurants, cloud kitchens, bakeries, cafes.' : 'Grocery, daily needs and quick-delivery shops.' }}</span></div>
                                    </button>
                                @empty
                                    <div class="pr-note full"><i class="fas fa-circle-info"></i><div>Store registration is not open right now. Please check back soon.</div></div>
                                @endforelse
                            </div>
                            <input type="hidden" name="service_type" id="serviceType">
                            <div class="pr-err" data-for="service_type"></div>
                        </div>
                        <div class="pr-grid">
                            <div class="pr-f"><label>Store name <em>*</em></label><input class="pr-in" name="business_name" required maxlength="255" placeholder="e.g. Green Basket"><div class="pr-err" data-for="business_name"></div></div>
                            <div class="pr-f"><label>Owner name</label><input class="pr-in" name="owner_name" maxlength="120" placeholder="Full name of the owner"></div>
                            <div class="pr-f"><label>Store email <em>*</em></label><input class="pr-in" type="email" name="business_email" required placeholder="store@example.com"><div class="pr-err" data-for="business_email"></div></div>
                            <div class="pr-f"><label>Store phone <em>*</em></label><input class="pr-in" type="tel" name="business_phone" required inputmode="tel" placeholder="10 digit mobile number"><div class="pr-err" data-for="business_phone"></div></div>
                            <div class="pr-f only-food"><label>Cuisine <em>*</em></label><input class="pr-in" name="cuisine" maxlength="255" placeholder="e.g. North Indian, Biryani"><div class="pr-err" data-for="cuisine"></div></div>
                            <div class="pr-f only-food"><label>&nbsp;</label><label class="pr-check" style="font-weight:600;padding-top:10px"><input type="checkbox" name="is_pure_veg" value="1"> We serve pure vegetarian food only</label></div>
                            <div class="pr-f full"><label>About the store <small>(optional)</small></label><textarea class="pr-in" name="description" maxlength="600" placeholder="A line or two customers will see."></textarea></div>
                        </div>
                    </section>

                    {{-- STORE 2 --}}
                    <section class="pr-sec" data-flow="restaurant" data-title="Location & hours">
                        <h3>Where is your store?</h3>
                        <p class="pr-sub">Pin the exact spot. We match it to a delivery zone.</p>
                        <div class="pr-grid">
                            <div class="pr-f full"><label>Street address <em>*</em></label><textarea class="pr-in" name="address" required maxlength="1000" placeholder="Shop no., building, street, area"></textarea><div class="pr-err" data-for="address"></div></div>
                            <div class="pr-f"><label>City <em>*</em></label><input class="pr-in" name="city" required maxlength="120"><div class="pr-err" data-for="city"></div></div>
                            <div class="pr-f"><label>Pincode</label><input class="pr-in" name="pincode" maxlength="10" inputmode="numeric"></div>
                            <div class="pr-f full"><label>Landmark <small>(optional)</small></label><input class="pr-in" name="landmark" maxlength="160"></div>
                        </div>
                        <div class="pr-f" style="margin-top:16px">
                            <label>Pin the store on the map <em>*</em></label>
                            <div class="pr-loc-bar">
                                <button type="button" class="pr-btn ghost sm" data-detect><i class="fas fa-location-crosshairs"></i> Use my current location</button>
                                <span class="pr-loc-ok" data-locok></span>
                            </div>
                            <div data-mapslot></div>
                            <input type="hidden" name="latitude"><input type="hidden" name="longitude">
                            <div class="pr-err" data-for="latitude"></div>
                        </div>
                        <div class="pr-grid">
                            <div class="pr-f"><label>Opens at</label><input class="pr-in" type="time" name="opening_time" value="09:00"></div>
                            <div class="pr-f"><label>Closes at</label><input class="pr-in" type="time" name="closing_time" value="22:00"></div>
                            <div class="pr-f full"><label>Weekly off <small>(optional)</small></label>
                                <select class="pr-in" name="weekly_off"><option value="">Open all week</option>@foreach(['Monday','Tuesday','Wednesday','Thursday','Friday','Saturday','Sunday'] as $d)<option>{{ $d }}</option>@endforeach</select></div>
                        </div>
                    </section>

                    {{-- STORE 3 --}}
                    <section class="pr-sec" data-flow="restaurant" data-title="Contact & documents">
                        <h3>Contact person and documents</h3>
                        <p class="pr-sub">Who should we speak to about this application?</p>
                        <div class="pr-grid">
                            <div class="pr-f"><label>Contact name <em>*</em></label><input class="pr-in" name="contact_name" required maxlength="255"><div class="pr-err" data-for="contact_name"></div></div>
                            <div class="pr-f"><label>Designation</label><input class="pr-in" name="contact_designation" maxlength="100" placeholder="Owner, Manager…"></div>
                            <div class="pr-f"><label>Contact email <em>*</em></label><input class="pr-in" type="email" name="contact_email" required><div class="pr-err" data-for="contact_email"></div></div>
                            <div class="pr-f"><label>Contact phone <em>*</em></label><input class="pr-in" type="tel" name="contact_phone" required inputmode="tel"><div class="pr-err" data-for="contact_phone"></div></div>
                        </div>
                        <div class="pr-grid">
                            <div class="pr-f only-food"><label>FSSAI licence <em>*</em></label>@include('partner._file', ['name' => 'fssai_license', 'label' => 'Upload FSSAI licence'])<div class="pr-err" data-for="fssai_license"></div></div>
                            <div class="pr-f"><label>GST certificate <small>(optional)</small></label>@include('partner._file', ['name' => 'gst_certificate', 'label' => 'Upload GST certificate'])<div class="pr-err" data-for="gst_certificate"></div></div>
                            <div class="pr-f"><label>Business registration <small>(optional)</small></label>@include('partner._file', ['name' => 'business_registration_certificate', 'label' => 'Upload registration'])<div class="pr-err" data-for="business_registration_certificate"></div></div>
                        </div>
                        <div class="pr-hint" style="margin-top:8px">PDF, JPG or PNG up to 5&nbsp;MB.</div>
                    </section>

                    {{-- DRIVER 1 --}}
                    <section class="pr-sec" data-flow="driver" data-title="Service">
                        <h3>What will you do?</h3>
                        <p class="pr-sub">This decides which vehicles and documents we ask for.</p>
                        <div class="pr-choices" id="driverService">
                            <button type="button" class="pr-choice" data-product="delivery">
                                <div class="ic"><i class="fas fa-bag-shopping"></i></div>
                                <div><b>Food &amp; Quick Delivery</b><span>Pick up and deliver food and grocery orders from nearby stores.</span></div>
                            </button>
                            @if($ride)
                            <button type="button" class="pr-choice" data-product="ride_parcel">
                                <div class="ic"><i class="fas fa-taxi"></i></div>
                                <div><b>Cab &amp; Parcel</b><span>Take rides and carry parcels. What you can do depends on your vehicle.</span></div>
                            </button>
                            @endif
                        </div>
                        <input type="hidden" name="service_product" id="serviceProduct">
                        <div class="pr-err" data-for="service_product"></div>
                    </section>

                    {{-- DRIVER 2 --}}
                    <section class="pr-sec" data-flow="driver" data-title="About you">
                        <h3>About you</h3>
                        <p class="pr-sub">As on your driving licence or ID.</p>
                        <div class="pr-grid">
                            <div class="pr-f"><label>Full name <em>*</em></label><input class="pr-in" name="full_name" required maxlength="255"><div class="pr-err" data-for="full_name"></div></div>
                            <div class="pr-f"><label>Mobile number <em>*</em></label><input class="pr-in" type="tel" name="phone" required inputmode="tel" placeholder="10 digit mobile number"><div class="pr-err" data-for="phone"></div></div>
                            <div class="pr-f"><label>Email <em>*</em></label><input class="pr-in" type="email" name="email" required><div class="pr-err" data-for="email"></div></div>
                            <div class="pr-f"><label>Date of birth</label><input class="pr-in" type="date" name="date_of_birth" max="{{ now()->subYears(16)->toDateString() }}"></div>
                            <div class="pr-f"><label>Gender</label><select class="pr-in" name="gender"><option value="">Prefer not to say</option><option>Male</option><option>Female</option><option>Other</option></select></div>
                            <div class="pr-f"><label>Profile photo <small>(optional)</small></label>@include('partner._file', ['name' => 'profile_photo', 'label' => 'Upload a clear photo', 'accept' => 'image/*'])</div>
                            <div class="pr-f full"><label>Home address <em>*</em></label><textarea class="pr-in" name="address" required maxlength="1000"></textarea><div class="pr-err" data-for="address"></div></div>
                            <div class="pr-f"><label>City <em>*</em></label><input class="pr-in" name="city" required maxlength="120"><div class="pr-err" data-for="city"></div></div>
                        </div>
                        <div class="pr-f" style="margin-top:16px">
                            <label>Where will you work from? <em>*</em></label>
                            <div class="pr-loc-bar">
                                <button type="button" class="pr-btn ghost sm" data-detect><i class="fas fa-location-crosshairs"></i> Use my current location</button>
                                <span class="pr-loc-ok" data-locok></span>
                            </div>
                            <div data-mapslot></div>
                            <input type="hidden" name="latitude"><input type="hidden" name="longitude">
                            <div class="pr-err" data-for="latitude"></div>
                        </div>
                    </section>

                    {{-- DRIVER 3 --}}
                    <section class="pr-sec" data-flow="driver" data-title="Your vehicle">
                        <h3>Your vehicle</h3>
                        <p class="pr-sub" id="vehIntro">Choose the vehicle you drive.</p>
                        <div class="pr-loading" id="vehLoading" style="display:none"><i class="fas fa-spinner fa-spin"></i> Loading vehicles…</div>
                        <div class="pr-choices" id="vehClasses"></div>
                        <input type="hidden" name="vehicle_class_id" id="vehClassId">
                        <div class="pr-err" data-for="vehicle_class_id"></div>
                        <div class="pr-grid" id="vehDetails" style="display:none">
                            <div class="pr-f"><label id="vehNumLabel">Vehicle number</label><input class="pr-in" name="vehicle_number" maxlength="20" style="text-transform:uppercase" placeholder="e.g. MH12 AB 1234"><div class="pr-err" data-for="vehicle_number"></div></div>
                            <div class="pr-f"><label>Make <small>(optional)</small></label><input class="pr-in" name="vehicle_make" maxlength="80" placeholder="e.g. Honda"></div>
                            <div class="pr-f"><label>Model <small>(optional)</small></label><input class="pr-in" name="vehicle_model" maxlength="255" placeholder="e.g. Activa 6G"></div>
                            <div class="pr-f"><label>Year <small>(optional)</small></label><input class="pr-in" type="number" name="vehicle_year" min="1990" max="{{ date('Y') + 1 }}"></div>
                        </div>
                    </section>

                    {{-- DRIVER 4 --}}
                    <section class="pr-sec" data-flow="driver" data-title="Documents">
                        <h3>Your documents</h3>
                        <p class="pr-sub">Exactly what your vehicle needs. Keep them valid, we check the expiry dates.</p>
                        <div id="docList"></div>
                        <div class="pr-hint" style="margin-top:10px">PDF, JPG or PNG up to 5&nbsp;MB each.</div>
                    </section>

                    {{-- BANK (both) --}}
                    <section class="pr-sec" data-flow="both" data-title="Payout & submit">
                        <h3>How should we pay you?</h3>
                        <p class="pr-sub">Optional now. You can add or change this later from your account.</p>
                        <div class="pr-grid">
                            <div class="pr-f"><label>Account holder name</label><input class="pr-in" name="bank_holder_name" maxlength="120"></div>
                            <div class="pr-f"><label>Bank name</label><input class="pr-in" name="bank_name" maxlength="120"></div>
                            <div class="pr-f"><label>Account number</label><input class="pr-in" name="bank_account_number" inputmode="numeric" maxlength="24"></div>
                            <div class="pr-f"><label>Confirm account number</label><input class="pr-in" name="bank_account_number_confirm" inputmode="numeric" maxlength="24"></div>
                            <div class="pr-f"><label>IFSC code</label><input class="pr-in" name="bank_ifsc" maxlength="16" style="text-transform:uppercase"></div>
                            <div class="pr-f"><label>UPI ID</label><input class="pr-in" name="upi_id" maxlength="80" placeholder="name@bank"></div>
                        </div>
                        <div class="pr-note"><i class="fas fa-shield-halved"></i><div>Your documents and bank details are stored privately and are only seen by our verification team.</div></div>
                        <label class="pr-check" style="margin-top:18px"><input type="checkbox" name="terms" value="1" id="terms"> <span>I confirm the details are correct and I agree to the partner terms and the privacy policy.</span></label>
                        <div class="pr-err" data-for="terms"></div>
                    </section>

                    <div class="pr-actions">
                        <button type="button" class="pr-btn ghost" id="btnBack"><i class="fas fa-arrow-left"></i> Back</button>
                        <button type="button" class="pr-btn primary" id="btnNext">Continue <i class="fas fa-arrow-right"></i></button>
                        <button type="submit" class="pr-btn primary" id="btnSubmit" style="display:none"><i class="fas fa-paper-plane"></i> Submit application</button>
                    </div>
                </form>

                <div class="pr-done" id="done" style="display:none">
                    <div class="tick"><i class="fas fa-check"></i></div>
                    <h3>Application received</h3>
                    <p class="pr-sub" style="margin-bottom:0">Our team will review it and get in touch. Keep your application number safe.</p>
                    <div class="pr-appno" id="appNo"></div>
                    <p class="pr-sub">Once approved, sign in with your mobile number using OTP, or use "Forgot password" with your email.</p>
                    <a class="pr-btn primary" href="{{ route('login') }}" style="text-decoration:none">Go to sign in</a>
                </div>
            </div>
        </div>
    </main>
</div>

<script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js"></script>
<script>
(function () {
    var START = @json($startType);
    var form = document.getElementById('pf');
    var chooser = document.getElementById('chooser');
    var sections = Array.prototype.slice.call(form.querySelectorAll('.pr-sec'));
    var stepper = document.getElementById('stepper');
    var btnBack = document.getElementById('btnBack'), btnNext = document.getElementById('btnNext'), btnSubmit = document.getElementById('btnSubmit');
    var role = null, idx = 0, active = [], vehicle = { form: null, cls: null };
    var map = null, marker = null;

    function toast(msg, kind) {
        var t = document.createElement('div');
        t.className = 'pr-toast ' + (kind || '');
        t.textContent = msg;
        document.body.appendChild(t);
        setTimeout(function () { t.remove(); }, 4500);
    }
    function q(root, sel) { return Array.prototype.slice.call(root.querySelectorAll(sel)); }
    function field(name) { return form.querySelector('[name="' + name + '"]:not([disabled])'); }

    // ---- which sections apply to this person
    function inFlow(sec) {
        var f = sec.dataset.flow;
        if (f !== role && f !== 'both') return false;
        return true;
    }
    function build() {
        active = sections.filter(inFlow);
        sections.forEach(function (s) {
            var on = active.indexOf(s) !== -1;
            q(s, 'input, select, textarea').forEach(function (el) { el.disabled = !on; });
        });
        stepper.innerHTML = active.map(function (s, i) {
            return '<div class="pr-step" data-i="' + i + '"><i></i>' + (i + 1) + '. ' + s.dataset.title + '</div>';
        }).join('');
        applyStoreType();
    }
    function show(i) {
        idx = Math.max(0, Math.min(i, active.length - 1));
        sections.forEach(function (s) { s.classList.remove('on'); });
        active[idx].classList.add('on');
        q(stepper, '.pr-step').forEach(function (el, n) {
            el.className = 'pr-step' + (n < idx ? ' done' : n === idx ? ' now' : '');
        });
        btnBack.style.visibility = 'visible';
        var last = idx === active.length - 1;
        btnNext.style.display = last ? 'none' : '';
        btnSubmit.style.display = last ? '' : 'none';
        if (active[idx].querySelector('[data-mapslot]')) mountMap(active[idx]);
        window.scrollTo({ top: 0, behavior: 'smooth' });
    }

    // ---- choosing what to do
    function start(r) {
        role = r;
        chooser.style.display = 'none';
        form.style.display = '';
        build();
        show(0);
    }
    document.getElementById('chooseStore').addEventListener('click', function () { start('restaurant'); });
    document.getElementById('chooseDriver').addEventListener('click', function () { start('driver'); });
    btnBack.addEventListener('click', function () {
        if (idx === 0) { form.style.display = 'none'; chooser.style.display = ''; role = null; return; }
        show(idx - 1);
    });
    if (START === 'restaurant') start('restaurant'); else if (START === 'driver') start('driver');

    // ---- store: the service decides food-only fields
    function applyStoreType() {
        var food = document.getElementById('serviceType').value === 'food';
        q(form, '.only-food').forEach(function (el) {
            el.style.display = (role === 'restaurant' && food) ? '' : 'none';
            q(el, 'input, select, textarea').forEach(function (i) {
                i.disabled = !(role === 'restaurant' && food);
            });
        });
    }
    q(document, '#storeServices .pr-choice').forEach(function (b) {
        b.addEventListener('click', function () {
            q(document, '#storeServices .pr-choice').forEach(function (x) { x.classList.remove('is-on'); });
            b.classList.add('is-on');
            document.getElementById('serviceType').value = b.dataset.service;
            applyStoreType();
        });
    });
    applyStoreType();
    var onlyOneService = document.querySelectorAll('#storeServices .pr-choice');
    if (onlyOneService.length === 1) onlyOneService[0].click();

    // ---- driver: service -> vehicles -> documents, all from the same configuration the apps use
    q(document, '#driverService .pr-choice').forEach(function (b) {
        b.addEventListener('click', function () {
            q(document, '#driverService .pr-choice').forEach(function (x) { x.classList.remove('is-on'); });
            b.classList.add('is-on');
            document.getElementById('serviceProduct').value = b.dataset.product;
            loadVehicles(b.dataset.product);
        });
    });
    function loadVehicles(product) {
        vehicle = { form: null, cls: null };
        document.getElementById('vehClassId').value = '';
        document.getElementById('vehClasses').innerHTML = '';
        document.getElementById('vehDetails').style.display = 'none';
        document.getElementById('docList').innerHTML = '';
        document.getElementById('vehLoading').style.display = '';
        fetch('/api/partner-applications/driver-form?product=' + encodeURIComponent(product), { headers: { Accept: 'application/json' } })
            .then(function (r) { return r.json(); })
            .then(function (j) {
                document.getElementById('vehLoading').style.display = 'none';
                if (!j.success) throw new Error(j.message || 'Could not load vehicles.');
                vehicle.form = j.data;
                document.getElementById('vehIntro').textContent = j.data.intro;
                renderClasses();
            })
            .catch(function (e) { document.getElementById('vehLoading').style.display = 'none'; toast(e.message || 'Could not load vehicles. Try again.', 'err'); });
    }
    function allowsText(a) {
        var p = [];
        if (a.delivery) p.push('Deliveries');
        if (a.ride_tiers && a.ride_tiers.length) p.push('Rides: ' + a.ride_tiers.join(', '));
        if (a.parcels && a.parcels.length) p.push('Parcels: ' + a.parcels.map(function (x) { return x.name; }).join(', '));
        return p.join(' · ');
    }
    function esc(s) { var d = document.createElement('div'); d.textContent = s == null ? '' : s; return d.innerHTML; }
    function renderClasses() {
        var box = document.getElementById('vehClasses');
        box.className = 'pr-choices' + (vehicle.form.classes.length > 2 ? ' three' : '');
        box.innerHTML = vehicle.form.classes.map(function (c) {
            return '<button type="button" class="pr-choice" data-id="' + c.id + '"><div class="ic"><i class="fas fa-car-side"></i></div><div><b>' + esc(c.name) + '</b><small>' + esc(allowsText(c.allows)) + '</small></div></button>';
        }).join('') || '<div class="pr-note"><i class="fas fa-circle-info"></i><div>No vehicles are open for this service yet.</div></div>';
        q(box, '.pr-choice').forEach(function (b) {
            b.addEventListener('click', function () { pickClass(parseInt(b.dataset.id, 10)); });
        });
    }
    function pickClass(id) {
        vehicle.cls = vehicle.form.classes.filter(function (c) { return c.id === id; })[0];
        document.getElementById('vehClassId').value = id;
        q(document, '#vehClasses .pr-choice').forEach(function (b) { b.classList.toggle('is-on', parseInt(b.dataset.id, 10) === id); });
        var needsNumber = vehicle.cls.documents.some(function (d) { return d.slug === 'rc'; });
        document.getElementById('vehNumLabel').innerHTML = needsNumber ? 'Vehicle number <em>*</em>' : 'Vehicle number <small>(optional)</small>';
        document.getElementById('vehDetails').style.display = '';
        var vn = form.querySelector('[name="vehicle_number"]');
        vn.dataset.need = needsNumber ? '1' : '';
        renderDocs();
    }
    function renderDocs() {
        var list = document.getElementById('docList');
        list.innerHTML = vehicle.cls.documents.map(function (d) {
            return '<div class="pr-doc"><h4>' + esc(d.name) + ' <em style="color:#F43F5E;font-style:normal">*</em></h4>' +
                (d.help ? '<div class="help">' + esc(d.help) + '</div>' : '<div class="help"></div>') +
                '<label class="pr-file" data-file><i class="fas fa-cloud-arrow-up"></i><span class="nm">Choose a file</span><input type="file" name="documents[' + d.id + ']" accept=".pdf,.jpg,.jpeg,.png,.webp"></label>' +
                '<div class="pr-err" data-for="documents.' + d.id + '"></div>' +
                ((d.has_number || d.needs_expiry) ? '<div class="row">' +
                    (d.has_number ? '<div class="pr-f"><label>' + esc(d.name) + ' number</label><input class="pr-in" name="document_numbers[' + d.id + ']" maxlength="80"><div class="pr-err" data-for="document_numbers.' + d.id + '"></div></div>' : '') +
                    (d.needs_expiry ? '<div class="pr-f"><label>Expiry date</label><input class="pr-in" type="date" name="document_expiry[' + d.id + ']"><div class="pr-err" data-for="document_expiry.' + d.id + '"></div></div>' : '') +
                '</div>' : '') + '</div>';
        }).join('');
        bindFiles(list);
    }

    // ---- file pickers show the chosen file
    function bindFiles(root) {
        q(root, '[data-file]').forEach(function (lab) {
            var input = lab.querySelector('input[type=file]');
            input.addEventListener('change', function () {
                var f = input.files[0];
                lab.classList.toggle('has', !!f);
                lab.querySelector('.nm').textContent = f ? f.name : (lab.dataset.empty || 'Choose a file');
                lab.querySelector('i').className = f ? 'fas fa-circle-check' : 'fas fa-cloud-arrow-up';
            });
        });
    }
    bindFiles(form);

    // ---- map pin
    function mountMap(sec) {
        var slot = sec.querySelector('[data-mapslot]');
        var el = document.getElementById('pMap');
        if (!el) { el = document.createElement('div'); el.id = 'pMap'; }
        slot.appendChild(el);
        if (!map) {
            map = L.map(el).setView([20.5937, 78.9629], 5);
            L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', { attribution: '© OpenStreetMap', maxZoom: 19 }).addTo(map);
            map.on('click', function (e) { setLoc(e.latlng.lat, e.latlng.lng); });
        }
        setTimeout(function () { map.invalidateSize(); var la = field('latitude'), lo = field('longitude'); if (la && la.value) map.setView([la.value, lo.value], 14); }, 80);
    }
    function setLoc(lat, lng) {
        q(form, '[name="latitude"]').forEach(function (i) { i.value = lat.toFixed(7); });
        q(form, '[name="longitude"]').forEach(function (i) { i.value = lng.toFixed(7); });
        if (!marker) {
            marker = L.marker([lat, lng], { draggable: true }).addTo(map);
            marker.on('dragend', function (e) { var p = e.target.getLatLng(); setLoc(p.lat, p.lng); });
        } else { marker.setLatLng([lat, lng]); }
        map.setView([lat, lng], Math.max(map.getZoom(), 15));
        q(form, '[data-locok]').forEach(function (s) { s.innerHTML = '<i class="fas fa-circle-check"></i> Location pinned'; });
        clearErr('latitude');
    }
    q(form, '[data-detect]').forEach(function (b) {
        b.addEventListener('click', function () {
            if (!navigator.geolocation) return toast('Your browser cannot detect location. Tap the map to pin it.', 'err');
            navigator.geolocation.getCurrentPosition(function (p) { setLoc(p.coords.latitude, p.coords.longitude); },
                function () { toast('Could not read your location. Tap the map to pin it instead.', 'err'); }, { enableHighAccuracy: true, timeout: 10000 });
        });
    });

    // ---- validation
    function clearErr(name) {
        q(form, '.pr-err[data-for="' + name + '"]').forEach(function (e) { e.classList.remove('on'); e.textContent = ''; });
        q(form, '[name="' + name + '"]').forEach(function (i) { i.classList.remove('bad'); });
    }
    function setErr(name, msg) {
        var e = form.querySelector('.pr-err[data-for="' + name + '"]');
        if (e) { e.textContent = msg; e.classList.add('on'); }
        q(form, '[name="' + name + '"]').forEach(function (i) { i.classList.add('bad'); });
    }
    q(form, 'input, select, textarea').forEach(function (i) {
        i.addEventListener('input', function () { clearErr(i.name); });
    });
    function validateStep() {
        var sec = active[idx], ok = true;
        q(sec, '[required]:not([disabled])').forEach(function (i) {
            clearErr(i.name);
            if (!String(i.value).trim()) { setErr(i.name, 'This is required.'); ok = false; }
        });
        if (sec.querySelector('#serviceType') && !document.getElementById('serviceType').value) { setErr('service_type', 'Choose what you will sell.'); ok = false; }
        if (sec.querySelector('#serviceProduct') && !document.getElementById('serviceProduct').value) { setErr('service_product', 'Choose what you will do.'); ok = false; }
        if (sec.querySelector('[name="latitude"]') && !field('latitude').value) { setErr('latitude', 'Pin your location on the map.'); ok = false; }
        if (sec.querySelector('#vehClassId')) {
            if (!document.getElementById('vehClassId').value) { setErr('vehicle_class_id', 'Choose your vehicle.'); ok = false; }
            var vn = field('vehicle_number');
            if (vn && vn.dataset.need && !vn.value.trim()) { setErr('vehicle_number', 'Enter the vehicle number.'); ok = false; }
        }
        if (sec.querySelector('#docList') && vehicle.cls) {
            vehicle.cls.documents.forEach(function (d) {
                var f = form.querySelector('[name="documents[' + d.id + ']"]');
                if (f && !f.files[0]) { setErr('documents.' + d.id, 'Upload your ' + d.name + '.'); ok = false; }
                if (d.has_number) { var n = form.querySelector('[name="document_numbers[' + d.id + ']"]'); if (n && !n.value.trim()) { n.classList.add('bad'); setErr('document_numbers.' + d.id, 'Enter the ' + d.name + ' number.'); ok = false; } }
                if (d.needs_expiry) { var x = form.querySelector('[name="document_expiry[' + d.id + ']"]'); if (x && !x.value) { x.classList.add('bad'); setErr('document_expiry.' + d.id, 'Enter the expiry date.'); ok = false; } }
            });
        }
        if (sec.querySelector('[name="fssai_license"]:not([disabled])') && !form.querySelector('[name="fssai_license"]').files[0]) { setErr('fssai_license', 'Upload your FSSAI licence.'); ok = false; }
        if (sec.querySelector('#terms')) {
            var a = field('bank_account_number'), c = field('bank_account_number_confirm');
            if (a && c && a.value !== c.value) { setErr('bank_account_number_confirm', 'The account numbers do not match.'); ok = false; }
            if (!document.getElementById('terms').checked) { setErr('terms', 'Please accept the terms to continue.'); ok = false; }
        }
        if (!ok) toast('Please fix the highlighted fields.', 'err');
        return ok;
    }
    btnNext.addEventListener('click', function () { if (validateStep()) show(idx + 1); });

    // ---- submit
    form.addEventListener('submit', function (e) {
        e.preventDefault();
        if (!validateStep()) return;
        var fd = new FormData(form);
        fd.set('partner_type', role);
        fd.set('terms', '1');
        fd.delete('bank_account_number_confirm');
        if (role === 'restaurant' && !document.querySelector('[name="is_pure_veg"]:checked')) fd.delete('is_pure_veg');
        var vn = fd.get('vehicle_number'); if (vn) fd.set('vehicle_number', String(vn).toUpperCase());
        var ifsc = fd.get('bank_ifsc'); if (ifsc) fd.set('bank_ifsc', String(ifsc).toUpperCase());
        btnSubmit.disabled = true;
        btnSubmit.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Submitting…';
        fetch('/partner/register-submit', {
            method: 'POST', credentials: 'same-origin', body: fd,
            headers: { 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content, 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' }
        }).then(function (r) { return r.json().catch(function () { return null; }).then(function (j) { return { ok: r.ok, status: r.status, j: j }; }); })
          .then(function (res) {
            btnSubmit.disabled = false;
            btnSubmit.innerHTML = '<i class="fas fa-paper-plane"></i> Submit application';
            if (res.ok && res.j && res.j.success) {
                form.style.display = 'none';
                document.getElementById('appNo').textContent = (res.j.data || {}).application_number || '';
                document.getElementById('done').style.display = '';
                window.scrollTo({ top: 0, behavior: 'smooth' });
                return;
            }
            var errs = (res.j && res.j.errors) || {}, first = null;
            Object.keys(errs).forEach(function (k) {
                var msg = [].concat(errs[k])[0];
                var name = k.replace(/\.(\d+)$/, '.$1');
                setErr(k, msg);
                if (k.indexOf('documents.') === 0 || k.indexOf('document_') === 0) {
                    var id = k.split('.')[1], n = k.split('.')[0];
                    var el = form.querySelector('[name="' + n + '[' + id + ']"]'); if (el) el.classList.add('bad');
                }
                if (!first) first = k;
            });
            if (first) {
                var base = first.split('.')[0];
                var target = active.filter(function (s) { return s.querySelector('[name="' + base + '"], [name^="' + base + '["], [data-for="' + first + '"]'); })[0];
                if (target) show(active.indexOf(target));
            }
            toast((res.j && res.j.message && !first) ? res.j.message : (first ? [].concat(errs[first])[0] : 'Something went wrong. Please try again.'), 'err');
        }).catch(function () {
            btnSubmit.disabled = false;
            btnSubmit.innerHTML = '<i class="fas fa-paper-plane"></i> Submit application';
            toast('Could not reach the server. Check your connection and try again.', 'err');
        });
    });
})();
</script>
@include('partials.web-visit-tracker', ['panel' => 'partner'])
</body>
</html>
