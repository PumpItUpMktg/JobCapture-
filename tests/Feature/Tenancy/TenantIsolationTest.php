<?php

use App\Models\Account;
use App\Models\Concerns\BelongsToSite;
use App\Models\Connection;
use App\Models\Job;
use App\Models\Location;
use App\Models\Membership;
use App\Models\Site;
use App\Models\TechDevice;
use App\Models\User;
use App\Support\CurrentSite;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/** Every model in app/Models that holds a tenant's rows (uses BelongsToSite). */
function tenantModels(): array
{
    // Read from disk, not app_path(): datasets resolve before the app boots.
    return collect(glob(dirname(__DIR__, 3).'/app/Models/*.php'))
        ->map(fn (string $file): string => 'App\\Models\\'.Str::before(basename($file), '.php'))
        ->filter(fn (string $class): bool => is_subclass_of($class, Model::class)
            && in_array(BelongsToSite::class, class_uses_recursive($class), true))
        ->values()
        ->all();
}

afterEach(fn () => CurrentSite::clear());

it('finds the tenant-owned models', function () {
    expect(tenantModels())->toContain(Job::class, Connection::class, TechDevice::class, Location::class);
});

it('scopes every tenant-owned model to the working tenant', function (string $class) {
    $site = Site::factory()->create();
    CurrentSite::set($site->id);

    $sql = $class::query()->toRawSql();

    expect($sql)->toContain('"site_id" = \''.$site->id.'\'');
})->with(fn () => tenantModels());

it('scopes every tenant-owned model to the signed-in client company', function (string $class) {
    $account = Account::factory()->create();
    $site = Site::factory()->create(['account_id' => $account->id]);
    $owner = User::factory()->owner()->create();
    Membership::create(['user_id' => $owner->id, 'account_id' => $account->id, 'role' => 'owner']);
    $this->actingAs($owner);

    $sql = $class::query()->toRawSql();

    expect($sql)->toContain('"site_id" in (\''.$site->id.'\')');
})->with(fn () => tenantModels());

it('never returns another tenant’s rows, locked or signed in', function () {
    $a = Site::factory()->create();
    $b = Site::factory()->create();

    foreach ([$a, $b] as $site) {
        Job::factory()->create(['site_id' => $site->id]);
        Connection::factory()->create(['site_id' => $site->id]);
        TechDevice::factory()->create(['site_id' => $site->id]);
        Location::factory()->create(['site_id' => $site->id]);
    }

    CurrentSite::set($a->id);
    foreach ([Job::class, Connection::class, TechDevice::class, Location::class] as $class) {
        expect($class::query()->pluck('site_id')->unique()->all())->toBe([$a->id]);
    }
    CurrentSite::clear();

    $owner = User::factory()->owner()->create();
    Membership::create(['user_id' => $owner->id, 'account_id' => $b->account_id, 'role' => 'owner']);
    $this->actingAs($owner);

    foreach ([Job::class, Connection::class, TechDevice::class, Location::class] as $class) {
        expect($class::query()->pluck('site_id')->unique()->all())->toBe([$b->id]);
    }
});

it('shows a client user with no company nothing at all', function () {
    Job::factory()->create();
    $this->actingAs(User::factory()->manager()->create());

    expect(Job::query()->count())->toBe(0);
});
