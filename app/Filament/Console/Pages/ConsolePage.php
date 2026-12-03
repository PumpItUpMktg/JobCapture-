<?php

namespace App\Filament\Console\Pages;

use App\Models\Site;
use App\Models\User;
use App\OpsConsole\ConsoleContext;
use App\Security\Capability;
use Filament\Pages\Page;
use Illuminate\Support\Facades\Auth;

/**
 * Base of every console page: the selected tenant (`siteId`, kept per user by {@see ConsoleContext}), the
 * tenant switcher's options, and the capability gate. A Site Admin sees their one site; a Super Admin picks.
 */
abstract class ConsolePage extends Page
{
    public ?string $siteId = null;

    public function mount(): void
    {
        $this->siteId = app(ConsoleContext::class)->current($this->user())?->id;
    }

    public function updatedSiteId(): void
    {
        $user = $this->user();
        if ($this->siteId !== null && ! app(ConsoleContext::class)->select($user, $this->siteId)) {
            // Refused (not visible to this user) — fall back to the resolved site.
            $this->siteId = app(ConsoleContext::class)->current($user)?->id;
        }
    }

    /** @return array<string, string> */
    public function getSiteOptionsProperty(): array
    {
        return app(ConsoleContext::class)->options($this->user());
    }

    public function currentSite(): ?Site
    {
        return $this->siteId !== null ? Site::query()->find($this->siteId) : null;
    }

    public function can(Capability $capability): bool
    {
        return $this->user()->hasCapability($capability);
    }

    public static function canAccess(): bool
    {
        $user = Auth::user();

        return $user instanceof User && $user->hasCapability(Capability::ViewDashboards);
    }

    protected function user(): User
    {
        $user = Auth::user();
        abort_unless($user instanceof User, 403);

        return $user;
    }
}
