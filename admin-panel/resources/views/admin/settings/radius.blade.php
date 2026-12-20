@extends('layouts.admin')

@section('title', 'Delivery Radius Settings')
@section('header', 'Delivery Radius Settings')
@section('subtitle', 'Set delivery radius rules for service coverage.')

@section('content')

<div class="row">
    <div class="col-lg-6">
        <div class="table-card">
            <div class="card-header bg-transparent">
                <h5 class="mb-0 fw-bold">Default Radius</h5>
            </div>
            <div class="p-4">
                <form action="{{ route('admin.settings.update') }}" method="POST">
                    @csrf
                    <div class="mb-3">
                        <label class="form-label fw-semibold">Default Delivery Radius (km)</label>
                        <input type="number" name="default_delivery_radius" class="form-control" step="0.5" value="{{ $settings['default_delivery_radius'] ?? 10 }}" min="0">
                    </div>
                    <button type="submit" class="btn btn-primary">Save Radius</button>
                </form>
            </div>
        </div>
    </div>
</div>
@endsection
