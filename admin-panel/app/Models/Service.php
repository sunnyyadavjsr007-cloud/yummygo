<?php

namespace App\Models;

use App\Services\MediaStorage;
use Illuminate\Database\Eloquent\Model;

class Service extends Model
{
    public const CORE_SLUGS = ['grocery', 'food', 'parcel', 'services'];

    public const CATEGORY_ENABLED_SLUGS = ['grocery', 'food'];

    public const CORE_DEFINITIONS = [
        'grocery' => [
            'name' => 'Quick Commerce',
            'header_label' => 'Quick',
            'tagline' => '10-15 mins',
            'header_color' => '#059669',
            'sort_order' => 1,
        ],
        'food' => [
            'name' => 'Food Delivery',
            'header_label' => 'Food',
            'tagline' => '20-25 mins',
            'header_color' => '#E54D32',
            'sort_order' => 2,
        ],
        'parcel' => [
            'name' => 'Ride & Parcel',
            'header_label' => 'Ride & Parcel',
            'tagline' => '2 min ETA',
            'header_color' => '#F59E0B',
            'sort_order' => 3,
        ],
        'services' => [
            'name' => 'Service Booking',
            'header_label' => 'Services',
            'tagline' => 'Verified Pros',
            'header_color' => '#6D28D9',
            'sort_order' => 4,
        ],
    ];

    protected $fillable = [
        'name',
        'slug',
        'header_label',
        'tagline',
        'header_icon',
        'header_color',
        'header_visible',
        'is_active',
        'sort_order',
    ];

    protected $casts = [
        'header_visible' => 'boolean',
        'is_active' => 'boolean',
        'sort_order' => 'integer',
    ];

    protected $appends = [
        'header_icon_url',
    ];

    /**
     * Ensures the four hardcoded verticals exist. Never changes is_active on an existing row, so an
     * admin's enable/disable choice survives re-syncs and deploys.
     */
    public static function syncCoreServices(): void
    {
        foreach (self::CORE_DEFINITIONS as $slug => $def) {
            $service = self::firstOrNew(['slug' => $slug]);
            $isNew = ! $service->exists;
            $service->fill(['name' => $def['name']]);
            if ($isNew) {
                $service->fill([
                    'sort_order' => $def['sort_order'],
                    'header_label' => $def['header_label'],
                    'tagline' => $def['tagline'],
                    'header_color' => $def['header_color'],
                    'header_visible' => true,
                    'is_active' => true,
                ]);
            }
            $service->save();
        }

        self::whereNotIn('slug', self::CORE_SLUGS)->update(['is_active' => false, 'header_visible' => false]);
    }

    /** True when the vertical exists and the admin has it switched on. */
    public static function isEnabled(string $slug): bool
    {
        return (bool) self::query()->where('slug', $slug)->where('is_active', true)->exists();
    }

    /** @return array<int,string> enabled core slugs */
    public static function enabledSlugs(): array
    {
        return self::query()->whereIn('slug', self::CORE_SLUGS)->where('is_active', true)->pluck('slug')->all();
    }

    /** Only these verticals carry the global category → subcategory catalogue. */
    public static function supportsCategories(string $slug): bool
    {
        return in_array($slug, self::CATEGORY_ENABLED_SLUGS, true);
    }

    public function getHeaderIconUrlAttribute(): ?string
    {
        if (! $this->header_icon) {
            return null;
        }

        return MediaStorage::url($this->header_icon);
    }

    public function getDisplayLabelAttribute(): string
    {
        return trim((string) ($this->header_label ?: $this->name));
    }
}
