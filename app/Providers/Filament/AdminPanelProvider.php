<?php

namespace App\Providers\Filament;

use App\Http\Middleware\EnsureTenantSelected;
use App\Http\Middleware\ResolveCurrentSite;
use Filament\Http\Middleware\Authenticate;
use Filament\Http\Middleware\AuthenticateSession;
use Filament\Http\Middleware\DisableBladeIconComponents;
use Filament\Http\Middleware\DispatchServingFilamentEvent;
use Filament\Panel;
use Filament\PanelProvider;
use Filament\Support\Colors\Color;
use Filament\View\PanelsRenderHook;
use Illuminate\Contracts\View\View;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\View\Middleware\ShareErrorsFromSession;

/**
 * The one operator panel: Setup (onboard a client → connect their WordPress → add techs → activate), Jobs
 * (review + board), Published. Tenant-locked: an operator works one client at a time (ActiveTenant), and
 * the resolved tenant is bound into CurrentSite so SiteScope is live on every request.
 */
class AdminPanelProvider extends PanelProvider
{
    public function panel(Panel $panel): Panel
    {
        return $panel
            ->default()
            ->id('admin')
            ->path('admin')
            ->login()
            ->brandName('Job Capture')
            ->colors(['primary' => Color::Indigo])
            ->renderHook(PanelsRenderHook::HEAD_END, fn (): View => view('filament.shared.interaction-styles'))
            ->navigationGroups(['Jobs', 'Setup', 'Administration'])
            ->discoverPages(in: app_path('Filament/Pages'), for: 'App\\Filament\\Pages')
            ->discoverPages(in: app_path('Filament/Console/Pages'), for: 'App\\Filament\\Console\\Pages')
            ->discoverResources(in: app_path('Filament/Resources'), for: 'App\\Filament\\Resources')
            ->discoverWidgets(in: app_path('Filament/Widgets'), for: 'App\\Filament\\Widgets')
            ->middleware([
                EncryptCookies::class,
                AddQueuedCookiesToResponse::class,
                StartSession::class,
                AuthenticateSession::class,
                ShareErrorsFromSession::class,
                PreventRequestForgery::class,
                SubstituteBindings::class,
                DisableBladeIconComponents::class,
                DispatchServingFilamentEvent::class,
                EnsureTenantSelected::class,
            ])
            ->authMiddleware([Authenticate::class, ResolveCurrentSite::class], isPersistent: true);
    }
}
