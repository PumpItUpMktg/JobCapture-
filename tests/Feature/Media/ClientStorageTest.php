<?php

use App\JobCapture\Photos\JobPhotoStore;
use App\JobCapture\Photos\PhotoUrl;
use App\Jobs\PublishJob;
use App\Models\Account;
use App\Models\Job;
use App\Models\LibraryPhoto;
use App\Models\Media;
use App\Models\Site;
use App\Publishing\TenantStorage;
use App\Support\CurrentSite;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;

beforeEach(function (): void {
    // A real (local) main bucket, so dedicated buckets can be told apart: each is a folder beside it.
    $this->root = storage_path('framework/testing/r2-'.uniqid());
    config(['filesystems.disks.r2' => ['driver' => 'local', 'root' => $this->root, 'url' => 'https://media.piu-jobcapture.com', 'throw' => false]]);
    Storage::forgetDisk('r2');
});

afterEach(function (): void {
    File::deleteDirectory($this->root);
    File::deleteDirectory($this->root.'-buckets');
    CurrentSite::clear();
});

function clientJob(?Account $account = null): Job
{
    $account ??= Account::factory()->create();
    $site = Site::factory()->create(['account_id' => $account->id]);

    return Job::factory()->create(['site_id' => $site->id, 'lat_true' => null, 'lng_true' => null, 'lat_jittered' => null, 'lng_jittered' => null]);
}

test('new files land in one folder per client company, and links use the media domain', function () {
    $job = clientJob();
    $site = Site::query()->findOrFail($job->site_id);

    $rows = app(JobPhotoStore::class)->store($site, $job, [['bytes' => tinyJpeg(), 'filename' => '1.jpg']], 3);
    $key = $rows[0]['r2_key'];

    expect($key)->toBe('clients/'.$site->account_id.'/sites/'.$site->id.'/jobs/'.$job->id.'/1.jpg')
        ->and(Storage::disk('r2')->exists($key))->toBeTrue()
        ->and(PhotoUrl::for($key))->toBe('https://media.piu-jobcapture.com/'.$key);

    $library = app(TenantStorage::class)->putForLibrary(Account::query()->findOrFail($site->account_id), 'abc.jpg', 'x');
    expect($library)->toBe('clients/'.$site->account_id.'/library/abc.jpg');
});

test('a client with a dedicated bucket stores and serves from it; others stay in the main bucket', function () {
    $dedicated = Account::factory()->create(['media_bucket' => 'client-acme', 'media_public_url' => 'https://media.acme-roofing.com']);
    $job = clientJob($dedicated);
    $other = clientJob();
    $store = app(JobPhotoStore::class);

    $key = $store->store(Site::query()->findOrFail($job->site_id), $job, [['bytes' => tinyJpeg()]], 3)[0]['r2_key'];
    $otherKey = $store->store(Site::query()->findOrFail($other->site_id), $other, [['bytes' => tinyJpeg()]], 3)[0]['r2_key'];

    expect(File::exists($this->root.'-buckets/client-acme/'.$key))->toBeTrue()
        ->and(Storage::disk('r2')->exists($key))->toBeFalse()
        ->and(Storage::disk('r2')->exists($otherKey))->toBeTrue()
        ->and(PhotoUrl::for($key))->toBe('https://media.acme-roofing.com/'.$key)
        ->and(PhotoUrl::for($otherKey))->toStartWith('https://media.piu-jobcapture.com/clients/');
});

test('old files move into client folders without breaking live links, then the old copies are cleaned up', function () {
    Queue::fake();
    $job = clientJob();
    $site = Site::query()->findOrFail($job->site_id);
    $old = 'sites/'.$site->id.'/jobs/'.$job->id.'/1.jpg';
    Storage::disk('r2')->put($old, 'jpeg-bytes');
    Storage::disk('r2')->put('sites/'.$site->id.'/jobs/'.$job->id.'/video.mp4', 'mp4');
    $job->update(['photos' => [['r2_key' => $old, 'hash' => str_repeat('a', 64)]], 'status' => 'published']);
    Media::query()->withoutGlobalScopes()->create(['site_id' => $site->id, 'job_capture_id' => $job->id, 'kind' => 'video', 'r2_key' => 'sites/'.$site->id.'/jobs/'.$job->id.'/video.mp4']);
    $libraryOld = 'accounts/'.$site->account_id.'/library/lib.jpg';
    Storage::disk('r2')->put($libraryOld, 'lib');
    $library = LibraryPhoto::factory()->create(['account_id' => $site->account_id, 'r2_key' => $libraryOld]);

    $this->artisan('jobcapture:media-move-to-client-folders')->expectsOutputToContain('Would move 3 file(s)')->assertSuccessful();
    expect(Job::withoutGlobalScopes()->find($job->id)->photos[0]['r2_key'])->toBe($old);

    $this->artisan('jobcapture:media-move-to-client-folders --execute --republish')->assertSuccessful();

    $new = 'clients/'.$site->account_id.'/'.$old;
    $fresh = Job::withoutGlobalScopes()->find($job->id);
    expect($fresh->photos[0]['r2_key'])->toBe($new)
        ->and(Media::query()->withoutGlobalScopes()->where('job_capture_id', $job->id)->where('kind', 'photo')->sole()->r2_key)->toBe($new)
        ->and(Media::query()->withoutGlobalScopes()->withTrashed()->where('job_capture_id', $job->id)->count())->toBe(2) // nothing duplicated or dropped
        ->and(Media::query()->withoutGlobalScopes()->where('kind', 'video')->sole()->r2_key)->toStartWith('clients/'.$site->account_id.'/sites/')
        ->and($library->fresh()->r2_key)->toBe('clients/'.$site->account_id.'/library/lib.jpg')
        ->and(Storage::disk('r2')->get($new))->toBe('jpeg-bytes')
        ->and(Storage::disk('r2')->exists($old))->toBeTrue(); // the old link still works
    Queue::assertPushed(PublishJob::class, fn (PublishJob $p): bool => $p->jobId === $job->id);

    // Running it again changes nothing.
    $this->artisan('jobcapture:media-move-to-client-folders --execute')->expectsOutputToContain('Moved 0 file(s)');

    // Old copies go only after the grace period.
    $this->artisan('jobcapture:media-cleanup-moved --execute')->expectsOutputToContain('Deleted 0');
    $this->travel(15)->days();
    $this->artisan('jobcapture:media-cleanup-moved --execute')->expectsOutputToContain('Deleted 3');
    expect(Storage::disk('r2')->exists($old))->toBeFalse()
        ->and(Storage::disk('r2')->exists($new))->toBeTrue();
});

test('a client moves to its own bucket: files copied, the client switched, links follow', function () {
    $account = Account::factory()->create();
    $job = clientJob($account);
    $key = app(JobPhotoStore::class)->store(Site::query()->findOrFail($job->site_id), $job, [['bytes' => tinyJpeg()]], 3)[0]['r2_key'];
    $job->update(['photos' => [['r2_key' => $key]]]);

    $this->artisan("jobcapture:media-bucket {$account->id} client-acme https://media.acme-roofing.com")
        ->expectsOutputToContain('Would copy 1 file(s)')->assertSuccessful();
    expect($account->fresh()->media_bucket)->toBeNull();

    $this->artisan("jobcapture:media-bucket {$account->id} client-acme https://media.acme-roofing.com --execute")->assertSuccessful();

    expect($account->fresh()->media_bucket)->toBe('client-acme')
        ->and(File::exists($this->root.'-buckets/client-acme/'.$key))->toBeTrue()
        ->and(app(TenantStorage::class)->url($key))->toBe('https://media.acme-roofing.com/'.$key)
        ->and(Storage::disk('r2')->exists($key))->toBeTrue() // old copy kept until cleanup
        ->and(DB::table('media_moves')->where('to_bucket', 'client-acme')->count())->toBe(1);
});

test('a client with files outside its folder must be moved into it before getting its own bucket', function () {
    $account = Account::factory()->create();
    $job = clientJob($account);
    $job->update(['photos' => [['r2_key' => 'sites/'.$job->site_id.'/jobs/'.$job->id.'/1.jpg']]]);

    $this->artisan("jobcapture:media-bucket {$account->id} client-acme https://media.acme-roofing.com --execute")->assertFailed();
    expect($account->fresh()->media_bucket)->toBeNull();
});
