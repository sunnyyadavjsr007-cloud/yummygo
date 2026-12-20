<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * The first cut of the max_saver / saver_pass sections shipped with hardcoded
 * demo products and prices. They are now driven by real catalog products, so
 * clear the demo config on any row that still carries it and pause those
 * sections until the store owner maps real products.
 */
return new class extends Migration
{
    public function up(): void
    {
        $rows = DB::table('home_sections')
            ->whereIn('section_type', ['max_saver', 'saver_pass'])
            ->get(['id', 'section_type', 'configuration']);

        foreach ($rows as $row) {
            $config = json_decode($row->configuration ?? '[]', true) ?: [];

            $hadDemo = false;

            if ($row->section_type === 'max_saver') {
                if (! empty($config['deals'])) {
                    $hadDemo = true;
                }
                unset($config['deals']);
                $config['menu_item_ids'] = array_values(array_filter(array_map('intval', (array) ($config['menu_item_ids'] ?? []))));
                $config['deal_prices'] = (array) ($config['deal_prices'] ?? []);
            }

            if ($row->section_type === 'saver_pass') {
                if (! empty($config['staple_items'])) {
                    $hadDemo = true;
                }
                unset($config['staple_items']);
                $config['menu_item_ids'] = array_values(array_filter(array_map('intval', (array) ($config['menu_item_ids'] ?? []))));
                $config['item_pass_prices'] = (array) ($config['item_pass_prices'] ?? []);
                $config['price_amount'] = $config['price_amount'] ?? 49;
                $config['duration_days'] = $config['duration_days'] ?? 30;
                $config['pass_discount_percent'] = $config['pass_discount_percent'] ?? 8;
            }

            $update = ['configuration' => json_encode($config), 'updated_at' => now()];
            if ($hadDemo && empty($config['menu_item_ids'])) {
                $update['is_active'] = false;
            }

            DB::table('home_sections')->where('id', $row->id)->update($update);
        }
    }

    public function down(): void
    {
        // No-op: demo content is intentionally not restored.
    }
};
