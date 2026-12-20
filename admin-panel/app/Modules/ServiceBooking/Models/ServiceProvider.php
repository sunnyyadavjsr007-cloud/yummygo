<?php

namespace App\Modules\ServiceBooking\Models;

use App\Models\User;
use App\Modules\ServiceBooking\Enums\DocumentType;
use App\Modules\ServiceBooking\Enums\ListingStatus;
use App\Modules\ServiceBooking\Enums\ProviderStatus;
use App\Services\MediaStorage;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Str;

/** A marketplace provider: an individual professional or a registered business. */
class ServiceProvider extends Model
{
    use SoftDeletes;

    protected $table = 'service_providers';

    protected $fillable = [
        'user_id', 'provider_type', 'display_name', 'owner_name', 'bio', 'phone', 'email', 'photo', 'address_line', 'city',
        'state', 'postal_code', 'latitude', 'longitude', 'experience_years', 'qualifications',
    ];

    protected $casts = [
        'status' => ProviderStatus::class,
        'submitted_at' => 'datetime', 'reviewed_at' => 'datetime', 'approved_at' => 'datetime',
        'experience_years' => 'integer',
    ];

    protected static function booted(): void
    {
        static::creating(function (self $p) {
            $p->uuid ??= (string) Str::uuid();
            $p->status ??= ProviderStatus::Draft;
        });
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function business(): HasOne
    {
        return $this->hasOne(ServiceProviderBusiness::class, 'provider_id');
    }

    public function bank(): HasOne
    {
        return $this->hasOne(ServiceProviderBankAccount::class, 'provider_id');
    }

    public function documents(): HasMany
    {
        return $this->hasMany(ServiceProviderDocument::class, 'provider_id');
    }

    public function listings(): HasMany
    {
        return $this->hasMany(ServiceProviderService::class, 'provider_id');
    }

    public function serviceAreas(): HasMany
    {
        return $this->hasMany(ServiceProviderServiceArea::class, 'provider_id');
    }

    public function availability(): HasMany
    {
        return $this->hasMany(ServiceProviderAvailability::class, 'provider_id')->orderBy('weekday')->orderBy('start_time');
    }

    public function holidays(): HasMany
    {
        return $this->hasMany(ServiceProviderHoliday::class, 'provider_id')->orderBy('start_at');
    }

    public function technicians(): HasMany
    {
        return $this->hasMany(ServiceTechnician::class, 'provider_id');
    }

    public function staff(): HasMany
    {
        return $this->hasMany(ServiceProviderStaff::class, 'provider_id');
    }

    public function isBusiness(): bool
    {
        return $this->provider_type === 'business';
    }

    public function getPhotoUrlAttribute(): ?string
    {
        return $this->photo ? MediaStorage::url($this->photo) : null;
    }

    /** Only an approved provider can receive offers or assignments. */
    public function canReceiveWork(): bool
    {
        return $this->status->canReceiveWork();
    }

    /** True when this provider can currently be booked for the service: approved account + approved, active listing. */
    public function offersService(int $serviceId): bool
    {
        return $this->canReceiveWork() && $this->listings()
            ->where('service_id', $serviceId)->where('is_active', true)
            ->where('approval_status', ListingStatus::Approved->value)->exists();
    }

    /** @return list<string> missing documents (labels) */
    public function missingDocuments(bool $verifiedOnly = false): array
    {
        $have = $this->documents()
            ->when($verifiedOnly, fn ($q) => $q->where('status', 'verified'))
            ->pluck('document_type')->all();

        return collect(DocumentType::requiredFor($this->provider_type))
            ->reject(fn (DocumentType $t) => in_array($t->value, $have, true))
            ->map(fn (DocumentType $t) => $t->label())->values()->all();
    }

    /** What is still missing before the provider can submit for verification. @return list<string> */
    public function submitErrors(): array
    {
        $e = [];
        foreach (['display_name' => 'a name', 'phone' => 'a mobile number', 'email' => 'an email address', 'address_line' => 'an address', 'city' => 'a city', 'postal_code' => 'a postal code'] as $f => $label) {
            if (trim((string) $this->{$f}) === '') {
                $e[] = "Add $label.";
            }
        }
        if ($this->isBusiness()) {
            $b = $this->business()->first(); // fresh query: a cached relation could be stale right after saving
            if (! $b || trim((string) $b->legal_name) === '') {
                $e[] = 'Add the business legal name.';
            }
        }
        foreach ($this->missingDocuments() as $doc) {
            $e[] = "Upload: $doc.";
        }
        if (! $this->bank()->exists()) {
            $e[] = 'Add your bank details.';
        }

        return $e;
    }

    /** What stops approval: every required document must be verified. @return list<string> */
    public function approveErrors(): array
    {
        $e = [];
        foreach ($this->missingDocuments(verifiedOnly: true) as $doc) {
            $e[] = "Not yet verified: $doc.";
        }

        return $e;
    }
}
