@extends('layouts.admin')

@section('title', 'Ride Vehicle Types')
@section('header', 'Ride Vehicle Types')

@section('content')
<div class="container-fluid py-4">
    <div class="row g-4">
        <div class="col-lg-4">
            <div class="card shadow-sm border-0">
                <div class="card-body">
                    <h5 class="fw-bold mb-3">Add Ride Type</h5>
                    <form method="POST" action="{{ route('admin.ride-vehicle-types.store') }}">
                        @csrf
                        @include('admin.ride.vehicle-types.partials.form', ['type' => null])
                        <button class="btn btn-primary w-100 mt-3">Save Ride Type</button>
                    </form>
                </div>
            </div>
        </div>
        <div class="col-lg-8">
            <div class="card shadow-sm border-0">
                <div class="card-body">
                    <div class="d-flex justify-content-between align-items-center mb-3">
                        <div>
                            <h5 class="fw-bold mb-1">Fare Matrix</h5>
                            <p class="text-muted mb-0">Controls vehicle cards and estimates in the customer ride screen.</p>
                        </div>
                    </div>
                    <div class="table-responsive">
                        <table class="table align-middle">
                            <thead>
                                <tr>
                                    <th>Name</th>
                                    <th>Base</th>
                                    <th>Per km</th>
                                    <th>Minimum</th>
                                    <th>Capacity</th>
                                    <th>Status</th>
                                    <th class="text-end">Actions</th>
                                </tr>
                            </thead>
                            <tbody>
                                @forelse($vehicleTypes as $type)
                                    <tr>
                                        <form method="POST" action="{{ route('admin.ride-vehicle-types.update', $type) }}">
                                            @csrf
                                            @method('PUT')
                                            <td><input name="name" class="form-control" value="{{ old('name', $type->name) }}"></td>
                                            <td><input name="base_fare" type="number" step="0.01" min="0" class="form-control" value="{{ old('base_fare', $type->base_fare) }}"></td>
                                            <td><input name="per_km_fare" type="number" step="0.01" min="0" class="form-control" value="{{ old('per_km_fare', $type->per_km_fare) }}"></td>
                                            <td><input name="minimum_fare" type="number" step="0.01" min="0" class="form-control" value="{{ old('minimum_fare', $type->minimum_fare) }}"></td>
                                            <td><input name="capacity" type="number" min="1" class="form-control" value="{{ old('capacity', $type->capacity) }}"></td>
                                            <td>
                                                <input type="hidden" name="sort_order" value="{{ $type->sort_order }}">
                                                <input type="hidden" name="per_minute_fare" value="{{ $type->per_minute_fare }}">
                                                <div class="form-check form-switch">
                                                    <input class="form-check-input" type="checkbox" name="is_active" value="1" @checked($type->is_active)>
                                                </div>
                                            </td>
                                            <td class="text-end">
                                                <button class="btn btn-sm btn-outline-primary">Update</button>
                                        </form>
                                                <form method="POST" action="{{ route('admin.ride-vehicle-types.destroy', $type) }}" class="d-inline" onsubmit="return confirm('Remove this ride type?')">
                                                    @csrf
                                                    @method('DELETE')
                                                    <button class="btn btn-sm btn-outline-danger">Delete</button>
                                                </form>
                                            </td>
                                    </tr>
                                @empty
                                    <tr><td colspan="7" class="text-center text-muted py-4">No ride vehicle types yet.</td></tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>
@endsection
