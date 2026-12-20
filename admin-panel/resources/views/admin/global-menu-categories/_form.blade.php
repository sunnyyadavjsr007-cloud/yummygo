@php
    $selectedParentId = old('parent_id', $category->parent_id);
    $isSub = filled($selectedParentId);
    $svcSlug = old('service_type', $category->service_type ?: ($selectedService ?? ($services->first()?->slug ?? 'grocery')));
    $locked = $category->exists && (($hasProducts ?? false) || ($category->children?->isNotEmpty() ?? false));
    $img = fn ($path) => $path ? \App\Services\MediaStorage::url($path) : null;
    $hints = old('search_hints_text', implode("\n", (array) ($category->search_hints ?? [])));
@endphp
@include('admin.driver-requests._style')

@if($errors->any())
    <div class="alert alert-danger"><strong>Please fix the highlighted fields.</strong><ul class="mb-0 mt-1">@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>
@endif

<form method="POST" action="{{ $action }}" enctype="multipart/form-data" id="catForm">
    @csrf
    @if($method !== 'POST') @method($method) @endif
    <input type="hidden" name="service_type" id="serviceType" value="{{ $svcSlug }}">

    <div class="sv-surface mb-3"><div class="sv-head"><h5>Service</h5><div class="sub">{{ $locked ? 'Locked: this category already has subcategories or products' : 'Each service has its own categories. The form below follows the service you pick' }}</div></div>
        <div class="sv-body d-flex flex-wrap gap-2" id="svcChips">
            @foreach($services as $s)
                <button type="button" data-svc="{{ $s->slug }}" class="btn btn-sm rounded-pill {{ $s->slug === $svcSlug ? 'btn-pc' : 'btn-soft' }}" @disabled($locked && $s->slug !== $svcSlug)>{{ $s->name }}</button>
            @endforeach
        </div>
    </div>

    <div class="row g-3">
        <div class="col-lg-8">
            <div class="sv-surface mb-3"><div class="sv-head"><h5>Details</h5></div><div class="sv-body row g-3">
                <div class="col-md-7"><label class="form-label">Name</label><input type="text" name="name" value="{{ old('name', $category->name) }}" class="form-control @error('name') is-invalid @enderror" required maxlength="120" placeholder="e.g. Fruits &amp; Vegetables">@error('name')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
                <div class="col-md-5"><label class="form-label">Position</label><input type="number" min="0" max="9999" name="display_order" value="{{ old('display_order', $category->display_order ?? 0) }}" class="form-control"><div class="form-text">Smaller numbers come first.</div></div>
                <div class="col-md-7"><label class="form-label">Sits under</label>
                    <select name="parent_id" class="form-select"><option value="">Top level (main category)</option>@foreach($parents as $parent)<option value="{{ $parent->id }}" data-service="{{ $parent->service_type }}" @selected((string) $selectedParentId === (string) $parent->id)>{{ $parent->name }}</option>@endforeach</select>
                    <div class="form-text">Leave as top level for a main category, or pick one to make a subcategory.</div></div>
                <div class="col-md-5 d-flex flex-column gap-2 justify-content-end pb-1">
                    <div class="form-check form-switch"><input class="form-check-input" type="checkbox" name="is_active" value="1" id="isActive" @checked(old('is_active', $category->exists ? $category->is_active : true))><label class="form-check-label" for="isActive">Shown in the app and web</label></div>
                    <div class="form-check form-switch"><input class="form-check-input" type="checkbox" name="is_featured" value="1" id="isFeatured" @checked(old('is_featured', $category->is_featured))><label class="form-check-label" for="isFeatured">Featured on the home page</label></div>
                </div>
                <div class="col-12"><label class="form-label">Description</label><textarea name="description" class="form-control" rows="3" maxlength="500">{{ old('description', $category->description) }}</textarea><div class="form-text">Shown at the top of the category page.</div></div>

                <div class="col-md-6" data-for="food"><label class="form-label">Cuisine this maps to</label>
                    <select name="cuisine_id" class="form-select"><option value="">None</option>@foreach(($cuisines ?? collect()) as $cuisine)<option value="{{ $cuisine->id }}" @selected((string) old('cuisine_id', $category->cuisine_id) === (string) $cuisine->id)>{{ $cuisine->name }}</option>@endforeach</select>
                    <div class="form-text">Food categories follow cuisines, so the home page shows them as cuisine tiles.</div></div>
                <div class="col-md-3" data-for="grocery"><label class="form-label">Tax rate %</label><input type="number" name="tax_rate" value="{{ old('tax_rate', $category->tax_rate) }}" class="form-control @error('tax_rate') is-invalid @enderror" min="0" max="100" step="0.01">@error('tax_rate')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
                <div class="col-md-3" data-for="grocery"><label class="form-label">Commission %</label><input type="number" name="commission_rate" value="{{ old('commission_rate', $category->commission_rate) }}" class="form-control @error('commission_rate') is-invalid @enderror" min="0" max="100" step="0.01">@error('commission_rate')<div class="invalid-feedback">{{ $message }}</div>@enderror<div class="form-text">Taken from each sale.</div></div>
                <div class="col-md-6" data-for="not-food"><label class="form-label">Default attribute set</label>
                    <select name="default_attribute_set_id" class="form-select"><option value="">None</option>@foreach(($attributeSets ?? collect()) as $as)<option value="{{ $as->id }}" @selected((string) old('default_attribute_set_id', $category->default_attribute_set_id) === (string) $as->id)>{{ $as->name }}</option>@endforeach</select>
                    <div class="form-text">Products added here start with this set's questions (Weight, Colour...). <a href="{{ route('admin.attributes.index') }}" target="_blank">Manage sets</a></div></div>
            </div></div>

            <div class="sv-surface mb-3"><div class="sv-head"><h5>Look in the app and web</h5></div><div class="sv-body row g-3">
                <div class="col-md-3"><label class="form-label">Card colour</label><input type="color" name="card_background_color" value="{{ old('card_background_color', $category->card_background_color ?: '#f4f5f7') }}" class="form-control form-control-color w-100"></div>
                <div class="col-md-3"><label class="form-label">Card text colour</label><input type="color" name="card_text_color" value="{{ old('card_text_color', $category->card_text_color ?: '#111827') }}" class="form-control form-control-color w-100"></div>
                <div class="col-md-3" data-for="not-food"><label class="form-label">Header colour</label><input type="text" name="header_bg_color" value="{{ old('header_bg_color', $category->header_bg_color) }}" placeholder="#FFB616" maxlength="9" class="form-control @error('header_bg_color') is-invalid @enderror"></div>
                <div class="col-md-3" data-for="not-food"><label class="form-label">Header text colour</label><input type="text" name="header_font_color" value="{{ old('header_font_color', $category->header_font_color) }}" placeholder="#111111" maxlength="9" class="form-control @error('header_font_color') is-invalid @enderror"></div>
                <div class="col-12" data-for="not-food"><label class="form-label">Search bar phrases</label><textarea name="search_hints_text" rows="3" class="form-control" maxlength="1000" placeholder="One per line, e.g. Search for 'milk'">{{ $hints }}</textarea><div class="form-text">They rotate inside the search bar on this category. Empty uses the service's own phrases.</div></div>
            </div></div>

            <div class="sv-surface"><div class="sv-head"><h5>Search listing (SEO)</h5></div><div class="sv-body row g-3">
                <div class="col-12"><label class="form-label">Page title</label><input name="seo_title" value="{{ old('seo_title', $category->seo_title) }}" maxlength="190" class="form-control" placeholder="Defaults to the name"></div>
                <div class="col-12"><label class="form-label">Description</label><textarea name="seo_description" rows="2" maxlength="400" class="form-control">{{ old('seo_description', $category->seo_description) }}</textarea></div>
            </div></div>
        </div>

        <div class="col-lg-4">
            <div class="sv-surface mb-3"><div class="sv-head"><h5>Pictures</h5></div><div class="sv-body">
                @foreach([['image', 'Tile picture', 'Square, shown on category tiles', 'image/*'], ['icon', 'Icon', 'Small, for menus', 'image/*'], ['banner', 'Page banner', 'Wide, at the top of the category page', 'image/*']] as [$f, $label, $hint, $accept])
                    <div class="mb-3"><label class="form-label">{{ $label }}</label>
                        @if($img($category->{$f}))<div class="mb-2"><img src="{{ $img($category->{$f}) }}" alt="" class="rounded border" style="max-width:{{ $f === 'banner' ? '100%' : '84px' }};max-height:84px;object-fit:cover"></div>
                            @if($f !== 'image')<div class="form-check mb-1"><input class="form-check-input" type="checkbox" name="remove_{{ $f }}" value="1" id="rm{{ $f }}"><label class="form-check-label small" for="rm{{ $f }}">Remove</label></div>@endif @endif
                        <input type="file" name="{{ $f }}" class="form-control" accept="{{ $accept }}"><div class="form-text">{{ $hint }}</div></div>
                @endforeach
                <div class="mb-1" data-for="not-food"><label class="form-label">Card background picture</label>
                    @if($category->card_background_image)<div class="mb-2"><img src="{{ $img($category->card_background_image) }}" alt="" class="rounded border" style="width:96px;height:64px;object-fit:cover"></div>
                        <div class="form-check mb-1"><input class="form-check-input" type="checkbox" name="remove_card_background_image" value="1" id="rmCardBg"><label class="form-check-label small" for="rmCardBg">Remove current</label></div>@endif
                    <input type="file" name="card_background_image" class="form-control" accept="image/*"></div>
            </div></div>
            <div class="sv-surface"><div class="sv-body"><button class="btn btn-pc w-100 btn-lg">{{ $submitLabel }}</button><a href="{{ route('admin.global-menu-categories.index', ['service_type' => $svcSlug]) }}" class="btn btn-light w-100 mt-2">Cancel</a></div></div>
        </div>
    </div>
</form>

<script>
document.addEventListener('DOMContentLoaded', () => {
    const svc = document.getElementById('serviceType'), parent = document.querySelector('select[name="parent_id"]'), chips = [...document.querySelectorAll('#svcChips [data-svc]')];
    const refresh = () => {
        const v = svc.value;
        chips.forEach(c => { c.classList.toggle('btn-pc', c.dataset.svc === v); c.classList.toggle('btn-soft', c.dataset.svc !== v); });
        parent?.querySelectorAll('option[data-service]').forEach(o => { o.hidden = o.dataset.service !== v; o.disabled = o.hidden; if (o.hidden && o.selected) parent.value = ''; });
        document.querySelectorAll('[data-for]').forEach(el => {
            const f = el.dataset.for; el.hidden = !(f === v || (f === 'not-food' && v !== 'food'));
        });
    };
    chips.forEach(c => c.addEventListener('click', () => { if (!c.disabled) { svc.value = c.dataset.svc; refresh(); } }));
    parent?.addEventListener('change', () => { const o = parent.selectedOptions?.[0]; if (o?.dataset.service) svc.value = o.dataset.service; refresh(); });
    refresh();
});
</script>
