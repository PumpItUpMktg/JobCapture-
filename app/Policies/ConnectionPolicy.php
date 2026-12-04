<?php

namespace App\Policies;

use App\Models\Connection;
use App\Models\User;
use PumpItUp\CoreTenancy\Permission;

/** Client-owned connections (Joby, Upload-Post, YouTube, WordPress): "Manage connections" in the company. */
class ConnectionPolicy
{
    public function before(User $user): ?bool
    {
        return $user->isSuperAdmin() ? true : null;
    }

    public function viewAny(User $user): bool
    {
        return $user->hasCompanyPermission(Permission::ManageConnections);
    }

    public function view(User $user, Connection $connection): bool
    {
        return $user->hasCompanyPermission(Permission::ManageConnections, $connection->site_id);
    }

    public function create(User $user): bool
    {
        return $user->hasCompanyPermission(Permission::ManageConnections);
    }

    public function update(User $user, Connection $connection): bool
    {
        return $user->hasCompanyPermission(Permission::ManageConnections, $connection->site_id);
    }

    public function delete(User $user, Connection $connection): bool
    {
        return $user->hasCompanyPermission(Permission::ManageConnections, $connection->site_id);
    }
}
