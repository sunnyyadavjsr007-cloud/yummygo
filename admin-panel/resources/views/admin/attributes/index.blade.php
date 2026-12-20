@extends('layouts.admin')
@section('title', 'Attributes & Sets')
@section('header', 'Attributes & Sets')

@section('styles') @include('admin.driver-requests._style') @endsection

@section('content')
@php $tab = request('tab', 'attributes'); $svcName = $services->pluck('name', 'slug'); @endphp
<div class="sv-shell">
    <div class="alert alert-light border small mb-0">An <b>attribute</b> is a question a product answers, such as Weight, Colour or Pack size. An <b>attribute set</b> groups the attributes a kind of product asks for, so adding a Grocery product shows the Grocery set and a Food item shows the Food set. What you enter shows on the product page in the app and on the web.</div>

    <div class="d-flex flex-wrap justify-content-between gap-2">
        <div class="d-flex flex-wrap gap-2">
            <a class="btn btn-sm rounded-pill {{ $tab === 'attributes' ? 'btn-pc' : 'btn-soft' }}" href="{{ route('admin.attributes.index', ['tab' => 'attributes', 'service_type' => $service]) }}">Attributes · {{ $attributes->count() }}</a>
            <a class="btn btn-sm rounded-pill {{ $tab === 'sets' ? 'btn-pc' : 'btn-soft' }}" href="{{ route('admin.attributes.index', ['tab' => 'sets', 'service_type' => $service]) }}">Attribute sets · {{ $sets->count() }}</a>
        </div>
        <div class="d-flex gap-2">
            <a href="{{ route('admin.attributes.create') }}" class="btn btn-pc btn-sm"><i class="fas fa-plus me-1"></i> New attribute</a>
            <a href="{{ route('admin.attribute-sets.create') }}" class="btn btn-light btn-sm"><i class="fas fa-plus me-1"></i> New set</a>
        </div>
    </div>

    <div class="sv-surface sv-filter"><div class="sv-body"><form method="GET" class="row g-3 align-items-end">
        <input type="hidden" name="tab" value="{{ $tab }}">
        <div class="col-md-4"><label class="form-label">Search</label><input name="q" value="{{ $q }}" class="form-control" placeholder="Attribute name"></div>
        <div class="col-md-4"><label class="form-label">Service</label><select name="service_type" class="form-select"><option value="">All services</option>@foreach($services as $s)<option value="{{ $s->slug }}" @selected($service === $s->slug)>{{ $s->name }}</option>@endforeach</select></div>
        <div class="col-md-2"><button class="btn btn-pc w-100" style="min-height:44px;border-radius:13px">Filter</button></div>
        <div class="col-md-2"><a href="{{ route('admin.attributes.index', ['tab' => $tab]) }}" class="btn btn-light w-100" style="min-height:44px;border-radius:13px">Reset</a></div>
    </form></div></div>

    @if($tab === 'sets')
        <div class="sv-surface"><div class="table-responsive"><table class="table sv-table align-middle">
            <thead><tr><th>Set</th><th>Service</th><th>Attributes</th><th>Status</th><th class="text-end">Actions</th></tr></thead><tbody>
            @forelse($sets as $s)
                <tr>
                    <td class="fw-bold">{{ $s->name }}</td>
                    <td>{{ $s->service_type ? ($svcName[$s->service_type] ?? $s->service_type) : 'Every service' }}</td>
                    <td class="small">{{ collect($s->attribute_ids ?? [])->map(fn ($id) => $names[$id] ?? null)->filter()->implode(', ') ?: '–' }}</td>
                    <td><span class="badge-st {{ $s->is_active ? 'ok' : '' }}">{{ $s->is_active ? 'Active' : 'Off' }}</span></td>
                    <td class="text-end text-nowrap"><a href="{{ route('admin.attribute-sets.edit', $s) }}" class="btn btn-sm btn-soft">Edit</a>
                        <form method="POST" action="{{ route('admin.attribute-sets.destroy', $s) }}" class="d-inline" onsubmit="return confirm('Remove this set?')">@csrf @method('DELETE')<button class="btn btn-sm btn-light"><i class="fas fa-trash"></i></button></form></td>
                </tr>
            @empty
                <tr><td colspan="5"><div class="sv-empty"><i class="fas fa-layer-group"></i>No attribute sets yet.<div class="mt-2"><a href="{{ route('admin.attribute-sets.create') }}" class="btn btn-pc btn-sm">Create a set</a></div></div></td></tr>
            @endforelse
            </tbody></table></div></div>
    @else
        <div class="sv-surface"><div class="table-responsive"><table class="table sv-table align-middle">
            <thead><tr><th>Attribute</th><th>Type</th><th>Choices</th><th>Service</th><th>Flags</th><th>Status</th><th class="text-end">Actions</th></tr></thead><tbody>
            @forelse($attributes as $a)
                <tr>
                    <td class="fw-bold">{{ $a->name }}@if($a->unit)<span class="text-muted fw-normal"> ({{ $a->unit }})</span>@endif</td>
                    <td>{{ \App\Models\ProductAttribute::TYPES[$a->input_type] ?? $a->input_type }}</td>
                    <td class="small">{{ $a->options ? \Illuminate\Support\Str::limit(implode(', ', $a->options), 60) : '–' }}</td>
                    <td>{{ $a->service_type ? ($svcName[$a->service_type] ?? $a->service_type) : 'Every service' }}</td>
                    <td class="small">{{ $a->is_required ? 'Required ' : '' }}{{ $a->is_filterable ? 'Filter' : '' }}{{ ! $a->is_required && ! $a->is_filterable ? '–' : '' }}</td>
                    <td><span class="badge-st {{ $a->is_active ? 'ok' : '' }}">{{ $a->is_active ? 'Active' : 'Off' }}</span></td>
                    <td class="text-end text-nowrap"><a href="{{ route('admin.attributes.edit', $a) }}" class="btn btn-sm btn-soft">Edit</a>
                        <form method="POST" action="{{ route('admin.attributes.destroy', $a) }}" class="d-inline" onsubmit="return confirm('Remove this attribute?')">@csrf @method('DELETE')<button class="btn btn-sm btn-light"><i class="fas fa-trash"></i></button></form></td>
                </tr>
            @empty
                <tr><td colspan="7"><div class="sv-empty"><i class="fas fa-tags"></i>No attributes yet.<div class="mt-2"><a href="{{ route('admin.attributes.create') }}" class="btn btn-pc btn-sm">Create an attribute</a></div></div></td></tr>
            @endforelse
            </tbody></table></div></div>
    @endif
</div>
@endsection
