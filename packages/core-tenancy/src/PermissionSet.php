<?php

namespace PumpItUp\CoreTenancy;

/**
 * Resolves what a role may do inside one company: the role's defaults with the company's overrides applied.
 * Pure logic with no database, so Job Capture and Launchpad resolve permissions identically.
 */
final class PermissionSet
{
    /** @var array<string, true> */
    private array $granted = [];

    /**
     * @param  array<string, bool>  $overrides  permission value => granted, as stored for this company and role
     */
    public function __construct(public readonly ClientRole $role, array $overrides = [])
    {
        foreach ($role->defaults() as $permission) {
            $this->granted[$permission->value] = true;
        }

        if (! $role->isConfigurable()) {
            return;
        }

        foreach ($overrides as $value => $isGranted) {
            if (Permission::tryFrom($value) === null) {
                continue; // a retired permission left in storage grants nothing
            }

            if ($isGranted) {
                $this->granted[$value] = true;
            } else {
                unset($this->granted[$value]);
            }
        }
    }

    public function allows(Permission $permission): bool
    {
        return isset($this->granted[$permission->value]);
    }

    /** @return list<Permission> */
    public function all(): array
    {
        return array_values(array_filter(
            Permission::cases(),
            fn (Permission $permission): bool => $this->allows($permission),
        ));
    }
}
