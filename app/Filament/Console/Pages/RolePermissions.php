<?php

namespace App\Filament\Console\Pages;

use App\Enums\AuditAction;
use App\Models\Account;
use App\Models\User;
use App\Security\Audit;
use BackedEnum;
use Filament\Notifications\Notification;
use Illuminate\Support\Facades\Auth;
use PumpItUp\CoreTenancy\ClientRole;
use PumpItUp\CoreTenancy\Permission;

/**
 * Console → Team → Roles & permissions: a company's Owner decides what their Managers and Techs may do.
 * One switch per permission per role; the Owner column is shown but fixed. Changes apply to this company
 * only and are written to the audit log. Pump It Up's Super Admins can open it for whichever company the
 * site picker is on.
 */
class RolePermissions extends ConsolePage
{
    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-shield-check';

    protected static string|\UnitEnum|null $navigationGroup = 'Team';

    protected static ?int $navigationSort = 20;

    protected static ?string $slug = 'roles-permissions';

    protected string $view = 'filament.console.role-permissions';

    public static function getNavigationLabel(): string
    {
        return __('Roles & permissions');
    }

    public static function canAccess(): bool
    {
        $user = Auth::user();
        if (! $user instanceof User) {
            return false;
        }

        if ($user->isSuperAdmin()) {
            return true;
        }

        $account = $user->companyAccount();

        return $account !== null && $user->can('managePermissions', $account);
    }

    public function getTitle(): string
    {
        return __('Roles & permissions');
    }

    /** Pump It Up staff pick the company through the site switcher; an Owner always edits their own. */
    public function isPlatformStaff(): bool
    {
        return $this->user()->isSuperAdmin();
    }

    /** The company being edited: the Owner's own, or for a Super Admin the company of the picked site. */
    public function account(): ?Account
    {
        $user = $this->user();

        if (! $user->isSuperAdmin()) {
            return $user->companyAccount();
        }

        return $this->currentSite()?->account;
    }

    /**
     * @return list<array{group: string, rows: list<array{value: string, label: string, roles: array<string, bool>}>}>
     */
    public function getMatrixProperty(): array
    {
        $account = $this->account();
        if ($account === null) {
            return [];
        }

        $sets = [];
        foreach (ClientRole::cases() as $role) {
            $sets[$role->value] = $account->permissionsFor($role);
        }

        $groups = [];
        foreach (Permission::cases() as $permission) {
            $roles = [];
            foreach (ClientRole::cases() as $role) {
                $roles[$role->value] = $sets[$role->value]->allows($permission);
            }

            $groups[$permission->group()][] = [
                'value' => $permission->value,
                'label' => __($permission->label()),
                'roles' => $roles,
            ];
        }

        $out = [];
        foreach ($groups as $group => $rows) {
            $out[] = ['group' => __($group), 'rows' => $rows];
        }

        return $out;
    }

    /** @return list<array{value: string, label: string, configurable: bool}> */
    public function getRolesProperty(): array
    {
        return array_map(fn (ClientRole $role): array => [
            'value' => $role->value,
            'label' => __($role->label()),
            'configurable' => $role->isConfigurable(),
        ], ClientRole::cases());
    }

    public function toggle(string $role, string $permission): void
    {
        $account = $this->account();
        $clientRole = ClientRole::tryFrom($role);
        $perm = Permission::tryFrom($permission);

        if ($account === null || $clientRole === null || $perm === null || ! $clientRole->isConfigurable()) {
            return;
        }

        $user = $this->user();
        abort_unless($user->can('managePermissions', $account), 403);

        $granted = ! $account->permissionsFor($clientRole)->allows($perm);
        $account->setPermission($clientRole, $perm, $granted);

        app(Audit::class)->log(AuditAction::PermissionChanged, $account, (string) $user->id, [
            'role' => $clientRole->value,
            'permission' => $perm->value,
            'granted' => $granted,
        ]);

        Notification::make()
            ->title(__(':role: :permission :state', [
                'role' => __($clientRole->label()),
                'permission' => __($perm->label()),
                'state' => $granted ? __('on') : __('off'),
            ]))
            ->success()->send();
    }

    /** Put one role back to the defaults (drops this company's overrides for it). */
    public function resetRole(string $role): void
    {
        $account = $this->account();
        $clientRole = ClientRole::tryFrom($role);

        if ($account === null || $clientRole === null || ! $clientRole->isConfigurable()) {
            return;
        }

        $user = $this->user();
        abort_unless($user->can('managePermissions', $account), 403);

        $account->rolePermissions()->where('role', $clientRole->value)->delete();
        $account->unsetRelation('rolePermissions');

        app(Audit::class)->log(AuditAction::PermissionChanged, $account, (string) $user->id, [
            'role' => $clientRole->value,
            'reset' => true,
        ]);

        Notification::make()->title(__(':role reset to the defaults', ['role' => __($clientRole->label())]))->success()->send();
    }
}
