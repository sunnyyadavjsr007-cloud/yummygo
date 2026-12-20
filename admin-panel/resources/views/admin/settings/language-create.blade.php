@extends('layouts.admin')

@section('title', 'Add Language')
@section('header', 'Add Language')
@section('subtitle', 'Upload a translated JSON file for one locale.')

@section('content')
<form method="POST" action="{{ route('admin.languages.upload') }}" enctype="multipart/form-data" class="table-card p-4">
    @csrf
    <input type="hidden" name="redirect_to" value="admin.settings.language">
    <div class="row g-3">
        <div class="col-md-3">
            <label class="form-label fw-bold">Locale</label>
            <input type="text" name="locale" class="form-control" value="{{ old('locale') }}" required>
        </div>
        <div class="col-md-3">
            <label class="form-label fw-bold">Name</label>
            <input type="text" name="name" class="form-control" value="{{ old('name') }}" required>
        </div>
        <div class="col-md-3">
            <label class="form-label fw-bold">Native Name</label>
            <input type="text" name="native" class="form-control" value="{{ old('native') }}">
        </div>
        <div class="col-md-3">
            <label class="form-label fw-bold">Flag Code</label>
            <input type="text" name="flag" class="form-control" value="{{ old('flag') }}">
        </div>
        <div class="col-12">
            <label class="form-label fw-bold">JSON File</label>
            <input type="file" name="file" class="form-control" accept="application/json" required>
        </div>
    </div>

    <div class="form-check mt-3">
        <input type="checkbox" name="rtl" value="1" id="uploadRtl" class="form-check-input" @checked(old('rtl'))>
        <label for="uploadRtl" class="form-check-label">Right-to-left layout</label>
    </div>

    <div class="d-flex justify-content-end gap-2 mt-4">
        <a href="{{ route('admin.settings.language') }}" class="btn btn-light">Cancel</a>
        <button type="submit" class="btn btn-primary">
            <i class="bi bi-upload me-1"></i>Upload Language
        </button>
    </div>
</form>
@endsection