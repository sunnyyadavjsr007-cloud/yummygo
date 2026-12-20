@extends('layouts.admin')

@section('title', 'Edit Branch')
@section('subtitle', $branch->name . ' commission, territory ownership, finance, and compliance details.')

@section('content')
<div class="card">
    <div class="card-body">
        <form action="{{ route('admin.branches.update', $branch) }}" method="POST" enctype="multipart/form-data">
            @include('admin.branches._form', ['branch' => $branch])
        </form>
    </div>
</div>
@endsection
