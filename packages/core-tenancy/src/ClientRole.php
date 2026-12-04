<?php

namespace PumpItUp\CoreTenancy;

/**
 * The roles inside a client company. Pump It Up's own staff sit above these and are not configurable.
 *
 * - Owner: everything, including billing, setup and who-can-do-what.
 * - Manager: reviews, edits, publishes and repairs jobs.
 * - Tech: captures jobs from the phone.
 *
 * Each role starts from {@see defaults()}; a company's Owner can switch individual permissions on or off for
 * Manager and Tech. The Owner's own permissions are fixed so a company can never lock itself out.
 */
enum ClientRole: string
{
    case Owner = 'owner';
    case Manager = 'manager';
    case Tech = 'tech';

    public function label(): string
    {
        return match ($this) {
            self::Owner => 'Owner',
            self::Manager => 'Manager',
            self::Tech => 'Tech',
        };
    }

    /** Whether a company's Owner may change this role's permissions. */
    public function isConfigurable(): bool
    {
        return $this !== self::Owner;
    }

    /** @return list<Permission> */
    public function defaults(): array
    {
        return match ($this) {
            self::Owner => Permission::cases(),
            self::Manager => [
                Permission::CaptureJobs,
                Permission::ViewAllJobs,
                Permission::EditJobs,
                Permission::ApproveJobs,
                Permission::PublishJobs,
                Permission::RepairPublishing,
                Permission::ManageDevices,
                Permission::ViewReports,
            ],
            self::Tech => [
                Permission::CaptureJobs,
            ],
        };
    }
}
