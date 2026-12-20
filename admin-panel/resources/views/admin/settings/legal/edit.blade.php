@extends('layouts.admin')

@section('title', 'Edit '.$document['title'])
@section('header', 'Edit '.$document['title'])
@section('subtitle', 'Update HTML content and preview it before saving.')

@section('content')
<form action="{{ route('admin.settings.privacy.update', $document['slug']) }}" method="POST" class="table-card p-4">
    @csrf
    @method('PUT')
    @include('admin.settings.legal._form')
    <div class="d-flex justify-content-end gap-2 mt-4">
        <a href="{{ route('admin.settings.privacy.show', $document['slug']) }}" class="btn btn-light">Cancel</a>
        <button type="submit" class="btn btn-primary">Update Legal Content</button>
    </div>
</form>
@endsection
