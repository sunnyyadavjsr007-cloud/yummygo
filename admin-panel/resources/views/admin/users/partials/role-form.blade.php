@extends('layouts.admin')

@section('title', ($user ? 'Edit ' : 'Add ') . $singular)
@section('header', ($user ? 'Edit ' : 'Add ') . $singular)
@section('subtitle', $subtitle)

@section('content')
<div class="page-header">
    <div class="d-flex justify-content-between align-items-center flex-wrap gap-3">
        <div>
            <h1>{{ $user ? 'Edit '.$singular : 'Add '.$singular }}</h1>
            <p>{{ $subtitle }}</p>
        </div>
        <a href="{{ route($routePrefix . '.index') }}" class="btn btn-light">
            <i class="fas fa-arrow-left me-2"></i> Back
        </a>
    </div>
</div>

<div class="row g-4">
    <div class="col-lg-7">
        <div class="table-card">
            <div class="card-header bg-transparent">
                <h5 class="mb-0 fw-bold">Account Details</h5>
            </div>
            <div class="p-4">
                <form action="{{ $user ? route($routePrefix . '.update', $user) : route($routePrefix . '.store') }}" method="POST">
                    @csrf
                    @if($user)
                        @method('PUT')
                    @endif

                    <div class="mb-3">
                        <label class="form-label fw-semibold">Full Name <span class="text-danger">*</span></label>
                        <input type="text" name="name" class="form-control @error('name') is-invalid @enderror" value="{{ old('name', $user->name ?? '') }}" required>
                        @error('name') <div class="invalid-feedback">{{ $message }}</div> @enderror
                    </div>

                    <div class="mb-3">
                        <label class="form-label fw-semibold">Email <span class="text-danger">*</span></label>
                        <input type="email" name="email" class="form-control @error('email') is-invalid @enderror" value="{{ old('email', $user->email ?? '') }}" required>
                        @error('email') <div class="invalid-feedback">{{ $message }}</div> @enderror
                    </div>

                    <div class="mb-3">
                        <label class="form-label fw-semibold">Phone Number <span class="text-danger">*</span></label>
                        <input type="text" name="phone" class="form-control @error('phone') is-invalid @enderror" value="{{ old('phone', $user->phone ?? '') }}" required>
                        @error('phone') <div class="invalid-feedback">{{ $message }}</div> @enderror
                    </div>

                    <div class="mb-3">
                        <label class="form-label fw-semibold">{{ $user ? 'New Password' : 'Password' }} @unless($user)<span class="text-danger">*</span>@endunless</label>
                        <input type="password" name="password" class="form-control @error('password') is-invalid @enderror" {{ $user ? '' : 'required' }}>
                        @error('password') <div class="invalid-feedback">{{ $message }}</div> @enderror
                    </div>

                    <div class="mb-3">
                        <label class="form-label fw-semibold">Confirm Password @unless($user)<span class="text-danger">*</span>@endunless</label>
                        <input type="password" name="password_confirmation" class="form-control" {{ $user ? '' : 'required' }}>
                    </div>

                    <div class="mt-4 d-flex gap-2">
                        <button type="submit" class="btn btn-primary">
                            <i class="fas fa-save me-2"></i> {{ $user ? 'Update' : 'Create' }} {{ $singular }}
                        </button>
                        <a href="{{ route($routePrefix . '.index') }}" class="btn btn-light">
                            <i class="fas fa-times me-2"></i> Cancel
                        </a>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <div class="col-lg-5">
        <div class="table-card">
            <div class="card-header bg-transparent">
                <h5 class="mb-0 fw-bold">Access</h5>
            </div>
            <div class="p-4">
                <div class="d-flex justify-content-between mb-2">
                    <span class="text-muted">Account Type</span>
                    <span class="fw-semibold">{{ ucfirst(str_replace('_', ' ', $roleName)) }}</span>
                </div>
                @if($user)
                    <div class="d-flex justify-content-between mb-2">
                        <span class="text-muted">User ID</span>
                        <span class="fw-semibold">#{{ $user->id }}</span>
                    </div>
                    <div class="d-flex justify-content-between mb-2">
                        <span class="text-muted">Joined</span>
                        <span class="fw-semibold">{{ $user->created_at->format('d M Y, h:i A') }}</span>
                    </div>
                    <hr>
                    <div class="d-flex justify-content-between">
                        <span class="text-muted">Status</span>
                        <span class="badge {{ $user->is_active ? 'badge-success' : 'badge-danger' }}">{{ $user->is_active ? 'Active' : 'Inactive' }}</span>
                    </div>
                @else
                    <p class="text-muted mb-0">This account will be created with {{ Str::lower(str_replace('_', ' ', $roleName)) }} access.</p>
                @endif
            </div>
        </div>
    </div>
</div>
@endsection