@extends('layouts.restaurant')

@section('title', 'Staff')
@section('header', 'Staff')

@php
    $credentialFlash = session('staff_credentials');
@endphp

@section('content')
<div class="page-header justify-content-end">
    <div class="d-flex align-items-center gap-2">
        <span class="badge bg-primary bg-opacity-10 text-primary px-3 py-2 rounded-pill">
            {{ $staffMembers->where('is_active', true)->count() }} active of {{ $staffMembers->count() }}
        </span>
        <a href="{{ route('restaurant.staff.create') }}" class="btn btn-primary rounded-3">
            <i class="fas fa-plus me-2"></i> Add Staff
        </a>
    </div>
</div>

@if($credentialFlash)
    <div class="alert alert-warning border-0 rounded-3">
        <div class="fw-bold mb-2">Staff login details</div>
        <div>Email: {{ $credentialFlash['email'] }}</div>
        <div>Phone: {{ $credentialFlash['phone'] }}</div>
        <div>Temporary password: {{ $credentialFlash['temporary_password'] }}</div>
    </div>
@endif

<div class="table-card">
    <div class="card-header">
        <h5 class="mb-0 fw-bold">Store Staff</h5>
    </div>
    <div class="table-responsive">
        <table class="table table-hover mb-0 align-middle">
            <thead class="bg-light">
                <tr>
                    <th>Name</th>
                    <th>Role</th>
                    <th>Access</th>
                    <th>Status</th>
                    <th class="text-end">Actions</th>
                </tr>
            </thead>
            <tbody>
                @forelse($staffMembers as $staff)
                    <tr>
                        <td>
                            <div class="fw-semibold">{{ $staff->name }}</div>
                            <div class="small text-muted">{{ $staff->email }}</div>
                            <div class="small text-muted">{{ $staff->phone }}</div>
                        </td>
                        <td>
                            <div>{{ $staff->role }}</div>
                            <div class="small text-muted">{{ $staff->shift ?: 'No shift set' }}</div>
                        </td>
                        <td>
                            @forelse(($staff->permissions ?? []) as $permission)
                                <span class="badge bg-light text-dark border me-1 mb-1">{{ ucfirst($permission) }}</span>
                            @empty
                                <span class="text-muted">None</span>
                            @endforelse
                        </td>
                        <td>
                            <span class="badge {{ $staff->is_active ? 'bg-success' : 'bg-secondary' }}">
                                {{ $staff->is_active ? 'Active' : 'Inactive' }}
                            </span>
                        </td>
                        <td class="text-end">
                            <a href="{{ route('restaurant.staff.edit', $staff) }}" class="btn btn-sm btn-outline-primary rounded-3">Edit</a>
                            <form action="{{ route('restaurant.staff.toggle', $staff) }}" method="POST" class="d-inline">
                                @csrf
                                <button type="submit" class="btn btn-sm btn-outline-warning rounded-3">
                                    {{ $staff->is_active ? 'Disable' : 'Enable' }}
                                </button>
                            </form>
                            <form action="{{ route('restaurant.staff.destroy', $staff) }}" method="POST" class="d-inline" onsubmit="return confirm('Delete this staff member and login account?')">
                                @csrf
                                @method('DELETE')
                                <button type="submit" class="btn btn-sm btn-outline-danger rounded-3">Delete</button>
                            </form>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="5" class="text-center py-5 text-muted">No staff members found.</td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>
@endsection
