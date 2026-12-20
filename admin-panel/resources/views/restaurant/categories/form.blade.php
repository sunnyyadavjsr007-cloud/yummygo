@extends('layouts.restaurant')

@php
    $isEdit = $category->exists;
    $isFood = $serviceType === 'food';
    $title = $isEdit ? 'Edit category' : 'Add category';
    $img = $category->image ? \App\Services\MediaStorage::url($category->image) : null;
    $selGlobal = old('global_category_id', $category->global_category_id);
    $selSub = old('global_subcategory_id', $category->global_subcategory_id);
    $selParent = old('parent_id', $category->parent_id);
    $selCuisine = old('cuisine_id', $category->cuisine_id);
    $payload = $globalCategories->map(fn ($c) => ['id' => $c->id, 'name' => $c->name, 'tax' => $c->tax_rate, 'commission' => $c->commission_rate, 'subcategories' => $c->children->map(fn ($k) => ['id' => $k->id, 'name' => $k->name, 'tax' => $k->tax_rate, 'commission' => $k->commission_rate])->values()])->values();
    $mainsPayload = $mains->map(fn ($m) => ['id' => $m->id, 'name' => $m->name, 'global' => $m->global_category_id, 'sub' => $m->global_subcategory_id, 'cuisine' => $m->cuisine_id])->values();
@endphp

@section('title', $title)

@section('styles')
@include('admin.driver-requests._style')
@include('restaurant.partials._catalog-parity')
@endsection

@section('content')
<div class="sv-shell">
    <div class="sv-crumb">
        <div class="path">{{ $restaurant->name }} / My categories / {{ $isEdit ? 'Edit' : 'Add' }}</div>
        <a href="{{ $isEdit ? route('restaurant.categories.show', $category->id) : route('restaurant.categories.index') }}" class="btn btn-light btn-sm"><i class="fas fa-arrow-left me-1"></i> Back</a>
    </div>

    @if($errors->any())<div class="alert alert-danger"><strong>Please fix the highlighted fields.</strong><ul class="mb-0 mt-1">@foreach($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul></div>@endif

    <form method="POST" action="{{ $isEdit ? route('restaurant.categories.update', $category->id) : route('restaurant.categories.store') }}" enctype="multipart/form-data">
        @csrf @if($isEdit) @method('PUT') @endif
        <div class="row g-3">
            <div class="col-lg-8">
                <div class="sv-surface mb-3"><div class="sv-head"><h5>1. File it under an admin category</h5><div class="sub">Pick the admin's category first. Your own category sits inside it, so search, tax and offers line up</div></div><div class="sv-body row g-3">
                    <div class="col-md-6"><label class="form-label">Admin category <span class="text-danger">*</span></label>
                        <select name="global_category_id" id="gcat" class="form-select @error('global_category_id') is-invalid @enderror"><option value="">Select category</option>@foreach($globalCategories as $gc)<option value="{{ $gc->id }}" @selected((string) $selGlobal === (string) $gc->id)>{{ $gc->name }}</option>@endforeach</select>
                        @error('global_category_id')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
                    <div class="col-md-6"><label class="form-label">Admin subcategory <small class="text-muted">(optional)</small></label>
                        <select name="global_subcategory_id" id="gsub" class="form-select @error('global_subcategory_id') is-invalid @enderror" data-selected="{{ $selSub }}"><option value="">None</option></select>
                        @error('global_subcategory_id')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
                    <div class="col-12"><div class="small text-muted" id="rates"></div></div>
                </div></div>

                <div class="sv-surface"><div class="sv-head"><h5>2. Your own category</h5><div class="sub">Only your customers see it, inside your store. It never becomes a home section or header</div></div><div class="sv-body row g-3">
                    <div class="col-md-6"><label class="form-label">Sits under</label>
                        <select name="parent_id" id="parent" class="form-select @error('parent_id') is-invalid @enderror" @disabled($hasChildren)>
                            <option value="">Main category (top level)</option>
                            @foreach($mains as $m)<option value="{{ $m->id }}" @selected((string) $selParent === (string) $m->id)>{{ $m->name }}</option>@endforeach
                        </select>
                        @if($hasChildren)<div class="form-text">It has subcategories, so it stays a main category.</div>@else<div class="form-text">Pick one of your categories to make this a subcategory.</div>@endif
                        @error('parent_id')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror</div>
                    <div class="col-md-6"><label class="form-label">Name <span class="text-danger">*</span></label>
                        <input type="text" name="name" id="cname" value="{{ old('name', $category->name) }}" maxlength="255" required class="form-control @error('name') is-invalid @enderror" placeholder="{{ $isFood ? 'e.g. Starters, Biryani, Desserts' : 'e.g. Fresh fruits, Dairy' }}">
                        @error('name')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
                    @if($isFood)
                    <div class="col-md-6"><label class="form-label">Cuisine <span class="text-danger">*</span></label>
                        <select name="cuisine_id" id="cuisine" class="form-select @error('cuisine_id') is-invalid @enderror" required><option value="">Select cuisine</option>@foreach($cuisines as $cu)<option value="{{ $cu->id }}" @selected((string) $selCuisine === (string) $cu->id)>{{ $cu->name }}</option>@endforeach</select>
                        <div class="form-text">Every category of a restaurant belongs to a cuisine. It is how guests filter your menu.</div>
                        @error('cuisine_id')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror</div>
                    @endif
                    <div class="col-md-3"><label class="form-label">Position</label><input type="number" min="0" max="9999" name="display_order" value="{{ old('display_order', $category->display_order ?? 0) }}" class="form-control"><div class="form-text">Smaller comes first.</div></div>
                    <div class="col-md-3 d-flex align-items-end pb-2"><div class="form-check form-switch"><input class="form-check-input" type="checkbox" name="is_active" value="1" id="isActive" @checked(old('is_active', $isEdit ? $category->is_active : true))><label class="form-check-label" for="isActive">Shown</label></div></div>
                </div></div>
            </div>
            <div class="col-lg-4">
                <div class="sv-surface mb-3"><div class="sv-head"><h5>Picture</h5></div><div class="sv-body">
                    @if($img)<div class="mb-2"><img src="{{ $img }}" alt="" class="rounded border" style="max-width:100%;max-height:120px;object-fit:cover"></div>@endif
                    <input type="file" name="image" class="form-control @error('image') is-invalid @enderror" accept="image/*">
                    @error('image')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    <div class="form-text">Square works best. JPG, PNG or WebP up to 2 MB.</div>
                </div></div>
                <div class="sv-surface"><div class="sv-body"><button class="btn btn-pc w-100 btn-lg">{{ $isEdit ? 'Save changes' : 'Create category' }}</button><a href="{{ route('restaurant.categories.index') }}" class="btn btn-light w-100 mt-2">Cancel</a></div></div>
            </div>
        </div>
    </form>
</div>
@endsection

@section('scripts')
<script>
(function () {
  const cats = @json($payload), mains = @json($mainsPayload), gc = document.getElementById('gcat'), gs = document.getElementById('gsub'), rates = document.getElementById('rates'), parent = document.getElementById('parent'), cuisine = document.getElementById('cuisine');
  function paint() {
    const c = cats.find(x => String(x.id) === String(gc.value)); const k = c && c.subcategories.find(x => String(x.id) === String(gs.value));
    const r = k || c;
    rates.textContent = r ? 'Tax ' + (r.tax ?? 0) + '% · Commission ' + (r.commission ?? 0) + '% (from the admin category)' : '';
  }
  function subs() {
    const sel = gs.value || gs.dataset.selected || ''; const c = cats.find(x => String(x.id) === String(gc.value));
    gs.innerHTML = '<option value="">None</option>';
    (c ? c.subcategories : []).forEach(k => { const o = document.createElement('option'); o.value = k.id; o.textContent = k.name; o.selected = String(k.id) === String(sel); gs.appendChild(o); });
    paint();
  }
  // a subcategory inherits its parent's admin category and cuisine
  function inherit() {
    const m = mains.find(x => String(x.id) === String(parent.value)); if (!m) { gc.disabled = false; return; }
    gc.value = m.global || ''; gs.dataset.selected = m.sub || ''; subs();
    if (cuisine && m.cuisine && !cuisine.value) cuisine.value = m.cuisine;
  }
  gc.addEventListener('change', () => { gs.dataset.selected = ''; subs(); }); gs.addEventListener('change', paint);
  if (parent) parent.addEventListener('change', inherit);
  subs();
})();
</script>
@endsection
