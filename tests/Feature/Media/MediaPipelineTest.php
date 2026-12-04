<?php

use App\Enums\MediaKind;
use App\Enums\MediaTag;
use App\JobCapture\Photos\JobPhotoStore;
use App\Media\JobVideoStore;
use App\Models\Job;
use App\Models\Media;
use App\Models\Site;
use App\Publishing\TenantStorage;
use App\Support\CurrentSite;
use Illuminate\Support\Facades\Storage;
use lsolesen\pel\PelDataWindow;
use lsolesen\pel\PelEntryAscii;
use lsolesen\pel\PelEntryRational;
use lsolesen\pel\PelExif;
use lsolesen\pel\PelIfd;
use lsolesen\pel\PelJpeg;
use lsolesen\pel\PelTag;
use lsolesen\pel\PelTiff;

beforeEach(fn () => Storage::fake('r2'));
afterEach(fn () => CurrentSite::clear());

/** A JPEG carrying what a phone writes: maker, model and a GPS block (London). */
function phoneJpeg(): string
{
    $pel = new PelJpeg(new PelDataWindow(tinyJpeg(32, 24)));
    $exif = new PelExif;
    $pel->setExif($exif);
    $tiff = new PelTiff;
    $exif->setTiff($tiff);
    $ifd0 = new PelIfd(PelIfd::IFD0);
    $tiff->setIfd($ifd0);
    $ifd0->addEntry(new PelEntryAscii(PelTag::MAKE, 'PhoneMakerCo'));
    $ifd0->addEntry(new PelEntryAscii(PelTag::MODEL, 'PhoneModel 9'));
    $gps = new PelIfd(PelIfd::GPS);
    $ifd0->addSubIfd($gps);
    $gps->addEntry(new PelEntryAscii(PelTag::GPS_LATITUDE_REF, 'N'));
    $gps->addEntry(new PelEntryRational(PelTag::GPS_LATITUDE, [51, 1], [30, 1], [0, 1]));
    $gps->addEntry(new PelEntryAscii(PelTag::GPS_LONGITUDE_REF, 'W'));
    $gps->addEntry(new PelEntryRational(PelTag::GPS_LONGITUDE, [0, 1], [7, 1], [0, 1]));

    return $pel->getBytes();
}

function storedFixture(string $name): string
{
    $path = tempnam(sys_get_temp_dir(), 'vid');
    copy(dirname(__DIR__, 2).'/fixtures/media/'.$name, $path);

    return $path;
}

test('a phone photo is stored under the client\'s job folder with no maker, model or original GPS, and gets a media row', function () {
    $job = Job::factory()->create(['lat_true' => null, 'lng_true' => null, 'lat_jittered' => null, 'lng_jittered' => null]);
    $site = Site::query()->findOrFail($job->site_id);
    $raw = phoneJpeg();
    expect($raw)->toContain('PhoneMakerCo');

    $rows = app(JobPhotoStore::class)->store($site, $job, [['bytes' => $raw, 'filename' => '1.jpg']], Job::MAX_PHOTOS);
    $job->forceFill(['photos' => $rows])->save();

    $media = Media::query()->withoutGlobalScopes()->where('job_capture_id', $job->id)->sole();
    $stored = Storage::disk('r2')->get($media->r2_key);
    expect($media->kind)->toBe(MediaKind::Photo)
        ->and($media->site_id)->toBe($job->site_id)
        ->and($media->r2_key)->toStartWith('clients/'.$site->account_id.'/sites/'.$site->id.'/jobs/'.$job->id.'/')
        ->and($media->sha256)->toBe(hash('sha256', $stored))
        ->and($stored)->not->toContain('PhoneMakerCo')->not->toContain('PhoneModel')
        ->and($stored)->not->toContain("Exif\0\0"); // no point yet, so no EXIF block at all
});

test('a phone video is stripped, stored under the client\'s job folder, and recorded', function () {
    $job = Job::factory()->create();
    $media = app(JobVideoStore::class)->store($job, storedFixture('phone-iphone.mov'), MediaTag::After);

    expect($media)->not->toBeNull()
        ->and($media->kind)->toBe(MediaKind::Video)
        ->and($media->tag)->toBe(MediaTag::After)
        ->and($media->mime)->toBe('video/quicktime')
        ->and($media->duration_seconds)->toBe(2)
        ->and([$media->width, $media->height])->toBe([64, 48])
        ->and($media->r2_key)->toStartWith(app(TenantStorage::class)->prefixForSiteId($job->site_id).'/jobs/'.$job->id.'/video-')->toEndWith('.mov');

    $stored = (string) Storage::disk('r2')->get($media->r2_key);
    expect($stored)->not->toContain('51.5007')->not->toContain('iPhone')
        ->and($media->sha256)->toBe(hash('sha256', $stored))
        ->and($media->bytes)->toBe(strlen($stored));
});

test('a file that is not a video, or is over the limit, is refused and never stored', function () {
    $job = Job::factory()->create();
    $notVideo = tempnam(sys_get_temp_dir(), 'vid');
    file_put_contents($notVideo, tinyJpeg());
    expect(app(JobVideoStore::class)->store($job, $notVideo))->toBeNull();

    config(['jobcapture.media.max_video_mb' => 0]);
    expect(app(JobVideoStore::class)->store($job, storedFixture('phone-android.mp4')))->toBeNull()
        ->and(Storage::disk('r2')->allFiles())->toBe([])
        ->and(Media::query()->withoutGlobalScopes()->count())->toBe(0);
});

test('photo rows follow the job\'s photo list: removed ones are soft-deleted, returning ones restored', function () {
    $job = Job::factory()->create(['photos' => [
        ['r2_key' => 'sites/x/jobs/j/1.jpg', 'hash' => str_repeat('a', 64)],
        ['r2_key' => 'sites/x/jobs/j/2.jpg', 'hash' => str_repeat('b', 64), 'alt' => 'New sump pump'],
    ]]);
    $media = fn () => Media::query()->where('job_capture_id', $job->id);
    expect($media()->orderBy('sort')->pluck('r2_key')->all())->toBe(['sites/x/jobs/j/1.jpg', 'sites/x/jobs/j/2.jpg'])
        ->and($media()->where('sort', 1)->value('alt_text'))->toBe('New sump pump');

    $job->update(['photos' => [['r2_key' => 'sites/x/jobs/j/2.jpg', 'hash' => str_repeat('b', 64)]]]);
    expect($media()->count())->toBe(1)
        ->and($media()->onlyTrashed()->value('r2_key'))->toBe('sites/x/jobs/j/1.jpg')
        ->and($media()->value('sort'))->toBe(0);

    $job->update(['photos' => [['r2_key' => 'sites/x/jobs/j/2.jpg'], ['r2_key' => 'sites/x/jobs/j/1.jpg']]]);
    expect($media()->count())->toBe(2)->and($media()->withTrashed()->count())->toBe(2);
});

test('deleting a job soft-deletes its media and restoring it brings back only that media', function () {
    $job = Job::factory()->create(['photos' => [['r2_key' => 'k/1.jpg'], ['r2_key' => 'k/2.jpg']]]);
    $job->update(['photos' => [['r2_key' => 'k/1.jpg']]]); // 2.jpg removed on its own, earlier
    $this->travel(1)->minutes();

    $job->delete();
    expect(Media::query()->where('job_capture_id', $job->id)->count())->toBe(0);

    $job->restore();
    $live = Media::query()->where('job_capture_id', $job->id)->pluck('r2_key')->all();
    expect($live)->toBe(['k/1.jpg']);
});

test('the purge removes files and rows deleted more than 30 days ago, and nothing else', function () {
    $disk = Storage::disk('r2');
    $job = Job::factory()->create();
    $make = function (string $key, ?int $deletedDaysAgo) use ($job, $disk): Media {
        $disk->put($key, 'x');
        $media = Media::factory()->for($job, 'job')->create(['site_id' => $job->site_id, 'r2_key' => $key]);
        if ($deletedDaysAgo !== null) {
            $media->forceFill(['deleted_at' => now()->subDays($deletedDaysAgo)])->save();
        }

        return $media;
    };
    $old = $make('sites/s/jobs/j/old.jpg', 31);
    $recent = $make('sites/s/jobs/j/recent.jpg', 29);
    $live = $make('sites/s/jobs/j/live.jpg', null);
    $sharedOld = $make('sites/s/jobs/j/shared.jpg', 40);
    $make('sites/s/jobs/j/shared.jpg', null); // a live row still uses this file

    // Dry run: reports, touches nothing.
    $this->artisan('jobcapture:purge-media')->expectsOutputToContain('Would purge 2 media row(s) and 1 file(s)')->assertSuccessful();
    expect($disk->exists($old->r2_key))->toBeTrue();

    $this->artisan('jobcapture:purge-media --execute')->assertSuccessful();
    $all = Media::query()->withoutGlobalScopes()->withTrashed();
    expect($disk->exists($old->r2_key))->toBeFalse()
        ->and((clone $all)->whereKey($old->id)->exists())->toBeFalse()
        ->and((clone $all)->whereKey($sharedOld->id)->exists())->toBeFalse()
        ->and($disk->exists('sites/s/jobs/j/shared.jpg'))->toBeTrue()
        ->and($disk->exists($recent->r2_key))->toBeTrue()
        ->and((clone $all)->whereKey($recent->id)->exists())->toBeTrue()
        ->and($disk->exists($live->r2_key))->toBeTrue();
});

test('the backfill gives every existing job photo a media row, across tenants, without duplicates', function () {
    $a = Job::factory()->create(['photos' => [['r2_key' => 'a/1.jpg', 'hash' => str_repeat('c', 64)]]]);
    $b = Job::factory()->create(['photos' => [['r2_key' => 'b/1.jpg'], ['r2_key' => 'b/2.jpg']]]);
    $b->delete();
    Media::query()->withoutGlobalScopes()->withTrashed()->forceDelete(); // as before the mirror existed
    Media::query()->withoutGlobalScopes()->create(['site_id' => $a->site_id, 'job_capture_id' => $a->id, 'kind' => 'photo', 'r2_key' => 'a/1.jpg']);

    $migration = require database_path('migrations/2026_12_04_100011_backfill_media_from_job_photos.php');
    $migration->up();
    $migration->up();

    $rows = Media::query()->withoutGlobalScopes()->withTrashed();
    expect((clone $rows)->count())->toBe(3)
        ->and((clone $rows)->where('job_capture_id', $b->id)->onlyTrashed()->count())->toBe(2)
        ->and((clone $rows)->where('job_capture_id', $b->id)->value('site_id'))->toBe($b->site_id);
});

test('a captured photo\'s media row is invisible to another company', function () {
    $mine = Job::factory()->create(['photos' => [['r2_key' => 'm/1.jpg']]]);
    $theirs = Job::factory()->create(['photos' => [['r2_key' => 't/1.jpg']]]);

    CurrentSite::set($mine->site_id);
    expect(Media::query()->pluck('r2_key')->all())->toBe(['m/1.jpg'])
        ->and(Media::query()->where('job_capture_id', $theirs->id)->exists())->toBeFalse();
});
