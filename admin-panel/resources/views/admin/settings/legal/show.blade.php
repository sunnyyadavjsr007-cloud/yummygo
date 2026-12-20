@extends('layouts.admin')

@section('title', $document['title'])
@section('header', $document['title'])
@section('subtitle', $document['description'])

@section('content')
<div class="d-flex justify-content-end gap-2 mb-3">
    <a href="{{ route('admin.settings.privacy') }}" class="btn btn-outline-secondary">Legal Documents</a>
    <a href="{{ route('admin.settings.privacy.edit', $document['slug']) }}" class="btn btn-primary">Edit</a>
    @if($document['has_content'])
        <form action="{{ route('admin.settings.privacy.destroy', $document['slug']) }}" method="POST" onsubmit="return confirm('Delete this legal content?');">
            @csrf
            @method('DELETE')
            <button type="submit" class="btn btn-outline-danger">Delete</button>
        </form>
    @endif
</div>

<div class="table-card">
    <div class="card-header bg-transparent">
        <h5 class="mb-0 fw-bold">Preview</h5>
    </div>
    <div class="p-4 legal-preview">
        @if($document['has_content'])
            {!! $document['content'] !!}
        @else
            <p class="text-muted mb-0">No content has been saved for this document.</p>
        @endif
    </div>
</div>
@endsection
