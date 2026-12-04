<?php

use PumpItUp\CoreTenancy\ClientRole;
use PumpItUp\CoreTenancy\Permission;
use PumpItUp\CoreTenancy\PermissionSet;

it('gives each role its defaults when the company has no overrides', function () {
    $tech = new PermissionSet(ClientRole::Tech);
    $manager = new PermissionSet(ClientRole::Manager);

    expect($tech->all())->toBe([Permission::CaptureJobs])
        ->and($manager->allows(Permission::PublishJobs))->toBeTrue()
        ->and($manager->allows(Permission::ManageBilling))->toBeFalse();
});

it('applies a company override on top of the defaults, both ways', function () {
    $tech = new PermissionSet(ClientRole::Tech, [
        Permission::ViewAllJobs->value => true,
        Permission::CaptureJobs->value => false,
    ]);

    expect($tech->allows(Permission::ViewAllJobs))->toBeTrue()
        ->and($tech->allows(Permission::CaptureJobs))->toBeFalse();
});

it('never lets overrides change what an Owner may do', function () {
    $owner = new PermissionSet(ClientRole::Owner, [Permission::ManageBilling->value => false]);

    expect($owner->all())->toBe(Permission::cases());
});

it('ignores a stored permission that no longer exists', function () {
    $tech = new PermissionSet(ClientRole::Tech, ['jobs.retired_thing' => true]);

    expect($tech->all())->toBe([Permission::CaptureJobs]);
});
