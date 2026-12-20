@extends('layouts.admin')

@section('title', 'Offline Reasons')
@section('header', 'Offline Reasons')

@section('content')
<div class="page-header d-flex justify-content-end align-items-center">
    <a href="{{ route('admin.offline-reasons.create') }}" class="btn btn-primary rounded-3">
        <i class="fas fa-plus me-2"></i> Add Offline Reason
    </a>
</div>

<div class="table-card">
    <div class="card-header d-flex justify-content-between align-items-center">
        <h5 class="mb-0 fw-bold">Offline Reasons</h5>
        <span class="badge bg-primary rounded-3">{{ $reasons->count() }}</span>
    </div>
    <div class="table-responsive">
        <table class="table table-hover mb-0 align-middle">
            <thead class="bg-light">
                <tr>
                    <th>ID</th>
                    <th>Reason</th>
                    <th>Sub Reasons</th>
                    <th>Status</th>
                    <th class="text-end" width="140">Actions</th>
                </tr>
            </thead>
            <tbody>
                @forelse($reasons as $reason)
                    <tr>
                        <td>#{{ $reason->id }}</td>
                        <td class="fw-semibold">{{ $reason->reason }}</td>
                        <td>
                            @forelse($reason->sub_reasons ?? [] as $sub)
                                <span class="badge bg-secondary me-1 mb-1 rounded-3">{{ $sub }}</span>
                            @empty
                                <span class="text-muted">None</span>
                            @endforelse
                        </td>
                        <td>
                            <form action="{{ route('admin.offline-reasons.update', $reason->id) }}" method="POST" class="d-inline">
                                @csrf
                                @method('PUT')
                                <input type="hidden" name="reason" value="{{ $reason->reason }}">
                                @foreach($reason->sub_reasons ?? [] as $sub)
                                    <input type="hidden" name="sub_reasons[]" value="{{ $sub }}">
                                @endforeach
                                <input type="hidden" name="is_active" value="{{ $reason->is_active ? 0 : 1 }}">
                                <button type="submit" class="btn btn-sm rounded-3 {{ $reason->is_active ? 'btn-success' : 'btn-secondary' }}">
                                    {{ $reason->is_active ? 'Active' : 'Inactive' }}
                                </button>
                            </form>
                        </td>
                        <td class="text-end">
                            <a href="{{ route('admin.offline-reasons.edit', $reason->id) }}" class="btn btn-sm btn-outline-primary rounded-3" aria-label="Edit {{ $reason->reason }}">
                                <i class="fas fa-edit"></i>
                            </a>
                            <form action="{{ route('admin.offline-reasons.destroy', $reason->id) }}" method="POST" class="d-inline">
                                @csrf
                                @method('DELETE')
                                <button type="submit" class="btn btn-sm btn-outline-danger rounded-3" onclick="return confirm('Delete this offline reason?')" aria-label="Delete {{ $reason->reason }}">
                                    <i class="fas fa-trash"></i>
                                </button>
                            </form>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="5" class="text-center py-5 text-muted">No offline reasons found.</td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>
@endsection
