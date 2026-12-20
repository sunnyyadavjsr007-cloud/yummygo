<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ProductCardDesign extends Model
{
    protected $fillable = [
        'name',
        'slug',
        'layout_mode',
        'is_default',
        'config',
        'created_by',
    ];

    protected $casts = [
        'is_default' => 'boolean',
        'config' => 'array',
    ];

    public static function presets(): array
    {
        return [
            'hypercom_clean' => [
                'layout_mode' => 'auto',
                'container' => [
                    'radius' => 16,
                    'background' => '#FFFFFF',
                    'border_color' => '#E2E8F0',
                    'border_width' => 1,
                    'padding' => 9,
                    'shadow' => 'sm',
                ],
                'image' => [
                    'aspect' => 'square',
                    'badge_bg' => '#059669',
                    'badge_style' => 'pill',
                    'show_eta' => true,
                    'eta_bg' => '#EAF7EF',
                    'eta_color' => '#059669',
                ],
                'typography' => [
                    'title_color' => '#0F172A',
                    'price_color' => '#0F172A',
                    'title_lines' => 2,
                    'show_pack' => true,
                ],
                'button' => [
                    'type' => 'pill',
                    'label' => 'ADD',
                    'bg' => '#059669',
                    'text_color' => '#FFFFFF',
                    'radius' => 10,
                    'height' => 28,
                ],
            ],
            'flash_amber' => [
                'layout_mode' => 'auto',
                'container' => [
                    'radius' => 16,
                    'background' => '#FFFFFF',
                    'border_color' => '#F59E0B',
                    'border_width' => 1.5,
                    'padding' => 9,
                    'shadow' => 'sm',
                ],
                'image' => [
                    'aspect' => 'square',
                    'badge_bg' => '#DC2626',
                    'badge_style' => 'subtle',
                    'show_eta' => true,
                    'eta_bg' => '#FEF3C7',
                    'eta_color' => '#B45309',
                ],
                'typography' => [
                    'title_color' => '#0F172A',
                    'price_color' => '#DC2626',
                    'title_lines' => 2,
                    'show_pack' => true,
                ],
                'button' => [
                    'type' => 'full',
                    'label' => 'BUY NOW',
                    'bg' => '#2563EB',
                    'text_color' => '#FFFFFF',
                    'radius' => 10,
                    'height' => 30,
                ],
            ],
            'food_coral' => [
                'layout_mode' => 'auto',
                'container' => [
                    'radius' => 18,
                    'background' => '#FFFFFF',
                    'border_color' => '#FED7AA',
                    'border_width' => 1,
                    'padding' => 10,
                    'shadow' => 'md',
                ],
                'image' => [
                    'aspect' => 'compact',
                    'badge_bg' => '#E54D32',
                    'badge_style' => 'pill',
                    'show_eta' => true,
                    'eta_bg' => '#FFF7ED',
                    'eta_color' => '#EA580C',
                ],
                'typography' => [
                    'title_color' => '#0F172A',
                    'price_color' => '#0F172A',
                    'title_lines' => 2,
                    'show_pack' => true,
                ],
                'button' => [
                    'type' => 'outline',
                    'label' => 'ADD',
                    'bg' => '#E54D32',
                    'text_color' => '#E54D32',
                    'radius' => 10,
                    'height' => 28,
                ],
            ],
        ];
    }

    public static function seedDefault(): self
    {
        $presets = self::presets();

        return self::firstOrCreate(
            ['slug' => 'hypercom-clean'],
            [
                'name' => 'HyperCom Clean Default',
                'layout_mode' => 'auto',
                'is_default' => true,
                'config' => $presets['hypercom_clean'],
            ]
        );
    }

    public static function activeDefault(): self
    {
        return self::where('is_default', true)->first()
            ?? self::first()
            ?? self::seedDefault();
    }
}
