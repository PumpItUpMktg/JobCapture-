<?php

namespace App\Policies;

use App\Models\Account;
use App\Models\User;
use PumpItUp\CoreTenancy\Permission;

/**
 * Company-level actions: setup, billing, people and permissions, reports. Only inside the person's own
 * company; Pump It Up's Super Admin tier may act on any company.
 */
class AccountPolicy
{
    public function before(User $user): ?bool
    {
        return $user->isSuperAdmin() ? true : null;
    }

    public function manageSetup(User $user, Account $account): bool
    {
        return $this->allows($user, $account, Permission::ManageSetup);
    }

    public function manageBilling(User $user, Account $account): bool
    {
        return $this->allows($user, $account, Permission::ManageBilling);
    }

    public function manageUsers(User $user, Account $account): bool
    {
        return $this->allows($user, $account, Permission::ManageUsers);
    }

    public function managePermissions(User $user, Account $account): bool
    {
        return $this->allows($user, $account, Permission::ManagePermissions);
    }

    public function viewReports(User $user, Account $account): bool
    {
        return $this->allows($user, $account, Permission::ViewReports);
    }

    private function allows(User $user, Account $account, Permission $permission): bool
    {
        return $user->companyAccount()?->is($account) === true
            && $user->hasCompanyPermission($permission);
    }
}
