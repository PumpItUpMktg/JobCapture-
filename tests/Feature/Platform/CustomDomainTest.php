<?php

use App\Enums\JobStatus;
use App\JobCapture\Auth\TechRoster;
use App\JobCapture\Photos\PhotoUrl;
use App\Jobs\PublishJob;
use App\Models\Job;
use App\Models\TechDevice;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;

test('sign-in links use the configured app domain and media links the configured media domain', function () {
    Mail::fake();
    config(['app.url' => 'https://piu-jobcapture.com']);
    URL::forceRootUrl('https://piu-jobcapture.com');
    URL::forceHttps(); // what AppServiceProvider does in production
    config(['filesystems.disks.r2.url' => 'https://media.piu-jobcapture.com']);
    Storage::forgetDisk('r2');

    $device = TechDevice::factory()->create(['email' => 'tech@example.com']);
    $issued = app(TechRoster::class)->refresh($device);

    expect($issued['link'])->toBe('https://piu-jobcapture.com/capture?device='.$device->id)
        ->and(PhotoUrl::for('sites/s1/jobs/j1/1.jpg'))->toBe('https://media.piu-jobcapture.com/sites/s1/jobs/j1/1.jpg');
});

test('re-pushing live jobs queues every published job across tenants, and only counts without --execute', function () {
    Queue::fake();
    $live = Job::factory()->count(2)->create(['status' => JobStatus::Published]);
    Job::factory()->create(['status' => JobStatus::Published]); // another tenant
    Job::factory()->create(['status' => JobStatus::Review]);

    $this->artisan('jobcapture:republish-live')->expectsOutputToContain('Would queue 3 live job(s)')->assertSuccessful();
    Queue::assertNothingPushed();

    $this->artisan('jobcapture:republish-live --execute')->assertSuccessful();
    Queue::assertPushed(PublishJob::class, 3);

    Queue::fake();
    Cache::flush(); // PublishJob is unique per job: drop the locks the previous run took
    $this->artisan('jobcapture:republish-live --execute --site='.$live[0]->site_id)->assertSuccessful();
    Queue::assertPushed(PublishJob::class, 1);
});
