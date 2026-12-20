@extends('layouts.restaurant')

@section('title', 'Edit Staff')
@section('header', 'Edit Staff')

@section('content')
<div class="page-header justify-content-end">
    <a href="{{ route('restaurant.staff.index') }}" class="btn btn-light rounded-3">
        <i class="fas fa-arrow-left me-2"></i> Back
    </a>
</div>

<div class="content-card">
    <form action="{{ route('restaurant.staff.update', $staff) }}" method="POST">
        @csrf
        @method('PUT')
        <input type="hidden" name="is_active" value="0">
        @include('restaurant.staff.partials.form', ['staff' => $staff, 'submitLabel' => 'Save Changes'])
    </form>
</div>
@endsection
