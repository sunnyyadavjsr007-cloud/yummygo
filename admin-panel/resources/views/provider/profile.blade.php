@extends('layouts.provider')
@section('title', 'Profile & bank')
@section('header', 'Profile & bank')
@section('subtitle', 'What customers see, and where your earnings are paid')

@php
    use App\Modules\ServiceBooking\Support\ProviderAccess as Access;
    $canEdit = Access::allows($role, 'profile');
    $canBank = Access::allows($role, 'bank');
@endphp

@section('content')
<div class="card mb-3"><div class="card-body">
    <h5 class="fw-bold mb-3">Profile</h5>
    <form method="POST" action="{{ route('provider.profile.save') }}" class="row g-3">
        @csrf @method('PUT')
        <fieldset class="row g-3" @disabled(! $canEdit)>
            <div class="col-md-6"><label class="form-label small mb-1">{{ $p->isBusiness() ? 'Business name' : 'Your name' }}</label><input name="display_name" class="form-control" required value="{{ old('display_name', $p->display_name) }}"></div>
            <div class="col-md-6"><label class="form-label small mb-1">Contact person</label><input name="owner_name" class="form-control" value="{{ old('owner_name', $p->owner_name) }}"></div>
            <div class="col-md-4"><label class="form-label small mb-1">Mobile</label><input name="phone" class="form-control" value="{{ old('phone', $p->phone) }}"></div>
            <div class="col-md-4"><label class="form-label small mb-1">Email</label><input name="email" type="email" class="form-control" value="{{ old('email', $p->email) }}"></div>
            <div class="col-md-4"><label class="form-label small mb-1">Experience (years)</label><input name="experience_years" type="number" min="0" class="form-control" value="{{ old('experience_years', $p->experience_years) }}"></div>
            <div class="col-12"><label class="form-label small mb-1">Address</label><input name="address_line" class="form-control" value="{{ old('address_line', $p->address_line) }}"></div>
            <div class="col-md-4"><label class="form-label small mb-1">City</label><input name="city" class="form-control" value="{{ old('city', $p->city) }}"></div>
            <div class="col-md-4"><label class="form-label small mb-1">State</label><input name="state" class="form-control" value="{{ old('state', $p->state) }}"></div>
            <div class="col-md-4"><label class="form-label small mb-1">Postal code</label><input name="postal_code" class="form-control" value="{{ old('postal_code', $p->postal_code) }}"></div>
            <div class="col-12"><label class="form-label small mb-1">About you</label><textarea name="bio" rows="2" class="form-control">{{ old('bio', $p->bio) }}</textarea></div>
            <div class="col-12"><label class="form-label small mb-1">Qualifications &amp; certificates</label><textarea name="qualifications" rows="2" class="form-control">{{ old('qualifications', $p->qualifications) }}</textarea></div>
            @if($p->isBusiness())
                <div class="col-12"><hr><h6 class="fw-bold">Business details</h6></div>
                <div class="col-md-6"><label class="form-label small mb-1">Legal name</label><input name="legal_name" class="form-control" value="{{ old('legal_name', $p->business?->legal_name) }}"></div>
                <div class="col-md-6"><label class="form-label small mb-1">Registration number</label><input name="registration_number" class="form-control" value="{{ old('registration_number', $p->business?->registration_number) }}"></div>
                <div class="col-md-4"><label class="form-label small mb-1">PAN</label><input name="pan_number" class="form-control" maxlength="10" value="{{ old('pan_number', $p->business?->pan_number) }}"></div>
                <div class="col-md-4"><label class="form-label small mb-1">GSTIN</label><input name="gst_number" class="form-control" maxlength="15" value="{{ old('gst_number', $p->business?->gst_number) }}"></div>
                <div class="col-md-4"><label class="form-label small mb-1">Business address</label><input name="business_address" class="form-control" value="{{ old('business_address', $p->business?->business_address) }}"></div>
            @endif
            @if($canEdit)<div class="col-12"><button class="btn btn-pc">Save profile</button></div>@endif
        </fieldset>
    </form>
</div></div>

<div class="card mb-4"><div class="card-body">
    <h5 class="fw-bold mb-1">Bank account</h5>
    <p class="small text-muted">Earnings are paid to this account after our team verifies it. Changing it means it must be verified again.</p>
    @if($p->bank)
        <p class="small mb-3">Saved: <b>{{ $p->bank->account_holder }}</b> · {{ $p->bank->maskedNumber() }} · {{ $p->bank->ifsc }}
            <span class="badge-st {{ ['verified' => 'ok', 'rejected' => 'bad', 'pending' => 'warn'][$p->bank->status] ?? '' }}">{{ ucfirst($p->bank->status) }}</span>
            @if($p->bank->rejection_reason)<span class="text-danger">· {{ $p->bank->rejection_reason }}</span>@endif</p>
    @endif
    @if($canBank)
        <form method="POST" action="{{ route('provider.bank.save') }}" class="row g-2 align-items-end">
            @csrf @method('PUT')
            <div class="col-md-3"><label class="form-label small mb-1">Account holder</label><input name="account_holder" class="form-control form-control-sm" required value="{{ old('account_holder') }}"></div>
            <div class="col-md-3"><label class="form-label small mb-1">Account number</label><input name="account_number" class="form-control form-control-sm" required autocomplete="off"></div>
            <div class="col-md-2"><label class="form-label small mb-1">IFSC</label><input name="ifsc" class="form-control form-control-sm" maxlength="11" required value="{{ old('ifsc') }}"></div>
            <div class="col-md-2"><label class="form-label small mb-1">Bank</label><input name="bank_name" class="form-control form-control-sm" value="{{ old('bank_name') }}"></div>
            <div class="col-md-2"><button class="btn btn-pc btn-sm w-100">{{ $p->bank ? 'Replace' : 'Save' }}</button></div>
        </form>
    @else
        <p class="small text-muted mb-0">Only the account owner can change bank details.</p>
    @endif
</div></div>
@endsection
