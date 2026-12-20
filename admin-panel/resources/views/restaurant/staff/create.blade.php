@extends('layouts.restaurant')

@section('title', 'Add Staff')
@section('header', 'Add Staff')

@section('content')
<div class="page-header justify-content-end">
    <a href="{{ route('restaurant.staff.index') }}" class="btn btn-light rounded-3">
        <i class="fas fa-arrow-left me-2"></i> Back
    </a>
</div>

<div class="content-card">
    <form action="{{ route('restaurant.staff.store') }}" method="POST">
        @csrf
        @include('restaurant.staff.partials.form', ['staff' => null, 'submitLabel' => 'Create Staff Account'])
    </form>
</div>
@endsection
