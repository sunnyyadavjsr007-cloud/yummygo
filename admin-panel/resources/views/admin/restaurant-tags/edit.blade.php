@extends('layouts.admin')

@section('title', 'Edit Restaurant Tag')

@section('content')
<div class="container-fluid py-3">
    <div class="d-flex justify-content-between align-items-center mb-4">
        <div>
            <h4 class="fw-bold mb-1">Edit Restaurant Tag</h4>
            <p class="text-muted small mb-0">Update tag name, status, or replace the uploaded tag image.</p>
        </div>
        <a href="{{ route('admin.restaurant-tags.index') }}" class="btn btn-outline-secondary">
            <i class="fas fa-arrow-left me-1"></i> Back
        </a>
    </div>

    <div class="card border-0 shadow-sm" style="max-width: 680px;">
        <div class="card-body p-4">
            <form action="{{ route('admin.restaurant-tags.update', $tag) }}" method="POST" enctype="multipart/form-data">
                @csrf
                @method('PUT')

                <div class="mb-3">
                    <label for="name" class="form-label fw-semibold">Tag Name <span class="text-danger">*</span></label>
                    <input type="text" id="name" name="name" class="form-control @error('name') is-invalid @enderror"
                           value="{{ old('name', $tag->name) }}" required>
                    @error('name')<div class="invalid-feedback">{{ $message }}</div>@enderror
                </div>

                <div class="mb-3">
                    <label for="image" class="form-label fw-semibold">Tag Image</label>
                    <input type="file" id="image" name="image" accept="image/*"
                           class="form-control @error('image') is-invalid @enderror"
                           onchange="previewTagImage(this)">
                    <div class="form-text">Leave blank to keep the current tag image.</div>
                    @error('image')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    <div id="tagPreviewWrap" class="mt-3 {{ $tag->image_url ? '' : 'd-none' }}">
                        <img id="tagPreviewImg" src="{{ $tag->image_url }}" alt="{{ $tag->name }}"
                             style="width: 80px; height: 80px; object-fit: contain; background: #f8fafc; border-radius: 14px; padding: 8px; border: 1px solid #e2e8f0;">
                    </div>
                </div>

                <div class="row g-3 mb-4">
                    <div class="col-md-6">
                        <label for="sort_order" class="form-label fw-semibold">Sort Order</label>
                        <input type="number" id="sort_order" name="sort_order" class="form-control"
                               value="{{ old('sort_order', $tag->sort_order) }}" min="0">
                    </div>
                    <div class="col-md-6 d-flex align-items-end">
                        <div class="form-check form-switch mb-2">
                            <input type="hidden" name="is_active" value="0">
                            <input class="form-check-input" type="checkbox" id="is_active" name="is_active" value="1"
                                   {{ old('is_active', $tag->is_active) ? 'checked' : '' }}>
                            <label class="form-check-label fw-semibold" for="is_active">Active</label>
                        </div>
                    </div>
                </div>

                <div class="d-flex gap-2">
                    <button type="submit" class="btn btn-primary px-4">
                        <i class="fas fa-save me-1"></i> Save Changes
                    </button>
                    <a href="{{ route('admin.restaurant-tags.index') }}" class="btn btn-light">Cancel</a>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
function previewTagImage(input) {
    const wrap = document.getElementById('tagPreviewWrap');
    const img = document.getElementById('tagPreviewImg');
    if (input.files && input.files[0]) {
        img.src = URL.createObjectURL(input.files[0]);
        wrap.classList.remove('d-none');
    }
}
</script>
@endsection
