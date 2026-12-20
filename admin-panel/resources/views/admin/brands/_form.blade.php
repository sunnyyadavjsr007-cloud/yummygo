@php($brand = $brand ?? new \App\Models\Brand(['is_active' => true]))
@php($selectedServiceType = old('service_type', $serviceType ?? $brand->service_type ?? 'grocery'))

<div class="row g-4">
    <div class="col-lg-8">
        <div class="table-card">
            <div class="card-header bg-transparent">
                <h5 class="mb-0 fw-bold">Brand Details</h5>
            </div>
            <div class="p-4">
                <div class="row g-3">
                    <div class="col-md-6">
                        <label class="form-label fw-semibold">Service</label>
                        <select name="service_type" class="form-select @error('service_type') is-invalid @enderror" required>
                            @foreach(($services ?? collect()) as $service)
                                <option value="{{ $service->slug }}" @selected($selectedServiceType === $service->slug)>{{ $service->name }}</option>
                            @endforeach
                        </select>
                        @error('service_type')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <div class="col-md-6">
                        <label class="form-label fw-semibold">Sort Order</label>
                        <input type="number" name="display_order" value="{{ old('display_order', $brand->display_order ?? 0) }}" min="0" class="form-control @error('display_order') is-invalid @enderror">
                        @error('display_order')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <div class="col-md-8">
                        <label class="form-label fw-semibold">Brand Name</label>
                        <input type="text" name="name" value="{{ old('name', $brand->name) }}" class="form-control @error('name') is-invalid @enderror" required>
                        @error('name')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <div class="col-md-4 d-flex align-items-end">
                        <div class="form-check form-switch mb-2">
                            <input class="form-check-input" type="checkbox" name="is_active" id="is_active" value="1" @checked(old('is_active', $brand->is_active ?? true))>
                            <label class="form-check-label fw-semibold" for="is_active">Active</label>
                        </div>
                    </div>
                    <div class="col-md-8">
                        <label class="form-label fw-semibold">Slug</label>
                        <input type="text" name="slug" value="{{ old('slug', $brand->slug) }}" class="form-control @error('slug') is-invalid @enderror" placeholder="auto-generated if blank">
                        @error('slug')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <div class="col-12">
                        <label class="form-label fw-semibold">Description</label>
                        <textarea name="description" rows="4" class="form-control @error('description') is-invalid @enderror">{{ old('description', $brand->description) }}</textarea>
                        @error('description')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                </div>
            </div>
        </div>
    </div>
    <div class="col-lg-4">
        <div class="table-card">
            <div class="card-header bg-transparent">
                <h5 class="mb-0 fw-bold">Brand Image</h5>
            </div>
            <div class="p-4">
                @if($brand->image_url)
                    <img src="{{ $brand->image_url }}" alt="{{ $brand->name }}" class="img-fluid rounded-3 mb-3" style="max-height: 180px; object-fit: contain;">
                @endif
                <input type="file" name="image" class="form-control @error('image') is-invalid @enderror" accept="image/*">
                @error('image')<div class="invalid-feedback">{{ $message }}</div>@enderror
                <div class="form-text">Used by service brand sections, product filters, and mapped menu items.</div>
            </div>
        </div>
    </div>
</div>