@extends('layouts.admin')

@section('title', 'Celebration Types')
@section('header', 'Celebration Types')

@section('content')
<div class="page-header justify-content-end">
    <a href="{{ route('admin.celebration-types.create') }}" class="btn btn-primary rounded-3">
        <i class="fas fa-plus me-2"></i> Add Celebration Type
    </a>
</div>

<div class="table-card">
    <div class="card-header d-flex justify-content-between align-items-center">
        <h5 class="mb-0 fw-bold">Celebration Types</h5>
        <span class="badge bg-primary rounded-3">{{ $celebrationTypes->count() }}</span>
    </div>
    <div class="table-responsive">
        <table class="table table-hover mb-0 align-middle">
            <thead class="bg-light">
                <tr>
                    <th>Order</th>
                    <th>Icon</th>
                    <th>Name</th>
                    <th>Status</th>
                    <th class="text-end" width="140">Actions</th>
                </tr>
            </thead>
            <tbody>
                @forelse($celebrationTypes as $type)
                    <tr>
                        <td>{{ $type->display_order }}</td>
                        <td><i class="fas {{ $type->icon ?: 'fa-gift' }} fa-lg text-primary"></i></td>
                        <td class="fw-semibold">{{ $type->name }}</td>
                        <td>
                            <form action="{{ route('admin.celebration-types.update', $type->id) }}" method="POST" class="d-inline">
                                @csrf
                                @method('PUT')
                                <input type="hidden" name="name" value="{{ $type->name }}">
                                <input type="hidden" name="icon" value="{{ $type->icon }}">
                                <input type="hidden" name="display_order" value="{{ $type->display_order }}">
                                <input type="hidden" name="is_active" value="{{ $type->is_active ? 0 : 1 }}">
                                <button type="submit" class="btn btn-sm rounded-3 {{ $type->is_active ? 'btn-success' : 'btn-secondary' }}">
                                    {{ $type->is_active ? 'Active' : 'Inactive' }}
                                </button>
                            </form>
                        </td>
                        <td class="text-end">
                            <a href="{{ route('admin.celebration-types.edit', $type->id) }}" class="btn btn-sm btn-outline-primary rounded-3" aria-label="Edit {{ $type->name }}">
                                <i class="fas fa-edit"></i>
                            </a>
                            <form action="{{ route('admin.celebration-types.destroy', $type->id) }}" method="POST" class="d-inline">
                                @csrf
                                @method('DELETE')
                                <button type="submit" class="btn btn-sm btn-outline-danger rounded-3" onclick="return confirm('Delete this celebration type?')" aria-label="Delete {{ $type->name }}">
                                    <i class="fas fa-trash"></i>
                                </button>
                            </form>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="5" class="text-center py-5 text-muted">No celebration types found.</td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>
@endsection
