@extends('layouts.admin')

@section('title', 'System Updates')
@section('header', 'System Updates')

@section('content')
<div class="content-card mb-4">
    <div class="d-flex align-items-center justify-content-between">
        <div>
            <div class="text-muted small text-uppercase fw-semibold">Current Version</div>
            <div class="fs-3 fw-bold">v{{ $currentVersion }}</div>
        </div>
        <i class="fas fa-code-branch fa-2x text-muted"></i>
    </div>
</div>

<div class="content-card mb-4">
    <h5 class="fw-bold mb-3">Upload Update Package</h5>
    <p class="text-muted">
        Upload the <code>.zip</code> update package provided by Hyperdash. If it contains
        migration files under <code>database/migrations/</code>, they'll be installed and run automatically.
        Only upload packages from a source you trust — updates can modify your database.
    </p>

    @if (session('error'))
        <div class="alert alert-danger rounded-3">{{ session('error') }}</div>
    @endif

    <form action="{{ route('admin.system-updates.store') }}" method="POST" enctype="multipart/form-data" class="row g-3">
        @csrf
        <div class="col-md-3">
            <label class="form-label fw-semibold">New Version <span class="text-danger">*</span></label>
            <input type="text" name="version" class="form-control @error('version') is-invalid @enderror" placeholder="e.g. 1.1.0" value="{{ old('version') }}" required>
            @error('version')<div class="invalid-feedback">{{ $message }}</div>@enderror
        </div>
        <div class="col-md-5">
            <label class="form-label fw-semibold">Release Notes</label>
            <input type="text" name="notes" class="form-control" placeholder="What's in this update?" value="{{ old('notes') }}">
        </div>
        <div class="col-md-4">
            <label class="form-label fw-semibold">Update Package (.zip) <span class="text-danger">*</span></label>
            <input type="file" name="package" accept=".zip" class="form-control @error('package') is-invalid @enderror" required>
            @error('package')<div class="invalid-feedback">{{ $message }}</div>@enderror
        </div>
        <div class="col-12">
            <button type="submit" class="btn btn-primary rounded-3">
                <i class="fas fa-cloud-arrow-up me-2"></i> Upload &amp; Apply Update
            </button>
        </div>
    </form>
</div>

<div class="table-card">
    <div class="card-header d-flex justify-content-between align-items-center">
        <h5 class="mb-0 fw-bold">Update History</h5>
        <span class="badge bg-primary rounded-3">{{ $updates->count() }}</span>
    </div>
    <div class="table-responsive">
        <table class="table table-hover mb-0 align-middle">
            <thead class="bg-light">
                <tr>
                    <th>Version</th>
                    <th>Notes</th>
                    <th>Package</th>
                    <th>Migrations Run</th>
                    <th>Status</th>
                    <th>Applied At</th>
                </tr>
            </thead>
            <tbody>
                @forelse($updates as $update)
                    <tr>
                        <td class="fw-semibold">v{{ $update->version }}</td>
                        <td>{{ $update->notes ?: '—' }}</td>
                        <td>{{ $update->filename ?: '—' }}</td>
                        <td>{{ $update->migrations_run }}</td>
                        <td>
                            <span class="badge rounded-3 {{ $update->status === 'applied' ? 'bg-success' : 'bg-danger' }}">
                                {{ ucfirst($update->status) }}
                            </span>
                            @if($update->status === 'failed' && $update->error_message)
                                <div class="text-danger small mt-1">{{ $update->error_message }}</div>
                            @endif
                        </td>
                        <td>{{ $update->applied_at?->format('d M Y, H:i') ?? $update->created_at->format('d M Y, H:i') }}</td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="6" class="text-center py-5 text-muted">No updates have been applied yet.</td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>
@endsection
