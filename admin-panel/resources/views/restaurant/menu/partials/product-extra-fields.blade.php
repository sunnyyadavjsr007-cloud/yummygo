@php
    $customFieldRows = collect(old('custom_fields', $custom_fields ?? []))
        ->map(function ($value, $key) {
            if (is_array($value)) {
                return [
                    'key' => $value['key'] ?? '',
                    'value' => $value['value'] ?? '',
                ];
            }

            return ['key' => $key, 'value' => $value];
        })
        ->filter(fn ($row) => trim((string) $row['key']) !== '' || trim((string) $row['value']) !== '')
        ->values()
        ->all();

    $colorVariantRows = collect(old('color_variants', $color_variants ?? []))
        ->map(function ($variant) {
            if (! is_array($variant)) {
                return null;
            }

            return [
                'name' => $variant['name'] ?? '',
                'hex' => $variant['hex'] ?? '#ffffff',
                'image' => $variant['image_url'] ?? (isset($variant['image']) ? \App\Services\MediaStorage::url($variant['image']) : ''),
                'price_mode' => $variant['price_mode'] ?? 'same',
                'price' => $variant['price'] ?? '',
                'is_available' => array_key_exists('is_available', $variant) ? (bool) $variant['is_available'] : true,
            ];
        })
        ->filter()
        ->values()
        ->all();
@endphp

<div class="mt-4 product-extra-editor">
    <div class="d-flex align-items-start justify-content-between gap-3 mb-2">
        <div>
            <label class="form-label fw-semibold mb-1">Product Custom Fields</label>
            <small class="text-muted d-block">Shown on the product details screen as specifications.</small>
        </div>
        <button type="button" class="btn btn-sm btn-outline-primary rounded-3" data-add-custom-field>
            <i class="fas fa-plus me-1"></i>Add Field
        </button>
    </div>
    <div class="d-grid gap-2" data-custom-field-list></div>
    <script type="application/json" data-custom-field-initial>@json($customFieldRows)</script>
</div>

<div class="mt-4 color-variant-editor">
    <div class="d-flex align-items-start justify-content-between gap-3 mb-2">
        <div>
            <label class="form-label fw-semibold mb-1">Color Variants</label>
            <small class="text-muted d-block">Each color can use the product price or a custom price, with an optional uploaded image.</small>
        </div>
        <button type="button" class="btn btn-sm btn-outline-primary rounded-3" data-add-color-variant>
            <i class="fas fa-plus me-1"></i>Add Color
        </button>
    </div>
    <div class="d-grid gap-2" data-color-variant-list></div>
    <script type="application/json" data-color-variant-initial>@json($colorVariantRows)</script>
</div>

@once
    <script>
        document.addEventListener('DOMContentLoaded', function () {
            const escapeHtml = (value) => String(value ?? '')
                .replace(/&/g, '&amp;')
                .replace(/</g, '&lt;')
                .replace(/>/g, '&gt;')
                .replace(/"/g, '&quot;')
                .replace(/'/g, '&#039;');

            document.querySelectorAll('.product-extra-editor').forEach((editor) => {
                const list = editor.querySelector('[data-custom-field-list]');
                const addButton = editor.querySelector('[data-add-custom-field]');
                const initial = JSON.parse(editor.querySelector('[data-custom-field-initial]')?.textContent || '[]');
                let nextIndex = 0;

                const renderEmpty = () => {
                    if (list.children.length) return;
                    list.innerHTML = '<div class="text-muted small border rounded-3 p-3" data-custom-field-empty style="background: rgba(148, 163, 184, 0.08);">No custom fields added.</div>';
                };

                const addRow = (row = {}) => {
                    list.querySelector('[data-custom-field-empty]')?.remove();
                    const wrapper = document.createElement('div');
                    wrapper.innerHTML = `
                        <div class="border rounded-3 p-3" data-custom-field-row style="background: rgba(148, 163, 184, 0.08);">
                            <div class="row g-2 align-items-end">
                                <div class="col-md-5">
                                    <label class="form-label small fw-semibold">Field</label>
                                    <input type="text" name="custom_fields[${nextIndex}][key]" class="form-control" value="${escapeHtml(row.key)}" placeholder="Capacity">
                                </div>
                                <div class="col-md-6">
                                    <label class="form-label small fw-semibold">Value</label>
                                    <input type="text" name="custom_fields[${nextIndex}][value]" class="form-control" value="${escapeHtml(row.value)}" placeholder="1.2 L">
                                </div>
                                <div class="col-md-1 text-end">
                                    <button type="button" class="btn btn-sm btn-outline-danger rounded-3" data-remove-custom-field><i class="fas fa-times"></i></button>
                                </div>
                            </div>
                        </div>
                    `.trim();
                    list.appendChild(wrapper.firstElementChild);
                    nextIndex += 1;
                };

                initial.forEach(addRow);
                renderEmpty();
                addButton?.addEventListener('click', () => addRow());
                list.addEventListener('click', (event) => {
                    const button = event.target.closest('[data-remove-custom-field]');
                    if (!button) return;
                    button.closest('[data-custom-field-row]').remove();
                    renderEmpty();
                });
            });

            document.querySelectorAll('.color-variant-editor').forEach((editor) => {
                const list = editor.querySelector('[data-color-variant-list]');
                const addButton = editor.querySelector('[data-add-color-variant]');
                const initial = JSON.parse(editor.querySelector('[data-color-variant-initial]')?.textContent || '[]');
                let nextIndex = 0;

                const renderEmpty = () => {
                    if (list.children.length) return;
                    list.innerHTML = '<div class="text-muted small border rounded-3 p-3" data-color-empty style="background: rgba(148, 163, 184, 0.08);">No color variants added.</div>';
                };

                const addRow = (row = {}) => {
                    list.querySelector('[data-color-empty]')?.remove();
                    const isCustom = (row.price_mode || 'same') === 'custom';
                    const isAvailable = row.is_available !== false && row.is_available !== 0 && row.is_available !== '0';
                    const wrapper = document.createElement('div');
                    wrapper.innerHTML = `
                        <div class="border rounded-3 p-3" data-color-row style="background: rgba(148, 163, 184, 0.08);">
                            <div class="row g-2 align-items-start">
                                <div class="col-md-3">
                                    <label class="form-label small fw-semibold">Color Name</label>
                                    <input type="text" name="color_variants[${nextIndex}][name]" class="form-control" value="${escapeHtml(row.name)}" placeholder="Black">
                                </div>
                                <div class="col-md-2">
                                    <label class="form-label small fw-semibold">Color</label>
                                    <input type="color" name="color_variants[${nextIndex}][hex]" class="form-control form-control-color w-100" value="${escapeHtml(row.hex || '#ffffff')}">
                                </div>
                                <div class="col-md-3">
                                    <label class="form-label small fw-semibold">Image</label>
                                    <input type="file" name="color_variant_images[${nextIndex}]" class="form-control" accept="image/*">
                                    ${row.image ? `<small class="d-block mt-1"><a href="${escapeHtml(row.image)}" target="_blank">Current image</a></small>` : ''}
                                    <input type="hidden" name="color_variants[${nextIndex}][existing_image]" value="${escapeHtml(row.image)}">
                                </div>
                                <div class="col-md-2">
                                    <label class="form-label small fw-semibold">Price</label>
                                    <select name="color_variants[${nextIndex}][price_mode]" class="form-select" data-price-mode>
                                        <option value="same" ${isCustom ? '' : 'selected'}>Same</option>
                                        <option value="custom" ${isCustom ? 'selected' : ''}>Custom</option>
                                    </select>
                                </div>
                                <div class="col-md-1">
                                    <label class="form-label small fw-semibold">Amount</label>
                                    <input type="number" name="color_variants[${nextIndex}][price]" class="form-control" value="${escapeHtml(row.price)}" min="0" step="{{ $priceStep ?? '0.01' }}" ${isCustom ? '' : 'disabled'} data-color-price>
                                </div>
                                <div class="col-md-1 text-end">
                                    <button type="button" class="btn btn-sm btn-outline-danger rounded-3 mt-md-4" data-remove-color><i class="fas fa-times"></i></button>
                                </div>
                            </div>
                            <div class="form-check form-switch mt-2">
                                <input type="hidden" name="color_variants[${nextIndex}][is_available]" value="0">
                                <input type="checkbox" name="color_variants[${nextIndex}][is_available]" value="1" class="form-check-input" ${isAvailable ? 'checked' : ''}>
                                <label class="form-check-label small fw-semibold">Available to customers</label>
                            </div>
                        </div>
                    `.trim();
                    list.appendChild(wrapper.firstElementChild);
                    nextIndex += 1;
                };

                initial.forEach(addRow);
                renderEmpty();
                addButton?.addEventListener('click', () => addRow({hex: '#ffffff', price_mode: 'same', is_available: true}));
                list.addEventListener('click', (event) => {
                    const removeButton = event.target.closest('[data-remove-color]');
                    if (removeButton) {
                        removeButton.closest('[data-color-row]').remove();
                        renderEmpty();
                        return;
                    }

                    const priceMode = event.target.closest('[data-price-mode]');
                    if (priceMode) {
                        const priceInput = priceMode.closest('[data-color-row]').querySelector('[data-color-price]');
                        priceInput.disabled = priceMode.value !== 'custom';
                        if (priceInput.disabled) priceInput.value = '';
                    }
                });
                list.addEventListener('change', (event) => {
                    if (!event.target.matches('[data-price-mode]')) return;
                    const priceInput = event.target.closest('[data-color-row]').querySelector('[data-color-price]');
                    priceInput.disabled = event.target.value !== 'custom';
                    if (priceInput.disabled) priceInput.value = '';
                });
            });
        });
    </script>
@endonce
