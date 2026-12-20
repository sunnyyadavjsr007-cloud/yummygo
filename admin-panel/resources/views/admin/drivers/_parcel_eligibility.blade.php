@php
    $driver = $driver ?? null;
    $modeOptions = ['food' => 'Food', 'grocery' => 'Grocery', 'parcel' => 'Parcel'];
    $activeModes = old('service_modes', $driver ? $driver->activeServiceModeNames() : ['food', 'grocery']);
    $activeModes = is_array($activeModes) ? $activeModes : [$activeModes];
    $selectedParcelTypeIds = old(
        'parcel_vehicle_type_ids',
        $driver ? $driver->activeParcelVehicleTypes->pluck('id')->map(fn ($id) => (string) $id)->all() : []
    );
    $selectedParcelTypeIds = is_array($selectedParcelTypeIds) ? array_map('strval', $selectedParcelTypeIds) : [];
@endphp

<div class="col-12">
    <div class="border rounded-3 p-3 bg-light">
        <div class="d-flex justify-content-between align-items-start flex-wrap gap-2 mb-3">
            <div>
                <label class="form-label fw-semibold mb-1">Service Eligibility</label>
                <div class="form-text mt-0">Parcel jobs are shown only to drivers with Parcel enabled and a matching parcel vehicle type.</div>
            </div>
        </div>

        <div class="row g-3">
            <div class="col-md-5">
                <div class="fw-semibold small mb-2">Service Modes</div>
                <div class="d-flex flex-wrap gap-3">
                    @foreach($modeOptions as $value => $label)
                        <div class="form-check">
                            <input class="form-check-input" type="checkbox" name="service_modes[]" value="{{ $value }}" id="serviceMode{{ ucfirst($value) }}" @checked(in_array($value, $activeModes, true))>
                            <label class="form-check-label" for="serviceMode{{ ucfirst($value) }}">{{ $label }}</label>
                        </div>
                    @endforeach
                </div>
                @error('service_modes') <div class="text-danger small mt-1">{{ $message }}</div> @enderror
                @error('service_modes.*') <div class="text-danger small mt-1">{{ $message }}</div> @enderror
            </div>

            <div class="col-md-7">
                <div class="fw-semibold small mb-2">Parcel Vehicle Types</div>
                @if(($parcelVehicleTypes ?? collect())->isNotEmpty())
                    <div class="row g-2">
                        @foreach($parcelVehicleTypes as $type)
                            <div class="col-sm-6">
                                <label class="border rounded-3 bg-white p-2 w-100 d-flex gap-2 align-items-center">
                                    <input class="form-check-input m-0" type="checkbox" name="parcel_vehicle_type_ids[]" value="{{ $type->id }}" @checked(in_array((string) $type->id, $selectedParcelTypeIds, true))>
                                    <span>
                                        <span class="fw-semibold d-block">{{ $type->name }}</span>
                                        <span class="text-muted small">Max {{ number_format((float) $type->max_weight_kg, 2) }} kg</span>
                                    </span>
                                </label>
                            </div>
                        @endforeach
                    </div>
                @else
                    <div class="text-muted small">No active parcel vehicle types are configured yet.</div>
                @endif
                @error('parcel_vehicle_type_ids') <div class="text-danger small mt-1">{{ $message }}</div> @enderror
                @error('parcel_vehicle_type_ids.*') <div class="text-danger small mt-1">{{ $message }}</div> @enderror
            </div>
        </div>
    </div>
</div>
