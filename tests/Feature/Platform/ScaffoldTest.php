<?php

use App\Models\User;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Gate;
use PumpItUp\Support\Packages;
use PumpItUp\Support\SupportServiceProvider;

it('autoloads a package from /packages through the Composer path repository', function () {
    expect(class_exists(Packages::class))->toBeTrue()
        ->and(app()->getProvider(SupportServiceProvider::class))->not->toBeNull()
        ->and(app(Packages::class)->installed())->toHaveKey('pumpitup/support');
});

it('registers Flare and Horizon commands', function () {
    $commands = array_keys(Artisan::all());

    expect($commands)->toContain('flare:test')
        ->and($commands)->toContain('horizon')
        ->and($commands)->toContain('horizon:snapshot');
});

it('reports an exception without a Flare key and does not throw', function () {
    config()->set('flare.key', null);

    report(new RuntimeException('Flare wiring smoke test'));

    expect(true)->toBeTrue();
});

it('lets only Super Admins open the Horizon dashboard', function () {
    expect(Gate::forUser(User::factory()->admin()->create())->allows('viewHorizon'))->toBeTrue()
        ->and(Gate::forUser(User::factory()->siteAdmin()->create())->allows('viewHorizon'))->toBeFalse()
        ->and(Gate::forUser(User::factory()->client()->create())->allows('viewHorizon'))->toBeFalse();
});

it('keeps the Horizon dashboard closed to guests, even locally', function () {
    $this->get('/horizon')->assertForbidden();
});
