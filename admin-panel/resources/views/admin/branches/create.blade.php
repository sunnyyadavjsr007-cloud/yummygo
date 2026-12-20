@extends('layouts.admin')

@section('title', 'Create Branch')

@section('content')
<div class="card">
    <div class="card-body">
        <form action="{{ route('admin.branches.store') }}" method="POST" enctype="multipart/form-data">
            @include('admin.branches._form')
        </form>
    </div>
</div>
@endsection
