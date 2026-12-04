<?php

namespace App\Policies;

use App\Models\Job;
use App\Models\TechDevice;
use App\Models\User;
use PumpItUp\CoreTenancy\Permission;

/**
 * Who may do what to a job. Pump It Up's Super Admin tier may do everything; anyone else must belong to the
 * job's company and hold the permission, as set by that company's Owner (pumpitup/core-tenancy).
 */
class JobPolicy
{
    public function before(User $user): ?bool
    {
        return $user->isSuperAdmin() ? true : null;
    }

    public function viewAny(User $user): bool
    {
        return $user->hasCompanyPermission(Permission::ViewAllJobs)
            || $user->hasCompanyPermission(Permission::CaptureJobs);
    }

    /** Everyone's jobs with "see everyone's jobs"; otherwise only the jobs this person captured. */
    public function view(User $user, Job $job): bool
    {
        if ($user->hasCompanyPermission(Permission::ViewAllJobs, $job->site_id)) {
            return true;
        }

        return $user->hasCompanyPermission(Permission::CaptureJobs, $job->site_id) && $this->capturedBy($user, $job);
    }

    public function create(User $user): bool
    {
        return $user->hasCompanyPermission(Permission::CaptureJobs);
    }

    public function update(User $user, Job $job): bool
    {
        return $user->hasCompanyPermission(Permission::EditJobs, $job->site_id);
    }

    public function approve(User $user, Job $job): bool
    {
        return $user->hasCompanyPermission(Permission::ApproveJobs, $job->site_id);
    }

    public function publish(User $user, Job $job): bool
    {
        return $user->hasCompanyPermission(Permission::PublishJobs, $job->site_id);
    }

    public function repair(User $user, Job $job): bool
    {
        return $user->hasCompanyPermission(Permission::RepairPublishing, $job->site_id);
    }

    public function delete(User $user, Job $job): bool
    {
        return $user->hasCompanyPermission(Permission::DeleteJobs, $job->site_id);
    }

    private function capturedBy(User $user, Job $job): bool
    {
        return $job->tech_id !== null
            && TechDevice::query()->withoutGlobalScopes()->whereKey($job->tech_id)->where('user_id', $user->id)->exists();
    }
}
