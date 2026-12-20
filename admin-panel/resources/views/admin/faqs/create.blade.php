@extends('layouts.admin')

@section('title', $faq ? 'Edit FAQ' : 'Add FAQ')
@section('header', $faq ? 'Edit FAQ' : 'Add FAQ')

@section('content')
<div class="page-header justify-content-end">
    <a href="{{ route('admin.faqs.index') }}" class="btn btn-light rounded-3">
        <i class="fas fa-arrow-left me-2"></i> Back
    </a>
</div>

<div class="content-card">
    <form action="{{ $faq ? route('admin.faqs.update', $faq->id) : route('admin.faqs.store') }}" method="POST" class="row g-4">
        @csrf
        @if($faq)
            @method('PUT')
        @endif

        <div class="col-12">
            <label class="form-label fw-semibold">Question <span class="text-danger">*</span></label>
            <input type="text" name="question" class="form-control @error('question') is-invalid @enderror" value="{{ old('question', $faq->question ?? '') }}" required>
            @error('question')<div class="invalid-feedback">{{ $message }}</div>@enderror
        </div>

        <div class="col-12">
            <label class="form-label fw-semibold">Answer <span class="text-danger">*</span></label>
            <textarea name="answer" rows="5" class="form-control @error('answer') is-invalid @enderror" required>{{ old('answer', $faq->answer ?? '') }}</textarea>
            @error('answer')<div class="invalid-feedback">{{ $message }}</div>@enderror
        </div>

        <div class="col-md-4">
            <label class="form-label fw-semibold">Category</label>
            <select name="category" class="form-select">
                <option value="">None</option>
                @foreach(['Ordering', 'Payments', 'Delivery', 'Account', 'Refunds & Cancellations'] as $option)
                    <option value="{{ $option }}" {{ old('category', $faq->category ?? '') === $option ? 'selected' : '' }}>{{ $option }}</option>
                @endforeach
            </select>
        </div>

        <div class="col-md-4">
            <label class="form-label fw-semibold">Display Order</label>
            <input type="number" name="sort_order" min="0" class="form-control" value="{{ old('sort_order', $faq->sort_order ?? 0) }}">
        </div>

        <div class="col-md-4">
            <label class="form-label fw-semibold">Status</label>
            <select name="status" class="form-select">
                <option value="active" {{ old('status', $faq->status ?? 'active') === 'active' ? 'selected' : '' }}>Active</option>
                <option value="inactive" {{ old('status', $faq->status ?? 'active') === 'inactive' ? 'selected' : '' }}>Inactive</option>
            </select>
        </div>

        <div class="col-12 d-flex justify-content-end gap-2">
            <a href="{{ route('admin.faqs.index') }}" class="btn btn-light rounded-3">Cancel</a>
            <button type="submit" class="btn btn-primary rounded-3">
                <i class="fas fa-save me-2"></i> {{ $faq ? 'Save Changes' : 'Create' }}
            </button>
        </div>
    </form>
</div>
@endsection
