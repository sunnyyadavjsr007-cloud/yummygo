@extends('layouts.panel')
@section('panel', 'service')
@section('title', 'Providers')
@section('header', 'Providers & verification')
@section('subtitle', 'Individuals and businesses that offer services on the marketplace')

@php
    $mk = 'admin.service-panel.market.';
    $tone = ['approved' => 'ok', 'rejected' => 'bad', 'suspended' => 'bad', 'inactive' => 'bad', 'submitted' => 'warn', 'under_review' => 'warn', 'draft' => 'info'];
@endphp

@section('content')
<div class="d-flex flex-wrap gap-2 mb-3">
    @foreach(['submitted' => 'Awaiting review', 'under_review' => 'In review', 'approved' => 'Approved', 'suspended' => 'Suspended', 'draft' => 'Drafts', 'rejected' => 'Rejected'] as $k => $label)
        <a href="{{ route($mk . 'providers', ['status' => $k]) }}" class="badge-st {{ $tone[$k] ?? '' }} text-decoration-none">{{ $label }}: {{ $counts[$k] ?? 0 }}</a>
    @endforeach
</div>
<div class="card"><div class="card-body">
    <form method="GET" class="row g-2 align-items-end mb-3">
        <div class="col-md-4"><input name="q" value="{{ request('q') }}" class="form-control form-control-sm" placeholder="Name, phone or email"></div>
        <div class="col-md-3"><select name="status" class="form-select form-select-sm"><option value="">Any status</option>@foreach(['draft', 'submitted', 'under_review', 'approved', 'rejected', 'suspended', 'inactive'] as $s)<option value="{{ $s }}" @selected(request('status') === $s)>{{ ucwords(str_replace('_', ' ', $s)) }}</option>@endforeach</select></div>
        <div class="col-md-3"><select name="type" class="form-select form-select-sm"><option value="">Any type</option><option value="individual" @selected(request('type') === 'individual')>Individual</option><option value="business" @selected(request('type') === 'business')>Business</option></select></div>
        <div class="col-md-2"><button class="btn btn-sm btn-outline-secondary w-100">Filter</button></div>
    </form>
    <div class="table-responsive"><table class="table align-middle mb-0">
        <thead><tr><th>Provider</th><th>Type</th><th>City</th><th>Documents</th><th>Services</th><th>Status</th><th></th></tr></thead>
        <tbody>
        @forelse($providers as $p)
            <tr>
                <td><div class="fw-semibold">{{ $p->display_name }}</div><div class="small text-muted">{{ $p->phone }} · {{ $p->email }}</div></td>
                <td>{{ ucfirst($p->provider_type) }}</td>
                <td>{{ $p->city ?: '—' }}</td>
                <td>{{ $p->documents_count }}</td>
                <td>{{ $p->listings_count }}</td>
                <td><span class="badge-st {{ $tone[$p->status->value] ?? '' }}">{{ ucwords(str_replace('_', ' ', $p->status->value)) }}</span></td>
                <td class="text-end"><a class="btn btn-sm btn-outline-secondary" href="{{ route($mk . 'providers.show', $p) }}">Review</a></td>
            </tr>
        @empty
            <tr><td colspan="7" class="text-center text-muted py-4">No providers yet.</td></tr>
        @endforelse
        </tbody>
    </table></div>
    <div class="mt-3">{{ $providers->links() }}</div>
</div></div>
@endsection
