@extends('layouts.admin')

@section('title', 'Add Legal Content')
@section('header', 'Add Legal Content')
@section('subtitle', 'Create HTML content for one legal document.')

@section('content')
<form action="{{ route('admin.settings.privacy.store') }}" method="POST" class="table-card p-4">
    @csrf
    @include('admin.settings.legal._form')
    <div class="d-flex justify-content-end gap-2 mt-4">
        <a href="{{ route('admin.settings.privacy') }}" class="btn btn-light">Cancel</a>
        <button type="submit" class="btn btn-primary">Save Legal Content</button>
    </div>
</form>
@endsection
