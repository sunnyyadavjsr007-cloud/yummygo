@extends('layouts.admin')

@section('title', 'Pharmacy settings')
@section('header', 'Pharmacy & Prescriptions')
@section('subtitle', 'Routing, timing and compliance rules for prescription orders')

@section('content')
@include('admin.pharmacy._tabs')

<form method="POST" action="{{ route('admin.pharmacy.settings.update') }}" class="table-card p-4">
    @csrf
    <div class="row g-4">
        @foreach($fields as $key => [$label, $default, $help])
            <div class="col-md-6">
                <label class="form-label fw-semibold" for="{{ $key }}">{{ $label }}</label>
                <input type="number" step="any" min="0" id="{{ $key }}" name="{{ $key }}" value="{{ old($key, $values[$key]) }}" class="form-control @error($key) is-invalid @enderror" required>
                <div class="form-text">{{ $help }}</div>
                @error($key)<div class="invalid-feedback">{{ $message }}</div>@enderror
            </div>
        @endforeach
        <div class="col-12">
            <div class="form-check form-switch">
                <input class="form-check-input" type="checkbox" role="switch" id="handover" name="pharmacy_rx_handover_photo_required" value="1" @checked(old('pharmacy_rx_handover_photo_required', $handover))>
                <label class="form-check-label fw-semibold" for="handover">Require a handover photo for prescription deliveries</label>
            </div>
            <div class="form-text">Drivers must photograph the handover. Turn this on only after every driver has the latest Driver app.</div>
        </div>
    </div>
    <div class="mt-4"><button class="btn btn-primary">Save settings</button></div>
</form>
@endsection
