@extends('layouts.admin')

@section('title', 'Parcel Vehicle Types')
@section('header', 'Parcel Vehicle Types')

@section('content')
<div class="container-fluid py-4">
    <div class="row g-4">
        <div class="col-lg-4">
            <div class="card shadow-sm border-0">
                <div class="card-body">
                    <h5 class="fw-bold mb-3">Add Vehicle Type</h5>
                    <form method="POST" action="{{ route('admin.parcel-vehicle-types.store') }}" enctype="multipart/form-data">
                        @csrf
                        @include('admin.parcel.vehicle-types.partials.form', ['type' => null])
                        <button class="btn btn-primary w-100 mt-3">Save Vehicle Type</button>
                    </form>
                </div>
            </div>
        </div>
        <div class="col-lg-8">
            <div class="card shadow-sm border-0">
                <div class="card-body">
                    <div class="d-flex justify-content-between align-items-center mb-3">
                        <div>
                            <h5 class="fw-bold mb-1">Vehicle Fare Matrix</h5>
                            <p class="text-muted mb-0">Controls the vehicle-type picker and pricing in the customer parcel booking flow.</p>
                        </div>
                    </div>
                    <div class="table-responsive">
                        <table class="table align-middle">
                            <thead>
                                <tr>
                                    <th>Name</th>
                                    <th>Image / Icon</th>
                                    <th>Max weight (kg)</th>
                                    <th>Base</th>
                                    <th>Per km</th>
                                    <th>Status</th>
                                    <th class="text-end">Actions</th>
                                </tr>
                            </thead>
                            <tbody>
                                @forelse($vehicleTypes as $type)
                                    <tr>
                                        <form method="POST" action="{{ route('admin.parcel-vehicle-types.update', $type) }}" enctype="multipart/form-data">
                                            @csrf
                                            @method('PUT')
                                            <td><input name="name" class="form-control" value="{{ old('name', $type->name) }}"></td>
                                            <td style="min-width:180px">
                                                @if($type->image_url)
                                                    <img src="{{ $type->image_url }}" alt="{{ $type->name }}" style="height:42px;max-width:86px;object-fit:contain" class="rounded border bg-light p-1 mb-2">
                                                @endif
                                                <input name="icon" class="form-control form-control-sm mb-2" value="{{ old('icon', $type->icon) }}" placeholder="Icon key">
                                                <input name="image" type="file" accept="image/*" class="form-control form-control-sm">
                                            </td>
                                            <td><input name="max_weight_kg" type="number" step="0.01" min="1" class="form-control" value="{{ old('max_weight_kg', $type->max_weight_kg) }}"></td>
                                            <td><input name="base_fare" type="number" step="0.01" min="0" class="form-control" value="{{ old('base_fare', $type->base_fare) }}"></td>
                                            <td><input name="per_km_fare" type="number" step="0.01" min="0" class="form-control" value="{{ old('per_km_fare', $type->per_km_fare) }}"></td>
                                            <td>
                                                <input type="hidden" name="sort_order" value="{{ $type->sort_order }}">
                                                <div class="form-check form-switch">
                                                    <input class="form-check-input" type="checkbox" name="is_active" value="1" @checked($type->is_active)>
                                                </div>
                                            </td>
                                            <td class="text-end">
                                                <button class="btn btn-sm btn-outline-primary">Update</button>
                                        </form>
                                                <form method="POST" action="{{ route('admin.parcel-vehicle-types.destroy', $type) }}" class="d-inline" onsubmit="return confirm('Remove this vehicle type?')">
                                                    @csrf
                                                    @method('DELETE')
                                                    <button class="btn btn-sm btn-outline-danger">Delete</button>
                                                </form>
                                            </td>
                                    </tr>
                                @empty
                                    <tr><td colspan="7" class="text-center text-muted py-4">No parcel vehicle types yet.</td></tr>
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
