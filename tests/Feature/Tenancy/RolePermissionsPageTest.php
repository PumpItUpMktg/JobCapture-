<?php

use App\Enums\AuditAction;
use App\Filament\Console\Pages\RolePermissions;
use App\Models\Account;
use App\Models\AuditLog;
use App\Models\Membership;
use App\Models\Site;
use App\Models\User;
use Filament\Facades\Filament;
use Livewire\Livewire;
use PumpItUp\CoreTenancy\ClientRole;
use PumpItUp\CoreTenancy\Permission;

function rolePermissionsCompany(string $role = 'owner'): array
{
    $account = Account::factory()->create(['name' => 'Acme Basements']);
    $site = Site::factory()->create(['account_id' => $account->id]);
    $user = User::factory()->state(['role' => $role])->create();
    Membership::create(['user_id' => $user->id, 'account_id' => $account->id, 'role' => $role]);

    return [$account, $site, $user];
}

function rolePermissionsPage(): RolePermissions
{
    $page = new RolePermissions;
    $page->mount();

    return $page;
}

it('opens for an Owner and Pump It Up staff, not for a Manager or Tech', function () {
    [, , $owner] = rolePermissionsCompany('owner');
    $this->actingAs($owner);
    expect(RolePermissions::canAccess())->toBeTrue();

    [, , $manager] = rolePermissionsCompany('manager');
    $this->actingAs($manager);
    expect(RolePermissions::canAccess())->toBeFalse();

    [, , $tech] = rolePermissionsCompany('tech');
    $this->actingAs($tech);
    expect(RolePermissions::canAccess())->toBeFalse();

    $this->actingAs(User::factory()->admin()->create());
    expect(RolePermissions::canAccess())->toBeTrue();
});

it('lets an Owner open the screen once Manager is given "Change role permissions"', function () {
    [$account] = rolePermissionsCompany('owner');
    $manager = User::factory()->manager()->create();
    Membership::create(['user_id' => $manager->id, 'account_id' => $account->id, 'role' => 'manager']);

    $account->setPermission(ClientRole::Manager, Permission::ManagePermissions, true);

    $this->actingAs($manager);
    expect(RolePermissions::canAccess())->toBeTrue();
});

it('shows the matrix with the Owner column always on', function () {
    [, , $owner] = rolePermissionsCompany('owner');
    $this->actingAs($owner);

    $rows = collect(rolePermissionsPage()->matrix)->flatMap(fn (array $g): array => $g['rows']);

    expect($rows)->toHaveCount(count(Permission::cases()))
        ->and($rows->every(fn (array $r): bool => $r['roles']['owner']))->toBeTrue()
        ->and($rows->firstWhere('value', 'jobs.capture')['roles']['tech'])->toBeTrue()
        ->and($rows->firstWhere('value', 'jobs.publish')['roles']['tech'])->toBeFalse();
});

it('toggles a permission for the Owner’s own company, audits it, and can reset', function () {
    [$account, , $owner] = rolePermissionsCompany('owner');
    [$other] = rolePermissionsCompany('owner');
    $this->actingAs($owner);

    $page = rolePermissionsPage();
    $page->toggle('tech', 'jobs.view_all');

    expect($account->fresh()->permissionsFor(ClientRole::Tech)->allows(Permission::ViewAllJobs))->toBeTrue()
        ->and($other->fresh()->permissionsFor(ClientRole::Tech)->allows(Permission::ViewAllJobs))->toBeFalse()
        ->and(AuditLog::query()->where('action', AuditAction::PermissionChanged)->count())->toBe(1);

    $page->resetRole('tech');
    expect($account->fresh()->rolePermissions()->count())->toBe(0);
});

it('ignores attempts to change the Owner role or unknown values', function () {
    [$account, , $owner] = rolePermissionsCompany('owner');
    $this->actingAs($owner);

    $page = rolePermissionsPage();
    $page->toggle('owner', 'company.billing');
    $page->toggle('tech', 'nope');
    $page->toggle('boss', 'jobs.capture');

    expect($account->fresh()->rolePermissions()->count())->toBe(0);
});

it('renders the screen', function () {
    [, , $owner] = rolePermissionsCompany('owner');
    $this->actingAs($owner);
    Filament::setCurrentPanel(Filament::getPanel('admin'));

    Livewire::test(RolePermissions::class)
        ->assertSee('Acme Basements')
        ->assertSee("See everyone's jobs")
        ->call('toggle', 'manager', 'jobs.delete')
        ->assertOk();
});
