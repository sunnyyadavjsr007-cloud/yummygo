@extends('layouts.panel')
@section('panel', 'service')
@section('title', 'Services')
@section('header', 'Marketplace services')
@section('subtitle', 'Fixed price, hourly, inspection & quotation and package services')

@section('content')
<div class="card"><div class="card-body">
    <form method="GET" class="row g-2 align-items-end mb-3">
        <div class="col-md-3"><label class="form-label small mb-1">Search</label><input name="q" value="{{ request('q') }}" class="form-control form-control-sm" placeholder="Service name"></div>
        <div class="col-md-2"><label class="form-label small mb-1">Type</label>
            <select name="type" class="form-select form-select-sm"><option value="">All</option>
                @foreach(['fixed' => 'Fixed price', 'hourly' => 'Hourly', 'quotation' => 'Inspection & quote', 'package' => 'Package'] as $k => $l)<option value="{{ $k }}" @selected(request('type') === $k)>{{ $l }}</option>@endforeach
            </select></div>
        <div class="col-md-2"><label class="form-label small mb-1">Status</label>
            <select name="status" class="form-select form-select-sm"><option value="">All</option>
                @foreach(['draft', 'published', 'archived'] as $s)<option value="{{ $s }}" @selected(request('status') === $s)>{{ ucfirst($s) }}</option>@endforeach
            </select></div>
        <div class="col-md-3"><label class="form-label small mb-1">Category</label>
            <select name="category" class="form-select form-select-sm"><option value="">All</option>
                @foreach($categories as $c)<option value="{{ $c->id }}" @selected((int) request('category') === $c->id)>{{ $c->parent_id ? '— ' : '' }}{{ $c->name }}</option>@endforeach
            </select></div>
        <div class="col-md-2 d-flex gap-2"><button class="btn btn-sm btn-outline-secondary w-100">Filter</button><a href="{{ route('admin.service-panel.market.offerings.create') }}" class="btn btn-sm btn-pc w-100">New</a></div>
    </form>
    <div class="table-responsive"><table class="table align-middle mb-0">
        <thead><tr><th>Service</th><th>Category</th><th>Type</th><th>From</th><th>Status</th><th></th></tr></thead>
        <tbody>
        @forelse($items as $s)
            <tr>
                <td class="fw-semibold">{{ $s->name }}</td>
                <td>{{ $s->category?->name ?? '—' }}</td>
                <td><span class="badge-st info">{{ ucfirst($s->booking_type) }}</span></td>
                <td>{{ \App\Support\Currency::symbol() }}{{ number_format($s->startingPrice(), \App\Models\AppSetting::currencyDecimals()) }}</td>
                <td><span class="badge-st {{ $s->publication_status === 'published' ? 'ok' : ($s->publication_status === 'archived' ? 'bad' : 'info') }}">{{ ucfirst($s->publication_status) }}</span>@unless($s->is_active)<span class="badge-st bad ms-1">Off</span>@endunless</td>
                <td class="text-end"><a class="btn btn-sm btn-outline-secondary" href="{{ route('admin.service-panel.market.offerings.edit', $s) }}">Edit</a></td>
            </tr>
        @empty
            <tr><td colspan="6" class="text-center text-muted py-4">No services yet.</td></tr>
        @endforelse
        </tbody>
    </table></div>
    <div class="mt-3">{{ $items->links() }}</div>
</div></div>
@endsection
