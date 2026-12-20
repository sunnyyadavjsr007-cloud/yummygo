@extends('layouts.admin')

@section('title', 'Service Brands')

@section('content')
<div class="page-header">
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-3 w-100">
        <div class="ff-hero-kicker">
            <i class="fas fa-tags"></i>
            Brand Registry
        </div>
        <a href="{{ route('admin.brands.create', ['service_type' => $serviceType]) }}" class="btn btn-primary">
            <i class="fas fa-plus me-2"></i> Add Brand
        </a>
    </div>
</div>

<div class="table-card mb-3">
    <div class="p-3 d-flex flex-wrap gap-2 align-items-center">
        @foreach(($services ?? collect()) as $service)
            <a href="{{ route('admin.brands.index', ['service_type' => $service->slug]) }}"
               class="btn {{ $serviceType === $service->slug ? 'btn-primary' : 'btn-outline-secondary' }} rounded-3"
               style="{{ $serviceType === $service->slug ? 'background:'.($service->header_color ?: '#0D7FDB').';border-color:'.($service->header_color ?: '#0D7FDB') : '' }}">
                {{ $service->name }}
            </a>
        @endforeach
    </div>
</div>

<div class="table-card">
    <div class="table-responsive">
        <table class="table align-middle mb-0">
            <thead>
                <tr>
                    <th>Brand</th>
                    <th>Service</th>
                    <th>Sort</th>
                    <th>Status</th>
                    <th class="text-end">Actions</th>
                </tr>
            </thead>
            <tbody>
                @forelse($brands as $brand)
                    <tr>
                        <td>
                            <div class="d-flex align-items-center gap-3">
                                <div class="rounded-3 bg-light d-flex align-items-center justify-content-center" style="width: 56px; height: 56px; overflow: hidden;">
                                    @if($brand->image_url)
                                        <img src="{{ $brand->image_url }}" alt="{{ $brand->name }}" style="width: 100%; height: 100%; object-fit: contain;">
                                    @else
                                        <i class="fas fa-tags text-muted"></i>
                                    @endif
                                </div>
                                <div>
                                    <div class="fw-bold">{{ $brand->name }}</div>
                                    <div class="text-muted small">{{ $brand->slug }}</div>
                                </div>
                            </div>
                        </td>
                        <td>{{ ($services ?? collect())->firstWhere('slug', $brand->service_type)?->name ?: ucfirst($brand->service_type) }}</td>
                        <td>{{ $brand->display_order }}</td>
                        <td>
                            <span class="badge {{ $brand->is_active ? 'bg-success' : 'bg-secondary' }}">
                                {{ $brand->is_active ? 'Active' : 'Inactive' }}
                            </span>
                        </td>
                        <td class="text-end">
                            <a href="{{ route('admin.brands.edit', $brand) }}" class="btn btn-sm btn-outline-primary rounded-3">Edit</a>
                            <form action="{{ route('admin.brands.destroy', $brand) }}" method="POST" class="d-inline" onsubmit="return confirm('Delete this brand?')">
                                @csrf
                                @method('DELETE')
                                <button class="btn btn-sm btn-outline-danger rounded-3">Delete</button>
                            </form>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="5" class="text-center text-muted py-5">No brands found for this service.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    <div class="p-3">{{ $brands->links() }}</div>
</div>
@endsection