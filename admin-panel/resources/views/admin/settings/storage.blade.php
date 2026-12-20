@extends('layouts.admin')

@section('title', 'Media Storage')
@section('header', 'Media Storage')
@section('subtitle', 'Choose storage provider and media URL settings.')

@section('content')
<div class="table-card">
    <div class="card-header bg-transparent">
        <h5 class="mb-0 fw-bold">Storage Provider</h5>
    </div>
    <div class="p-4">
        <form action="{{ route('admin.settings.update') }}" method="POST">
            @csrf
            <input type="hidden" name="redirect_to" value="admin.settings.storage">

            <div class="mb-3">
                <label class="form-label fw-semibold">Storage Provider</label>
                <select name="media_storage_driver" id="media-storage-driver" class="form-select">
                    <option value="local" @selected(($settings['media_storage_driver'] ?? 'local') === 'local')>Local server storage</option>
                    <option value="s3" @selected(($settings['media_storage_driver'] ?? 'local') === 's3')>Amazon S3 compatible storage</option>
                </select>
                <div class="form-text">Local storage uses the application server. S3 storage uses the credentials below for uploaded media.</div>
            </div>

            <div id="s3-storage-settings" class="row g-3">
                <div class="col-md-6">
                    <label class="form-label fw-semibold">Access Key ID</label>
                    <input name="media_s3_key" class="form-control" value="{{ old('media_s3_key', $settings['media_s3_key'] ?? '') }}">
                </div>
                <div class="col-md-6">
                    <label class="form-label fw-semibold">Secret Access Key</label>
                    <input type="password" name="media_s3_secret" class="form-control" placeholder="Leave blank to keep the saved secret">
                </div>
                <div class="col-md-4">
                    <label class="form-label fw-semibold">AWS Region</label>
                    <input name="media_s3_region" class="form-control" value="{{ old('media_s3_region', $settings['media_s3_region'] ?? '') }}">
                </div>
                <div class="col-md-8">
                    <label class="form-label fw-semibold">Bucket</label>
                    <input name="media_s3_bucket" class="form-control" value="{{ old('media_s3_bucket', $settings['media_s3_bucket'] ?? '') }}">
                </div>
                <div class="col-md-6">
                    <label class="form-label fw-semibold">Public or CDN URL</label>
                    <input type="url" name="media_s3_url" class="form-control" value="{{ old('media_s3_url', $settings['media_s3_url'] ?? '') }}">
                </div>
                <div class="col-md-6">
                    <label class="form-label fw-semibold">Custom Endpoint</label>
                    <input type="url" name="media_s3_endpoint" class="form-control" value="{{ old('media_s3_endpoint', $settings['media_s3_endpoint'] ?? '') }}">
                </div>
                <div class="col-12">
                    <input type="hidden" name="media_s3_path_style" value="0">
                    <div class="form-check">
                        <input type="checkbox" name="media_s3_path_style" value="1" class="form-check-input" id="media-s3-path-style" @checked(old('media_s3_path_style', $settings['media_s3_path_style'] ?? '0') == '1')>
                        <label class="form-check-label" for="media-s3-path-style">Use path-style endpoint</label>
                    </div>
                </div>
            </div>

            <button type="submit" class="btn btn-primary mt-4">Save Media Storage</button>
        </form>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', () => {
    const driver = document.getElementById('media-storage-driver');
    const fields = document.getElementById('s3-storage-settings');
    if (!driver || !fields) return;

    const refresh = () => {
        fields.style.display = driver.value === 's3' ? '' : 'none';
    };

    driver.addEventListener('change', refresh);
    refresh();
});
</script>
@endsection
