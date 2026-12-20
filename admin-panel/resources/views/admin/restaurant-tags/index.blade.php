@extends('layouts.admin')

@section('title', 'Restaurant Tags')

@section('content')
<div class="container-fluid py-3">
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4">
        <div>
            <h4 class="fw-bold mb-1">Restaurant Tags</h4>
            <p class="text-muted small mb-0">Upload tag images shown in the corner of restaurant cards and restaurant details on Web &amp; App.</p>
        </div>
        <a href="{{ route('admin.restaurant-tags.create') }}" class="btn btn-primary">
            <i class="fas fa-plus me-1"></i> Add Restaurant Tag
        </a>
    </div>

    @if(session('success'))
        <div class="alert alert-success alert-dismissible fade show" role="alert">
            {{ session('success') }}
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    @endif

    <div class="card border-0 shadow-sm">
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead>
                        <tr>
                            <th class="ps-4">Tag Image</th>
                            <th>Name</th>
                            <th>Assigned Restaurants</th>
                            <th>Order</th>
                            <th>Status</th>
                            <th class="text-end pe-4">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($tags as $tag)
                            <tr>
                                <td class="ps-4">
                                    @if($tag->image_url)
                                        <img src="{{ $tag->image_url }}" alt="{{ $tag->name }}"
                                             style="width: 60px; height: 60px; object-fit: contain; background: #f8fafc; border-radius: 12px; padding: 6px; border: 1px solid #e2e8f0;">
                                    @else
                                        <span class="badge bg-light text-muted">No Image</span>
                                    @endif
                                </td>
                                <td class="fw-semibold">{{ $tag->name }}</td>
                                <td>
                                    <span class="badge bg-primary-subtle text-primary">{{ $tag->restaurants_count }}</span>
                                </td>
                                <td>{{ $tag->sort_order }}</td>
                                <td>
                                    @if($tag->is_active)
                                        <span class="badge bg-success-subtle text-success">Active</span>
                                    @else
                                        <span class="badge bg-secondary-subtle text-secondary">Inactive</span>
                                    @endif
                                </td>
                                <td class="text-end pe-4">
                                    <a href="{{ route('admin.restaurant-tags.edit', $tag) }}" class="btn btn-sm btn-outline-primary me-1">
                                        <i class="fas fa-edit"></i> Edit
                                    </a>
                                    <form action="{{ route('admin.restaurant-tags.destroy', $tag) }}" method="POST" class="d-inline"
                                          onsubmit="return confirm('Delete this restaurant tag? It will be unassigned from restaurants.');">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="btn btn-sm btn-outline-danger">
                                            <i class="fas fa-trash"></i> Delete
                                        </button>
                                    </form>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="6" class="text-center py-5 text-muted">
                                    No restaurant tags created yet.
                                    <a href="{{ route('admin.restaurant-tags.create') }}" class="ms-1 fw-semibold">Create your first tag</a>
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
        @if($tags->hasPages())
            <div class="card-footer bg-transparent">
                {{ $tags->links() }}
            </div>
        @endif
    </div>
</div>
@endsection
