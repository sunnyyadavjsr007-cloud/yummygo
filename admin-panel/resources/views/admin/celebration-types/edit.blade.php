@extends('layouts.admin')

@section('title', 'Edit Celebration Type')
@section('header', 'Edit Celebration Type')

@section('content')
<div class="page-header justify-content-end">
    <a href="{{ route('admin.celebration-types.index') }}" class="btn btn-light rounded-3">
        <i class="fas fa-arrow-left me-2"></i> Back
    </a>
</div>

<div class="content-card">
    <form action="{{ route('admin.celebration-types.update', $celebrationType->id) }}" method="POST" class="row g-4">
        @csrf
        @method('PUT')
        <input type="hidden" name="is_active" value="0">
        <div class="col-md-6">
            <label class="form-label fw-semibold">Name <span class="text-danger">*</span></label>
            <input type="text" name="name" class="form-control @error('name') is-invalid @enderror" value="{{ old('name', $celebrationType->name) }}" required>
            @error('name')<div class="invalid-feedback">{{ $message }}</div>@enderror
        </div>
        <div class="col-md-6">
            <label class="form-label fw-semibold">Icon</label>
            <input type="text" name="icon" class="form-control @error('icon') is-invalid @enderror" value="{{ old('icon', $celebrationType->icon) }}" placeholder="Font Awesome class">
            @error('icon')<div class="invalid-feedback">{{ $message }}</div>@enderror
        </div>
        <div class="col-md-6">
            <label class="form-label fw-semibold">Display Order</label>
            <input type="number" name="display_order" class="form-control @error('display_order') is-invalid @enderror" value="{{ old('display_order', $celebrationType->display_order) }}">
            @error('display_order')<div class="invalid-feedback">{{ $message }}</div>@enderror
        </div>
        <div class="col-md-6 d-flex align-items-end">
            <div class="form-check form-switch">
                <input type="checkbox" name="is_active" class="form-check-input" id="isActive" value="1" {{ old('is_active', $celebrationType->is_active) ? 'checked' : '' }}>
                <label class="form-check-label fw-semibold" for="isActive">Active</label>
            </div>
        </div>
        <div class="col-12 d-flex justify-content-end gap-2">
            <a href="{{ route('admin.celebration-types.index') }}" class="btn btn-light rounded-3">Cancel</a>
            <button type="submit" class="btn btn-primary rounded-3">
                <i class="fas fa-save me-2"></i> Save Changes
            </button>
        </div>
    </form>
</div>
@endsection
