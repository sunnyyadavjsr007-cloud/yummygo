@extends('layouts.admin')

@section('title', 'Pharmacies')
@section('header', 'Pharmacy & Prescriptions')
@section('subtitle', 'Approve the stores that may receive prescription requests')

@section('content')
@include('admin.pharmacy._tabs')

<div class="table-card">
    <div class="card-header bg-transparent d-flex flex-wrap gap-2 align-items-center justify-content-between">
        <div class="btn-group">
            <a href="{{ route('admin.pharmacy.pharmacies', ['status' => 'pending']) }}" class="btn btn-sm {{ $status === 'pending' ? 'btn-primary' : 'btn-outline-primary' }}">Awaiting approval ({{ $counts['pending'] }})</a>
            <a href="{{ route('admin.pharmacy.pharmacies', ['status' => 'verified']) }}" class="btn btn-sm {{ $status === 'verified' ? 'btn-primary' : 'btn-outline-primary' }}">Verified ({{ $counts['verified'] }})</a>
            <a href="{{ route('admin.pharmacy.pharmacies', ['status' => 'all']) }}" class="btn btn-sm {{ $status === 'all' ? 'btn-primary' : 'btn-outline-primary' }}">All</a>
        </div>
        <small class="text-muted">To list a store as a pharmacy, set its service to <strong>Pharmacy</strong> under Stores, then approve it here.</small>
    </div>

    <div class="table-responsive">
        <table class="table align-middle mb-0">
            <thead>
                <tr>
                    <th>Store</th>
                    <th>Owner</th>
                    <th>Licence &amp; pharmacist</th>
                    <th>Status</th>
                    <th width="360">Action</th>
                </tr>
            </thead>
            <tbody>
                @forelse($pharmacies as $store)
                    <tr>
                        <td>
                            <div class="fw-bold">{{ $store->name }}</div>
                            <small class="text-muted">#{{ $store->id }} · {{ $store->address ?? '' }}</small>
                        </td>
                        <td>
                            <div>{{ $store->owner->name ?? '—' }}</div>
                            <small class="text-muted">{{ $store->owner->email ?? '' }}</small>
                        </td>
                        <td>
                            <div>{{ $store->drug_license_number ?: '—' }}</div>
                            <small class="text-muted">{{ $store->pharmacist_name ?: 'No pharmacist set' }}@if($store->pharmacist_registration_no) · Reg {{ $store->pharmacist_registration_no }}@endif</small>
                        </td>
                        <td>
                            @if($store->pharmacy_verified_at)
                                <span class="badge bg-success">Verified</span>
                                <div class="small text-muted mt-1">{{ $store->pharmacy_verified_at->format('d M Y') }}</div>
                            @else
                                <span class="badge bg-warning text-dark">Awaiting approval</span>
                            @endif
                        </td>
                        <td>
                            @if($store->pharmacy_verified_at)
                                <form action="{{ route('admin.pharmacy.revoke', $store) }}" method="POST" onsubmit="return confirm('Remove pharmacy approval? It will stop receiving prescriptions.')">
                                    @csrf
                                    <button class="btn btn-sm btn-outline-danger">Revoke approval</button>
                                </form>
                            @else
                                <form action="{{ route('admin.pharmacy.approve', $store) }}" method="POST" class="row g-2">
                                    @csrf
                                    <div class="col-12 col-md-4"><input name="drug_license_number" value="{{ old('drug_license_number', $store->drug_license_number) }}" class="form-control form-control-sm" placeholder="Drug licence no." required></div>
                                    <div class="col-12 col-md-4"><input name="pharmacist_name" value="{{ old('pharmacist_name', $store->pharmacist_name) }}" class="form-control form-control-sm" placeholder="Pharmacist name" required></div>
                                    <div class="col-12 col-md-4"><input name="pharmacist_registration_no" value="{{ old('pharmacist_registration_no', $store->pharmacist_registration_no) }}" class="form-control form-control-sm" placeholder="Registration no."></div>
                                    <div class="col-12"><button class="btn btn-sm btn-success">Approve as pharmacy</button></div>
                                </form>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="5" class="text-center text-muted py-5">No pharmacies here yet. Create a store with the <strong>Pharmacy</strong> service, then approve it.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    <div class="card-footer bg-transparent">{{ $pharmacies->links() }}</div>
</div>
@endsection
