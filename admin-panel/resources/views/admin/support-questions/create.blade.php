@extends('layouts.admin')

@section('title', ($question ? 'Edit' : 'Create').' Parcel Help Question')

@section('content')
@php($editing = filled($question['id'] ?? null))
<div class="page-header">
    <div class="d-flex justify-content-end align-items-center flex-wrap gap-3">
        <a href="{{ route('admin.support-questions.index') }}" class="btn btn-outline-secondary rounded-3">Back</a>
    </div>
</div>

@if($errors->any())
    <div class="alert alert-danger">{{ $errors->first() }}</div>
@endif

<form method="POST" action="{{ $editing ? route('admin.support-questions.update', $question['id']) : route('admin.support-questions.store') }}" class="card border-0 shadow-sm">
    @csrf
    @if($editing)
        @method('PUT')
    @endif
    <div class="card-body">
        <div class="mb-3">
            <label class="form-label">Title</label>
            <input name="title" class="form-control" value="{{ old('title', $question['title'] ?? '') }}" required>
        </div>
        <div class="mb-3">
            <label class="form-label">Category</label>
            <input name="category" class="form-control" value="{{ old('category', $question['category'] ?? 'parcel') }}">
        </div>
        <div class="mb-3">
            <label class="form-label">Answer</label>
            <textarea name="answer" class="form-control" rows="8" required>{{ old('answer', $question['answer'] ?? '') }}</textarea>
        </div>
        <label class="form-check mb-3">
            <input type="checkbox" class="form-check-input" name="is_active" value="1" @checked(old('is_active', $question['is_active'] ?? true))>
            <span class="form-check-label">Active</span>
        </label>
        <button class="btn btn-primary rounded-3">{{ $editing ? 'Update' : 'Create' }}</button>
    </div>
</form>
@endsection
