<?php

use App\Models\Banner;
use App\Models\HomeBuilderLayout;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;

/**
 * Banners no longer live in their own module: every picture belongs to a Home Layout Builder section.
 * This copies the active banners of each service into the hero / bento / offers / tile sections that had none.
 * The banners table itself is left untouched (older web pages still read it), so nothing is lost.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('banners') || ! Schema::hasTable('home_builder_layouts')) {
            return;
        }

        $types = ['hero_carousel', 'offers_banner', 'bento_collage', 'tile_grid'];
        $limits = ['hero_carousel' => 5, 'offers_banner' => 5, 'bento_collage' => 3, 'tile_grid' => 8];

        foreach (HomeBuilderLayout::all() as $layout) {
            $banners = Banner::query()
                ->where('is_active', true)
                ->where(fn ($q) => $q->whereNull('service_type')->orWhere('service_type', $layout->service_slug))
                ->orderBy('display_order')
                ->get();

            foreach (['draft_json', 'published_json'] as $col) {
                $json = $layout->{$col};
                if (! is_array($json) || ! isset($json['sections'])) {
                    continue;
                }
                $changed = false;
                foreach ($json['sections'] as $i => $sec) {
                    if (! in_array($sec['type'] ?? '', $types, true)) {
                        continue;
                    }
                    $cfg = is_array($sec['config'] ?? null) ? $sec['config'] : [];
                    if (! empty($cfg['items'])) {
                        continue;
                    }
                    $limit = (int) ($cfg['limit'] ?? $limits[$sec['type']]);
                    $cfg['items'] = $banners->take($limit)->values()->map(function (Banner $b, $n) {
                        $type = match ($b->redirect_type) {
                            'category' => $b->redirect_category_id ? 'category' : 'none',
                            'restaurant', 'store' => $b->redirect_restaurant_id ? 'store' : 'none',
                            'menu_item', 'product' => $b->redirect_menu_item_id ? 'product' : 'none',
                            default => $b->link ? 'link' : 'none',
                        };

                        return [
                            'id' => 'm-' . $b->id,
                            'image' => $b->image,
                            'title' => (string) $b->title,
                            'subtitle' => (string) ($b->description ?? ''),
                            'pill' => '',
                            'cta_text' => '',
                            'redirect_type' => $type,
                            'redirect_id' => match ($type) {
                                'category' => $b->redirect_category_id,
                                'store' => $b->redirect_restaurant_id,
                                'product' => $b->redirect_menu_item_id,
                                default => null,
                            },
                            'link' => $type === 'link' ? $b->link : '',
                            'enabled' => true,
                            'starts_at' => $b->start_date?->format('Y-m-d\TH:i'),
                            'ends_at' => $b->end_date?->format('Y-m-d\TH:i'),
                        ];
                    })->all();
                    $json['sections'][$i]['config'] = $cfg;
                    $changed = true;
                }
                if ($changed) {
                    $layout->{$col} = $json;
                }
            }
            if ($layout->isDirty()) {
                $layout->saveQuietly();
            }
        }
    }

    public function down(): void
    {
        // Pictures stay inside the sections; the banners table was never modified.
    }
};
