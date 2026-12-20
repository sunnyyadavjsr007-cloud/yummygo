<div class="mb-3">
    <label class="form-label fw-semibold">Name</label>
    <input name="name" class="form-control" value="{{ old('name', $type->name ?? '') }}" required>
</div>
<div class="row g-3">
    <div class="col-6">
        <label class="form-label fw-semibold">Base fare</label>
        <input name="base_fare" type="number" step="0.01" min="0" class="form-control" value="{{ old('base_fare', $type->base_fare ?? 40) }}" required>
    </div>
    <div class="col-6">
        <label class="form-label fw-semibold">Per km</label>
        <input name="per_km_fare" type="number" step="0.01" min="0" class="form-control" value="{{ old('per_km_fare', $type->per_km_fare ?? 12) }}" required>
    </div>
    <div class="col-6">
        <label class="form-label fw-semibold">Per min</label>
        <input name="per_minute_fare" type="number" step="0.01" min="0" class="form-control" value="{{ old('per_minute_fare', $type->per_minute_fare ?? 0) }}">
    </div>
    <div class="col-6">
        <label class="form-label fw-semibold">Minimum fare</label>
        <input name="minimum_fare" type="number" step="0.01" min="0" class="form-control" value="{{ old('minimum_fare', $type->minimum_fare ?? 40) }}">
    </div>
    <div class="col-6">
        <label class="form-label fw-semibold">Capacity</label>
        <input name="capacity" type="number" min="1" class="form-control" value="{{ old('capacity', $type->capacity ?? 1) }}">
    </div>
    <div class="col-6">
        <label class="form-label fw-semibold">Sort order</label>
        <input name="sort_order" type="number" min="0" class="form-control" value="{{ old('sort_order', $type->sort_order ?? 0) }}">
    </div>
</div>
<div class="form-check form-switch mt-3">
    <input class="form-check-input" type="checkbox" name="is_active" value="1" checked>
    <label class="form-check-label">Active</label>
</div>
