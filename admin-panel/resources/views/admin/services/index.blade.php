@extends('layouts.admin')

@section('title', 'Services')
@section('header', 'Services')
@section('subtitle', number_format($services->count()) . ' total')

@section('styles')
<style>
    .service-page {
        display: grid;
        gap: 18px;
    }

    .service-head {
        display: flex;
        align-items: flex-start;
        justify-content: flex-end;
        gap: 16px;
    }

    .service-head h1 {
        margin: 0;
        color: #0f172a;
        font-size: 28px;
        font-weight: 800;
        letter-spacing: 0;
    }

    .service-head small {
        display: block;
        margin-top: 5px;
        color: #64748b;
        font-weight: 500;
    }

    .service-icon-cell {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        width: 38px;
        height: 38px;
        border-radius: 6px;
        border: 1px solid var(--service-border, #dbe3ed);
        background: var(--service-bg, #f8fafc);
        color: var(--service-color, #334155);
        overflow: hidden;
    }

    .service-icon-cell img {
        width: 100%;
        height: 100%;
        object-fit: contain;
        padding: 6px;
    }

    .service-row-title {
        color: #0f172a;
        font-weight: 800;
    }

    .service-row-sub {
        margin-top: 2px;
        color: #64748b;
        font-size: 12px;
    }

    @media (max-width: 768px) {
        .service-head {
            flex-direction: column;
        }
    }
</style>
@endsection

@section('content')
@php $defaultService = (string) \App\Models\AppSetting::getValue('default_service', 'food'); @endphp
<div class="service-page">
    <div class="service-head">
        <div class="text-muted small">Four fixed services. Toggle a service to show or hide it in the customer app, its APIs and its admin panel.</div>
    </div>

    @if(session('success'))
        <div class="alert alert-success alert-dismissible fade show" role="alert">
            {{ session('success') }}
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    @endif

    @if($errors->any())
        <div class="alert alert-danger">
            <ul class="mb-0">
                @foreach($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <section class="card">
        <div class="card-header d-flex align-items-center justify-content-between gap-3">
            <h5 class="mb-0">Service List</h5>
        </div>
        <div class="table-responsive">
            <table class="table align-middle mb-0">
                <thead>
                    <tr>
                        <th>Icon</th>
                        <th>Name</th>
                        <th>Slug</th>
                        <th>Header Label</th>
                        <th>Sort</th>
                        <th>Default screen</th>
                        <th>Header</th>
                        <th>Status (click to toggle)</th><th>Admin Panel</th>
                        <th class="text-end">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($services as $service)
                        @php
                            $color = '#334155'; // colour is set per service in the Home Layout Builder, not here
                            $isCore = in_array($service->slug, ['food', 'grocery'], true);
                        @endphp
                        <tr>
                            <td style="width: 72px;">
                                <span class="service-icon-cell" style="--service-color: {{ $color }}; --service-bg: {{ $color }}14; --service-border: {{ $color }}33;">
                                    @if($service->header_icon_url)
                                        <img src="{{ $service->header_icon_url }}" alt="{{ $service->name }}">
                                    @else
                                        <i class="fas fa-layer-group"></i>
                                    @endif
                                </span>
                            </td>
                            <td>
                                <div class="service-row-title">{{ $service->name }}</div>
                                <div class="service-row-sub">ID {{ $service->id }}</div>
                            </td>
                            <td>{{ $service->slug }}</td>
                            <td>{{ $service->header_label ?: '-' }}</td>
                            <td>{{ number_format($service->sort_order) }}</td>
                            <td>
                                @if($service->slug === $defaultService)
                                    <span class="badge bg-primary">Default</span>
                                @else
                                    <form action="{{ route('admin.services.default', $service) }}" method="POST" class="d-inline">
                                        @csrf
                                        @method('PATCH')
                                        <button type="submit" class="btn btn-sm btn-outline-secondary" @disabled(! $service->is_active)>Set default</button>
                                    </form>
                                @endif
                            </td>
                            <td>
                                <span class="badge {{ $service->header_visible ? 'bg-success' : 'bg-secondary' }}">
                                    {{ $service->header_visible ? 'Visible' : 'Hidden' }}
                                </span>
                            </td>
                            <td>
                                <form action="{{ route('admin.services.toggle', $service) }}" method="POST" class="d-inline">
                                    @csrf
                                    @method('PATCH')
                                    <button type="submit" class="btn btn-sm p-0 border-0 badge {{ $service->is_active ? 'bg-success' : 'bg-secondary' }}" title="Click to {{ $service->is_active ? 'disable' : 'enable' }}">
                                        {{ $service->is_active ? 'Enabled' : 'Disabled' }}
                                    </button>
                                </form>
                            </td>
                            <td>
                                @if($service->slug === 'parcel')
                                    <a href="{{ route('admin.ride-panel.dashboard') }}" class="btn btn-sm btn-outline-warning">Ride &amp; Parcel Panel</a>
                                @elseif($service->slug === 'services')
                                    <a href="{{ route('admin.service-panel.dashboard') }}" class="btn btn-sm btn-outline-secondary">Service Booking Panel</a>
                                @else
                                    <span class="text-muted small">Main panel (categories → subcategories)</span>
                                @endif
                            </td>
                            <td class="text-end text-nowrap">
                                <a href="{{ route('admin.services.edit', $service) }}" class="btn btn-sm btn-outline-primary">
                                    <i class="fas fa-pen"></i>
                                    Edit
                                </a>
                                </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="10" class="text-center text-muted py-4">No services found.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>
</div>
@endsection