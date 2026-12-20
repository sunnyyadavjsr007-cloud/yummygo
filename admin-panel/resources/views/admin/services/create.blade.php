@extends('layouts.admin')

@section('title', 'Add Service')
@section('header', 'Add Service')

@section('styles')
<style>
    .service-form-page {
        display: grid;
        gap: 18px;
        max-width: 980px;
    }

    .service-form-head {
        display: flex;
        align-items: flex-start;
        justify-content: flex-end;
        gap: 16px;
    }

    .service-form-head h1 {
        margin: 0;
        color: #0f172a;
        font-size: 28px;
        font-weight: 800;
        letter-spacing: 0;
    }

    .service-form-grid {
        display: grid;
        grid-template-columns: repeat(2, minmax(0, 1fr));
        gap: 16px;
    }

    .service-form-grid .full {
        grid-column: 1 / -1;
    }

    @media (max-width: 768px) {
        .service-form-head,
        .service-form-grid {
            grid-template-columns: 1fr;
            flex-direction: column;
        }
    }
</style>
@endsection

@section('content')
<div class="service-form-page">
    <div class="service-form-head">
        <a href="{{ route('admin.services.index') }}" class="btn btn-outline-secondary">
            <i class="fas fa-arrow-left"></i>
            Back
        </a>
    </div>

    @if($errors->any())
        <div class="alert alert-danger">
            <ul class="mb-0">
                @foreach($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <section class="card">
        <div class="card-header">
            <h5 class="mb-0">Service Details</h5>
        </div>
        <form action="{{ route('admin.services.store') }}" method="POST" enctype="multipart/form-data" class="card-body">
            @csrf
            <div class="service-form-grid">
                <div>
                    <label class="form-label" for="name">Name</label>
                    <input type="text" id="name" name="name" class="form-control @error('name') is-invalid @enderror" value="{{ old('name') }}" required>
                    @error('name')<div class="invalid-feedback">{{ $message }}</div>@enderror
                </div>

                <div>
                    <label class="form-label" for="slug">Slug</label>
                    <input type="text" id="slug" name="slug" class="form-control @error('slug') is-invalid @enderror" value="{{ old('slug') }}" required>
                    @error('slug')<div class="invalid-feedback">{{ $message }}</div>@enderror
                </div>

                <div>
                    <label class="form-label" for="header_label">Header Label</label>
                    <input type="text" id="header_label" name="header_label" class="form-control @error('header_label') is-invalid @enderror" value="{{ old('header_label') }}">
                    @error('header_label')<div class="invalid-feedback">{{ $message }}</div>@enderror
                </div>

                <div>
                    <label class="form-label" for="tagline">Tagline <span class="text-muted">(shown under the name on the home service chip)</span></label>
                    <input type="text" id="tagline" name="tagline" maxlength="60" class="form-control @error('tagline') is-invalid @enderror" value="{{ old('tagline') }}" placeholder="e.g. Fresh & fast delivery">
                    @error('tagline')<div class="invalid-feedback">{{ $message }}</div>@enderror
                </div>

                <div>
                    <label class="form-label" for="sort_order">Sort</label>
                    <input type="number" id="sort_order" name="sort_order" class="form-control @error('sort_order') is-invalid @enderror" min="0" max="999" value="{{ old('sort_order', 10) }}">
                    @error('sort_order')<div class="invalid-feedback">{{ $message }}</div>@enderror
                </div>


                <div>
                    <label class="form-label" for="header_icon">Icon/Image</label>
                    <input type="file" id="header_icon" name="header_icon" class="form-control @error('header_icon') is-invalid @enderror" accept="image/*">
                    @error('header_icon')<div class="invalid-feedback">{{ $message }}</div>@enderror
                </div>

                <div class="full d-flex flex-wrap gap-4">
                    <div class="form-check form-switch">
                        <input class="form-check-input" type="checkbox" name="header_visible" value="1" id="header_visible" @checked(old('header_visible', '1'))>
                        <label class="form-check-label" for="header_visible">Show in header</label>
                    </div>
                    <div class="form-check form-switch">
                        <input class="form-check-input" type="checkbox" name="is_active" value="1" id="is_active" @checked(old('is_active', '1'))>
                        <label class="form-check-label" for="is_active">Active</label>
                    </div>
                </div>
            </div>

            <div class="d-flex justify-content-end gap-2 mt-4">
                <a href="{{ route('admin.services.index') }}" class="btn btn-outline-secondary">Cancel</a>
                <button type="submit" class="btn btn-primary">
                    <i class="fas fa-save"></i>
                    Save
                </button>
            </div>
        </form>
    </section>
</div>
@endsection