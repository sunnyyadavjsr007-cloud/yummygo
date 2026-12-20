<?php

namespace App\Modules\ServiceBooking\Services;

use App\Models\User;
use App\Modules\ServiceBooking\Models\ServiceProvider;
use App\Modules\ServiceBooking\Models\ServiceTechnician;
use App\Modules\ServiceBooking\Support\RuleViolation;
use App\Modules\ServiceBooking\Support\ServiceRoles;
use Illuminate\Support\Facades\DB;

/**
 * Technician profiles. A technician is an existing user (no passwords are created for people); they belong to ONE
 * provider, may only be given services that provider offers, and have their own weekly hours.
 */
class TechnicianService
{
    /** @param array{name?:string,phone?:string,experience_years?:int,service_ids?:list<int>} $data */
    public function add(ServiceProvider $provider, string $identifier, array $data = []): ServiceTechnician
    {
        $identifier = trim($identifier);
        $user = User::query()->where(fn ($q) => $q->where('email', $identifier)->orWhere('phone', $identifier))->first();
        if (! $user) {
            throw RuleViolation::of('No account was found for that email or mobile number. Ask the person to create an account in the app first.');
        }
        $this->assertFree($provider, $user);

        return DB::transaction(function () use ($provider, $user, $data) {
            $tech = $provider->technicians()->create([
                'user_id' => $user->id,
                'name' => $data['name'] ?? $user->name,
                'phone' => $data['phone'] ?? $user->phone,
                'experience_years' => (int) ($data['experience_years'] ?? 0),
                'status' => 'active',
            ]);
            if (! empty($data['service_ids'])) {
                $this->setSkills($tech, $data['service_ids']);
            }
            $user->assignRole(ServiceRoles::TECHNICIAN);

            return $tech->refresh();
        });
    }

    /** An individual provider who does the work themselves gets their own technician profile. */
    public function addSelf(ServiceProvider $provider): ServiceTechnician
    {
        $existing = $provider->technicians()->where('user_id', $provider->user_id)->first();
        if ($existing) {
            return $existing;
        }
        $user = $provider->user;
        $tech = $provider->technicians()->create([
            'user_id' => $user->id, 'name' => $provider->display_name, 'phone' => $provider->phone, 'experience_years' => (int) $provider->experience_years, 'status' => 'active',
        ]);
        $user->assignRole(ServiceRoles::TECHNICIAN);
        $this->setSkills($tech, $provider->listings()->where('is_active', true)->pluck('service_id')->all());

        return $tech->refresh();
    }

    public function update(ServiceTechnician $tech, array $data): ServiceTechnician
    {
        if (isset($data['status']) && ! in_array($data['status'], ServiceTechnician::STATUSES, true)) {
            throw RuleViolation::of('Choose a valid status.');
        }
        $tech->update(array_intersect_key($data, array_flip(['name', 'phone', 'experience_years', 'status'])));

        return $tech->refresh();
    }

    /** Only services the provider itself offers can be given to a technician. */
    public function setSkills(ServiceTechnician $tech, array $serviceIds): void
    {
        $ids = array_values(array_unique(array_map('intval', $serviceIds)));
        $offered = $tech->provider->listings()->whereIn('service_id', $ids)->pluck('service_id')->all();
        if (count($offered) !== count($ids)) {
            throw RuleViolation::of('You can only choose services your business offers.');
        }
        $tech->services()->sync($ids);
    }

    public function setAvailability(ServiceTechnician $tech, array $windows): void
    {
        $byDay = [];
        foreach ($windows as $w) {
            $start = $this->minutes($w['start_time']);
            $end = $this->minutes($w['end_time']);
            if ($end <= $start) {
                throw RuleViolation::of('Each working window must end after it starts.');
            }
            $byDay[(int) $w['weekday']][] = [$start, $end];
        }
        foreach ($byDay as $list) {
            usort($list, fn ($a, $b) => $a[0] <=> $b[0]);
            for ($k = 1; $k < count($list); $k++) {
                if ($list[$k][0] < $list[$k - 1][1]) {
                    throw RuleViolation::of('Working windows on the same day overlap.');
                }
            }
        }
        DB::transaction(function () use ($tech, $windows) {
            $tech->availability()->delete();
            foreach ($windows as $w) {
                $tech->availability()->create([
                    'weekday' => (int) $w['weekday'], 'start_time' => $w['start_time'], 'end_time' => $w['end_time'],
                    'is_available' => (bool) ($w['is_available'] ?? true),
                ]);
            }
        });
    }

    public function canDo(ServiceTechnician $tech, int $serviceId): bool
    {
        return $tech->isActive() && $tech->services()->where('service_catalog_items.id', $serviceId)->exists();
    }

    private function assertFree(ServiceProvider $provider, User $user): void
    {
        $existing = ServiceTechnician::where('user_id', $user->id)->first();
        if ($existing) {
            throw RuleViolation::of($existing->provider_id === $provider->id ? 'That person is already one of your technicians.' : 'That person already works as a technician for another business.');
        }
        if ($user->id !== $provider->user_id && ServiceProvider::where('user_id', $user->id)->exists()) {
            throw RuleViolation::of('That person runs their own provider account.');
        }
    }

    private function minutes(string $hhmm): int
    {
        [$h, $m] = array_map('intval', explode(':', substr($hhmm, 0, 5)));

        return $h * 60 + $m;
    }
}
