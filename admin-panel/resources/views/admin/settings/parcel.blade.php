@extends('layouts.admin')

@section('title', 'Parcel Delivery Settings')
@section('header', 'Parcel Delivery Settings')
@section('subtitle', 'Set parcel availability, distance charges, weight charges, and service fees.')

@section('content')
<div class="d-flex justify-content-end mb-3">
    <a href="{{ route('admin.parcel-vehicle-types.index') }}" class="btn btn-outline-primary">Manage Vehicle Types</a>
</div>
<div class="table-card">
    <div class="card-header bg-transparent">
        <h5 class="mb-0 fw-bold">Fare Rules</h5>
    </div>
    <div class="p-4">
        <form action="{{ route('admin.settings.update') }}" method="POST">
            @csrf
            <input type="hidden" name="redirect_to" value="admin.settings.parcel">

            <div class="row g-3">
                <div class="col-md-4">
                    <label class="form-label fw-semibold">Parcel Delivery Status</label>
                    <select name="parcel_delivery_enabled" class="form-select">
                        <option value="1" @selected(($settings['parcel_delivery_enabled'] ?? '1') == '1')>Enabled</option>
                        <option value="0" @selected(($settings['parcel_delivery_enabled'] ?? '1') == '0')>Disabled</option>
                    </select>
                </div>
                <div class="col-md-4">
                    <label class="form-label fw-semibold">Base Fare</label>
                    <input type="number" step="0.01" min="0" name="parcel_base_fare" class="form-control" value="{{ $settings['parcel_base_fare'] ?? 50 }}">
                </div>
                <div class="col-md-4">
                    <label class="form-label fw-semibold">Weight Rate Per Kg</label>
                    <input type="number" step="0.01" min="0" name="parcel_weight_rate_per_kg" class="form-control" value="{{ $settings['parcel_weight_rate_per_kg'] ?? 15 }}">
                </div>
                <div class="col-md-4">
                    <label class="form-label fw-semibold">Distance Rate Per Km</label>
                    <input type="number" step="0.01" min="0" name="parcel_distance_rate_per_km" class="form-control" value="{{ $settings['parcel_distance_rate_per_km'] ?? 0 }}">
                    <div class="form-text">Applied when pickup and drop map pins are selected.</div>
                </div>
                <div class="col-md-3">
                    <label class="form-label fw-semibold">Standard Fee</label>
                    <input type="number" step="0.01" min="0" name="parcel_standard_fee" class="form-control" value="{{ $settings['parcel_standard_fee'] ?? 40 }}">
                </div>
                <div class="col-md-3">
                    <label class="form-label fw-semibold">Express Fee</label>
                    <input type="number" step="0.01" min="0" name="parcel_express_fee" class="form-control" value="{{ $settings['parcel_express_fee'] ?? 80 }}">
                </div>
                <div class="col-md-3">
                    <label class="form-label fw-semibold">Same Day Fee</label>
                    <input type="number" step="0.01" min="0" name="parcel_same_day_fee" class="form-control" value="{{ $settings['parcel_same_day_fee'] ?? 180 }}">
                </div>
                <div class="col-md-3">
                    <label class="form-label fw-semibold">Max Weight Kg</label>
                    <input type="number" step="0.1" min="0.1" name="parcel_max_weight_kg" class="form-control" value="{{ $settings['parcel_max_weight_kg'] ?? 30 }}">
                </div>
                <div class="col-md-3">
                    <label class="form-label fw-semibold">Fragile Handling Fee</label>
                    <input type="number" step="0.01" min="0" name="parcel_fragile_fee" class="form-control" value="{{ $settings['parcel_fragile_fee'] ?? 40 }}">
                </div>
                <div class="col-md-3">
                    <label class="form-label fw-semibold">Insurance Fee</label>
                    <input type="number" step="0.01" min="0" name="parcel_insurance_fee" class="form-control" value="{{ $settings['parcel_insurance_fee'] ?? 25 }}">
                </div>
                <div class="col-md-3">
                    <label class="form-label fw-semibold">Platform Fee</label>
                    <input type="number" step="0.01" min="0" name="parcel_platform_fee" class="form-control" value="{{ $settings['parcel_platform_fee'] ?? 10 }}">
                </div>
                <div class="col-md-3">
                    <label class="form-label fw-semibold">Tax Rate (%)</label>
                    <input type="number" step="0.01" min="0" max="100" name="parcel_tax_rate" class="form-control" value="{{ $settings['parcel_tax_rate'] ?? 5 }}">
                </div>
                <div class="col-md-3">
                    <label class="form-label fw-semibold">Free Loading/Unloading (mins)</label>
                    <input type="number" step="1" min="0" name="parcel_free_loading_minutes" class="form-control" value="{{ $settings['parcel_free_loading_minutes'] ?? 25 }}">
                    <div class="form-text">Shown to customers as free time included in the fare.</div>
                </div>
                <div class="col-md-3">
                    <label class="form-label fw-semibold">Overtime Rate (per extra min)</label>
                    <input type="number" step="0.01" min="0" name="parcel_overtime_rate_per_minute" class="form-control" value="{{ $settings['parcel_overtime_rate_per_minute'] ?? 2 }}">
                    <div class="form-text">Informational only — shown to customers before booking.</div>
                </div>
            </div>

            <button type="submit" class="btn btn-primary mt-4">Save Parcel Settings</button>
        </form>
    </div>
</div>
@endsection
