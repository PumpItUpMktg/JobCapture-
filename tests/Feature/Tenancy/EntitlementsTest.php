<?php

use App\JobCapture\Onboarding\JobCaptureOnboarder;
use App\Models\Account;
use App\Models\Entitlement;
use App\Models\Job;
use App\Models\Membership;
use App\Models\Site;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use PumpItUp\CoreTenancy\EntitlementStatus;
use PumpItUp\CoreTenancy\Product;

it('lets one account hold both Job Capture and Launchpad', function () {
    $account = Account::factory()->withProducts(Product::JobCapture, Product::Launchpad)->create();

    expect($account->hasProduct(Product::JobCapture))->toBeTrue()
        ->and($account->hasProduct(Product::Launchpad))->toBeTrue()
        ->and($account->entitlements()->count())->toBe(2);
});

it('converts a Job Capture client to Launchpad with one entitlement insert and no data moved', function () {
    $account = Account::factory()->withProducts(Product::JobCapture)->create();
    $site = Site::factory()->create(['account_id' => $account->id]);
    Job::factory()->count(3)->create(['site_id' => $site->id]);
    Membership::create(['user_id' => User::factory()->owner()->create()->id, 'account_id' => $account->id, 'role' => 'owner']);

    $before = [Site::query()->withoutGlobalScopes()->count(), Job::query()->withoutGlobalScopes()->count(), Membership::count()];

    DB::enableQueryLog();
    $account->entitle(Product::Launchpad);
    $writes = collect(DB::getQueryLog())->pluck('query')
        ->reject(fn (string $sql): bool => str_starts_with(strtolower(ltrim($sql)), 'select'))
        ->values();
    DB::disableQueryLog();

    expect($writes)->toHaveCount(1)
        ->and(strtolower($writes[0]))->toStartWith('insert into "entitlements"')
        ->and([Site::query()->withoutGlobalScopes()->count(), Job::query()->withoutGlobalScopes()->count(), Membership::count()])->toBe($before)
        ->and($account->fresh()->hasProduct(Product::Launchpad))->toBeTrue()
        ->and($site->fresh()->account_id)->toBe($account->id);
});

it('keeps one row per product when a product is granted again', function () {
    $account = Account::factory()->create();

    $account->entitle(Product::JobCapture, EntitlementStatus::Trialing);
    $account->entitle(Product::JobCapture);

    expect($account->entitlements()->count())->toBe(1)
        ->and($account->entitlements()->first()->status)->toBe(EntitlementStatus::Active);
});

it('stops granting a product once suspended or past its end date', function () {
    $account = Account::factory()->create();
    $entitlement = $account->entitle(Product::JobCapture);

    $entitlement->update(['status' => EntitlementStatus::Suspended]);
    expect($account->fresh()->hasProduct(Product::JobCapture))->toBeFalse();

    $entitlement->update(['status' => EntitlementStatus::Active, 'ends_at' => now()->subDay()]);
    expect($account->fresh()->hasProduct(Product::JobCapture))->toBeFalse();
});

it('gives every newly onboarded client the Job Capture entitlement', function () {
    $site = app(JobCaptureOnboarder::class)->createClient('Acme Basements LLC', 'Acme Basements');

    expect(Entitlement::query()->where('account_id', $site->account_id)->pluck('product')->all())
        ->toBe([Product::JobCapture]);
});
