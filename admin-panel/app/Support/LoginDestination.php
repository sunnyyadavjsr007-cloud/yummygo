<?php

namespace App\Support;

use App\Models\User;

final class LoginDestination
{
    /**
     * Return the dashboard route reserved for the user's operational role.
     */
    public static function panelRouteName(?User $user): ?string
    {
        if (! $user) {
            return null;
        }

        if ($user->hasAnyRole(['restaurant_owner', 'restaurant_staff'])) {
            return 'restaurant.dashboard';
        }

        if ($user->hasAnyRole(['super_admin', 'admin'])) {
            return 'admin.dashboard';
        }

        if ($user->hasAnyRole(['branch_owner', 'branch_manager', 'branch_staff'])) {
            return 'branch.dashboard';
        }

        if ($user->hasAnyRole(['service_provider', 'service_provider_staff'])) {
            return 'provider.dashboard';
        }

        return null;
    }

    /**
     * Customers and app-only roles choose a service before entering the storefront.
     */
    public static function routeName(?User $user): string
    {
        return self::panelRouteName($user) ?? 'storefront.services.index';
    }
}
