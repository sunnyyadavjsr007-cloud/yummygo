@extends('layouts.admin')

@section('title', 'FAQ Management')
@section('header', 'FAQ Management')

@section('content')
<div class="page-header d-flex justify-content-between align-items-center">
    <div class="ff-hero-kicker">
        <i class="fas fa-circle-question"></i>
        FAQ Management
    </div>
    <a href="{{ route('admin.faqs.create') }}" class="btn btn-primary">
        <i class="fas fa-plus me-2"></i> Add FAQ
    </a>
</div>

<div class="content-card mb-4">
    <form method="GET" action="{{ route('admin.faqs.index') }}" class="row g-3 align-items-end">
        <div class="col-md-6">
            <label class="form-label fw-semibold">Search</label>
            <input type="text" name="search" class="form-control" placeholder="Search question or answer..." value="{{ request('search') }}">
        </div>
        <div class="col-md-3 d-flex gap-2">
            <button type="submit" class="btn btn-primary flex-fill"><i class="fas fa-filter me-2"></i>Filter</button>
            <a href="{{ route('admin.faqs.index') }}" class="btn btn-outline-secondary flex-fill">Reset</a>
        </div>
    </form>
</div>

<div class="table-card">
    <div class="card-header d-flex justify-content-between align-items-center">
        <h5 class="mb-0 fw-bold">FAQs</h5>
        <span class="badge bg-primary rounded-3">{{ $faqs->count() }}</span>
    </div>
    <div class="table-responsive">
        <table class="table table-hover mb-0 align-middle">
            <thead class="bg-light">
                <tr>
                    <th width="60">Order</th>
                    <th>Question</th>
                    <th>Category</th>
                    <th>Status</th>
                    <th class="text-end" width="140">Actions</th>
                </tr>
            </thead>
            <tbody>
                @forelse($faqs as $faq)
                    <tr>
                        <td>{{ $faq->sort_order }}</td>
                        <td class="fw-semibold">{{ $faq->question }}</td>
                        <td>
                            @if($faq->category)
                                <span class="badge bg-secondary rounded-3">{{ $faq->category }}</span>
                            @else
                                <span class="text-muted">&mdash;</span>
                            @endif
                        </td>
                        <td>
                            <form action="{{ route('admin.faqs.toggle-status', $faq->id) }}" method="POST" class="d-inline">
                                @csrf
                                @method('PATCH')
                                <button type="submit" class="btn btn-sm rounded-3 {{ $faq->status === 'active' ? 'btn-success' : 'btn-secondary' }}">
                                    {{ ucfirst($faq->status) }}
                                </button>
                            </form>
                        </td>
                        <td class="text-end">
                            <a href="{{ route('admin.faqs.edit', $faq->id) }}" class="btn btn-sm btn-outline-primary rounded-3" aria-label="Edit {{ $faq->question }}">
                                <i class="fas fa-edit"></i>
                            </a>
                            <form action="{{ route('admin.faqs.destroy', $faq->id) }}" method="POST" class="d-inline">
                                @csrf
                                @method('DELETE')
                                <button type="submit" class="btn btn-sm btn-outline-danger rounded-3" onclick="return confirm('Delete this FAQ?')" aria-label="Delete {{ $faq->question }}">
                                    <i class="fas fa-trash"></i>
                                </button>
                            </form>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="5" class="text-center py-5 text-muted">No FAQs yet. Click "Add FAQ" to create your first one.</td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>
@endsection
