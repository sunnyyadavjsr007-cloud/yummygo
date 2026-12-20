@extends('layouts.admin')

@section('title', 'Home Promos')
@section('header', 'Home Promos')

@section('content')
<div class="d-flex gap-2 mb-3 flex-wrap align-items-center">
    @foreach(($services ?? collect()) as $service)
        <a class="btn {{ ($serviceType ?? 'grocery') === $service->slug ? 'btn-primary' : 'btn-outline-secondary' }}" href="{{ route('admin.home-promos.index', ['service_type' => $service->slug]) }}" style="{{ ($serviceType ?? 'grocery') === $service->slug ? 'background:'.($service->header_color ?: '#0D7FDB').';border-color:'.($service->header_color ?: '#0D7FDB') : '' }}">
            {{ $service->name }} Promos
        </a>
    @endforeach
    <a class="btn btn-dark ms-auto" href="{{ route('admin.home-promos.create', ['service_type' => $serviceType ?? 'grocery']) }}">
        <i class="fas fa-plus me-2"></i>Create Promo
    </a>
</div>

<div class="page-header">
    <div class="d-flex justify-content-end align-items-center flex-wrap gap-3">
        <a href="{{ route('admin.home-sections.index', ['service_type' => $serviceType ?? 'grocery']) }}" class="btn btn-outline-secondary">
            Home Sections
        </a>
    </div>
</div>

<div class="table-card">
    <div class="card-header bg-transparent d-flex justify-content-between align-items-center flex-wrap gap-2">
        <div>
            <h5 class="mb-1 fw-bold">Promo Tiles</h5>
            <p class="text-muted small mb-0">Attach these to a Home Promo section from Home Section Management.</p>
        </div>
    </div>
    <div class="table-responsive">
        <table class="table align-middle mb-0">
            <thead>
                <tr>
                    <th>Promo</th>
                    <th>Mappings</th>
                    <th>Order</th>
                    <th>Status</th>
                    <th class="text-end">Actions</th>
                </tr>
            </thead>
            <tbody>
                @forelse($promos as $promo)
                    <tr>
                        <td>
                            <div class="d-flex align-items-center gap-3">
                                <div class="rounded-3 border bg-light overflow-hidden" style="width: 96px; height: 54px;">
                                    @if($promo->promo_image_url)
                                        <img src="{{ $promo->promo_image_url }}" alt="{{ $promo->name }}" class="w-100 h-100" style="object-fit: cover;">
                                    @endif
                                </div>
                                <div>
                                    <div class="fw-bold">{{ $promo->name }}</div>
                                    <div class="text-muted small">{{ ucfirst($promo->service_type) }}</div>
                                </div>
                            </div>
                        </td>
                        <td>
                            <span class="badge text-bg-light">{{ count($promo->category_ids ?? []) }} categories</span>
                            <span class="badge text-bg-light">{{ count($promo->menu_item_ids ?? []) }} items</span>
                        </td>
                        <td>{{ $promo->display_order }}</td>
                        <td>
                            <span class="badge {{ $promo->is_active ? 'text-bg-success' : 'text-bg-secondary' }}">{{ $promo->is_active ? 'Active' : 'Hidden' }}</span>
                        </td>
                        <td class="text-end">
                            <div class="d-flex gap-2 justify-content-end">
                                <form method="POST" action="{{ route('admin.home-promos.toggle', $promo) }}">
                                    @csrf
                                    <button class="btn btn-outline-secondary btn-sm" type="submit">{{ $promo->is_active ? 'Hide' : 'Show' }}</button>
                                </form>
                                <a href="{{ route('admin.home-promos.edit', $promo) }}" class="btn btn-outline-primary btn-sm">Edit</a>
                                <form method="POST" action="{{ route('admin.home-promos.destroy', $promo) }}" onsubmit="return confirm('Delete this promo?');">
                                    @csrf
                                    @method('DELETE')
                                    <button class="btn btn-outline-danger btn-sm" type="submit">Delete</button>
                                </form>
                            </div>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="5" class="text-center text-muted py-5">No home promos created yet.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    <div class="p-3">{{ $promos->links() }}</div>
</div>
@endsection