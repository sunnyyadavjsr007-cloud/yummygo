@extends('layouts.admin')

@section('title', $title)
@section('header', $title)
@section('subtitle', $subtitle)

@section('content')
<div class="page-header">
    <div class="d-flex justify-content-between align-items-center flex-wrap gap-3">
        <div>
            <h1>{{ $title }}</h1>
            <p>{{ $subtitle }}</p>
        </div>
        <div class="d-flex align-items-center gap-2">
            <a href="{{ route('admin.users.export', array_merge(request()->only(['search', 'status']), ['role' => $roleName])) }}" class="btn btn-outline-success">
                <i class="fas fa-file-export me-2"></i> Export
            </a>
            <a href="{{ route($routePrefix . '.create') }}" class="btn btn-primary">
                <i class="fas fa-plus me-2"></i> Add {{ $singular }}
            </a>
        </div>
    </div>
</div>

<div class="table-card mb-4">
    <div class="card-header bg-transparent">
        <form method="GET" action="{{ route($routePrefix . '.index') }}" class="row g-3 align-items-end">
            <div class="col-md-6">
                <label class="form-label fw-semibold">Search</label>
                <input type="text" name="search" class="form-control" placeholder="Name, email or phone" value="{{ request('search') }}">
            </div>
            <div class="col-md-4">
                <label class="form-label fw-semibold">Status</label>
                <select name="status" class="form-select">
                    <option value="">All Status</option>
                    <option value="active" {{ request('status') === 'active' ? 'selected' : '' }}>Active</option>
                    <option value="inactive" {{ request('status') === 'inactive' ? 'selected' : '' }}>Inactive</option>
                </select>
            </div>
            <div class="col-md-2">
                <button type="submit" class="btn btn-primary w-100">
                    <i class="fas fa-filter me-2"></i> Filter
                </button>
            </div>
        </form>
    </div>
</div>

<div class="table-card">
    <div class="table-responsive">
        <table class="table table-hover mb-0">
            <thead class="bg-light">
                <tr>
                    <th>ID</th>
                    <th>{{ $singular }}</th>
                    <th>Email</th>
                    <th>Phone</th>
                    <th>Status</th>
                    <th>Joined</th>
                    <th class="text-end">Actions</th>
                </tr>
            </thead>
            <tbody>
                @forelse($users as $user)
                    <tr>
                        <td>#{{ $user->id }}</td>
                        <td>
                            <div class="d-flex align-items-center gap-3">
                                <div class="rounded-circle bg-primary bg-opacity-10 d-flex align-items-center justify-content-center" style="width: 42px; height: 42px;">
                                    <span class="fw-bold text-primary">{{ Str::upper(Str::substr($user->name, 0, 1)) }}</span>
                                </div>
                                <div>
                                    <div class="fw-semibold">{{ $user->name }}</div>
                                    <span class="badge badge-info">{{ ucfirst(str_replace('_', ' ', $roleName)) }}</span>
                                </div>
                            </div>
                        </td>
                        <td>{{ $user->email }}</td>
                        <td>{{ $user->phone }}</td>
                        <td>
                            <div class="form-check form-switch">
                                <input class="form-check-input" type="checkbox"
                                       data-id="{{ $user->id }}"
                                       onchange="toggleUserStatus(this)"
                                       {{ $user->is_active ? 'checked' : '' }}>
                            </div>
                        </td>
                        <td>{{ $user->created_at->format('d M Y') }}</td>
                        <td class="text-end">
                            <div class="btn-group" role="group">
                                <a href="{{ route($routePrefix . '.edit', $user) }}" class="btn btn-sm btn-outline-primary">
                                    <i class="fas fa-edit"></i>
                                </a>
                                <form action="{{ route('admin.users.destroy', $user) }}" method="POST" id="delete{{ $singular }}{{ $user->id }}" style="display:inline;">
                                    @csrf
                                    @method('DELETE')
                                    <button type="button" class="btn btn-sm btn-outline-danger" onclick="confirmDelete('delete{{ $singular }}{{ $user->id }}', 'Delete this account from the database? This cannot be undone.')">
                                        <i class="fas fa-trash"></i>
                                    </button>
                                </form>
                            </div>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="7" class="text-center py-4 text-muted">No {{ Str::lower($title) }} found</td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>
    <div class="card-footer bg-transparent">
        {{ $users->withQueryString()->links() }}
    </div>
</div>

<script>
    function toggleUserStatus(checkbox) {
        const userId = checkbox.dataset.id;
        const isActive = checkbox.checked;

        fetch(`/admin/users/${userId}/toggle-status`, {
            method: 'POST',
            headers: {
                'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content,
                'Content-Type': 'application/json',
            },
            body: JSON.stringify({ is_active: isActive })
        })
        .then(response => response.json())
        .then(data => {
            if (!data.success) {
                checkbox.checked = !isActive;
                showToastMessage(data.message || 'Failed to update status', 'error');
            } else {
                showToastMessage(`Account status updated to ${data.is_active ? 'Active' : 'Inactive'}`, 'success');
            }
        })
        .catch(() => {
            checkbox.checked = !isActive;
            showToastMessage('Error updating status', 'error');
        });
    }
</script>
@endsection