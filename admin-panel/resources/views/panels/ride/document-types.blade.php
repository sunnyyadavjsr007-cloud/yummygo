@extends('layouts.panel')
@section('panel', 'ride')
@section('title', 'Driver Documents')
@section('header', 'Driver Documents')
@section('subtitle', 'The papers a driver can be asked to upload')

@php $rp = 'admin.ride-panel.'; @endphp
@section('styles') @include('panels.ride._ui') @endsection
@section('actions')<a href="{{ route($rp . 'document-types.create') }}" class="btn btn-pc btn-sm"><i class="fas fa-plus me-1"></i> New document</a>@endsection

@section('content')
<div class="sv-shell">
    <div class="alert alert-light border small mb-0">Pick which documents each kind of vehicle needs on its <a href="{{ route($rp . 'vehicle-classes') }}">vehicle class</a>. A document with an expiry date suspends the vehicle on that day until a renewed copy is approved.</div>
    <form method="POST" action="{{ route($rp . 'document-types.settings') }}" class="sv-surface"><div class="sv-body row g-3 align-items-end">@csrf @method('PUT')
        <div class="col-md-5"><label class="form-label">Warn drivers this many days before a document expires</label><input type="number" name="driver_doc_warning_days" min="1" max="90" class="form-control" value="{{ old('driver_doc_warning_days', $warnDays) }}"><div class="form-text">The vehicle is suspended automatically on the day a document expires, until a renewed copy is approved.</div></div>
        <div class="col-md-2"><button class="btn btn-pc w-100">Save</button></div>
    </div></form>
    <div class="sv-surface"><div class="table-responsive"><table class="table sv-table align-middle">
        <thead><tr><th>Document</th><th>Number</th><th>Expiry date</th><th>Used by</th><th>Status</th><th class="text-end">Actions</th></tr></thead><tbody>
        @forelse($types as $d)
            <tr><td class="fw-bold">{{ $d->name }}<div class="small text-muted fw-normal">{{ $d->help }}</div></td>
                <td>{{ $d->has_number ? 'Asked' : '–' }}</td><td>{{ $d->needs_expiry ? 'Required' : '–' }}</td>
                <td>{{ $used[$d->id] ?? 0 }} class(es)</td>
                <td><span class="badge-st {{ $d->is_active ? 'ok' : '' }}">{{ $d->is_active ? 'Active' : 'Off' }}</span></td>
                <td class="text-end text-nowrap"><a href="{{ route($rp . 'document-types.edit', $d) }}" class="btn btn-sm btn-soft">Edit</a>
                    <form method="POST" action="{{ route($rp . 'document-types.destroy', $d) }}" class="d-inline" onsubmit="return confirm('Remove this document from every vehicle class?')">@csrf @method('DELETE')<button class="btn btn-sm btn-light"><i class="fas fa-trash"></i></button></form></td></tr>
        @empty
            <tr><td colspan="6"><div class="sv-empty"><i class="fas fa-file-shield"></i>No documents yet.</div></td></tr>
        @endforelse
        </tbody></table></div></div>
</div>
@endsection
