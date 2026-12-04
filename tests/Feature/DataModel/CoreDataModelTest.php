<?php

use App\Enums\ConsentStatus;
use App\Enums\MediaKind;
use App\Enums\PublishSurfaceKind;
use App\Enums\PublishSurfaceStatus;
use App\Models\Account;
use App\Models\Connection;
use App\Models\Customer;
use App\Models\Job;
use App\Models\Media;
use App\Models\PublishSurface;
use App\Models\Site;
use App\Support\CurrentSite;
use Database\Seeders\DemoTenantSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use PumpItUp\CoreTenancy\Product;

test('customer name, phone, email and address are encrypted at rest and read back in plain text', function (): void {
    $customer = Customer::factory()->create([
        'full_name' => 'Jane Homeowner', 'phone' => '(215) 555-0100', 'email' => 'jane@example.com', 'address' => '12 Main St',
    ]);

    $raw = DB::table('customers')->where('id', $customer->id)->first();
    foreach (['full_name' => 'Jane Homeowner', 'phone' => '(215) 555-0100', 'email' => 'jane@example.com', 'address' => '12 Main St'] as $column => $plain) {
        expect($raw->{$column})->not->toBe($plain)->not->toContain($plain);
    }

    $fresh = Customer::withoutGlobalScopes()->find($customer->id);
    expect($fresh->full_name)->toBe('Jane Homeowner')
        ->and($fresh->email)->toBe('jane@example.com')
        ->and($fresh->toArray())->not->toHaveKeys(['full_name', 'phone', 'email', 'address']);
});

test('the display name is first name and last initial only', function (): void {
    expect(Customer::displayNameFor('Jane  Q. Homeowner'))->toBe('Jane H.')
        ->and(Customer::displayNameFor('Cher'))->toBe('Cher')
        ->and(Customer::displayNameFor('  '))->toBeNull();
});

test('a job\'s full name, true address and true coordinates are encrypted at rest; the public fields are not', function (): void {
    $job = Job::factory()->create([
        'client_name_full' => 'Jane Homeowner', 'address_true' => '12 Main St, Doylestown, PA',
        'lat_true' => 40.3101, 'lng_true' => -75.1299, 'lat_jittered' => 40.3110, 'client_name_display' => 'Jane H.',
    ]);

    $raw = DB::table('job_captures')->where('id', $job->id)->first();
    expect($raw->client_name_full)->not->toContain('Jane')
        ->and($raw->address_true)->not->toContain('Main')
        ->and((string) $raw->lat_true)->not->toContain('40.31')
        ->and((string) $raw->lng_true)->not->toContain('75.12')
        ->and($raw->client_name_display)->toBe('Jane H.')
        ->and((float) $raw->lat_jittered)->toBe(40.311);

    $fresh = Job::withoutGlobalScopes()->find($job->id);
    expect($fresh->client_name_full)->toBe('Jane Homeowner')
        ->and($fresh->address_true)->toBe('12 Main St, Doylestown, PA')
        ->and($fresh->lat_true)->toBe('40.3101000')
        ->and((float) $fresh->lng_true)->toBe(-75.1299);

    $fresh->forceFill(['lat_true' => null])->save();
    expect(Job::withoutGlobalScopes()->find($job->id)->lat_true)->toBeNull();
});

test('a job publishes to four surfaces, each with its own status, attempts and error', function (): void {
    $job = Job::factory()->create();
    foreach (PublishSurfaceKind::cases() as $surface) {
        PublishSurface::factory()->for($job, 'job')->surface($surface)->create();
    }
    expect($job->publishSurfaces()->count())->toBe(4)
        ->and(array_map(fn ($c) => $c->value, PublishSurfaceStatus::cases()))->toBe(['pending', 'done', 'failed']);

    $social = $job->publishSurfaces()->where('surface', 'social')->firstOrFail();
    $social->recordAttempt(false, error: 'Upload-Post: profile not connected');
    $wordpress = $job->wordpressSurface()->firstOrFail();
    $wordpress->recordAttempt(true, '4321');

    expect($social->fresh()->status)->toBe(PublishSurfaceStatus::Failed)
        ->and($social->fresh()->attempts)->toBe(1)
        ->and($social->fresh()->last_error)->toContain('not connected')
        ->and($wordpress->fresh()->status)->toBe(PublishSurfaceStatus::Done)
        ->and($wordpress->fresh()->external_id)->toBe('4321')
        ->and($wordpress->fresh()->done_at)->not->toBeNull();

    // One row per job and surface.
    expect(fn () => PublishSurface::factory()->for($job, 'job')->surface(PublishSurfaceKind::Social)->create())
        ->toThrow(QueryException::class);
});

test('media rows belong to a job and its tenant, sorted, and soft-delete', function (): void {
    $job = Job::factory()->create();
    Media::factory()->for($job, 'job')->create(['site_id' => $job->site_id, 'sort' => 1]);
    $first = Media::factory()->for($job, 'job')->create(['site_id' => $job->site_id, 'sort' => 0]);
    Media::factory()->video()->for($job, 'job')->create(['site_id' => $job->site_id, 'sort' => 2]);

    expect($job->media()->pluck('id')->first())->toBe($first->id)
        ->and($job->media()->where('kind', MediaKind::Video->value)->count())->toBe(1);

    $first->delete();
    expect($job->media()->count())->toBe(2)
        ->and(Media::withoutGlobalScopes()->withTrashed()->whereKey($first->id)->exists())->toBeTrue();
});

test('the new tenant tables are scoped: one company never sees another\'s customers, media or surfaces', function (): void {
    $mine = Job::factory()->create();
    $theirs = Job::factory()->create();
    Customer::factory()->create(['site_id' => $mine->site_id]);
    Customer::factory()->create(['site_id' => $theirs->site_id]);
    PublishSurface::factory()->for($mine, 'job')->create();
    PublishSurface::factory()->for($theirs, 'job')->create();
    Media::factory()->for($theirs, 'job')->create(['site_id' => $theirs->site_id]);

    CurrentSite::set($mine->site_id);
    expect(Customer::query()->count())->toBe(1)
        ->and(PublishSurface::query()->count())->toBe(1)
        ->and(Media::query()->count())->toBe(0);
    CurrentSite::clear();
});

test('data licensing is off by default; consent is recorded on the job', function (): void {
    $account = Account::factory()->create();
    expect($account->fresh()->data_licensing_opt_in)->toBeFalse();

    $site = Site::factory()->create(['account_id' => $account->id]);
    $job = Job::factory()->create(['site_id' => $site->id]);
    expect($job->licensingOptIn())->toBeFalse()
        ->and($job->hasConsent())->toBeFalse();

    $account->update(['data_licensing_opt_in' => true]);
    $job->update(['consent_status' => ConsentStatus::Granted, 'consent_source' => 'joby_invoice', 'consent_reference' => 'INV-1001', 'consent_at' => now()]);
    $fresh = Job::withoutGlobalScopes()->find($job->id);
    expect($fresh->licensingOptIn())->toBeTrue()
        ->and($fresh->hasConsent())->toBeTrue()
        ->and($fresh->consent_reference)->toBe('INV-1001');

    expect(Connection::factory()->create()->fresh()->last_checked_at)->toBeNull();
});

test('the demo tenant seeder builds a full company and refuses production', function (): void {
    $this->seed(DemoTenantSeeder::class);

    $account = Account::query()->where('name', 'Demo Basement Co.')->firstOrFail();
    $site = $account->sites()->firstOrFail();
    expect($account->hasProduct(Product::JobCapture))->toBeTrue()
        ->and(Job::withoutGlobalScopes()->where('site_id', $site->id)->count())->toBe(2)
        ->and(Media::withoutGlobalScopes()->where('site_id', $site->id)->count())->toBe(4)
        ->and(PublishSurface::withoutGlobalScopes()->where('site_id', $site->id)->count())->toBe(3)
        ->and(Customer::withoutGlobalScopes()->where('site_id', $site->id)->count())->toBe(1);

    app()->detectEnvironment(fn () => 'production');
    expect(fn () => (new DemoTenantSeeder)->run())->toThrow(RuntimeException::class);
    app()->detectEnvironment(fn () => 'testing');
});
