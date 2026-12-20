@php
    $selectedCategoryIds = old('category_ids', $homePromo->category_ids ?? []);
    $selectedMenuItemIds = old('menu_item_ids', $homePromo->menu_item_ids ?? []);
@endphp

<div class="row g-4">
    <div class="col-lg-8">
        <div class="table-card h-100">
            <div class="card-header bg-transparent"><h5 class="mb-0 fw-bold">Promo Details</h5></div>
            <div class="p-4">
                <div class="row g-3">
                    <div class="col-md-6">
                        <label class="form-label fw-semibold">Service</label>
                        <select name="service_type" id="home_promo_service_type" class="form-select @error('service_type') is-invalid @enderror" data-create-mode="{{ $homePromo->exists ? '0' : '1' }}" @disabled($homePromo->exists) required>
                            @foreach(($services ?? collect()) as $service)
                                <option value="{{ $service->slug }}" @selected(old('service_type', $serviceType ?? 'grocery') === $service->slug)>{{ $service->name }}</option>
                            @endforeach
                        </select>
                        @if($homePromo->exists)
                            <input type="hidden" name="service_type" value="{{ $serviceType }}">
                        @endif
                        @error('service_type')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <div class="col-md-6">
                        <label class="form-label fw-semibold">Promo Name</label>
                        <input type="text" name="name" class="form-control @error('name') is-invalid @enderror" value="{{ old('name', $homePromo->name) }}" required>
                        @error('name')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <div class="col-md-8">
                        <label class="form-label fw-semibold">Promo Image</label>
                        <input type="file" name="promo_image" class="form-control @error('promo_image') is-invalid @enderror" accept="image/*" @required(! $homePromo->exists)>
                        <div class="form-text">Use a wide image for best home-card display.</div>
                        @if($homePromo->promo_image_url)
                            <div class="mt-3 rounded-3 overflow-hidden border bg-light" style="max-width: 360px; aspect-ratio: 16/7;">
                                <img src="{{ $homePromo->promo_image_url }}" class="w-100 h-100" style="object-fit: cover;" alt="{{ $homePromo->name }}">
                            </div>
                            <div class="form-check mt-2">
                                <input type="checkbox" class="form-check-input" id="remove_promo_image" name="remove_promo_image" value="1" @checked(old('remove_promo_image'))>
                                <label class="form-check-label" for="remove_promo_image">Remove current image</label>
                            </div>
                        @endif
                        @error('promo_image')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <div class="col-md-4">
                        <label class="form-label fw-semibold">Sort Order</label>
                        <input type="number" name="display_order" min="0" class="form-control @error('display_order') is-invalid @enderror" value="{{ old('display_order', $homePromo->display_order ?? 0) }}">
                        @error('display_order')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        <div class="form-check form-switch mt-4">
                            <input class="form-check-input" type="checkbox" role="switch" id="is_active" name="is_active" value="1" @checked(old('is_active', $homePromo->is_active ?? true))>
                            <label class="form-check-label fw-semibold" for="is_active">Active</label>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
    <div class="col-lg-4">
        <div class="table-card h-100">
            <div class="card-header bg-transparent"><h5 class="mb-0 fw-bold">Tap Destination</h5></div>
            <div class="p-4 text-muted small">
                Select categories, products, or both. Customer tap opens only the mapped items for this promo and service.
            </div>
        </div>
    </div>
</div>

<div class="table-card mt-4">
    <div class="card-header bg-transparent"><h5 class="mb-0 fw-bold">Mapped Content</h5></div>
    <div class="p-4 row g-4">
        <div class="col-lg-6">
            <label class="form-label fw-semibold">Categories & Subcategories</label>
            <select name="category_ids[]" class="form-select @error('category_ids') is-invalid @enderror" multiple size="12" data-promo-category-select>
                @forelse($globalCategories as $category)
                    <option value="{{ $category->id }}" data-kind="category" data-category-id="{{ $category->id }}" data-category-name="{{ strtolower($category->name) }}" @selected(in_array($category->id, $selectedCategoryIds))>{{ $category->name }}</option>
                    @foreach($category->children as $child)
                        <option value="{{ $child->id }}" data-kind="subcategory" data-category-id="{{ $category->id }}" data-category-name="{{ strtolower($category->name) }}" data-subcategory-id="{{ $child->id }}" data-subcategory-name="{{ strtolower($child->name) }}" @selected(in_array($child->id, $selectedCategoryIds))>{{ $category->name }} / {{ $child->name }}</option>
                    @endforeach
                @empty
                    <option disabled>No categories found.</option>
                @endforelse
            </select>
            @error('category_ids')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
        </div>
        <div class="col-lg-6">
            <label class="form-label fw-semibold">Products / Items</label>
            <input type="search" class="form-control mb-2" placeholder="Search visible options" data-promo-item-search>
            <select name="menu_item_ids[]" class="form-select @error('menu_item_ids') is-invalid @enderror" multiple size="12" data-promo-item-select>
                @forelse($menuItems as $item)
                    <option value="{{ $item->id }}" data-category-id="{{ $item->global_category_id }}" data-subcategory-id="{{ $item->global_subcategory_id }}" data-category-name="{{ strtolower($item->category_name ?: '') }}" data-subcategory-name="{{ strtolower($item->subcategory_name ?: '') }}" data-label="{{ strtolower(($item->category_name ?: 'Uncategorized').' '.($item->subcategory_name ?: '').' '.$item->name) }}" @selected(in_array($item->id, $selectedMenuItemIds))>
                        {{ $item->category_name ?: 'Uncategorized' }} @if($item->subcategory_name) / {{ $item->subcategory_name }} @endif - {{ $item->name }} @if(! $item->is_active) (inactive) @endif
                    </option>
                @empty
                    <option disabled>No items found.</option>
                @endforelse
            </select>
            @error('menu_item_ids')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
        </div>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function () {
    const serviceSelect = document.getElementById('home_promo_service_type');
    serviceSelect?.addEventListener('change', function () {
        if (serviceSelect.dataset.createMode !== '1') return;
        const url = new URL(@json(route('admin.home-promos.create')), window.location.origin);
        url.searchParams.set('service_type', serviceSelect.value);
        window.location.assign(url.toString());
    });

    const categorySelect = document.querySelector('[data-promo-category-select]');
    const search = document.querySelector('[data-promo-item-search]');
    const select = document.querySelector('[data-promo-item-select]');
    const options = Array.from(select?.options || []);

    function syncVisiblePromoItems() {
        const query = (search?.value || '').trim().toLowerCase();
        const selectedCategories = Array.from(categorySelect?.selectedOptions || []);
        const categoryIds = new Set(selectedCategories
            .filter((option) => option.dataset.kind === 'category')
            .map((option) => option.dataset.categoryId || option.value)
            .filter(Boolean));
        const subcategoryIds = new Set(selectedCategories
            .filter((option) => option.dataset.kind === 'subcategory')
            .map((option) => option.dataset.subcategoryId || option.value)
            .filter(Boolean));
        const categoryNames = new Set(selectedCategories
            .filter((option) => option.dataset.kind === 'category')
            .map((option) => option.dataset.categoryName || '')
            .filter(Boolean));
        const subcategoryNames = new Set(selectedCategories
            .filter((option) => option.dataset.kind === 'subcategory')
            .map((option) => option.dataset.subcategoryName || '')
            .filter(Boolean));
        const hasCategoryFilter = categoryIds.size > 0 || subcategoryIds.size > 0 || categoryNames.size > 0 || subcategoryNames.size > 0;

        options.forEach((option) => {
            if (!option.value) return;
            const label = option.dataset.label || option.textContent.toLowerCase();
            const matchesSearch = query === '' || label.includes(query);
            const itemCategoryId = option.dataset.categoryId || '';
            const itemSubcategoryId = option.dataset.subcategoryId || '';
            const itemCategoryName = option.dataset.categoryName || '';
            const itemSubcategoryName = option.dataset.subcategoryName || '';
            const matchesCategory = !hasCategoryFilter
                || categoryIds.has(itemCategoryId)
                || subcategoryIds.has(itemSubcategoryId)
                || categoryNames.has(itemCategoryName)
                || subcategoryNames.has(itemSubcategoryName);
            option.hidden = !(matchesSearch && matchesCategory) && !option.selected;
        });
    }

    search?.addEventListener('input', syncVisiblePromoItems);
    categorySelect?.addEventListener('change', syncVisiblePromoItems);
    syncVisiblePromoItems();
});
</script>