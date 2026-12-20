@extends('layouts.admin')

@section('title', 'Edit Built-in Home Section')
@section('header', 'Edit Built-in Home Section')

@section('content')
@include('admin.home-sections._builder_form_styles')
<div class="home-section-editor-page">
@php
    $backgroundColor = old('background_color', data_get($style, 'background_color', '#FFFFFF'));
    $backgroundOpacity = old('background_opacity', data_get($style, 'background_opacity', 0.88));
    $backgroundImagePath = data_get($style, 'background_image_path');
    $promoCardBlockStyle = old('promo_card_block_style', data_get($style, 'promo_card_block_style', 'block'));
    $promoCardTextVisibility = old('promo_card_text_visibility', data_get($style, 'promo_card_text_visibility', 'show'));
    $selectedSubcategoryIds = collect(old('selected_subcategory_ids', $selectedSubcategoryIds ?? []))->map(fn ($id) => (int) $id)->all();
    $hasExplicitSubcategorySelection = count($selectedSubcategoryIds) > 0;
    $subcategoryMedia = $subcategoryMedia ?? [];
@endphp

<div class="page-header">
    <div class="d-flex justify-content-end align-items-center flex-wrap gap-3">
        <a href="{{ route('admin.home-sections.index', ['service_type' => $serviceType ?? 'grocery']) }}" class="btn btn-outline-secondary">Back</a>
    </div>
</div>

<form method="POST" action="{{ route('admin.home-sections.built-in.content', $token) }}" enctype="multipart/form-data">
    @csrf
    <input type="hidden" name="service_type" value="{{ $serviceType ?? 'grocery' }}">

    <div class="row g-4">
        <div class="col-lg-8">
            <div class="table-card h-100">
                <div class="card-header bg-transparent">
                    <h5 class="mb-0 fw-bold">Section Details</h5>
                </div>
                <div class="p-4">
                    <div class="row g-3">
                        <div class="col-md-6">
                            <label class="form-label fw-semibold">Service</label>
                            <select class="form-select" disabled>
                                @foreach(($services ?? collect()) as $service)
                                    <option value="{{ $service->slug }}" @selected(($serviceType ?? 'grocery') === $service->slug)>{{ $service->name }}</option>
                                @endforeach
                            </select>
                            <div class="form-text">Built-in sections are edited for the selected service only.</div>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label fw-semibold">Section Type</label>
                            <input type="text" class="form-control" value="{{ ucwords(str_replace('_', ' ', $section['type'] ?? $token)) }}" disabled>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label fw-semibold">Section Title</label>
                            <input type="text" name="title" class="form-control @error('title') is-invalid @enderror" value="{{ old('title', $section['title'] ?? '') }}" required>
                            @error('title')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        </div>
                        <div class="col-md-6">
                            <label class="form-label fw-semibold">Token</label>
                            <input type="text" class="form-control" value="{{ $token }}" disabled>
                        </div>
                        <div class="col-12">
                            <label class="form-label fw-semibold">Subtitle</label>
                            <textarea name="subtitle" rows="2" class="form-control @error('subtitle') is-invalid @enderror">{{ old('subtitle', $section['subtitle'] ?? '') }}</textarea>
                            @error('subtitle')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <div class="col-lg-4">
            <div class="table-card h-100">
                <div class="card-header bg-transparent">
                    <h5 class="mb-0 fw-bold">Visual Layout</h5>
                </div>
                <div class="p-4">
                    <div class="mb-3">
                        <label class="form-label fw-semibold">Background Color</label>
                        <input type="text" name="background_color" class="form-control @error('background_color') is-invalid @enderror" value="{{ $backgroundColor }}" placeholder="#FFFFFF">
                        @error('background_color')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <div class="mb-3">
                        <label class="form-label fw-semibold">Image Opacity</label>
                        <input type="number" name="background_opacity" min="0" max="1" step="0.05" class="form-control @error('background_opacity') is-invalid @enderror" value="{{ $backgroundOpacity }}">
                        <div class="form-text">Use 0 for hidden image and 1 for full image visibility.</div>
                        @error('background_opacity')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <div class="mb-3">
                        <label class="form-label fw-semibold">Background Image</label>
                        <input type="file" name="background_image" class="form-control @error('background_image') is-invalid @enderror" accept="image/*">
                        @error('background_image')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        @if($backgroundImagePath)
                            <div class="form-text">Current image: {{ $backgroundImagePath }}</div>
                            <div class="form-check mt-2">
                                <input class="form-check-input" type="checkbox" id="remove_background_image" name="remove_background_image" value="1">
                                <label class="form-check-label" for="remove_background_image">Remove current background image</label>
                            </div>
                        @endif
                    </div>
                    @if(in_array(($section['type'] ?? ''), ['categories', 'promo_category_grid', 'cuisine_grid'], true))
                        <div class="mb-3">
                            <label class="form-label fw-semibold">Promo Card Block</label>
                            <select name="promo_card_block_style" class="form-select @error('promo_card_block_style') is-invalid @enderror">
                                <option value="block" @selected($promoCardBlockStyle === 'block')>With Block</option>
                                <option value="transparent" @selected($promoCardBlockStyle === 'transparent')>Without Block / Transparent</option>
                            </select>
                            <div class="form-text">Transparent keeps the fixed card area but removes the white block background.</div>
                            @error('promo_card_block_style')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        </div>
                        <div class="mb-3">
                            <label class="form-label fw-semibold">Promo Card Text</label>
                            <select name="promo_card_text_visibility" class="form-select @error('promo_card_text_visibility') is-invalid @enderror">
                                <option value="show" @selected($promoCardTextVisibility === 'show')>With Text</option>
                                <option value="hide" @selected($promoCardTextVisibility === 'hide')>Without Text</option>
                            </select>
                            <div class="form-text">Image upload remains fixed; only the label text is hidden.</div>
                            @error('promo_card_text_visibility')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        </div>
                    @endif
                </div>
            </div>
        </div>
    </div>

    @if($token === 'subcategory_products')
        <div class="table-card mt-4">
            <div class="card-header bg-transparent d-flex justify-content-between align-items-center flex-wrap gap-2">
                <div>
                    <h5 class="mb-1 fw-bold">Shop By Subcategory Media</h5>
                    <p class="text-muted mb-0 small">Select multiple subcategories for this built-in section and override image/background media subcategory-wise.</p>
                </div>
                <span class="badge text-bg-light">{{ $subcategories->count() }} subcategories</span>
            </div>
            <div class="p-4">
                @if($subcategories->isEmpty())
                    <div class="text-muted text-center py-4">No active subcategories found for this service.</div>
                @else
                    <div class="row g-3">
                        @foreach($subcategories as $subcategory)
                            @php
                                $mediaKey = (string) $subcategory->id;
                                $media = is_array($subcategoryMedia[$mediaKey] ?? null) ? $subcategoryMedia[$mediaKey] : [];
                                $isSelected = ! $hasExplicitSubcategorySelection || in_array((int) $subcategory->id, $selectedSubcategoryIds, true);
                                $imagePreview = data_get($media, 'image_url') ?: ($subcategory->image ? \App\Services\MediaStorage::url($subcategory->image) : null);
                                $cardPreview = data_get($media, 'card_background_image_url') ?: ($subcategory->card_background_image ? \App\Services\MediaStorage::url($subcategory->card_background_image) : null);
                                $cardBackgroundColor = old("subcategory_media.$mediaKey.card_background_color", data_get($media, 'card_background_color', $subcategory->card_background_color));
                                $cardTextColor = old("subcategory_media.$mediaKey.card_text_color", data_get($media, 'card_text_color', $subcategory->card_text_color));
                            @endphp
                            <div class="col-xl-6">
                                <div class="border rounded-3 p-3 h-100">
                                    <div class="d-flex justify-content-between gap-3 mb-3">
                                        <div>
                                            <div class="form-check">
                                                <input class="form-check-input" type="checkbox" name="selected_subcategory_ids[]" value="{{ $subcategory->id }}" id="subcategory_{{ $subcategory->id }}" @checked($isSelected)>
                                                <label class="form-check-label fw-semibold" for="subcategory_{{ $subcategory->id }}">{{ $subcategory->name }}</label>
                                            </div>
                                            <div class="small text-muted ms-4">{{ $subcategory->parent?->name ?? 'Parent category removed' }}</div>
                                        </div>
                                        @if($imagePreview)
                                            <img src="{{ $imagePreview }}" alt="" class="rounded-3 border" style="width:64px;height:54px;object-fit:cover;">
                                        @endif
                                    </div>
                                    <div class="row g-3">
                                        <div class="col-md-6">
                                            <label class="form-label small fw-semibold">Subcategory Image/Icon</label>
                                            <input type="file" name="subcategory_media[{{ $subcategory->id }}][image]" class="form-control form-control-sm" accept="image/*">
                                            @if(data_get($media, 'image'))
                                                <label class="form-check small mt-2">
                                                    <input class="form-check-input" type="checkbox" name="subcategory_media[{{ $subcategory->id }}][remove_image]" value="1">
                                                    Remove override
                                                </label>
                                            @endif
                                        </div>
                                        <div class="col-md-6">
                                            <label class="form-label small fw-semibold">Card Background Image</label>
                                            <input type="file" name="subcategory_media[{{ $subcategory->id }}][card_background_image]" class="form-control form-control-sm" accept="image/*">
                                            @if($cardPreview)
                                                <div class="small text-muted mt-1 text-truncate">Current background set</div>
                                            @endif
                                            @if(data_get($media, 'card_background_image'))
                                                <label class="form-check small mt-2">
                                                    <input class="form-check-input" type="checkbox" name="subcategory_media[{{ $subcategory->id }}][remove_card_background_image]" value="1">
                                                    Remove override
                                                </label>
                                            @endif
                                        </div>
                                        <div class="col-md-6">
                                            <label class="form-label small fw-semibold">Card Background Color</label>
                                            <input type="text" name="subcategory_media[{{ $subcategory->id }}][card_background_color]" class="form-control form-control-sm" value="{{ $cardBackgroundColor }}" placeholder="#EAFBFB">
                                        </div>
                                        <div class="col-md-6">
                                            <label class="form-label small fw-semibold">Card Text Color</label>
                                            <input type="text" name="subcategory_media[{{ $subcategory->id }}][card_text_color]" class="form-control form-control-sm" value="{{ $cardTextColor }}" placeholder="#111827">
                                        </div>
                                    </div>
                                </div>
                            </div>
                        @endforeach
                    </div>
                    <div class="form-text mt-3">If no subcategory is explicitly selected, the section keeps the default automatic subcategory list.</div>
                @endif
            </div>
        </div>
    @endif

    <div class="mt-4 d-flex gap-2">
        <button type="submit" class="btn btn-primary">Save Changes</button>
        <a href="{{ route('admin.home-sections.index', ['service_type' => $serviceType ?? 'grocery']) }}" class="btn btn-outline-secondary">Cancel</a>
    </div>
</form>
</div>
@endsection
