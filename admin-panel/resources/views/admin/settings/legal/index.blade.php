@extends('layouts.admin')

@section('title', 'Privacy and Legal')
@section('header', 'Privacy and Legal')
@section('subtitle', 'Manage each legal document separately.')

@section('content')
<div class="d-flex justify-content-end mb-3">
    <a href="{{ route('admin.settings.privacy.create') }}" class="btn btn-primary">
        <i class="fas fa-plus me-2"></i>Add Legal Content
    </a>
</div>

<div class="table-card">
    <div class="card-header bg-transparent d-flex justify-content-between align-items-center flex-wrap gap-2">
        <h5 class="mb-0 fw-bold">Legal Documents</h5>
        <span class="text-muted small">{{ $documents->where('has_content', true)->count() }} of {{ $documents->count() }} completed</span>
    </div>
    <div class="table-responsive">
        <table class="table align-middle mb-0">
            <thead>
                <tr>
                    <th>Document</th>
                    <th>Status</th>
                    <th>Description</th>
                    <th class="text-end">Action</th>
                </tr>
            </thead>
            <tbody>
                @foreach($documents as $document)
                    <tr>
                        <td>
                            <div class="fw-bold">{{ $document['title'] }}</div>
                            <small class="text-muted">{{ $document['key'] }}</small>
                        </td>
                        <td>
                            @if($document['has_content'])
                                <span class="badge bg-success">Published</span>
                            @else
                                <span class="badge bg-secondary">Empty</span>
                            @endif
                        </td>
                        <td class="text-muted">{{ $document['description'] }}</td>
                        <td class="text-end">
                            <div class="btn-group btn-group-sm">
                                <a href="{{ route('admin.settings.privacy.show', $document['slug']) }}" class="btn btn-outline-secondary">View</a>
                                <a href="{{ route('admin.settings.privacy.edit', $document['slug']) }}" class="btn btn-outline-primary">Edit</a>
                                @if($document['has_content'])
                                    <form action="{{ route('admin.settings.privacy.destroy', $document['slug']) }}" method="POST" onsubmit="return confirm('Delete this legal content?');">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="btn btn-outline-danger rounded-start-0">Delete</button>
                                    </form>
                                @endif
                            </div>
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
</div>
@endsection
