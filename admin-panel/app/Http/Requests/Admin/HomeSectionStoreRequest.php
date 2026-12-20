<?php

namespace App\Http\Requests\Admin;

use App\Models\Brand;
use App\Models\GlobalMenuCategory;
use App\Models\HomeSection;
use App\Models\MasterMenuItem;
use App\Models\Restaurant;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class HomeSectionStoreRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'title' => ['required', 'string', 'max:255'],
            'subtitle' => ['nullable', 'string', 'max:500'],
            'service_type' => ['required', 'string', Rule::exists('services', 'slug')],
            'section_type' => ['required', Rule::in(array_keys(HomeSection::TYPES))],
            'data_source' => ['required', Rule::in(array_keys(HomeSection::SOURCES))],
            'content_target' => ['nullable', Rule::in(['auto', 'stores', 'products'])],
            'layout_variant' => ['nullable', Rule::in(['grid', 'category_grid', 'subcategory_chips', 'product_rail', 'store_rail', 'banner', 'hero', 'combo_offer', 'scroller'])],
            'promo_card_block_style' => ['nullable', Rule::in(['block', 'transparent'])],
            'promo_card_text_visibility' => ['nullable', Rule::in(['show', 'hide'])],
            'display_order' => ['nullable', 'integer', 'min:0'],
            'is_active' => ['nullable', 'boolean'],
            'starts_at' => ['nullable', 'date'],
            'ends_at' => ['nullable', 'date', 'after_or_equal:starts_at'],
            'limit' => ['nullable', 'integer', 'min:1', 'max:24'],
            'restaurant_scope' => ['nullable', Rule::in(array_keys(HomeSection::RESTAURANT_SCOPES))],
            'popular_only' => ['nullable', 'boolean'],
            'banner_ids' => ['nullable', 'array'],
            'banner_ids.*' => ['integer', 'exists:banners,id'],
            'restaurant_ids' => ['nullable', 'array'],
            'restaurant_ids.*' => ['integer', 'exists:restaurants,id'],
            'cuisine_ids' => ['nullable', 'array'],
            'cuisine_ids.*' => ['integer', 'exists:cuisines,id'],
            'global_category_ids' => ['nullable', 'array'],
            'global_category_ids.*' => ['integer', 'exists:global_menu_categories,id'],
            'category_home_ids' => ['nullable', 'array'],
            'category_home_ids.*' => ['integer', 'exists:global_menu_categories,id'],
            'menu_item_ids' => ['nullable', 'array'],
            'menu_item_ids.*' => ['integer', 'exists:master_menu_items,id'],
            'brand_ids' => ['nullable', 'array'],
            'brand_ids.*' => ['integer', 'exists:brands,id'],
            'brand_thumbnail_uploads' => ['nullable', 'array'],
            'brand_thumbnail_uploads.*' => ['nullable', 'file', 'mimes:jpg,jpeg,png,webp,gif', 'max:4096'],
            'remove_brand_thumbnail' => ['nullable', 'array'],
            'remove_brand_thumbnail.*' => ['nullable', 'boolean'],
            'promotion_ids' => ['nullable', 'array'],
            'promotion_ids.*' => ['integer', 'exists:promotions,id'],
            'home_promo_ids' => ['nullable', 'array'],
            'home_promo_ids.*' => ['integer', 'exists:home_promos,id'],
            'background_color' => ['nullable', 'string', 'max:20'],
            'background_opacity' => ['nullable', 'numeric', 'min:0', 'max:1'],
            'background_image' => ['nullable', 'image', 'max:4096'],
            'remove_background_image' => ['nullable', 'boolean'],
            'hero_media' => ['nullable', 'file', 'mimes:jpg,jpeg,png,webp,gif,svg,json', 'max:8192'],
            'remove_hero_media' => ['nullable', 'boolean'],
            'cards' => ['nullable', 'array'],
            'cards.*.title' => ['nullable', 'string', 'max:255'],
            'cards.*.price_range_label' => ['nullable', 'string', 'max:255'],
            'cards.*.headline' => ['nullable', 'string', 'max:255'],
            'cards.*.subtitle' => ['nullable', 'string', 'max:500'],
            'cards.*.min_price' => ['nullable', 'numeric', 'min:0'],
            'cards.*.max_price' => ['nullable', 'numeric', 'min:0'],
            'cards.*.min_discount' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'cards.*.bg_color' => ['nullable', 'string', 'max:50'],
            'cards.*.promo_id' => ['nullable', 'string', 'max:100'],
            'cards.*.home_promo_id' => ['nullable', 'integer'],
            'cards.*.category_id' => ['nullable', 'integer'],
            'cards.*.image' => ['nullable', 'image', 'max:4096'],
            'cards.*.existing_image' => ['nullable', 'string', 'max:500'],
            'min_spend' => ['nullable', 'integer', 'min:0'],
            'badge_text' => ['nullable', 'string', 'max:100'],
            'condition_text' => ['nullable', 'string', 'max:255'],
            'button_text' => ['nullable', 'string', 'max:100'],
            'gradient_start' => ['nullable', 'string', 'max:50'],
            'gradient_end' => ['nullable', 'string', 'max:50'],
            'ticker_bg_color' => ['nullable', 'string', 'max:50'],
            'category_id' => ['nullable', 'integer'],
            'deals' => ['nullable', 'array'],
            'deals.*.mrp' => ['nullable', 'numeric', 'min:0'],
            'deals.*.deal_price' => ['nullable', 'numeric', 'min:0'],
            'deals.*.name' => ['nullable', 'string', 'max:255'],
            'product_ids' => ['nullable', 'array'],
            'product_ids.*' => ['integer', 'exists:menu_items,id'],
            'deal_prices' => ['nullable', 'array'],
            'deal_prices.*' => ['nullable', 'numeric', 'min:0'],
            'pass_title' => ['nullable', 'string', 'max:255'],
            'pass_tagline' => ['nullable', 'string', 'max:500'],
            'pass_price' => ['nullable', 'string', 'max:100'],
            'price_amount' => ['nullable', 'numeric', 'min:0'],
            'duration_days' => ['nullable', 'integer', 'min:1', 'max:365'],
            'pass_discount_percent' => ['nullable', 'numeric', 'min:0', 'max:90'],
            'item_pass_prices' => ['nullable', 'array'],
            'item_pass_prices.*' => ['nullable', 'numeric', 'min:0'],
            'staple_items' => ['nullable', 'array'],
            'staple_items.*.name' => ['nullable', 'string', 'max:255'],
            'staple_items.*.unit' => ['nullable', 'string', 'max:100'],
            'staple_items.*.current_price' => ['nullable', 'numeric', 'min:0'],
            'staple_items.*.pass_price' => ['nullable', 'numeric', 'min:0'],
            'staple_items.*.image' => ['nullable', 'image', 'max:4096'],
            'staple_items.*.existing_image' => ['nullable', 'string', 'max:500'],
            'benefits' => ['nullable', 'array'],
            'benefits.*.icon' => ['nullable', 'string', 'max:100'],
            'benefits.*.title' => ['nullable', 'string', 'max:255'],
            'benefits.*.subtitle' => ['nullable', 'string', 'max:255'],
        ];
    }

    public function withValidator($validator): void
    {
        $validator->after(function ($validator) {
            $serviceType = trim((string) $this->input('service_type'));
            if ($serviceType === '') {
                return;
            }

            $checks = [
                'restaurant_ids' => [Restaurant::class, 'Selected stores must match the selected service.'],
                'global_category_ids' => [GlobalMenuCategory::class, 'Selected global categories must match the selected service.'],
                'category_home_ids' => [GlobalMenuCategory::class, 'Category home targets must match the selected service.'],
                'menu_item_ids' => [MasterMenuItem::class, 'Selected global menu items must match the selected service.'],
                'brand_ids' => [Brand::class, 'Selected brands must match the selected service.'],
            ];

            foreach ($checks as $field => [$model, $message]) {
                $ids = collect((array) $this->input($field, []))
                    ->map(fn ($id) => (int) $id)
                    ->filter()
                    ->unique()
                    ->values();

                if ($ids->isEmpty()) {
                    continue;
                }

                $matched = $model::query()
                    ->whereIn('id', $ids->all())
                    ->where('service_type', $serviceType)
                    ->count();

                if ($matched !== $ids->count()) {
                    $validator->errors()->add($field, $message);
                }
            }
        });
    }
    protected function prepareForValidation(): void
    {
        $this->merge([
            'is_active' => $this->boolean('is_active'),
            'popular_only' => $this->boolean('popular_only'),
            'remove_background_image' => $this->boolean('remove_background_image'),
            'remove_hero_media' => $this->boolean('remove_hero_media'),
        ]);
    }
}
