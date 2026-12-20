@extends('layouts.panel')
@section('panel', 'service')
@section('title', $o->exists ? $o->name : 'New service')
@section('header', $o->exists ? $o->name : 'New service')
@section('subtitle', $o->exists ? 'Pricing, variants, packages, add-ons, questions and policy' : 'Start with the basics; the rest unlocks after saving')

@php
    $mk = 'admin.service-panel.market.';
    $list = fn ($v) => implode("\n", (array) $v);
    $type = old('booking_type', $o->booking_type ?: 'fixed');
@endphp

@section('content')
@if($errors->any())
    <div class="alert alert-danger py-2 small">{{ $errors->first() }}</div>
@endif

@if($o->exists)
<div class="card mb-3"><div class="card-body d-flex flex-wrap justify-content-between align-items-center gap-2">
    <div>
        <span class="badge-st {{ $o->publication_status === 'published' ? 'ok' : ($o->publication_status === 'archived' ? 'bad' : 'info') }}">{{ ucfirst($o->publication_status) }}</span>
        <span class="badge-st info ms-1">{{ ucfirst($o->booking_type) }}</span>
        @if($errors_to_publish && $o->publication_status !== 'published')
            <div class="small text-danger mt-2"><b>Before publishing:</b> {{ implode(' ', $errors_to_publish) }}</div>
        @endif
    </div>
    <div class="d-flex gap-2">
        @if($o->publication_status !== 'published')
            <form method="POST" action="{{ route($mk . 'offerings.publish', $o) }}">@csrf<button class="btn btn-pc btn-sm">Publish</button></form>
        @else
            <form method="POST" action="{{ route($mk . 'offerings.unpublish', $o) }}">@csrf<button class="btn btn-outline-secondary btn-sm">Unpublish</button></form>
        @endif
        <form method="POST" action="{{ route($mk . 'offerings.destroy', $o) }}" onsubmit="return confirm('Delete this service? (Services with bookings are archived instead.)')">@csrf @method('DELETE')<button class="btn btn-outline-danger btn-sm">Delete</button></form>
    </div>
</div></div>
@endif

{{-- ───── basics + pricing by booking type ───── --}}
<div class="card mb-3"><div class="card-body">
    <h5 class="fw-bold mb-3">Basics &amp; pricing</h5>
    <form method="POST" enctype="multipart/form-data" action="{{ $o->exists ? route($mk . 'offerings.update', $o) : route($mk . 'offerings.store') }}" class="row g-3">
        @csrf @if($o->exists) @method('PUT') @endif
        <div class="col-md-5"><label class="form-label small mb-1">Name</label><input name="name" class="form-control" required value="{{ old('name', $o->name) }}"></div>
        <div class="col-md-4"><label class="form-label small mb-1">Category</label>
            <select name="service_category_id" class="form-select" required>
                @foreach($categories as $c)<option value="{{ $c->id }}" @selected((int) old('service_category_id', $o->service_category_id) === $c->id)>{{ $c->parent_id ? '— ' : '' }}{{ $c->name }}</option>@endforeach
            </select></div>
        <div class="col-md-3"><label class="form-label small mb-1">How is it booked?</label>
            <select name="booking_type" id="bt" class="form-select">
                @foreach(['fixed' => 'Fixed price', 'hourly' => 'Hourly', 'quotation' => 'Inspection & quotation', 'package' => 'Package'] as $k => $l)<option value="{{ $k }}" @selected($type === $k)>{{ $l }}</option>@endforeach
            </select></div>
        <div class="col-12"><label class="form-label small mb-1">Description</label><textarea name="description" rows="2" class="form-control">{{ old('description', $o->description) }}</textarea></div>

        <div class="col-md-2"><label class="form-label small mb-1">Duration (mins)</label><input name="duration_mins" type="number" min="10" class="form-control" required value="{{ old('duration_mins', $o->duration_mins ?: 60) }}"></div>
        <div class="col-md-2 t-fixed t-hourly t-package"><label class="form-label small mb-1"><span class="t-hourly-only">Price per hour</span><span class="t-other">Base price</span> ({{ \App\Support\Currency::symbol() }})</label><input name="price" type="number" step="0.01" min="0" class="form-control" value="{{ old('price', $o->price) }}"></div>
        <div class="col-md-2"><label class="form-label small mb-1">MRP ({{ \App\Support\Currency::symbol() }})</label><input name="mrp" type="number" step="0.01" min="0" class="form-control" value="{{ old('mrp', $o->mrp) }}"></div>
        <div class="col-md-2"><label class="form-label small mb-1">Min price ({{ \App\Support\Currency::symbol() }})</label><input name="min_price" type="number" step="0.01" min="0" class="form-control" value="{{ old('min_price', $o->min_price) }}"></div>
        <div class="col-md-2"><label class="form-label small mb-1">Max price ({{ \App\Support\Currency::symbol() }})</label><input name="max_price" type="number" step="0.01" min="0" class="form-control" value="{{ old('max_price', $o->max_price) }}"></div>
        <div class="col-md-2"><label class="form-label small mb-1">Tax</label>
            <select name="tax_rule_id" class="form-select"><option value="">No tax</option>
                @foreach($taxRules as $t)<option value="{{ $t->id }}" @selected((int) old('tax_rule_id', $o->tax_rule_id) === $t->id)>{{ $t->name }} ({{ rtrim(rtrim((string) $t->rate, '0'), '.') }}%)</option>@endforeach
            </select></div>

        <div class="col-12 t-hourly"><div class="p-3 rounded-3 bg-light row g-3">
            <div class="col-12 small fw-semibold">Hourly rules</div>
            <div class="col-md-3"><label class="form-label small mb-1">Minimum hours</label><input name="min_hours" type="number" step="0.25" min="0.25" class="form-control" value="{{ old('min_hours', $o->min_hours) }}"></div>
            <div class="col-md-3"><label class="form-label small mb-1">Maximum hours</label><input name="max_hours" type="number" step="0.25" class="form-control" value="{{ old('max_hours', $o->max_hours) }}"></div>
            <div class="col-md-3"><label class="form-label small mb-1">Increment (hours)</label><input name="hour_increment" type="number" step="0.25" min="0.25" class="form-control" placeholder="0.5 or 1" value="{{ old('hour_increment', $o->hour_increment) }}"></div>
            <div class="col-md-3"><label class="form-label small mb-1">Advance payment %</label><input name="advance_percent" type="number" step="0.01" min="0" max="100" class="form-control" value="{{ old('advance_percent', $o->advance_percent) }}"></div>
            <div class="col-12 small text-muted">The customer pays the advance up front; the final amount follows the actual duration within these limits.</div>
        </div></div>

        <div class="col-12 t-quotation"><div class="p-3 rounded-3 bg-light row g-3">
            <div class="col-12 small fw-semibold">Inspection &amp; quotation</div>
            <div class="col-md-3"><label class="form-label small mb-1">Inspection fee ({{ \App\Support\Currency::symbol() }}, 0 = free)</label><input name="inspection_fee" type="number" step="0.01" min="0" class="form-control" value="{{ old('inspection_fee', $o->inspection_fee) }}"></div>
            <div class="col-md-6"><div class="form-check mt-4"><input class="form-check-input" type="checkbox" name="inspection_fee_credited" value="1" id="ifc" @checked(old('inspection_fee_credited', $o->inspection_fee_credited))><label class="form-check-label small" for="ifc">Credit the inspection fee against the work if the customer accepts the quotation</label></div></div>
            <div class="col-12 small text-muted">The provider inspects, then submits a quotation. The customer must approve it before any extra work starts.</div>
        </div></div>

        <div class="col-12 t-package small text-muted">Package services get their price and included services from the <b>Packages</b> section below (save the service first).</div>

        <div class="col-md-4"><label class="form-label small mb-1">What's included (one per line)</label><textarea name="inclusions" rows="3" class="form-control">{{ old('inclusions', $list($o->inclusions)) }}</textarea></div>
        <div class="col-md-4"><label class="form-label small mb-1">What's excluded (one per line)</label><textarea name="exclusions" rows="3" class="form-control">{{ old('exclusions', $list($o->exclusions)) }}</textarea></div>
        <div class="col-md-4"><label class="form-label small mb-1">Required skills (one per line)</label><textarea name="required_skills" rows="3" class="form-control">{{ old('required_skills', $list($o->required_skills)) }}</textarea></div>

        <div class="col-md-2"><label class="form-label small mb-1">Warranty (days)</label><input name="warranty_days" type="number" min="0" class="form-control" value="{{ old('warranty_days', $o->warranty_days ?? 0) }}"></div>
        <div class="col-md-2"><label class="form-label small mb-1">Sort order</label><input name="sort_order" type="number" min="0" class="form-control" value="{{ old('sort_order', $o->sort_order ?? 0) }}"></div>
        <div class="col-md-3"><label class="form-label small mb-1">Cover image</label>@if($o->image_url)<img src="{{ $o->image_url }}" style="height:30px" class="rounded me-1">@endif<input name="image" type="file" accept="image/*" class="form-control form-control-sm"></div>
        <div class="col-md-5 d-flex align-items-end gap-4">
            <div class="form-check form-switch"><input class="form-check-input" type="checkbox" name="is_active" value="1" id="ia" @checked(old('is_active', $o->is_active ?? true))><label class="form-check-label small" for="ia">Active</label></div>
            <div class="form-check form-switch"><input class="form-check-input" type="checkbox" name="is_popular" value="1" id="ip" @checked(old('is_popular', $o->is_popular))><label class="form-check-label small" for="ip">Popular</label></div>
        </div>
        <div class="col-md-6"><label class="form-label small mb-1">SEO title</label><input name="seo_title" class="form-control form-control-sm" value="{{ old('seo_title', $o->seo_title) }}"></div>
        <div class="col-md-6"><label class="form-label small mb-1">SEO description</label><input name="seo_description" class="form-control form-control-sm" value="{{ old('seo_description', $o->seo_description) }}"></div>
        <div class="col-12"><button class="btn btn-pc">{{ $o->exists ? 'Save changes' : 'Save as draft' }}</button></div>
    </form>
</div></div>

@if($o->exists)
{{-- ───── variants ───── --}}
<div class="card mb-3"><div class="card-body">
    <h5 class="fw-bold mb-1">Variants</h5><p class="small text-muted">Options with their own price, for example "1 BHK", "2 BHK". Used by fixed-price services.</p>
    <div class="table-responsive"><table class="table align-middle mb-2">
        <thead><tr><th>Name</th><th>SKU</th><th>Price {{ \App\Support\Currency::symbol() }}</th><th>Mins</th><th>Sort</th><th>On</th><th></th><th></th></tr></thead><tbody>
        @foreach($o->variants as $v)
            <tr>
                <td><form id="v{{ $v->id }}" method="POST" action="{{ route($mk . 'variants.update', [$o, $v]) }}">@csrf @method('PUT')</form><input form="v{{ $v->id }}" name="name" class="form-control form-control-sm" value="{{ $v->name }}"></td>
                <td><input form="v{{ $v->id }}" name="sku" class="form-control form-control-sm" style="width:110px" value="{{ $v->sku }}"></td>
                <td><input form="v{{ $v->id }}" name="price" type="number" step="0.01" class="form-control form-control-sm" style="width:110px" value="{{ $v->price }}"></td>
                <td><input form="v{{ $v->id }}" name="duration_minutes" type="number" class="form-control form-control-sm" style="width:80px" value="{{ $v->duration_minutes }}"></td>
                <td><input form="v{{ $v->id }}" name="sort_order" type="number" class="form-control form-control-sm" style="width:70px" value="{{ $v->sort_order }}"></td>
                <td><input form="v{{ $v->id }}" class="form-check-input" type="checkbox" name="is_active" value="1" @checked($v->is_active)></td>
                <td><button form="v{{ $v->id }}" class="btn btn-sm btn-pc">Save</button></td>
                <td><form method="POST" action="{{ route($mk . 'variants.destroy', [$o, $v]) }}">@csrf @method('DELETE')<button class="btn btn-sm btn-outline-danger"><i class="fas fa-trash"></i></button></form></td>
            </tr>
        @endforeach
        </tbody></table></div>
    <form method="POST" action="{{ route($mk . 'variants.store', $o) }}" class="row g-2 align-items-end">
        @csrf
        <div class="col-md-4"><input name="name" class="form-control form-control-sm" placeholder="Variant name" required></div>
        <div class="col-md-2"><input name="sku" class="form-control form-control-sm" placeholder="SKU"></div>
        <div class="col-md-2"><input name="price" type="number" step="0.01" min="0" class="form-control form-control-sm" placeholder="Price {{ \App\Support\Currency::symbol() }}" required></div>
        <div class="col-md-2"><input name="duration_minutes" type="number" class="form-control form-control-sm" placeholder="Mins"></div>
        <div class="col-md-2"><button class="btn btn-outline-secondary btn-sm w-100">Add variant</button></div>
    </form>
</div></div>

{{-- ───── packages ───── --}}
<div class="card mb-3"><div class="card-body">
    <h5 class="fw-bold mb-1">Packages</h5><p class="small text-muted">A bundle of services at one price (required for package-type services). Bookings keep a snapshot of the package at the time.</p>
    @foreach($o->packages as $p)
        <form method="POST" action="{{ route($mk . 'packages.update', [$o, $p]) }}" class="row g-2 align-items-start border rounded-3 p-3 mb-2">
            @csrf @method('PUT')
            <div class="col-md-4"><input name="name" class="form-control form-control-sm" value="{{ $p->name }}" required></div>
            <div class="col-md-2"><input name="package_price" type="number" step="0.01" class="form-control form-control-sm" value="{{ $p->package_price }}" required></div>
            <div class="col-md-2"><input name="duration_minutes" type="number" class="form-control form-control-sm" placeholder="Mins" value="{{ $p->duration_minutes }}"></div>
            <div class="col-md-2"><div class="form-check"><input class="form-check-input" type="checkbox" name="is_active" value="1" @checked($p->is_active)><label class="form-check-label small">Active</label></div></div>
            <div class="col-md-2 d-flex gap-1"><button class="btn btn-sm btn-pc">Save</button></div>
            <div class="col-12"><textarea name="description" rows="1" class="form-control form-control-sm" placeholder="Description">{{ $p->description }}</textarea></div>
            @foreach(range(0, 3) as $i)
                @php $it = $p->items[$i] ?? null; @endphp
                <div class="col-md-8"><select name="items[{{ $i }}][service_id]" class="form-select form-select-sm"><option value="">— included service —</option>@foreach($allServices as $s)<option value="{{ $s->id }}" @selected($it && $it->included_service_id === $s->id)>{{ $s->name }}</option>@endforeach</select></div>
                <div class="col-md-2"><input name="items[{{ $i }}][quantity]" type="number" min="1" class="form-control form-control-sm" placeholder="Qty" value="{{ $it?->quantity }}"></div>
            @endforeach
        </form>
        <form method="POST" action="{{ route($mk . 'packages.destroy', [$o, $p]) }}" class="mb-3">@csrf @method('DELETE')<button class="btn btn-sm btn-outline-danger">Remove “{{ $p->name }}”</button></form>
    @endforeach
    <form method="POST" action="{{ route($mk . 'packages.store', $o) }}" class="row g-2 align-items-start border rounded-3 p-3 bg-light">
        @csrf
        <div class="col-12 small fw-semibold">New package</div>
        <div class="col-md-5"><input name="name" class="form-control form-control-sm" placeholder="Package name" required></div>
        <div class="col-md-3"><input name="package_price" type="number" step="0.01" min="0.01" class="form-control form-control-sm" placeholder="Price {{ \App\Support\Currency::symbol() }}" required></div>
        <div class="col-md-2"><input name="duration_minutes" type="number" class="form-control form-control-sm" placeholder="Mins"></div>
        <div class="col-md-2"><button class="btn btn-sm btn-pc w-100">Add package</button></div>
        <div class="col-12"><textarea name="description" rows="1" class="form-control form-control-sm" placeholder="Description"></textarea></div>
        @foreach(range(0, 3) as $i)
            <div class="col-md-8"><select name="items[{{ $i }}][service_id]" class="form-select form-select-sm"><option value="">— included service —</option>@foreach($allServices as $s)<option value="{{ $s->id }}">{{ $s->name }}</option>@endforeach</select></div>
            <div class="col-md-2"><input name="items[{{ $i }}][quantity]" type="number" min="1" class="form-control form-control-sm" placeholder="Qty" value="1"></div>
        @endforeach
    </form>
</div></div>

{{-- ───── add-ons ───── --}}
<div class="card mb-3"><div class="card-body">
    <h5 class="fw-bold mb-1">Add-ons</h5><p class="small text-muted">Optional extras the customer can add (flat, per unit or per hour).</p>
    <div class="table-responsive"><table class="table align-middle mb-2">
        <thead><tr><th>Name</th><th>Price {{ \App\Support\Currency::symbol() }}</th><th>Charged</th><th>Mins</th><th>Max qty</th><th>On</th><th></th><th></th></tr></thead><tbody>
        @foreach($o->addons as $a)
            <tr>
                <td><form id="a{{ $a->id }}" method="POST" action="{{ route($mk . 'addons.update', [$o, $a]) }}">@csrf @method('PUT')</form><input form="a{{ $a->id }}" name="name" class="form-control form-control-sm" value="{{ $a->name }}"></td>
                <td><input form="a{{ $a->id }}" name="price" type="number" step="0.01" class="form-control form-control-sm" style="width:100px" value="{{ $a->price }}"></td>
                <td><select form="a{{ $a->id }}" name="pricing_type" class="form-select form-select-sm" style="width:110px">@foreach(\App\Modules\ServiceBooking\Models\ServiceAddon::PRICING_TYPES as $pt)<option value="{{ $pt }}" @selected($a->pricing_type === $pt)>{{ str_replace('_', ' ', $pt) }}</option>@endforeach</select></td>
                <td><input form="a{{ $a->id }}" name="duration_minutes" type="number" class="form-control form-control-sm" style="width:80px" value="{{ $a->duration_minutes }}"></td>
                <td><input form="a{{ $a->id }}" name="max_quantity" type="number" min="1" class="form-control form-control-sm" style="width:80px" value="{{ $a->max_quantity }}"></td>
                <td><input form="a{{ $a->id }}" class="form-check-input" type="checkbox" name="is_active" value="1" @checked($a->is_active)></td>
                <td><button form="a{{ $a->id }}" class="btn btn-sm btn-pc">Save</button></td>
                <td><form method="POST" action="{{ route($mk . 'addons.destroy', [$o, $a]) }}">@csrf @method('DELETE')<button class="btn btn-sm btn-outline-danger"><i class="fas fa-trash"></i></button></form></td>
            </tr>
        @endforeach
        </tbody></table></div>
    <form method="POST" action="{{ route($mk . 'addons.store', $o) }}" class="row g-2 align-items-end">
        @csrf
        <div class="col-md-3"><input name="name" class="form-control form-control-sm" placeholder="Add-on name" required></div>
        <div class="col-md-2"><input name="price" type="number" step="0.01" min="0" class="form-control form-control-sm" placeholder="Price {{ \App\Support\Currency::symbol() }}" required></div>
        <div class="col-md-2"><select name="pricing_type" class="form-select form-select-sm">@foreach(\App\Modules\ServiceBooking\Models\ServiceAddon::PRICING_TYPES as $pt)<option value="{{ $pt }}">{{ str_replace('_', ' ', $pt) }}</option>@endforeach</select></div>
        <div class="col-md-2"><input name="duration_minutes" type="number" class="form-control form-control-sm" placeholder="Mins"></div>
        <div class="col-md-1"><input name="max_quantity" type="number" min="1" class="form-control form-control-sm" placeholder="Max" value="1"></div>
        <div class="col-md-2"><button class="btn btn-outline-secondary btn-sm w-100">Add add-on</button></div>
    </form>
</div></div>

{{-- ───── questions ───── --}}
<div class="card mb-3"><div class="card-body">
    <h5 class="fw-bold mb-1">Customer questions</h5><p class="small text-muted">Asked when booking. For choice questions, write one option per line (<code>Label</code> or <code>Label|value</code>).</p>
    @foreach($o->questions as $q)
        <form method="POST" action="{{ route($mk . 'questions.update', [$o, $q]) }}" class="row g-2 border rounded-3 p-3 mb-2">
            @csrf @method('PUT')
            <div class="col-md-5"><input name="question" class="form-control form-control-sm" value="{{ $q->question }}" required></div>
            <div class="col-md-2"><select name="question_type" class="form-select form-select-sm">@foreach(\App\Modules\ServiceBooking\Models\ServiceQuestion::TYPES as $t)<option value="{{ $t }}" @selected($q->question_type === $t)>{{ $t }}</option>@endforeach</select></div>
            <div class="col-md-1"><input name="sort_order" type="number" class="form-control form-control-sm" value="{{ $q->sort_order }}"></div>
            <div class="col-md-2"><div class="form-check"><input class="form-check-input" type="checkbox" name="is_required" value="1" @checked($q->is_required)><label class="form-check-label small">Required</label></div></div>
            <div class="col-md-2"><button class="btn btn-sm btn-pc w-100">Save</button></div>
            <div class="col-12"><textarea name="options" rows="2" class="form-control form-control-sm" placeholder="Options (choice questions)">{{ $q->options->map(fn ($op) => $op->option_label . '|' . $op->option_value)->implode("\n") }}</textarea></div>
        </form>
        <form method="POST" action="{{ route($mk . 'questions.destroy', [$o, $q]) }}" class="mb-3">@csrf @method('DELETE')<button class="btn btn-sm btn-outline-danger">Remove question</button></form>
    @endforeach
    <form method="POST" action="{{ route($mk . 'questions.store', $o) }}" class="row g-2 border rounded-3 p-3 bg-light">
        @csrf
        <div class="col-md-5"><input name="question" class="form-control form-control-sm" placeholder="e.g. How big is your home?" required></div>
        <div class="col-md-2"><select name="question_type" class="form-select form-select-sm">@foreach(\App\Modules\ServiceBooking\Models\ServiceQuestion::TYPES as $t)<option value="{{ $t }}">{{ $t }}</option>@endforeach</select></div>
        <div class="col-md-1"><input name="sort_order" type="number" class="form-control form-control-sm" placeholder="Sort"></div>
        <div class="col-md-2"><div class="form-check"><input class="form-check-input" type="checkbox" name="is_required" value="1"><label class="form-check-label small">Required</label></div></div>
        <div class="col-md-2"><button class="btn btn-outline-secondary btn-sm w-100">Add question</button></div>
        <div class="col-12"><textarea name="options" rows="2" class="form-control form-control-sm" placeholder="Options, one per line (choice questions only)"></textarea></div>
    </form>
</div></div>

{{-- ───── policy ───── --}}
<div class="card mb-3"><div class="card-body">
    <h5 class="fw-bold mb-1">Cancellation &amp; reschedule policy</h5><p class="small text-muted">A copy is saved on every booking, so later edits never change an existing booking.</p>
    @php $pol = $o->policy; @endphp
    <form method="POST" action="{{ route($mk . 'policy.update', $o) }}" class="row g-3">
        @csrf @method('PUT')
        <div class="col-md-3"><label class="form-label small mb-1">Free cancellation until (hours before)</label><input name="free_cancel_hours" type="number" min="0" class="form-control form-control-sm" value="{{ $pol->free_cancel_hours ?? 24 }}"></div>
        <div class="col-md-3"><label class="form-label small mb-1">Late cancellation fee %</label><input name="late_cancel_fee_percent" type="number" step="0.01" min="0" max="100" class="form-control form-control-sm" value="{{ $pol->late_cancel_fee_percent ?? 0 }}"></div>
        <div class="col-md-3"><label class="form-label small mb-1">Reschedule cut-off (hours before)</label><input name="reschedule_cutoff_hours" type="number" min="0" class="form-control form-control-sm" value="{{ $pol->reschedule_cutoff_hours ?? 4 }}"></div>
        <div class="col-md-3"><div class="form-check mt-4"><input class="form-check-input" type="checkbox" name="reschedule_allowed" value="1" id="ra" @checked($pol->reschedule_allowed ?? true)><label class="form-check-label small" for="ra">Customers can reschedule</label></div></div>
        <div class="col-md-4"><label class="form-label small mb-1">Cancellation policy (text)</label><textarea name="cancellation_policy" rows="2" class="form-control form-control-sm">{{ $pol->cancellation_policy ?? '' }}</textarea></div>
        <div class="col-md-4"><label class="form-label small mb-1">Reschedule policy (text)</label><textarea name="reschedule_policy" rows="2" class="form-control form-control-sm">{{ $pol->reschedule_policy ?? '' }}</textarea></div>
        <div class="col-md-4"><label class="form-label small mb-1">Terms</label><textarea name="terms" rows="2" class="form-control form-control-sm">{{ $pol->terms ?? '' }}</textarea></div>
        <div class="col-12"><button class="btn btn-pc btn-sm">Save policy</button></div>
    </form>
</div></div>

{{-- ───── media + areas ───── --}}
<div class="row g-3 mb-4">
    <div class="col-lg-6"><div class="card h-100"><div class="card-body">
        <h5 class="fw-bold mb-2">Gallery</h5>
        <div class="d-flex flex-wrap gap-2 mb-3">
            @foreach($o->media as $m)
                <div class="position-relative">
                    @if($m->media_type === 'video')<span class="badge-st info">video</span>@else<img src="{{ $m->url }}" style="height:64px" class="rounded">@endif
                    <form method="POST" action="{{ route($mk . 'media.destroy', [$o, $m]) }}" class="position-absolute top-0 end-0">@csrf @method('DELETE')<button class="btn btn-sm btn-danger py-0 px-1">×</button></form>
                </div>
            @endforeach
        </div>
        <form method="POST" enctype="multipart/form-data" action="{{ route($mk . 'media.store', $o) }}" class="d-flex gap-2">@csrf<input name="file" type="file" accept="image/*,video/mp4" class="form-control form-control-sm" required><button class="btn btn-outline-secondary btn-sm">Upload</button></form>
    </div></div></div>
    <div class="col-lg-6"><div class="card h-100"><div class="card-body">
        <h5 class="fw-bold mb-1">Service areas</h5><p class="small text-muted">Leave all unticked to offer this service everywhere the marketplace serves.</p>
        @if($areas->isEmpty())
            <p class="small text-muted mb-0">No areas defined yet. Areas are added under the marketplace locations (a later milestone).</p>
        @else
            <form method="POST" action="{{ route($mk . 'areas.sync', $o) }}">@csrf @method('PUT')
                <div style="max-height:160px;overflow:auto" class="mb-2">
                    @foreach($areas as $ar)<div class="form-check"><input class="form-check-input" type="checkbox" name="areas[]" value="{{ $ar->id }}" id="ar{{ $ar->id }}" @checked($o->areas->contains('id', $ar->id))><label class="form-check-label small" for="ar{{ $ar->id }}">{{ $ar->name }}@if($ar->city) <span class="text-muted">· {{ $ar->city->name }}</span>@endif</label></div>@endforeach
                </div>
                <button class="btn btn-pc btn-sm">Save areas</button>
            </form>
        @endif
    </div></div></div>
</div>
@endif

<script>
    (function () {
        var sel = document.getElementById('bt');
        function apply() {
            var t = sel.value;
            ['fixed', 'hourly', 'quotation', 'package'].forEach(function (k) {
                document.querySelectorAll('.t-' + k).forEach(function (el) { el.style.display = (k === t) ? '' : 'none'; });
            });
            // elements shared by several types: shown if the current type is in their class list
            document.querySelectorAll('.t-fixed.t-hourly.t-package').forEach(function (el) { el.style.display = (t === 'quotation') ? 'none' : ''; });
            document.querySelectorAll('.t-hourly-only').forEach(function (el) { el.style.display = t === 'hourly' ? '' : 'none'; });
            document.querySelectorAll('.t-other').forEach(function (el) { el.style.display = t === 'hourly' ? 'none' : ''; });
        }
        sel.addEventListener('change', apply); apply();
    })();
</script>
@endsection
