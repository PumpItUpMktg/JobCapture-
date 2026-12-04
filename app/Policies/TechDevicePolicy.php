<?php

namespace App\Policies;

use App\Models\TechDevice;
use App\Models\User;
use PumpItUp\CoreTenancy\Permission;

/** Capture devices: listing, signing out and locking them is "Sign out and lock devices" in the company. */
class TechDevicePolicy
{
    public function before(User $user): ?bool
    {
        return $user->isSuperAdmin() ? true : null;
    }

    public function viewAny(User $user): bool
    {
        return $user->hasCompanyPermission(Permission::ManageDevices);
    }

    public function view(User $user, TechDevice $device): bool
    {
        return $user->hasCompanyPermission(Permission::ManageDevices, $device->site_id)
            || $device->user_id === $user->id;
    }

    public function revoke(User $user, TechDevice $device): bool
    {
        return $user->hasCompanyPermission(Permission::ManageDevices, $device->site_id);
    }

    public function delete(User $user, TechDevice $device): bool
    {
        return $user->hasCompanyPermission(Permission::ManageDevices, $device->site_id);
    }
}
