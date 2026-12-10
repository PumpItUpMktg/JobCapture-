<?php

use Illuminate\Auth\AuthenticationException;
use Illuminate\Contracts\Http\Kernel as HttpKernel;
use Illuminate\Http\Request;

it('sends a signed-out visitor to the panel sign-in page instead of a missing "login" route', function () {
    // The guest redirect is registered when the HTTP kernel is built, so build it first.
    app(HttpKernel::class);

    $exception = new AuthenticationException;

    expect($exception->redirectTo(Request::create('/admin')))->toBe(route('filament.admin.auth.login'));
});

it('keeps production Horizon to a few workers so it fits beside the website', function () {
    expect(config('horizon.environments.production.default.maxProcesses'))->toBeLessThanOrEqual(2)
        ->and(config('horizon.environments.production.publish.maxProcesses'))->toBeLessThanOrEqual(1)
        ->and(config('horizon.defaults.default.maxJobs'))->toBeGreaterThan(0)
        ->and(config('horizon.defaults.default.maxTime'))->toBeGreaterThan(0);
});
