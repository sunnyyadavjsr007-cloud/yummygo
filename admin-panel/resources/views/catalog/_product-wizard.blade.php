@php
    $isStore = ($mode ?? 'admin') === 'store';
    $isEdit = $product->exists;
    $isFood = $serviceType === 'food';
    $isProductService = ! $isFood;
    $svc = $isStore ? null : $services->firstWhere('slug', $serviceType);
    $needsApproval = $isStore && $serviceType === 'grocery' && ! $isEdit;
    $currencySymbol = App\Models\AppSetting::sanitizedCurrencySymbol();
    $currencyDecimals = App\Models\AppSetting::currencyDecimals();
    $priceStep = number_format(1 / pow(10, $currencyDecimals), $currencyDecimals, '.', '');
    $images = collect($product->images ?? []);
    $scheduleText = collect(old('availability_schedule', $product->availability_schedule ?? []))
        ->map(fn ($slot) => trim(($slot['label'] ?? '') . ' | ' . ($slot['start'] ?? '') . ' | ' . ($slot['end'] ?? '') . ' | ' . implode(',', $slot['days'] ?? []), ' |'))->implode("\n");
    $selGlobal = old('global_category_id', $product->category?->global_category_id);
    $selSub = old('global_subcategory_id', $product->category?->global_subcategory_id);
    $globalPayload = $globalCategories->map(fn ($c) => ['id' => $c->id, 'name' => $c->name, 'set' => $c->default_attribute_set_id, 'subcategories' => $c->children->map(fn ($k) => ['id' => $k->id, 'name' => $k->name, 'set' => $k->default_attribute_set_id])->values()])->values();
    $setId = old('attribute_set_id', $product->attribute_set_id);
    $setsPayload = $attributeSets->mapWithKeys(fn ($s) => [$s->id => $s->attributes()->pluck('id')->all()]);
    $attrPayload = $attributes->mapWithKeys(fn ($a) => [$a->id => ['name' => $a->name, 'type' => $a->input_type, 'options' => $a->options ?? [], 'unit' => $a->unit, 'required' => $a->is_required]]);
    $saved = $product->custom_fields ?? [];
    $steps = [$isStore ? ($isFood ? 'Category & type' : 'Category & brand') : 'Service & category', 'Basics & media', ($isFood ? 'Price & options' : 'Price, stock & variants'), 'SEO', 'Review & publish'];
@endphp
<div class="sv-shell">
    <div class="sv-crumb d-flex flex-wrap justify-content-between align-items-center gap-2">
        <div class="path text-muted small">{{ $isStore ? ($isFood ? 'Menu' : 'Products') . ' / ' . ($isEdit ? 'Edit' : 'Add') : 'Catalog / Products' . ($svc ? ' / ' . $svc->name : '') }}</div>
        <a href="{{ $backUrl }}" class="btn btn-light btn-sm"><i class="fas fa-arrow-left me-1"></i> Back</a>
    </div>

    @if($errors->any())<div class="alert alert-danger mb-0"><strong>Please fix the highlighted fields.</strong> {{ $errors->first() }}</div>@endif

    <div class="pw-steps" id="pwSteps">@foreach($steps as $i => $label)<div class="pw-step {{ $i === 0 ? 'on' : '' }}" data-go="{{ $i }}"><span class="n">{{ $i + 1 }}</span><span>{{ $label }}</span></div>@endforeach</div>

    <form method="POST" action="{{ $formAction }}" enctype="multipart/form-data" id="pwForm">
        @csrf @if($isEdit) @method('PUT') @endif
        @unless($isStore)<input type="hidden" name="restaurant_id" value="{{ $restaurant?->id }}">@endunless

        {{-- 1. service and category --}}
        <div class="pw-pane on" data-pane="0"><div class="sv-surface"><div class="sv-head"><h5>1. {{ $steps[0] }}</h5><div class="sub">{{ $isStore ? 'Where this ' . ($isFood ? 'dish' : 'product') . ' sits in your ' . ($isFood ? 'menu' : 'store') : 'Each service has its own form. Pick where this ' . ($isFood ? 'item' : 'product') . ' is sold' }}</div></div><div class="sv-body row g-3">
            @if($isStore)
                @if($needsApproval)<div class="col-12"><div class="alert alert-warning mb-0 py-2"><i class="fas fa-circle-info me-1"></i> New products are checked by admin before customers can see them.</div></div>@endif
                <div class="col-md-6"><label class="form-label">Store</label><input class="form-control" value="{{ $restaurant?->name }}" disabled></div>
                <div class="col-md-6"><label class="form-label">Status</label><input class="form-control" value="{{ $isEdit ? ucfirst($product->approval_status ?? 'approved') : ($needsApproval ? 'Pending admin approval' : 'Live once saved') }}" disabled></div>
            @endif
            @if(! $isStore && ! $isEdit)
                <div class="col-12"><label class="form-label">Service</label><div class="d-flex flex-wrap gap-2">@foreach($services as $s)<a href="{{ route('admin.products.create', ['service_type' => $s->slug]) }}" class="btn btn-sm rounded-pill {{ $s->slug === $serviceType ? 'btn-pc' : 'btn-soft' }}">{{ $s->name }}</a>@endforeach</div></div>
            @endif
            @unless($isStore)
            <div class="col-md-6"><label class="form-label">Store</label>
                @if($isEdit)<input class="form-control" value="{{ $restaurant?->name }}" disabled>
                @else<select class="form-select" onchange="location.href='{{ route('admin.products.create') }}?service_type={{ $serviceType }}&store_id='+this.value">@foreach($stores as $st)<option value="{{ $st->id }}" @selected($restaurant?->id === $st->id)>{{ $st->name }}</option>@endforeach</select>
                    @if($stores->isEmpty())<div class="form-text text-danger">There is no {{ $svc?->name }} store yet. Add a store first.</div>@endif @endif</div>
            <div class="col-md-6"><label class="form-label">Approval</label><select name="approval_status" class="form-select">@foreach(['approved', 'pending', 'rejected'] as $a)<option value="{{ $a }}" @selected(old('approval_status', $product->approval_status ?? 'approved') === $a)>{{ ucfirst($a) }}</option>@endforeach</select></div>
            @endunless
            @if($isStore)
                <div class="d-none">            <div class="col-md-6"><label class="form-label">Category</label><select name="global_category_id" class="form-select" id="gcat"><option value="">Use store category</option>@foreach($globalCategories as $gc)<option value="{{ $gc->id }}" @selected((string) $selGlobal === (string) $gc->id)>{{ $gc->name }}</option>@endforeach</select></div>            <div class="col-md-6"><label class="form-label">Sub category</label><select name="global_subcategory_id" class="form-select" id="gsub" data-selected="{{ $selSub }}"><option value="">Select sub category</option></select></div></div>
                <div class="col-md-6" id="storeCatBox"><label class="form-label">My category <span class="text-danger">*</span></label>
                    <select name="category_id" id="myCat" class="form-select @error('category_id') is-invalid @enderror" required><option value="">Select your category</option>@foreach($categories as $c)<option value="{{ $c->id }}" data-global="{{ $c->globalCategory?->name }}{{ $c->globalSubcategory ? ' › ' . $c->globalSubcategory->name : '' }}" data-cuisine="{{ $c->cuisine_id }}" @selected((int) old('category_id', $product->category_id) === $c->id)>{{ $c->parent_id ? '— ' : '' }}{{ $c->path_name }}</option>@endforeach</select>
                    @error('category_id')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    @if($categories->isEmpty())<div class="form-text text-danger">You have no categories yet. <a href="{{ route('restaurant.categories.create') }}">Create one first</a>, filed under an admin category.</div>
                    @else<div class="form-text" id="myCatMap">Pick one of your own categories. <a href="{{ route('restaurant.categories.create') }}" target="_blank">Add a category</a></div>@endif</div>
            @else
            <div class="col-md-6"><label class="form-label">Category</label><select name="global_category_id" class="form-select" id="gcat"><option value="">Use store category</option>@foreach($globalCategories as $gc)<option value="{{ $gc->id }}" @selected((string) $selGlobal === (string) $gc->id)>{{ $gc->name }}</option>@endforeach</select></div>
            <div class="col-md-6"><label class="form-label">Sub category</label><select name="global_subcategory_id" class="form-select" id="gsub" data-selected="{{ $selSub }}"><option value="">Select sub category</option></select></div>
            <div class="col-md-6" id="storeCatBox"><label class="form-label">Store category</label><select name="category_id" class="form-select"><option value="">Uncategorized</option>@foreach($categories as $c)<option value="{{ $c->id }}" @selected((int) old('category_id', $product->category_id) === $c->id)>{{ $c->name }}</option>@endforeach</select><div class="form-text">Choosing a category above creates the matching store category for you.</div></div>
            @endif
            @if($isProductService)
                <div class="col-md-6"><label class="form-label">Brand</label><select name="brand_id" class="form-select"><option value="">No brand</option>@foreach($brands as $b)<option value="{{ $b->id }}" @selected((int) old('brand_id', $product->brand_id) === $b->id)>{{ $b->name }}</option>@endforeach</select></div>
            @else
                <div class="col-md-3"><label class="form-label">Cuisine</label><select name="cuisine_id" class="form-select"><option value="">No cuisine</option>@foreach($cuisines as $c)<option value="{{ $c->id }}" @selected((int) old('cuisine_id', $product->cuisine_id) === $c->id)>{{ $c->name }}</option>@endforeach</select></div>
                <div class="col-md-3"><label class="form-label">Food type</label><select name="food_type" class="form-select">@foreach(['veg' => 'Veg', 'egg' => 'Egg', 'non_veg' => 'Non-veg'] as $k => $l)<option value="{{ $k }}" @selected(old('food_type', $product->food_type) === $k)>{{ $l }}</option>@endforeach</select></div>
            @endif
        </div></div></div>

        {{-- 2. basics and media --}}
        <div class="pw-pane" data-pane="1"><div class="row g-3"><div class="col-lg-8"><div class="sv-surface"><div class="sv-head"><h5>2. Basics</h5></div><div class="sv-body row g-3">
            <div class="col-md-8"><label class="form-label">Name</label><input name="name" id="pname" value="{{ old('name', $product->name) }}" required maxlength="255" class="form-control @error('name') is-invalid @enderror" placeholder="{{ $isFood ? 'e.g. Paneer Butter Masala' : 'e.g. Aashirvaad Atta 5 kg' }}">@error('name')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
            <div class="col-md-4"><label class="form-label">SKU</label><input name="sku" value="{{ old('sku', $product->sku) }}" maxlength="100" class="form-control"></div>
            @if($isProductService)
                <div class="col-md-4"><label class="form-label">Barcode</label><input name="barcode" value="{{ old('barcode', $product->barcode) }}" maxlength="64" class="form-control"></div>
                <div class="col-md-4"><label class="form-label">Unit / pack size</label><input name="unit" value="{{ old('unit', $product->unit) }}" maxlength="40" class="form-control" placeholder="500 g, 1 L, pack of 6"></div>
            @endif
            <div class="col-12"><label class="form-label">Description</label><textarea name="description" rows="4" class="form-control" placeholder="{{ $isFood ? 'Ingredients, flavour and serving details' : 'Pack size, quality and product details' }}">{{ old('description', $product->description) }}</textarea></div>
            <div class="col-md-6"><label class="form-label">Tags</label><input name="tags_text" value="{{ old('tags_text', implode(', ', $product->tags ?? [])) }}" class="form-control" placeholder="bestseller, value"></div>
            <div class="col-12 d-flex flex-wrap gap-4">
                @foreach(array_filter(['is_bestseller' => 'Bestseller', 'is_recommended' => 'Recommended', 'is_new' => 'New', 'is_spicy' => $isFood ? 'Spicy' : null, 'is_combo' => $isFood ? 'Combo' : null]) as $f => $l)
                    <div class="form-check form-switch"><input type="checkbox" class="form-check-input" name="{{ $f }}" value="1" id="{{ $f }}" @checked(old($f, $product->{$f}))><label class="form-check-label" for="{{ $f }}">{{ $l }}</label></div>
                @endforeach
            </div>
        </div></div>
        <div class="sv-surface mt-3"><div class="sv-head"><h5>Attributes</h5><div class="sub">{{ $attributeSets->isEmpty() ? 'No attribute set exists for this service yet' : 'Pick a set to ask the questions that kind of product needs' }}</div></div><div class="sv-body">
            <div class="row g-3"><div class="col-md-6"><label class="form-label">Attribute set</label><select name="attribute_set_id" id="aset" class="form-select"><option value="">None</option>@foreach($attributeSets as $s)<option value="{{ $s->id }}" @selected((string) $setId === (string) $s->id)>{{ $s->name }}</option>@endforeach</select></div></div>
            <div class="row g-3 mt-1" id="attrFields"></div>
            <div class="form-text mt-2">Answers show on the product page in the app and on the web.@unless($isStore) <a href="{{ route('admin.attributes.index') }}" target="_blank">Manage attributes</a>@endunless</div>
        </div></div></div>
        <div class="col-lg-4"><div class="sv-surface"><div class="sv-head"><h5>Pictures</h5><div class="sub">The first picture is the main one</div></div><div class="sv-body">
            @if($images->isNotEmpty())<div class="d-flex flex-wrap gap-2 mb-3">@foreach($images as $img)<label class="text-center small"><img class="pw-thumb" src="{{ \Illuminate\Support\Str::startsWith($img, 'http') ? $img : App\Services\MediaStorage::url($img) }}" alt=""><br><input type="checkbox" name="existing_images[]" value="{{ $img }}" checked> keep</label>@endforeach</div>@endif
            <label class="form-label">Add pictures</label><input type="file" name="gallery[]" multiple accept="image/*" class="form-control mb-3">
            <label class="form-label">Or paste picture links</label><textarea name="gallery_urls_text" rows="3" class="form-control" placeholder="One link per line">{{ old('gallery_urls_text') }}</textarea>
            <div class="form-text">Up to 10 pictures, 4 MB each.</div>
        </div></div></div></div></div>

        {{-- 3. price, stock and variants --}}
        <div class="pw-pane" data-pane="2"><div class="sv-surface"><div class="sv-head"><h5>3. {{ $steps[2] }}</h5></div><div class="sv-body row g-3">
            <div class="col-md-4"><label class="form-label">Price</label><div class="input-group"><span class="input-group-text">{{ $currencySymbol }}</span><input type="number" step="{{ $priceStep }}" min="0" name="price" id="pprice" value="{{ old('price', $product->price) }}" class="form-control @error('price') is-invalid @enderror" required></div>@error('price')<div class="text-danger small">{{ $message }}</div>@enderror</div>
            <div class="col-md-4"><label class="form-label">Discounted price</label><div class="input-group"><span class="input-group-text">{{ $currencySymbol }}</span><input type="number" step="{{ $priceStep }}" min="0" name="discounted_price" value="{{ old('discounted_price', $product->discounted_price) }}" class="form-control @error('discounted_price') is-invalid @enderror"></div>@error('discounted_price')<div class="text-danger small">{{ $message }}</div>@enderror</div>
            <div class="col-md-4"><label class="form-label">{{ $isFood ? 'Preparation minutes' : 'Fulfilment minutes' }}</label><input type="number" min="1" max="120" name="preparation_time" value="{{ old('preparation_time', $product->preparation_time ?? 15) }}" class="form-control"></div>
            @if($isProductService)
                <div class="col-md-4"><label class="form-label">Stock quantity</label><input type="number" min="0" name="stock_quantity" value="{{ old('stock_quantity', $product->stock_quantity ?? 0) }}" class="form-control"></div>
                <div class="col-md-8 d-flex flex-wrap align-items-end gap-4 pb-2">
                    <div class="form-check form-switch"><input type="checkbox" class="form-check-input" name="track_inventory" value="1" id="track" @checked(old('track_inventory', $product->track_inventory))><label class="form-check-label" for="track">Track stock (stops selling at zero)</label></div>
                    <div class="form-check form-switch"><input type="checkbox" class="form-check-input" name="replacement_available" value="1" id="repl" @checked(old('replacement_available', $product->replacement_available))><label class="form-check-label" for="repl">Replacement available</label></div>
                </div>
                <div class="col-12"><label class="form-label">Replacement policy</label><textarea name="replacement_policy" rows="2" class="form-control" placeholder="Replacement terms for this product">{{ old('replacement_policy', $product->replacement_policy) }}</textarea></div>
            @endif
            <div class="col-12"><label class="form-label">Availability schedule</label><textarea name="availability_schedule_text" rows="2" class="form-control" placeholder="Morning | 06:00 | 12:00 | monday,tuesday">{{ old('availability_schedule_text', $scheduleText) }}</textarea><div class="form-text">Leave empty to sell all day.</div></div>
            <div class="col-12">
                @include('restaurant.menu.partials.customization-fields', ['variants' => $product->variants ?? [], 'add_ons' => $product->add_ons ?? [], 'optionIdPrefix' => ($isStore ? 'store_product_' : 'admin_product_')])
                @if($isProductService)
                    @include('restaurant.menu.partials.product-extra-fields', ['custom_fields' => array_diff_key($product->custom_fields ?? [], $attributes->pluck('name', 'name')->all()), 'color_variants' => $product->color_variants ?? []])
                @endif
            </div>
        </div></div></div>

        {{-- 4. seo --}}
        <div class="pw-pane" data-pane="3"><div class="row g-3"><div class="col-lg-7"><div class="sv-surface"><div class="sv-head"><h5>4. Search engine optimisation</h5><div class="sub">How the page looks in search results on the web</div></div><div class="sv-body row g-3">
            <div class="col-12"><label class="form-label">Page title</label><input name="seo_title" id="seot" value="{{ old('seo_title', $product->seo_title) }}" maxlength="190" class="form-control" placeholder="Defaults to the name"></div>
            <div class="col-12"><label class="form-label">Description</label><textarea name="seo_description" id="seod" rows="3" maxlength="400" class="form-control">{{ old('seo_description', $product->seo_description) }}</textarea></div>
            <div class="col-12"><label class="form-label">URL slug</label><input name="slug" id="pslug" value="{{ old('slug', $product->slug) }}" maxlength="190" class="form-control" placeholder="Made from the name"></div>
        </div></div></div><div class="col-lg-5"><div class="sv-surface"><div class="sv-head"><h5>Search preview</h5></div><div class="sv-body"><div class="small text-muted" id="pvUrl"></div><div class="fw-bold" style="color:#1a0dab;font-size:1.05rem" id="pvTitle"></div><div class="small" id="pvDesc"></div></div></div></div></div></div>

        {{-- 5. review --}}
        <div class="pw-pane" data-pane="4"><div class="sv-surface"><div class="sv-head"><h5>5. Review &amp; publish</h5></div><div class="sv-body">
            <dl class="sv-kv mb-3" id="reviewList"></dl>
            <div class="form-check form-switch mb-3"><input type="checkbox" class="form-check-input" name="is_available" value="1" id="avail" @checked(old('is_available', $product->is_available ?? true))><label class="form-check-label" for="avail">Available to customers</label></div>
            <button class="btn btn-pc btn-lg"><i class="fas fa-save me-2"></i>{{ $isEdit ? 'Save changes' : 'Create ' . ($isFood ? 'menu item' : 'product') }}</button>
        </div></div></div>

        <div class="d-flex justify-content-between mt-3"><button type="button" class="btn btn-light" id="pwPrev">Back</button><button type="button" class="btn btn-pc" id="pwNext">Next</button></div>
    </form>
</div>
