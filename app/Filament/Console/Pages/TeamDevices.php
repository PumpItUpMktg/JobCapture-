<?php

namespace App\Filament\Console\Pages;

use App\Enums\UserRole;
use App\JobCapture\Auth\AccessControl;
use App\JobCapture\Auth\TechRoster;
use App\Models\Scopes\SiteScope;
use App\Models\TechDevice;
use App\Models\User;
use BackedEnum;
use Filament\Notifications\Notification;
use Illuminate\Support\Facades\Auth;
use PumpItUp\CoreTenancy\Permission;

/**
 * Console → Team → Devices & access: a company's Owner (or anyone given "Sign out and lock devices") sees every
 * capture device in their company and can sign any one out, send a new sign-in code, or lock a person out of
 * everything. Pump It Up staff see every company's.
 */
class TeamDevices extends ConsolePage
{
    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-device-phone-mobile';

    protected static string|\UnitEnum|null $navigationGroup = 'Team';

    protected static ?int $navigationSort = 10;

    protected static ?string $slug = 'devices';

    protected string $view = 'filament.console.team-devices';

    /** @var array{name: string, code: string, link: string}|null shown once after a new code is issued */
    public ?array $lastIssued = null;

    public static function getNavigationLabel(): string
    {
        return __('Devices & access');
    }

    public static function canAccess(): bool
    {
        $user = Auth::user();

        return $user instanceof User && ! $user->isLocked() && $user->hasCompanyPermission(Permission::ManageDevices);
    }

    public function getTitle(): string
    {
        return __('Devices & access');
    }

    /** @return list<array{site_id: string, site: string, techs: list<array<string, mixed>>}> */
    public function getRosterProperty(): array
    {
        return app(TechRoster::class)->forUser($this->user());
    }

    /**
     * The people of the company being managed: the person's own company, or for Pump It Up staff the company of
     * the site picked in the switcher.
     *
     * @return list<array{id: string, name: string, email: string, role: string, locked: bool, self: bool}>
     */
    public function getPeopleProperty(): array
    {
        $actor = $this->user();
        $account = $actor->isSuperAdmin() ? $this->currentSite()?->account : $actor->companyAccount();
        if ($account === null) {
            return [];
        }

        return User::query()
            ->whereHas('memberships', fn ($q) => $q->where('account_id', $account->id))
            ->orderBy('name')
            ->get()
            ->filter(fn (User $u): bool => $u->role->clientRole() !== null)
            ->map(fn (User $u): array => [
                'id' => (string) $u->id,
                'name' => (string) $u->name,
                'email' => str_ends_with((string) $u->email, '@device.local') ? '' : (string) $u->email,
                'role' => __($u->role->label()),
                'locked' => $u->isLocked(),
                'self' => $u->is($actor),
            ])
            ->values()
            ->all();
    }

    /** Pump It Up staff pick the company with the site switcher. */
    public function isPlatformStaff(): bool
    {
        return $this->user()->isSuperAdmin();
    }

    public function signOut(string $deviceId): void
    {
        $device = $this->device($deviceId);
        if ($device === null) {
            return;
        }

        app(AccessControl::class)->signOutDevice($device, $this->user());
        Notification::make()->title(__(':name is signed out on that phone.', ['name' => $device->name]))->success()->send();
    }

    public function newCode(string $deviceId): void
    {
        $device = $this->device($deviceId);
        if ($device === null) {
            return;
        }

        $issued = app(TechRoster::class)->refresh($device);
        if ($issued === null) {
            Notification::make()->title(__('That device is signed out. Reactivate it first.'))->warning()->send();

            return;
        }

        $this->lastIssued = ['name' => (string) $device->name, 'code' => $issued['code'], 'link' => $issued['link']];
    }

    public function reactivate(string $deviceId): void
    {
        $device = $this->device($deviceId);
        if ($device === null) {
            return;
        }

        $issued = app(TechRoster::class)->reactivate($device);
        $this->lastIssued = ['name' => (string) $device->name, 'code' => $issued['code'], 'link' => $issued['link']];
    }

    public function lock(string $userId): void
    {
        $target = $this->person($userId);
        if ($target === null) {
            return;
        }

        $count = app(AccessControl::class)->lock($target, $this->user());
        Notification::make()
            ->title(__(':name is locked out. :count device(s) signed out.', ['name' => $target->name, 'count' => $count]))
            ->success()->send();
    }

    public function unlock(string $userId): void
    {
        $target = $this->person($userId);
        if ($target === null) {
            return;
        }

        app(AccessControl::class)->unlock($target, $this->user());
        Notification::make()->title(__(':name can sign in again.', ['name' => $target->name]))->success()->send();
    }

    public function dismissIssued(): void
    {
        $this->lastIssued = null;
    }

    /** A device the signed-in person may manage, or null. */
    private function device(string $id): ?TechDevice
    {
        $device = TechDevice::withoutGlobalScope(SiteScope::class)->find($id);

        return $device !== null && $this->user()->can('revoke', $device) ? $device : null;
    }

    /**
     * A person the signed-in person may lock: in a company they manage, never themselves, and only an Owner
     * (or Pump It Up staff) may lock an Owner.
     */
    private function person(string $id): ?User
    {
        $actor = $this->user();
        $target = User::query()->find($id);

        if ($target === null || $target->is($actor) || $target->role->clientRole() === null) {
            return null;
        }

        if ($actor->isSuperAdmin()) {
            return $target;
        }

        $sameCompany = $actor->companyAccount() !== null && $target->companyAccount()?->is($actor->companyAccount()) === true;
        $mayLockOwner = $target->role !== UserRole::Owner || $actor->role === UserRole::Owner;

        return $sameCompany && $mayLockOwner && $actor->hasCompanyPermission(Permission::ManageDevices) ? $target : null;
    }
}
