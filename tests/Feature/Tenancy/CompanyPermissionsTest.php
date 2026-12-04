<?php

use App\JobCapture\Auth\TechProvisioner;
use App\Models\Account;
use App\Models\Connection;
use App\Models\Job;
use App\Models\Membership;
use App\Models\RolePermission;
use App\Models\Site;
use App\Models\TechDevice;
use App\Models\User;
use PumpItUp\CoreTenancy\ClientRole;
use PumpItUp\CoreTenancy\Permission;
use PumpItUp\CoreTenancy\Product;

/** A client company with one site, plus a person of the given role in it. */
function companyWith(string $role): array
{
    $account = Account::factory()->withProducts(Product::JobCapture)->create();
    $site = Site::factory()->create(['account_id' => $account->id]);
    $user = User::factory()->state(['role' => $role])->create();
    Membership::create(['user_id' => $user->id, 'account_id' => $account->id, 'site_id' => null, 'role' => $role]);

    return [$account, $site, $user];
}

it('stores only differences from the role defaults', function () {
    $account = Account::factory()->create();

    $account->setPermission(ClientRole::Manager, Permission::PublishJobs, true); // already a default
    expect(RolePermission::count())->toBe(0);

    $account->setPermission(ClientRole::Manager, Permission::PublishJobs, false);
    expect(RolePermission::count())->toBe(1);

    $account->setPermission(ClientRole::Manager, Permission::PublishJobs, true); // back to default
    expect(RolePermission::count())->toBe(0);
});

it('refuses to change the Owner role', function () {
    Account::factory()->create()->setPermission(ClientRole::Owner, Permission::ManageBilling, false);
})->throws(InvalidArgumentException::class);

it('lets a Manager approve and publish in their own company by default', function () {
    [, $site, $manager] = companyWith('manager');
    $job = Job::factory()->create(['site_id' => $site->id]);

    expect($manager->can('approve', $job))->toBeTrue()
        ->and($manager->can('publish', $job))->toBeTrue()
        ->and($manager->can('delete', $job))->toBeFalse();
});

it("follows the Owner's changes to a role", function () {
    [$account, $site, $manager] = companyWith('manager');
    $job = Job::factory()->create(['site_id' => $site->id]);

    $account->setPermission(ClientRole::Manager, Permission::PublishJobs, false);
    $account->setPermission(ClientRole::Manager, Permission::DeleteJobs, true);

    $manager = $manager->fresh();
    expect($manager->can('publish', $job))->toBeFalse()
        ->and($manager->can('delete', $job))->toBeTrue();
});

it('keeps each company’s permission changes to that company', function () {
    [$accountA, , $managerA] = companyWith('manager');
    [, $siteB, $managerB] = companyWith('manager');
    $jobB = Job::factory()->create(['site_id' => $siteB->id]);

    $accountA->setPermission(ClientRole::Manager, Permission::PublishJobs, false);

    expect($managerB->can('publish', $jobB))->toBeTrue()
        ->and($managerA->fresh()->hasCompanyPermission(Permission::PublishJobs))->toBeFalse();
});

it('never lets anyone act on another company, whatever their permissions', function () {
    [, , $owner] = companyWith('owner');
    [, $otherSite] = companyWith('owner');

    $job = Job::factory()->create(['site_id' => $otherSite->id]);
    $connection = Connection::factory()->create(['site_id' => $otherSite->id]);
    $device = TechDevice::factory()->create(['site_id' => $otherSite->id]);

    expect($owner->can('view', $job))->toBeFalse()
        ->and($owner->can('publish', $job))->toBeFalse()
        ->and($owner->can('update', $connection))->toBeFalse()
        ->and($owner->can('revoke', $device))->toBeFalse()
        ->and($owner->can('manageBilling', $otherSite->account))->toBeFalse();
});

it('lets a Tech see only the jobs they captured', function () {
    [, $site, $tech] = companyWith('tech');
    $device = TechDevice::factory()->create(['site_id' => $site->id, 'user_id' => $tech->id]);
    $mine = Job::factory()->create(['site_id' => $site->id, 'tech_id' => $device->id]);
    $theirs = Job::factory()->create(['site_id' => $site->id]);

    expect($tech->can('view', $mine))->toBeTrue()
        ->and($tech->can('view', $theirs))->toBeFalse()
        ->and($tech->can('approve', $mine))->toBeFalse();
});

it('gives the Owner billing, setup and permissions; not the Manager', function () {
    [$account, , $owner] = companyWith('owner');
    $manager = User::factory()->manager()->create();
    Membership::create(['user_id' => $manager->id, 'account_id' => $account->id, 'role' => 'manager']);

    foreach (['manageBilling', 'manageSetup', 'managePermissions', 'manageUsers'] as $ability) {
        expect($owner->can($ability, $account))->toBeTrue()
            ->and($manager->can($ability, $account))->toBeFalse();
    }
});

it('lets Pump It Up Super Admins act on every company', function () {
    [, $site] = companyWith('owner');
    $admin = User::factory()->admin()->create();
    $job = Job::factory()->create(['site_id' => $site->id]);

    expect($admin->can('publish', $job))->toBeTrue()
        ->and($admin->can('manageBilling', $site->account))->toBeTrue();
});

it('gives a newly provisioned tech a membership in the site’s company', function () {
    [$account, $site] = companyWith('owner');

    $device = app(TechProvisioner::class)->provision($site->id, 'Mike R.')['device'];

    expect($device->user->companyAccount()?->id)->toBe($account->id)
        ->and($device->user->hasCompanyPermission(Permission::CaptureJobs, $site))->toBeTrue();
});
