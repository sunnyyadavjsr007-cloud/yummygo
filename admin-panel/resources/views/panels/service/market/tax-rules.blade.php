@extends('layouts.panel')
@section('panel', 'service')
@section('title', 'Tax rules')
@section('header', 'Service tax rules')
@section('subtitle', 'Rates are configured here after tax classification. Nothing is hard-coded.')

@php $mk = 'admin.service-panel.market.'; @endphp
@section('styles') @include('panels.service.market._ui') @endsection
@section('actions')<a href="{{ route($mk . 'tax.create') }}" class="btn btn-pc btn-sm"><i class="fas fa-plus me-1"></i> New tax rule</a>@endsection

@section('content')
<div class="sv-shell">
    <div class="sv-surface">
        <div class="table-responsive"><table class="table sv-table align-middle">
            <thead><tr><th>Name</th><th>Rate</th><th>Prices</th><th>Services using it</th><th>Status</th><th class="text-end">Actions</th></tr></thead><tbody>
            @forelse($rules as $r)
                <tr>
                    <td class="fw-bold">{{ $r->name }}</td>
                    <td>{{ rtrim(rtrim(number_format($r->rate, 4), '0'), '.') }}%</td>
                    <td class="small">{{ $r->tax_inclusive ? 'Include this tax' : 'Tax added on top' }}</td>
                    <td>{{ $inUse[$r->id] ?? 0 }}</td>
                    <td><span class="badge-st {{ $r->is_active ? 'ok' : '' }}">{{ $r->is_active ? 'Active' : 'Off' }}</span></td>
                    <td class="text-end text-nowrap">
                        <a href="{{ route($mk . 'tax.edit', $r) }}" class="btn btn-sm btn-soft">Edit</a>
                        <form method="POST" action="{{ route($mk . 'tax.destroy', $r) }}" class="d-inline" onsubmit="return confirm('Remove this rule? Services using it will have no tax.')">@csrf @method('DELETE')<button class="btn btn-sm btn-outline-danger"><i class="fas fa-trash"></i></button></form>
                    </td>
                </tr>
            @empty
                <tr><td colspan="6"><div class="sv-empty"><i class="fas fa-percent"></i>No tax rules yet.<div class="mt-2"><a href="{{ route($mk . 'tax.create') }}" class="btn btn-pc btn-sm">Add a tax rule</a></div></div></td></tr>
            @endforelse
            </tbody></table></div>
    </div>
</div>
@endsection
