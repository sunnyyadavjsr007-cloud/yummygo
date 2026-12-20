<?php

namespace App\Modules\ServiceBooking\Support;

use App\Models\User;
use App\Modules\ServiceBooking\Models\ServiceProvider;
use App\Modules\ServiceBooking\Models\ServiceProviderStaff;

/**
 * Who may do what inside a provider account. The owner can do everything; staff are limited by their team role.
 * Provider data is isolated: a user only ever resolves to THEIR provider (owner) or the provider they staff.
 */
final class ProviderAccess
{
    public const ABILITIES = [
        'owner' => ['view', 'profile', 'documents', 'bank', 'services', 'availability', 'areas', 'staff', 'technicians', 'submit', 'bookings', 'finance'],
        'manager' => ['view', 'services', 'availability', 'areas', 'technicians', 'bookings'],
        'dispatcher' => ['view', 'bookings'],
        'technician' => ['view'],
    ];

    /** @return array{provider: ServiceProvider, role: string}|null */
    public static function resolve(?User $user): ?array
    {
        if (! $user) {
            return null;
        }
        $own = ServiceProvider::where('user_id', $user->id)->first();
        if ($own) {
            return ['provider' => $own, 'role' => 'owner'];
        }
        $membership = ServiceProviderStaff::where('user_id', $user->id)->where('status', 'active')->first();
        if ($membership && ($provider = $membership->provider)) {
            return ['provider' => $provider, 'role' => $membership->staff_role];
        }

        return null;
    }

    public static function allows(string $role, string $ability): bool
    {
        return in_array($ability, self::ABILITIES[$role] ?? [], true);
    }
}
