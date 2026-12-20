<?php

namespace App\Modules\ServiceBooking\Models;

use App\Models\ServiceCategory;
use App\Modules\ServiceBooking\Enums\BookingType;
use App\Services\MediaStorage;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * A bookable service of the marketplace. Backed by the existing `service_catalog_items` table (so bookings, the home
 * builder and the live app keep working); this model adds the booking type, variants, packages, add-ons, questions,
 * policy and approval/publication rules on top.
 */
class ServiceOffering extends CatalogModel
{
    protected $table = 'service_catalog_items';

    public const DRAFT = 'draft';
    public const PUBLISHED = 'published';
    public const ARCHIVED = 'archived';

    protected $fillable = [
        'service_category_id', 'name', 'slug', 'description', 'image', 'booking_type', 'duration_mins',
        'price', 'mrp', 'min_price', 'max_price', 'tax_rule_id', 'min_hours', 'max_hours', 'hour_increment',
        'advance_percent', 'inspection_fee', 'inspection_fee_credited', 'required_skills', 'inclusions', 'exclusions',
        'rating', 'bookings_count', 'warranty_days', 'is_popular', 'is_active', 'sort_order',
        'publication_status', 'seo_title', 'seo_description',
    ];

    protected $casts = [
        'price' => 'decimal:2', 'mrp' => 'decimal:2', 'min_price' => 'decimal:2', 'max_price' => 'decimal:2',
        'min_hours' => 'decimal:2', 'max_hours' => 'decimal:2', 'hour_increment' => 'decimal:2',
        'advance_percent' => 'decimal:4', 'inspection_fee' => 'decimal:2', 'inspection_fee_credited' => 'boolean',
        'required_skills' => 'array', 'inclusions' => 'array', 'exclusions' => 'array',
        'is_popular' => 'boolean', 'is_active' => 'boolean', 'duration_mins' => 'integer',
        'warranty_days' => 'integer', 'bookings_count' => 'integer', 'rating' => 'decimal:2',
    ];

    public function category(): BelongsTo
    {
        return $this->belongsTo(ServiceCategory::class, 'service_category_id');
    }

    public function taxRule(): BelongsTo
    {
        return $this->belongsTo(ServiceTaxRule::class, 'tax_rule_id');
    }

    public function variants(): HasMany
    {
        return $this->hasMany(ServiceVariant::class, 'service_id')->orderBy('sort_order')->orderBy('id');
    }

    public function packages(): HasMany
    {
        return $this->hasMany(ServicePackage::class, 'service_id')->orderBy('sort_order')->orderBy('id');
    }

    public function addons(): HasMany
    {
        return $this->hasMany(ServiceAddon::class, 'service_id')->orderBy('sort_order')->orderBy('id');
    }

    public function questions(): HasMany
    {
        return $this->hasMany(ServiceQuestion::class, 'service_id')->orderBy('sort_order')->orderBy('id');
    }

    public function policy(): HasOne
    {
        return $this->hasOne(ServicePolicy::class, 'service_id');
    }

    public function media(): HasMany
    {
        return $this->hasMany(ServiceMedia::class, 'service_id')->orderBy('sort_order')->orderBy('id');
    }

    public function areas(): BelongsToMany
    {
        return $this->belongsToMany(\App\Modules\ServiceBooking\Models\ServiceArea::class, 'service_area_mappings', 'service_id', 'area_id')
            ->withPivot('is_active');
    }

    public function type(): BookingType
    {
        return BookingType::tryFrom((string) $this->booking_type) ?? BookingType::Fixed;
    }

    /** What customers may see and book: published, switched on, in an active category. */
    public function scopeVisibleToCustomers(Builder $q): Builder
    {
        return $q->where('is_active', true)
            ->where('publication_status', self::PUBLISHED)
            ->whereHas('category', fn ($c) => $c->where('is_active', true));
    }

    public function getImageUrlAttribute(): ?string
    {
        return $this->image ? MediaStorage::url($this->image) : null;
    }

    /** "From" price shown in lists, according to how the service is priced. */
    public function startingPrice(): float
    {
        return match ($this->type()) {
            BookingType::Fixed => (float) ($this->variants->where('is_active', true)->min('price') ?? $this->price),
            BookingType::Hourly => (float) $this->price, // per hour
            BookingType::Quotation => (float) ($this->inspection_fee ?? 0),
            BookingType::Package => (float) ($this->packages->where('is_active', true)->min('package_price') ?? $this->price),
        };
    }

    /**
     * What is missing before this service can be published. Empty list = ready.
     * Rules depend on the booking type (blueprint section 4).
     *
     * @return list<string>
     */
    public function publishErrors(): array
    {
        $e = [];
        if (! $this->category || ! $this->category->is_active) {
            $e[] = 'Choose an active category.';
        }
        if (trim((string) $this->name) === '') {
            $e[] = 'Add a name.';
        }
        if ((int) $this->duration_mins < 10) {
            $e[] = 'Set an estimated duration of at least 10 minutes.';
        }

        switch ($this->type()) {
            case BookingType::Fixed:
                if ((float) $this->price <= 0 && ! $this->variants()->where('is_active', true)->where('price', '>', 0)->exists()) {
                    $e[] = 'Fixed-price service needs a price (or at least one priced variant).';
                }
                break;
            case BookingType::Hourly:
                if ((float) $this->price <= 0) {
                    $e[] = 'Hourly service needs a price per hour.';
                }
                if ((float) $this->min_hours <= 0) {
                    $e[] = 'Set the minimum hours.';
                }
                if ($this->max_hours !== null && (float) $this->max_hours < (float) $this->min_hours) {
                    $e[] = 'Maximum hours cannot be below the minimum.';
                }
                if ((float) $this->hour_increment <= 0) {
                    $e[] = 'Set the hour increment (for example 0.5 or 1).';
                }
                break;
            case BookingType::Quotation:
                if ($this->inspection_fee === null) {
                    $e[] = 'Set the inspection fee (0 for a free inspection).';
                }
                break;
            case BookingType::Package:
                $ok = $this->packages()->where('is_active', true)->where('package_price', '>', 0)
                    ->whereHas('items')->exists();
                if (! $ok) {
                    $e[] = 'Package service needs at least one active, priced package with included services.';
                }
                break;
        }

        return $e;
    }
}
