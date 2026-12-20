<div class="mb-3">
    <label class="form-label fw-semibold">Name</label>
    <input name="name" class="form-control" value="{{ old('name', $type->name ?? '') }}" required>
</div>
@if(!empty($type?->image_url))
    <div class="mb-3">
        <label class="form-label fw-semibold">Current image</label>
        <div><img src="{{ $type->image_url }}" alt="{{ $type->name }}" style="height:56px;max-width:120px;object-fit:contain" class="rounded border bg-light p-2"></div>
    </div>
@endif
<div class="row g-3">
    <div class="col-6">
        <label class="form-label fw-semibold">Icon key</label>
        <input name="icon" class="form-control" value="{{ old('icon', $type->icon ?? 'two_wheeler') }}">
    </div>
    <div class="col-6">
        <label class="form-label fw-semibold">Vehicle image/icon</label>
        <input name="image" type="file" accept="image/*" class="form-control">
    </div>
    <div class="col-12">
        <label class="form-label fw-semibold">Image URL (optional)</label>
        <input name="image_url" type="url" class="form-control" value="{{ old('image_url') }}" placeholder="https://...">
    </div>
    <div class="col-6">
        <label class="form-label fw-semibold">Max weight (kg)</label>
        <input name="max_weight_kg" type="number" step="0.01" min="1" class="form-control" value="{{ old('max_weight_kg', $type->max_weight_kg ?? 20) }}" required>
    </div>
    <div class="col-6">
        <label class="form-label fw-semibold">Base fare</label>
        <input name="base_fare" type="number" step="0.01" min="0" class="form-control" value="{{ old('base_fare', $type->base_fare ?? 40) }}" required>
    </div>
    <div class="col-6">
        <label class="form-label fw-semibold">Per km</label>
        <input name="per_km_fare" type="number" step="0.01" min="0" class="form-control" value="{{ old('per_km_fare', $type->per_km_fare ?? 8) }}" required>
    </div>
    <div class="col-6">
        <label class="form-label fw-semibold">Sort order</label>
        <input name="sort_order" type="number" min="0" class="form-control" value="{{ old('sort_order', $type->sort_order ?? 0) }}">
    </div>
</div>
<div class="form-check form-switch mt-3">
    <input class="form-check-input" type="checkbox" name="is_active" value="1" @checked(old('is_active', $type->is_active ?? true))>
    <label class="form-check-label">Active</label>
</div>

