@extends('layouts.admin')

@section('title', 'Edit Driver')
@section('subtitle', 'Update ' . $driver->name . ' inside ' . $branch->name . ' delivery territory.')

@section('content')
<div class="page-header d-flex justify-content-end align-items-center flex-wrap gap-3">
    <a href="{{ route('branch.drivers') }}" class="btn btn-light">
        <i class="fas fa-arrow-left me-2"></i> Back
    </a>
</div>

<div class="card">
    <div class="card-header"><h5 class="mb-0">Driver Details</h5></div>
    <div class="card-body">
        <form action="{{ route('branch.drivers.update', $driver) }}" method="POST">
            @csrf
            @method('PUT')
            @include('branch._driver_form', ['driver' => $driver])
            <div class="mt-4 d-flex gap-2">
                <button class="btn btn-primary"><i class="fas fa-save me-2"></i> Update Driver</button>
                <a href="{{ route('branch.drivers') }}" class="btn btn-light">Cancel</a>
            </div>
        </form>
    </div>
</div>
@endsection
