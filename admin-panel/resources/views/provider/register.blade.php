<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Become a provider | {{ \App\Models\AppSetting::getValue('app_name', config('app.name')) }}</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;600;700;800&display=swap" rel="stylesheet">
    <style>body{font-family:'Plus Jakarta Sans',system-ui,sans-serif;background:#f6f7fb}.card{border:0;border-radius:18px;box-shadow:0 4px 24px rgba(15,23,42,.07)}.btn-pc{background:#0F766E;color:#fff;border:0}.btn-pc:hover{filter:brightness(.92);color:#fff}</style>
</head>
<body>
<div class="container py-5" style="max-width:760px">
    <h1 class="fw-bold mb-1">Become a service provider</h1>
    <p class="text-muted mb-4">Individuals and registered businesses are welcome. After you register, you add your documents and our team verifies them before you can take bookings.</p>

    @if(session('error'))<div class="alert alert-danger">{{ session('error') }}</div>@endif
    @if($errors->any())<div class="alert alert-danger"><ul class="mb-0">@foreach($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul></div>@endif

    <form method="POST" action="{{ route('provider.register.store') }}" class="card"><div class="card-body p-4 row g-3">
        @csrf
        <div class="col-12">
            <label class="form-label fw-semibold">I am registering as</label>
            <div class="d-flex gap-3">
                <div class="form-check"><input class="form-check-input" type="radio" name="provider_type" id="t1" value="individual" @checked(old('provider_type', 'individual') === 'individual')><label class="form-check-label" for="t1">An individual professional</label></div>
                <div class="form-check"><input class="form-check-input" type="radio" name="provider_type" id="t2" value="business" @checked(old('provider_type') === 'business')><label class="form-check-label" for="t2">A registered business</label></div>
            </div>
        </div>
        <div class="col-md-6"><label class="form-label small mb-1">Name shown to customers</label><input name="display_name" class="form-control" required value="{{ old('display_name') }}"></div>
        <div class="col-md-6 biz"><label class="form-label small mb-1">Business legal name</label><input name="legal_name" class="form-control" value="{{ old('legal_name') }}"></div>
        <div class="col-md-6"><label class="form-label small mb-1">Business / contact mobile</label><input name="phone" class="form-control" value="{{ old('phone') }}"></div>
        <div class="col-md-6"><label class="form-label small mb-1">Business / contact email</label><input name="email" type="email" class="form-control" value="{{ old('email') }}"></div>
        <div class="col-md-8"><label class="form-label small mb-1">Address</label><input name="address_line" class="form-control" value="{{ old('address_line') }}"></div>
        <div class="col-md-4"><label class="form-label small mb-1">City</label><input name="city" class="form-control" value="{{ old('city') }}"></div>
        <div class="col-md-4"><label class="form-label small mb-1">Postal code</label><input name="postal_code" class="form-control" value="{{ old('postal_code') }}"></div>
        <div class="col-md-4 biz"><label class="form-label small mb-1">PAN</label><input name="pan_number" class="form-control" maxlength="10" value="{{ old('pan_number') }}"></div>
        <div class="col-md-4 biz"><label class="form-label small mb-1">GSTIN</label><input name="gst_number" class="form-control" maxlength="15" value="{{ old('gst_number') }}"></div>

        @guest
            <div class="col-12"><hr><h6 class="fw-bold mb-0">Your sign-in account</h6><div class="small text-muted">Already have an account? <a href="{{ route('login') }}">Sign in</a> first and come back to this page.</div></div>
            <div class="col-md-6"><label class="form-label small mb-1">Your name</label><input name="name" class="form-control" required value="{{ old('name') }}"></div>
            <div class="col-md-6"><label class="form-label small mb-1">Login email</label><input name="account_email" type="email" class="form-control" required value="{{ old('account_email') }}"></div>
            <div class="col-md-6"><label class="form-label small mb-1">Login mobile (optional)</label><input name="account_phone" class="form-control" value="{{ old('account_phone') }}"></div>
            <div class="col-md-3"><label class="form-label small mb-1">Password</label><input name="password" type="password" class="form-control" required minlength="8"></div>
            <div class="col-md-3"><label class="form-label small mb-1">Confirm</label><input name="password_confirmation" type="password" class="form-control" required></div>
        @else
            <div class="col-12 small text-muted">Signed in as <b>{{ auth()->user()->name }}</b>. The provider profile is added to this account.</div>
        @endguest

        <div class="col-12"><button class="btn btn-pc btn-lg w-100">Create provider account</button></div>
    </div></form>
</div>
<script>
    (function () {
        var radios = document.querySelectorAll('input[name=provider_type]');
        function apply() {
            var biz = document.querySelector('input[name=provider_type]:checked').value === 'business';
            document.querySelectorAll('.biz').forEach(function (el) { el.style.display = biz ? '' : 'none'; });
        }
        radios.forEach(function (r) { r.addEventListener('change', apply); }); apply();
    })();
</script>
</body>
</html>
