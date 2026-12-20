<?php

namespace App\Modules\ServiceBooking\Support;

/** Roles added for the marketplace. A person can hold several at once (customer + provider + technician). */
final class ServiceRoles
{
    public const PROVIDER = 'service_provider';
    public const PROVIDER_STAFF = 'service_provider_staff';
    public const TECHNICIAN = 'service_technician';

    /** @return list<string> */
    public static function all(): array
    {
        return [self::PROVIDER, self::PROVIDER_STAFF, self::TECHNICIAN];
    }
}
