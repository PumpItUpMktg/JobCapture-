<?php

use App\Enums\ConnectionProvider;
use App\Enums\JobSource;
use App\Enums\JobStatus;
use App\Integrations\Census\Geocoder;
use App\Integrations\Census\GeocodeResult;
use App\Integrations\Joby\JobyClient;
use App\Integrations\Joby\JobyException;
use App\JobCapture\Joby\JobyConnector;
use App\JobCapture\Joby\JobyLeadImporter;
use App\JobCapture\Joby\JobySettings;
use App\JobCapture\Joby\JobyWebhookVerifier;
use App\Jobs\EnhanceJob;
use App\Jobs\ImportJobyLead;
use App\Models\Connection;
use App\Models\Job;
use App\Models\JobType;
use App\Models\JobyEvent;
use App\Models\Scopes\SiteScope;
use App\Models\Site;
use App\Publishing\TenantStorage;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Tests\Support\FakeJobyClient;

function jobyFake(): FakeJobyClient
{
    $fake = new FakeJobyClient;
    app()->instance(JobyClient::class, $fake);

    return $fake;
}

function jobyGeocoderAt(float $lat, float $lng): void
{
    app()->instance(Geocoder::class, new class($lat, $lng) implements Geocoder
    {
        public function __construct(private float $lat, private float $lng) {}

        public function geocode(string $address): ?GeocodeResult
        {
            return new GeocodeResult($this->lat, $this->lng, $address);
        }
    });
}

/** A tenant connected to Joby with "Completed" as the done status and a subscribed webhook. */
function jobyConnectedSite(FakeJobyClient $fake, ?array $jobTypeMap = null): Site
{
    $site = Site::factory()->create(['brand_name' => 'Sump Pump Gurus']);
    $connector = app(JobyConnector::class);
    $connector->connect($site, 'joby_live_test');
    $connector->settings($site, 'Completed', $jobTypeMap);
    $connector->subscribe($site);

    return $site;
}

function jobyLead(string $id = 'lead_1', array $overrides = []): array
{
    return array_replace([
        'id' => $id, 'lead_number' => 1042, 'first_name' => 'Dana', 'last_name' => 'Whitfield', 'company' => null,
        'phone' => '+16105550100', 'email' => 'dana@example.com',
        'address' => '18 Orchard Ln', 'unit' => null, 'city' => 'Phoenixville', 'state' => 'PA', 'postal_code' => '19460',
        'status' => 'Completed', 'job_type' => 'Sump Pump Replacement',
        'lead_notes' => 'Old pedestal pump seized. Replaced with 1/2 HP submersible, new check valve.',
        'notes_internal' => 'Customer paid cash.',
        'status_changed_at' => '2026-11-28T15:12:00Z', 'client_id' => 'cl_9',
    ], $overrides);
}

function signedJobyPost(Site $site, array $payload, ?string $secret = null): TestResponse
{
    $body = json_encode($payload, JSON_THROW_ON_ERROR);
    $secret ??= JobySettings::forSite($site)->webhookSecret;
    $signature = 'sha256='.hash_hmac('sha256', $body, (string) $secret);

    return test()->call('POST', route('integrations.joby', ['site' => $site->id]), [], [], [], [
        'CONTENT_TYPE' => 'application/json', 'HTTP_X_JOBY_WEBHOOK_SIGNATURE' => $signature,
    ], $body);
}

it('connects verify-before-store, keeps the settings on the connection and subscribes one webhook', function () {
    $fake = jobyFake();
    $site = Site::factory()->create(['brand_name' => 'Sump Pump Gurus']);
    $connector = app(JobyConnector::class);

    $fake->badKey = true;
    expect(fn () => $connector->connect($site, 'joby_live_bad'))->toThrow(JobyException::class);
    expect(Connection::withoutGlobalScope(SiteScope::class)->where('provider', ConnectionProvider::Joby->value)->count())->toBe(0);

    $fake->badKey = false;
    $statuses = $connector->connect($site, 'joby_live_good');
    expect(array_column($statuses, 'name'))->toBe(['New', 'Scheduled', 'Completed']);

    $connector->settings($site, 'Completed', ['sump pump replacement' => 'jt_1']);
    $id = $connector->subscribe($site);
    $connector->subscribe($site);   // re-subscribing replaces, never doubles

    $settings = JobySettings::forSite($site);
    expect($settings->apiKey)->toBe('joby_live_good')
        ->and($settings->completedStatus)->toBe('Completed')
        ->and($settings->isCompleted(' completed '))->toBeTrue()
        ->and($settings->isCompleted('Scheduled'))->toBeFalse()
        ->and($settings->jobTypeMap)->toBe(['sump pump replacement' => 'jt_1'])
        ->and($id)->toBe('wh_1')
        ->and($settings->webhookId)->toBe('wh_2')
        ->and($settings->webhookSecret)->toBe('whsec_test_2')
        ->and($fake->deletedWebhooks)->toBe(['wh_1'])
        ->and($fake->createdWebhooks[0]['url'])->toBe(route('integrations.joby', ['site' => $site->id]))
        ->and($fake->createdWebhooks[0]['events'])->toBe(['lead.status_changed']);

    $connection = JobySettings::connection($site);
    expect($connection->compromised)->toBeFalse()->and($connection->last_rotated_at)->not->toBeNull();
});

it('verifies HMAC signatures in the common shapes and fails closed', function () {
    $v = new JobyWebhookVerifier;
    $body = '{"event":"ping"}';
    $hex = hash_hmac('sha256', $body, 'secret');
    $b64 = base64_encode(hash_hmac('sha256', $body, 'secret', true));

    expect($v->verify($body, $hex, 'secret'))->toBeTrue()
        ->and($v->verify($body, 'sha256='.$hex, 'secret'))->toBeTrue()
        ->and($v->verify($body, 't=1700000000,v1='.$hex, 'secret'))->toBeTrue()
        ->and($v->verify($body, $b64, 'secret'))->toBeTrue()
        ->and($v->verify($body, $hex, 'other'))->toBeFalse()
        ->and($v->verify($body, null, 'secret'))->toBeFalse()
        ->and($v->verify($body, $hex, null))->toBeFalse()
        ->and($v->verify($body.' ', $hex, 'secret'))->toBeFalse();
});

it('accepts a signed completed-status delivery, records it and queues the import once', function () {
    Queue::fake();
    $fake = jobyFake();
    $site = jobyConnectedSite($fake);

    $payload = ['id' => 'evt_1', 'event' => 'lead.status_changed', 'data' => ['id' => 'lead_1', 'status' => 'Completed', 'changes' => ['status' => ['from' => 'Scheduled', 'to' => 'Completed']]]];
    signedJobyPost($site, $payload)->assertStatus(202)->assertJson(['ok' => true, 'queued' => true]);
    signedJobyPost($site, $payload)->assertOk()->assertJson(['ok' => true, 'duplicate' => true]);   // Joby retried

    $event = JobyEvent::withoutGlobalScope(SiteScope::class)->where('event_id', 'evt_1')->first();
    expect($event)->not->toBeNull()
        ->and($event->site_id)->toBe($site->id)
        ->and($event->lead_id)->toBe('lead_1')
        ->and($event->lead_status)->toBe('Completed')
        ->and($event->outcome)->toBe('queued')
        ->and(JobyEvent::withoutGlobalScope(SiteScope::class)->count())->toBe(1);
    Queue::assertPushed(ImportJobyLead::class, 1);
    Queue::assertPushed(ImportJobyLead::class, fn (ImportJobyLead $j): bool => $j->siteId === $site->id && $j->leadId === 'lead_1' && $j->eventId === $event->id);

    // A status change that is not the completed status is recorded and ignored.
    signedJobyPost($site, ['id' => 'evt_2', 'event' => 'lead.status_changed', 'data' => ['id' => 'lead_2', 'status' => 'Scheduled']])->assertOk()->assertJson(['queued' => false]);
    expect(JobyEvent::withoutGlobalScope(SiteScope::class)->where('event_id', 'evt_2')->value('outcome'))->toBe('ignored');
    Queue::assertPushed(ImportJobyLead::class, 1);

    // The test button.
    signedJobyPost($site, ['event' => 'ping'])->assertOk()->assertJson(['ok' => true]);
});

it('rejects an unsigned or mis-signed delivery and an unknown tenant', function () {
    Queue::fake();
    $fake = jobyFake();
    $site = jobyConnectedSite($fake);
    $payload = ['id' => 'evt_x', 'event' => 'lead.status_changed', 'data' => ['id' => 'lead_1', 'status' => 'Completed']];

    signedJobyPost($site, $payload, 'wrong-secret')->assertStatus(401);
    $this->postJson(route('integrations.joby', ['site' => $site->id]), $payload)->assertStatus(401);
    $this->postJson(route('integrations.joby', ['site' => '01HZZZZZZZZZZZZZZZZZZZZZZZ']), $payload)->assertStatus(404);

    $other = Site::factory()->create();   // a tenant with no Joby connection
    $this->postJson(route('integrations.joby', ['site' => $other->id]), $payload)->assertStatus(404);

    expect(JobyEvent::withoutGlobalScope(SiteScope::class)->count())->toBe(0);
    Queue::assertNothingPushed();
});

it('imports a completed lead through the manual-intake pipeline with photos, notes and the job type', function () {
    Queue::fake();
    Storage::fake(TenantStorage::DISK);
    jobyGeocoderAt(40.13, -75.51);
    $fake = jobyFake();
    $site = jobyConnectedSite($fake);
    $type = JobType::factory()->create(['site_id' => $site->id, 'label' => 'Sump Pump Replacement']);
    app(JobyConnector::class)->settings($site, 'Completed', ['sump pump replacement' => $type->id]);
    $fake->leads['lead_1'] = jobyLead();
    $fake->comments['lead_1'] = [
        ['author' => 'Mike T.', 'comment' => 'Also cleared the discharge line.', 'created_at' => '2026-11-28T14:00:00Z'],
        ['author' => 'System', 'comment' => 'Status changed to Scheduled.'],
        ['author' => 'Mike T.', 'comment' => 'Arrived, pit was full.', 'created_at' => '2026-11-28T09:00:00Z'],
    ];
    $fake->files['lead_1'] = [
        ['id' => 'f1', 'file_name' => 'after.jpg', 'content_type' => 'image/jpeg', 'download_url' => 'https://files.joby.io/f1'],
        ['id' => 'f2', 'file_name' => 'invoice.pdf', 'content_type' => 'application/pdf', 'download_url' => 'https://files.joby.io/f2'],
        ['id' => 'f3', 'file_name' => 'before.jpg', 'content_type' => 'image/jpeg', 'download_url' => 'https://files.joby.io/f3'],
        ['id' => 'f4', 'file_name' => 'broken-link.jpg', 'content_type' => 'image/jpeg', 'download_url' => 'https://files.joby.io/f4'],
    ];
    $fake->downloads = ['https://files.joby.io/f1' => tinyJpeg(), 'https://files.joby.io/f3' => tinyJpeg(), 'https://files.joby.io/f2' => 'PDF'];

    $result = app(JobyLeadImporter::class)->import($site, 'lead_1');

    expect($result['outcome'])->toBe('imported');
    $job = $result['job'];
    expect($job)->toBeInstanceOf(Job::class)
        ->and($job->source)->toBe(JobSource::Joby)
        ->and($job->status)->toBe(JobStatus::Captured)
        ->and($job->joby_job_id)->toBe('lead_1')
        ->and($job->joby_job_type_raw)->toBe('Sump Pump Replacement')
        ->and($job->import_key)->toBe('joby:lead_1')
        ->and($job->client_name_full)->toBe('Dana Whitfield')
        ->and($job->client_name_display)->toBe('Dana W.')
        ->and($job->address_true)->toBe('18 Orchard Ln, Phoenixville, PA 19460')
        ->and((float) $job->lat_true)->toBe(40.13)
        ->and($job->performed_at->toDateString())->toBe('2026-11-28')
        ->and($job->raw_description)->toBe("Old pedestal pump seized. Replaced with 1/2 HP submersible, new check valve.\n\nArrived, pit was full.\n\nAlso cleared the discharge line.")
        ->and($job->raw_description)->not->toContain('paid cash')
        ->and(count($job->photos))->toBe(2)
        ->and($job->jobTypes()->pluck('label')->all())->toBe(['Sump Pump Replacement'])
        ->and($job->jobTypes()->first()->job_type_id)->toBe($type->id);
    Queue::assertPushed(EnhanceJob::class, fn (EnhanceJob $j): bool => $j->jobId === $job->id);

    // Re-importing the same lead is a no-op (webhook retry, daily sweep).
    $again = app(JobyLeadImporter::class)->import($site, 'lead_1');
    expect($again['outcome'])->toBe('duplicate')->and($again['job']->id)->toBe($job->id)
        ->and(Job::withoutGlobalScopes()->count())->toBe(1);
});

it('skips a lead that is not completed unless forced, and fails cleanly on a missing address', function () {
    Queue::fake();
    Storage::fake(TenantStorage::DISK);
    jobyGeocoderAt(40.13, -75.51);
    $fake = jobyFake();
    $site = jobyConnectedSite($fake);
    $fake->leads['open'] = jobyLead('open', ['status' => 'Scheduled']);
    $fake->leads['noaddr'] = jobyLead('noaddr', ['address' => '', 'city' => '', 'state' => '', 'postal_code' => '']);
    $fake->leads['byclient'] = jobyLead('byclient', ['first_name' => '', 'last_name' => '', 'job_type' => null]);
    $fake->clients['cl_9'] = ['id' => 'cl_9', 'first_name' => 'Pat', 'last_name' => 'Osei'];
    $importer = app(JobyLeadImporter::class);

    expect($importer->import($site, 'open')['outcome'])->toBe('skipped')
        ->and($importer->import($site, 'open', force: true)['outcome'])->toBe('imported')
        ->and($importer->import($site, 'noaddr')['outcome'])->toBe('failed')
        ->and($importer->import($site, 'missing')['outcome'])->toBe('failed');

    $byClient = $importer->import($site, 'byclient');
    expect($byClient['outcome'])->toBe('imported')
        ->and($byClient['job']->client_name_full)->toBe('Pat Osei')
        ->and($byClient['job']->joby_job_type_raw)->toBeNull()
        ->and($byClient['job']->jobTypes()->count())->toBe(0);
});

it('runs the queued import and stamps the outcome on the event', function () {
    Queue::fake();
    Storage::fake(TenantStorage::DISK);
    jobyGeocoderAt(40.13, -75.51);
    $fake = jobyFake();
    $site = jobyConnectedSite($fake);
    $fake->leads['lead_7'] = jobyLead('lead_7');
    $event = JobyEvent::withoutGlobalScope(SiteScope::class)->create(['site_id' => $site->id, 'event_id' => 'evt_7', 'event' => 'lead.status_changed', 'lead_id' => 'lead_7', 'lead_status' => 'Completed', 'payload' => [], 'outcome' => 'queued', 'received_at' => now()]);

    app()->call([new ImportJobyLead($site->id, 'lead_7', $event->id), 'handle']);

    $event->refresh();
    expect($event->outcome)->toBe('imported')->and($event->processed_at)->not->toBeNull()
        ->and($event->job_id)->toBe(Job::withoutGlobalScopes()->where('import_key', 'joby:lead_7')->value('id'));
});

it('reports before it imports from the command, then imports with --execute', function () {
    Queue::fake();
    Storage::fake(TenantStorage::DISK);
    jobyGeocoderAt(40.13, -75.51);
    $fake = jobyFake();
    $site = jobyConnectedSite($fake);
    $fake->leads['a'] = jobyLead('a');
    $fake->leads['b'] = jobyLead('b', ['first_name' => 'Lee', 'last_name' => 'Park']);
    $fake->leads['c'] = jobyLead('c', ['status' => 'Scheduled']);

    $this->artisan('jobcapture:import-joby', ['site' => $site->id])
        ->expectsOutputToContain('Read-only')
        ->expectsOutputToContain('would import 2')
        ->assertSuccessful();
    expect(Job::withoutGlobalScopes()->count())->toBe(0);

    $this->artisan('jobcapture:import-joby', ['site' => $site->id, '--execute' => true])
        ->expectsOutputToContain('imported 2')
        ->assertSuccessful();
    expect(Job::withoutGlobalScopes()->where('source', JobSource::Joby->value)->count())->toBe(2);

    $this->artisan('jobcapture:import-joby', ['site' => $site->id])
        ->expectsOutputToContain('duplicate 2')
        ->assertSuccessful();

    $this->artisan('jobcapture:import-joby-all', ['--execute' => true])
        ->expectsOutputToContain('1 tenant(s) swept')
        ->assertSuccessful();
    expect(Job::withoutGlobalScopes()->count())->toBe(2);
});

it('refuses the command for a tenant without a completed status set', function () {
    jobyFake();
    $site = Site::factory()->create();
    $this->artisan('jobcapture:import-joby', ['site' => $site->id])->assertFailed();
});
