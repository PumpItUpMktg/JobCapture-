<?php

namespace PumpItUp\Support;

use Illuminate\Support\ServiceProvider;

/**
 * Auto-discovered by the host app through Composer (`extra.laravel.providers`), the same way every package in
 * /packages plugs in. It registers nothing yet; shared bindings land here as packages grow.
 */
class SupportServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(Packages::class);
    }
}
