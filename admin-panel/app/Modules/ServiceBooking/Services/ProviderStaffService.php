<?php

namespace App\Modules\ServiceBooking\Services;

use App\Models\User;
use App\Modules\ServiceBooking\Models\ServiceProvider;
use App\Modules\ServiceBooking\Models\ServiceProviderStaff;
use App\Modules\ServiceBooking\Support\RuleViolation;
use App\Modules\ServiceBooking\Support\ServiceRoles;

/**
 * Provider staff are existing users linked to a provider (no duplicate accounts, no passwords created for people).
 * An individual provider can run alone or add staff; a business manages its own team.
 */
class ProviderStaffService
{
    public function add(ServiceProvider $provider, string $identifier, string $role): ServiceProviderStaff
    {
        if (! in_array($role, ServiceProviderStaff::ROLES, true)) {
            throw RuleViolation::of('Choose a valid staff role.');
        }
        $identifier = trim($identifier);
        $user = User::query()
            ->where(fn ($q) => $q->where('email', $identifier)->orWhere('phone', $identifier))
            ->first();
        if (! $user) {
            throw RuleViolation::of('No account was found for that email or mobile number. Ask the person to create an account in the app first.');
        }
        if ($user->id === $provider->user_id) {
            throw RuleViolation::of('You are the owner of this provider account already.');
        }
        if (ServiceProvider::where('user_id', $user->id)->exists()) {
            throw RuleViolation::of('That person runs their own provider account.');
        }
        if ($provider->staff()->where('user_id', $user->id)->exists()) {
            throw RuleViolation::of('That person is already on your team.');
        }

        $staff = $provider->staff()->create(['user_id' => $user->id, 'staff_role' => $role, 'status' => 'active']);
        $user->assignRole(ServiceRoles::PROVIDER_STAFF);

        return $staff;
    }

    public function changeRole(ServiceProviderStaff $staff, string $role, ?string $status = null): ServiceProviderStaff
    {
        if (! in_array($role, ServiceProviderStaff::ROLES, true)) {
            throw RuleViolation::of('Choose a valid staff role.');
        }
        $staff->update(['staff_role' => $role] + ($status && in_array($status, ['active', 'inactive'], true) ? ['status' => $status] : []));

        return $staff->refresh();
    }

    public function remove(ServiceProviderStaff $staff): void
    {
        $user = $staff->user;
        $staff->delete();
        // the staff role goes only when the person has no other team membership
        if ($user && ! ServiceProviderStaff::where('user_id', $user->id)->exists()) {
            $user->removeRole(ServiceRoles::PROVIDER_STAFF);
        }
    }
}
