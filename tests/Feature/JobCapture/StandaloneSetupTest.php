<?php

use App\Enums\JobStatus;
use App\Enums\SiteStatus;
use App\JobCapture\Onboarding\JobCaptureOnboarder;
use App\JobCapture\Publishing\JobPublisher;
use App\Jobs\ShareJobSocially;
use App\Models\Job;
use App\Models\TechDevice;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;

/** A customer WordPress running ONLY the JobCapture plugin: status names the plugin, jobs upsert. */
function jobcapturePluginSite(string $host = 'https://acme-plumbing.example'): void
{
    Http::fake([
        $host.'/wp-json/jobcapture/v1/status*' => Http::response(['ok' => true, 'plugin' => 'jobcapture', 'plugin_version' => '0.3.0', 'standalone' => true, 'wp_version' => '6.7', 'is_ssl' => true, 'application_passwords_available' => true]),
        $host.'/wp-json/jobcapture/v1/job' => Http::response(['wp_post_id' => 501, 'status' => 'publish']),
    ]);
}

it('onboards a client against a site running only the JobCapture plugin and publishes its first job end to end', function () {
    Queue::fake();
    jobcapturePluginSite();
    $onboarder = app(JobCaptureOnboarder::class);

    // 1. Create the client — a tenant in onboarding, no services, no silos, nothing of Launchpad's.
    $site = $onboarder->createClient('Acme Plumbing LLC', 'Acme Plumbing', 'https://acme-plumbing.example');
    expect($site->status)->toBe(SiteStatus::Onboarding)->and($onboarder->canActivate($site))->toBeFalse();

    // 2. Connect their WordPress: the credential is verified live, the plugin confirms it is JobCapture.
    $result = $onboarder->connectWordpress($site, ['base_url' => 'https://acme-plumbing.example', 'username' => 'jobcapture-sync', 'app_password' => 'abcd efgh ijkl']);
    expect($result['ready'])->toBeTrue()
        ->and($result['steps'])->toBe(['Connected & verified' => true, 'JobCapture plugin answering' => true])
        ->and($result['plugin_version'])->toBe('0.3.0')
        ->and($result['error'])->toBeNull();
    Http::assertSent(fn ($request) => str_contains($request->url(), '/wp-json/jobcapture/v1/status') && $request->hasHeader('Authorization'));

    // 3. A field tech gets a device + invite.
    $tech = $onboarder->addTech($site, 'Dana Field', 'dana@acme-plumbing.example');
    expect($tech['device'])->toBeInstanceOf(TechDevice::class)->and($tech['code'])->not->toBe('');

    // 4. Activate — publish works from Active.
    expect($onboarder->activate($site))->toBeTrue()->and($site->fresh()->status)->toBe(SiteStatus::Active);

    // 5. An approved job publishes to THEIR site through the plugin, keyed on the ULID, and queues the share.
    $job = Job::factory()->create([
        'site_id' => $site->id, 'status' => JobStatus::Approved, 'post_title' => 'Sump Pump Replacement',
        'meta_description' => 'A sump pump replacement.', 'enhanced_description' => 'We replaced the failed pump.',
        'lat_true' => 40.70, 'lng_true' => -74.00, 'lat_jittered' => 40.71, 'lng_jittered' => -74.01,
        'photos' => [['r2_key' => 'sites/x/jobs/y/1.jpg', 'alt' => 'A new sump pump']],
    ]);
    app(JobPublisher::class)->publish($job);

    expect($job->fresh()->status)->toBe(JobStatus::Published)
        ->and($job->fresh()->wp_post_id)->toBe(501);
    Http::assertSent(fn ($request) => str_ends_with($request->url(), '/wp-json/jobcapture/v1/job') && $request['job_id'] === $job->id);
    Queue::assertPushed(ShareJobSocially::class);
});

it('is not ready when the credential works but the JobCapture plugin is not what answers', function () {
    Http::fake([
        'https://other.example/wp-json/jobcapture/v1/status*' => Http::response(['ok' => true, 'wp_version' => '6.7']),   // no plugin name — not ours
    ]);
    $onboarder = app(JobCaptureOnboarder::class);
    $site = $onboarder->createClient('Other', 'Other', 'https://other.example');

    $result = $onboarder->connectWordpress($site, ['base_url' => 'https://other.example', 'username' => 'admin', 'app_password' => 'x']);

    expect($result['ready'])->toBeFalse()
        ->and($result['steps'])->toBe(['Connected & verified' => true, 'JobCapture plugin answering' => false])
        ->and($result['error'])->toContain('install and activate the JobCapture plugin')
        ->and($onboarder->activate($site))->toBeTrue();   // the credential IS stored and valid; the operator fixes the plugin and continues
});

it('is not ready and stores nothing when the plugin route is missing (HTTP 404)', function () {
    Http::fake(['https://bare.example/*' => Http::response('', 404)]);
    $onboarder = app(JobCaptureOnboarder::class);
    $site = $onboarder->createClient('Bare', 'Bare', 'https://bare.example');

    $result = $onboarder->connectWordpress($site, ['base_url' => 'https://bare.example', 'username' => 'admin', 'app_password' => 'x']);

    expect($result['ready'])->toBeFalse()
        ->and($result['steps'])->toBe(['Connected & verified' => false, 'JobCapture plugin answering' => false])
        ->and($result['error'])->toContain("JobCapture plugin isn't answering")
        ->and($onboarder->canActivate($site))->toBeFalse();
});
