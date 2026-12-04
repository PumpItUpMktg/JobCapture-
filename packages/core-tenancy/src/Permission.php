<?php

namespace PumpItUp\CoreTenancy;

/**
 * Everything a client company's own people can be allowed to do. Grouped for the Owner's permissions screen.
 * Adding a case is safe: roles pick it up from {@see ClientRole::defaults()} until an Owner overrides it.
 */
enum Permission: string
{
    // Jobs
    case CaptureJobs = 'jobs.capture';
    case ViewAllJobs = 'jobs.view_all';
    case EditJobs = 'jobs.edit';
    case ApproveJobs = 'jobs.approve';
    case PublishJobs = 'jobs.publish';
    case RepairPublishing = 'jobs.repair';
    case DeleteJobs = 'jobs.delete';

    // Team
    case ManageDevices = 'team.devices';
    case ManageUsers = 'team.users';
    case ManagePermissions = 'team.permissions';

    // Company
    case ManageConnections = 'company.connections';
    case ManageSetup = 'company.setup';
    case ManageBilling = 'company.billing';
    case ViewReports = 'company.reports';

    public function label(): string
    {
        return match ($this) {
            self::CaptureJobs => 'Capture jobs',
            self::ViewAllJobs => "See everyone's jobs",
            self::EditJobs => 'Edit job write-ups',
            self::ApproveJobs => 'Approve or send back jobs',
            self::PublishJobs => 'Publish jobs',
            self::RepairPublishing => 'Retry and repair publishing',
            self::DeleteJobs => 'Delete jobs',
            self::ManageDevices => 'Sign out and lock devices',
            self::ManageUsers => 'Invite and remove people',
            self::ManagePermissions => 'Change role permissions',
            self::ManageConnections => 'Manage connections (Joby, YouTube, WordPress, Upload-Post)',
            self::ManageSetup => 'Run company setup',
            self::ManageBilling => 'Manage billing',
            self::ViewReports => 'View reports',
        };
    }

    public function group(): string
    {
        return match (true) {
            str_starts_with($this->value, 'jobs.') => 'Jobs',
            str_starts_with($this->value, 'team.') => 'Team',
            default => 'Company',
        };
    }
}
