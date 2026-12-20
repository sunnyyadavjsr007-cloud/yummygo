<?php

use App\Models\HomeBuilderLayout;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;

/**
 * Section backgrounds used to be partly fixed in the apps (bento colour, tabbed-shelf tint). They are now plain
 * form values on every section. This writes those former defaults into existing sections so nothing changes visually,
 * and gives every section an explicit background type.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('home_builder_layouts')) {
            return;
        }

        foreach (HomeBuilderLayout::all() as $layout) {
            foreach (['draft_json', 'published_json'] as $col) {
                $json = $layout->{$col};
                if (! is_array($json) || ! isset($json['sections'])) {
                    continue;
                }
                $header = (string) ($json['header']['bg'] ?? '#059669');
                $changed = false;
                foreach ($json['sections'] as $i => $sec) {
                    if (! empty($sec['bg_type'])) {
                        continue;
                    }
                    $color = trim((string) ($sec['bg_color'] ?? ''));
                    if ($color !== '' && strtolower($color) !== '#ffffff') {
                        $sec['bg_type'] = 'color';
                    } elseif (($sec['type'] ?? '') === 'bento_collage') {
                        $sec['bg_type'] = 'color';
                        $sec['bg_color'] = $header;
                    } elseif (in_array($sec['type'] ?? '', ['product_tabs', 'tabbed_shelf'], true)) {
                        $sec['bg_type'] = 'color';
                        $sec['bg_color'] = $this->tint($header, 0.08);
                    } else {
                        $sec['bg_type'] = 'none';
                    }
                    $json['sections'][$i] = $sec;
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
    }

    /** The colour mixed into white by $amount (0..1). */
    private function tint(string $hex, float $amount): string
    {
        $h = ltrim($hex, '#');
        if (strlen($h) !== 6 || ! ctype_xdigit($h)) {
            return '#F1F5F9';
        }
        $out = '#';
        foreach ([0, 2, 4] as $o) {
            $c = hexdec(substr($h, $o, 2));
            $out .= str_pad(dechex((int) round($c * $amount + 255 * (1 - $amount))), 2, '0', STR_PAD_LEFT);
        }

        return strtoupper($out);
    }
};
