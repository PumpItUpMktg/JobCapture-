<?php

use App\Enums\JobSource;
use App\Filament\Console\Pages\JobCaptureSetup;
use App\Filament\Console\Pages\JobReview;
use App\Integrations\Census\Geocoder;
use App\Integrations\Census\GeocodeResult;
use App\Integrations\Joby\JobyClient;
use App\JobCapture\Joby\JobyConnector;
use App\JobCapture\Joby\JobyLeadImporter;
use App\JobCapture\Joby\JobySettings;
use App\Jobs\ImportJobyBacklog;
use App\Models\Job;
use App\Models\JobType;
use App\Models\Site;
use App\Models\User;
use App\Publishing\TenantStorage;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Tests\Support\FakeJobyClient;

beforeEach(function (): void {
    $this->admin = User::factory()->create(); // Super Admin
    $this->site = Site::factory()->create(['brand_name' => 'Sump Pump Gurus']);
    $this->fake = new FakeJobyClient;
    app()->instance(JobyClient::class, $this->fake);
    $this->actingAs($this->admin);
    session(['job_capture_onboard_site_id' => $this->site->id]);
});

function jobySetupPage(): JobCaptureSetup
{
    $page = new JobCaptureSetup;
    $page->mount();

    return $page;
}

test('the Setup card connects Joby verify-before-store, saves the completed status + type map, and subscribes', function (): void {
    $page = jobySetupPage();
    expect($page->joby)->toMatchArray(['connected' => false, 'statuses' => []]);

    // A bad key stores nothing.
    $this->fake->badKey = true;
    $page->jobyApiKey = 'joby_live_bad';
    $page->connectJoby();
    expect(JobySettings::forSite($this->site))->toBeNull()->and($page->jobyApiKey)->toBe('');

    // A good key: connected, statuses listed for the pick, the secret cleared from component state.
    $this->fake->badKey = false;
    $page->jobyApiKey = 'joby_live_good';
    $page->connectJoby();
    expect($page->jobyApiKey)->toBe('');
    $joby = jobySetupPage()->joby;   // computed properties cache per instance (per request in Livewire)
    expect($joby['connected'])->toBeTrue()
        ->and($joby['statuses'])->toBe(['New', 'Scheduled', 'Completed'])
        ->and($joby['completed_status'])->toBeNull()
        ->and($joby['webhook_id'])->toBeNull();

    // Completed status + the job-type map from the tenant's own types.
    $type = JobType::factory()->create(['site_id' => $this->site->id, 'label' => 'Sump Pump Replacement']);
    $page = jobySetupPage();
    expect($page->jobTypes)->toBe([['id' => (string) $type->id, 'label' => 'Sump Pump Replacement']])
        ->and($page->jobyTypeMap)->toBe([(string) $type->id => '']);
    $page->jobyCompletedStatus = 'Completed';
    $page->jobyTypeMap = [(string) $type->id => 'Sump Pump Install'];
    $page->saveJobySettings();
    $settings = JobySettings::forSite($this->site);
    expect($settings->completedStatus)->toBe('Completed')
        ->and($settings->jobTypeMap)->toBe(['sump pump install' => (string) $type->id]);   // lower-cased for lookup

    // Re-opening the page shows the saved map.
    expect(jobySetupPage()->jobyTypeMap)->toBe([(string) $type->id => 'Sump Pump Install']);

    // Subscribe → webhook id + secret stored, pointing at this tenant's route.
    $page->subscribeJoby();
    $settings = JobySettings::forSite($this->site);
    expect($settings->webhookId)->toBe('wh_1')->and($settings->webhookSecret)->toBe('whsec_test_1')
        ->and($this->fake->createdWebhooks[0]['url'])->toBe(route('integrations.joby', ['site' => $this->site->id]))
        ->and(jobySetupPage()->joby['webhook_id'])->toBe('wh_1');
    $page->testJoby();   // the fake reports delivered — no exception, no state change

    // Import last 30 days queues the backlog job (the worker imports; never the web request).
    Queue::fake();
    $page->importJobyNow();
    Queue::assertPushed(ImportJobyBacklog::class, fn (ImportJobyBacklog $j): bool => $j->siteId === (string) $this->site->id && $j->sinceDays === 30);
});

test('a Joby-imported job carries the "from Joby" marker on the review card', function (): void {
    Queue::fake();
    Storage::fake(TenantStorage::DISK);
    app()->instance(Geocoder::class, new class implements Geocoder
    {
        public function geocode(string $address): ?GeocodeResult
        {
            return new GeocodeResult(40.13, -75.51, $address);
        }
    });
    app(JobyConnector::class)->connect($this->site, 'joby_live_good');
    app(JobyConnector::class)->settings($this->site, 'Completed');
    $this->fake->leads['lead_1'] = ['id' => 'lead_1', 'first_name' => 'Dana', 'last_name' => 'Whitfield', 'address' => '18 Orchard Ln', 'city' => 'Phoenixville', 'state' => 'PA', 'postal_code' => '19460', 'status' => 'Completed', 'job_type' => 'Sump Pump Replacement', 'status_changed_at' => '2026-11-28T15:12:00Z'];
    $result = app(JobyLeadImporter::class)->import($this->site, 'lead_1');
    expect($result['outcome'])->toBe('imported');

    $review = new JobReview;
    $review->siteId = (string) $this->site->id;
    $card = collect($review->getReviewJobsProperty())->firstWhere('id', (string) $result['job']->id);
    expect($card)->not->toBeNull()->and($card['imported_from'])->toBe('Joby');

    // A manual job has no marker.
    Job::withoutGlobalScopes()->whereKey($result['job']->id)->update(['source' => JobSource::Manual->value]);
    expect(collect($review->getReviewJobsProperty())->firstWhere('id', (string) $result['job']->id)['imported_from'])->toBeNull();
});
