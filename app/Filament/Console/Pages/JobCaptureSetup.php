<?php

namespace App\Filament\Console\Pages;

use App\Integrations\Joby\JobyClientFactory;
use App\Integrations\Joby\JobyException;
use App\JobCapture\Joby\JobyConnector;
use App\JobCapture\Joby\JobySettings;
use App\JobCapture\Onboarding\JobCaptureOnboarder;
use App\Jobs\ImportJobyBacklog;
use App\Models\JobType;
use App\Models\JobyEvent;
use App\Models\Scopes\SiteScope;
use App\Models\Site;
use App\Models\User;
use App\Onboarding\WordpressPrep;
use App\Security\Capability;
use BackedEnum;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Illuminate\Support\Facades\Auth;

/**
 * Console → Jobs → New Job Capture Client: the standalone Job Capture onboarding path. One guided page that
 * stands up a client end to end — create the tenant, connect their WordPress through the SHARED verified
 * process, add field techs (auto-invited), then activate so jobs can publish. Thin over
 * {@see JobCaptureOnboarder}; Super-Admin (tenant-lifecycle) only. A Job Capture tenant lands in the exact
 * shape Job Capture expects, so upgrading later is flipping the plan, not re-onboarding.
 *
 * @property-read Site|null $site
 * @property-read array<string, bool> $checklist
 * @property-read bool $connected
 * @property-read list<array{id: string, label: string}> $jobTypes
 * @property-read array{connected: bool, completed_status: ?string, webhook_id: ?string, statuses: list<string>, last_event: ?string, imported: int}|null $joby
 */
class JobCaptureSetup extends Page
{
    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-rocket-launch';

    protected static ?string $navigationLabel = 'New Job Capture Client';

    protected static string|\UnitEnum|null $navigationGroup = 'Jobs';

    protected static ?int $navigationSort = 5;

    protected static ?string $slug = 'job-capture-setup';

    protected string $view = 'filament.console.job-capture-setup';

    /** The client being onboarded (persisted in session so a refresh resumes mid-flow). */
    public ?string $siteId = null;

    // Create-client form.
    public string $newAccountName = '';

    public string $newBrandName = '';

    public string $newDomain = '';

    // Connect-WordPress form.
    public string $baseUrl = '';

    public string $username = '';

    public string $appPassword = '';

    // Joby form (optional).
    public string $jobyApiKey = '';

    public string $jobyCompletedStatus = '';

    /** @var array<string, string> our JobType id → the Joby job-type name that maps to it */
    public array $jobyTypeMap = [];

    // Add-tech form.
    public string $techName = '';

    public string $techEmail = '';

    public string $techPhone = '';

    /**
     * The just-issued capture credential, shown once.
     *
     * @var array{name: string, link: string, code: string}|null
     */
    public ?array $lastIssued = null;

    /** Standing up a tenant is a Super-Admin (tenant-lifecycle) action. */
    public static function canAccess(): bool
    {
        $user = Auth::user();

        return $user instanceof User && $user->hasCapability(Capability::ManageTenantLifecycle);
    }

    public function mount(): void
    {
        $this->siteId = session('job_capture_onboard_site_id');
        $this->loadJobyForm();
    }

    public function getSiteProperty(): ?Site
    {
        if ($this->siteId === null) {
            return null;
        }

        $site = Site::withoutGlobalScopes()->find($this->siteId);

        return $site !== null && $this->user()->canSeeSite((string) $site->id) ? $site : null;
    }

    /** @return array<string, bool> */
    public function getChecklistProperty(): array
    {
        $site = $this->site;

        return $site === null ? [] : app(WordpressPrep::class)->status($site);
    }

    public function getConnectedProperty(): bool
    {
        $site = $this->site;

        return $site !== null && app(WordpressPrep::class)->isConnected($site);
    }

    /**
     * The tenant's Joby state for the card: connected?, the completed status, the webhook, the account's
     * statuses (read live, so the pick list is the account's own), the last delivery and the import count.
     *
     * @return array{connected: bool, completed_status: ?string, webhook_id: ?string, statuses: list<string>, last_event: ?string, imported: int}|null
     */
    public function getJobyProperty(): ?array
    {
        $site = $this->site;
        if ($site === null) {
            return null;
        }
        $settings = JobySettings::forSite($site);
        if ($settings === null) {
            return ['connected' => false, 'completed_status' => null, 'webhook_id' => null, 'statuses' => [], 'last_event' => null, 'imported' => 0];
        }
        $statuses = [];
        try {
            foreach (app(JobyClientFactory::class)->usingKey($settings->apiKey)->leadStatuses() as $status) {
                $statuses[] = $status['name'];
            }
        } catch (\Throwable) {
            // the key may have been revoked since — the card still renders, the pick list is empty
        }
        $last = JobyEvent::withoutGlobalScope(SiteScope::class)->where('site_id', $site->id)->latest('received_at')->first();

        return [
            'connected' => true,
            'completed_status' => $settings->completedStatus,
            'webhook_id' => $settings->webhookId,
            'statuses' => $statuses,
            'last_event' => $last === null ? null : $last->event.' · '.$last->outcome.' · '.$last->received_at->diffForHumans(),
            'imported' => JobyEvent::withoutGlobalScope(SiteScope::class)->where('site_id', $site->id)->where('outcome', 'imported')->count(),
        ];
    }

    /** @return list<array{id: string, label: string}> the tenant's own job types, for the Joby map */
    public function getJobTypesProperty(): array
    {
        $site = $this->site;
        if ($site === null) {
            return [];
        }

        return JobType::withoutGlobalScope(SiteScope::class)->where('site_id', $site->id)->orderBy('label')->get()
            ->map(fn (JobType $t): array => ['id' => (string) $t->id, 'label' => (string) $t->label])->values()->all();
    }

    /** Joby (optional) — connect-and-verify the API key; the account's statuses prove it. */
    public function connectJoby(): void
    {
        $site = $this->requireSite();
        if ($site === null) {
            return;
        }
        if (trim($this->jobyApiKey) === '') {
            Notification::make()->title('Paste the Joby API key.')->warning()->send();

            return;
        }
        try {
            $statuses = app(JobyConnector::class)->connect($site, trim($this->jobyApiKey));
        } catch (JobyException $e) {
            $this->jobyApiKey = '';
            Notification::make()->title('Joby refused the key')->body($e->getMessage())->danger()->send();

            return;
        }
        $this->jobyApiKey = ''; // never keep the secret in component state
        $this->loadJobyForm();
        Notification::make()->title('Joby connected — '.count($statuses).' lead statuses read. Pick the one that means the job is done.')->success()->send();
    }

    /** Save the completed status + job-type map. */
    public function saveJobySettings(): void
    {
        $site = $this->requireSite();
        if ($site === null) {
            return;
        }
        if (trim($this->jobyCompletedStatus) === '') {
            Notification::make()->title('Pick the lead status that means the job is done.')->warning()->send();

            return;
        }
        $map = [];
        foreach ($this->jobyTypeMap as $typeId => $jobyName) {
            $jobyName = trim((string) $jobyName);
            if ($jobyName !== '') {
                $map[$jobyName] = (string) $typeId;   // kept as typed; JobySettings lower-cases on lookup
            }
        }
        try {
            app(JobyConnector::class)->settings($site, trim($this->jobyCompletedStatus), $map);
        } catch (JobyException $e) {
            Notification::make()->title($e->getMessage())->danger()->send();

            return;
        }
        Notification::make()->title('Joby settings saved.')->success()->send();
    }

    /** Subscribe (or re-subscribe) the tenant's webhook; Joby then pushes each completed lead. */
    public function subscribeJoby(): void
    {
        $site = $this->requireSite();
        if ($site === null) {
            return;
        }
        try {
            $id = app(JobyConnector::class)->subscribe($site);
        } catch (JobyException $e) {
            Notification::make()->title('Could not subscribe')->body($e->getMessage())->danger()->send();

            return;
        }
        Notification::make()->title("Webhook subscribed ({$id}). Completed leads now arrive on their own.")->success()->send();
    }

    /** Ask Joby to send a test delivery to the webhook. */
    public function testJoby(): void
    {
        $site = $this->requireSite();
        if ($site === null) {
            return;
        }
        try {
            $result = app(JobyConnector::class)->test($site);
        } catch (JobyException $e) {
            Notification::make()->title($e->getMessage())->warning()->send();

            return;
        }
        if ($result['delivered']) {
            Notification::make()->title('Joby reached the webhook (HTTP '.($result['status_code'] ?? '—').').')->success()->send();
        } else {
            Notification::make()->title('Test delivery failed')->body((string) ($result['error'] ?? 'no detail from Joby'))->danger()->send();
        }
    }

    /** Pull the account's completed leads from the last N days now (queued; the worker imports). */
    public function importJobyNow(): void
    {
        $site = $this->requireSite();
        if ($site === null) {
            return;
        }
        $settings = JobySettings::forSite($site);
        if ($settings?->completedStatus === null) {
            Notification::make()->title('Save the completed status first.')->warning()->send();

            return;
        }
        ImportJobyBacklog::dispatch((string) $site->id, 30);
        Notification::make()->title('Importing the last 30 days of completed leads — they appear on the Review board as they land.')->success()->send();
    }

    private function loadJobyForm(): void
    {
        $site = $this->site;
        $settings = $site === null ? null : JobySettings::forSite($site);
        $this->jobyCompletedStatus = $settings === null ? '' : ($settings->completedStatus ?? '');
        $connection = $site === null ? null : JobySettings::connection($site);
        $credentials = is_array($connection?->credentials) ? $connection->credentials : [];
        $byId = [];   // our id → the Joby name as typed
        foreach ((array) ($credentials['job_type_map'] ?? []) as $name => $id) {
            if (is_string($name) && is_string($id)) {
                $byId[$id] = $name;
            }
        }
        $this->jobyTypeMap = [];
        foreach ($this->jobTypes as $type) {
            $this->jobyTypeMap[$type['id']] = isset($byId[$type['id']]) ? (string) $byId[$type['id']] : '';
        }
    }

    /** Step 1 — create the tenant, stamped as a standalone Job Capture client. */
    public function createClient(): void
    {
        if (! self::canAccess()) {
            return;
        }
        if (trim($this->newBrandName) === '') {
            Notification::make()->title('Enter the client’s business name.')->warning()->send();

            return;
        }

        $site = app(JobCaptureOnboarder::class)->createClient($this->newAccountName, $this->newBrandName, $this->newDomain ?: null);

        $this->siteId = $site->id;
        session(['job_capture_onboard_site_id' => $site->id]);
        $this->baseUrl = (string) ($site->domain_url ?? '');
        $this->newAccountName = $this->newBrandName = $this->newDomain = '';

        Notification::make()->title("Created {$site->brand_name} — now connect their WordPress.")->success()->send();
    }

    /** Step 2 — connect WordPress through the shared verified process. */
    public function connectWordpress(): void
    {
        $site = $this->requireSite();
        if ($site === null) {
            return;
        }
        if (trim($this->baseUrl) === '' || trim($this->username) === '' || trim($this->appPassword) === '') {
            Notification::make()->title('Enter the site URL, username, and application password.')->warning()->send();

            return;
        }

        $result = app(JobCaptureOnboarder::class)->connectWordpress($site, [
            'base_url' => $this->baseUrl,
            'username' => $this->username,
            'app_password' => $this->appPassword,
        ]);

        $this->appPassword = ''; // never keep the secret in component state

        if (! $result['ready']) {
            Notification::make()->title('Could not connect')->body((string) $result['error'])->danger()->send();

            return;
        }

        Notification::make()->title('WordPress connected & verified.')->success()->send();
    }

    /** Step 3 — onboard a field tech (auto-invited by email when supplied). */
    public function addTech(): void
    {
        $site = $this->requireSite();
        if ($site === null) {
            return;
        }
        if (trim($this->techName) === '') {
            Notification::make()->title('Enter the tech’s name.')->warning()->send();

            return;
        }

        $email = trim($this->techEmail) ?: null;
        $result = app(JobCaptureOnboarder::class)->addTech($site, trim($this->techName), $email, trim($this->techPhone) ?: null);

        $this->lastIssued = [
            'name' => trim($this->techName),
            'link' => $result['link'],
            'code' => $result['code'],
        ];
        $this->techName = $this->techEmail = $this->techPhone = '';

        if ($result['delivered'] && $email !== null) {
            Notification::make()->title("Emailed the capture invite to {$email}.")->success()->send();
        } else {
            Notification::make()->title('Tech added — send them the link + code below.')->warning()->send();
        }
    }

    public function dismissIssued(): void
    {
        $this->lastIssued = null;
    }

    /** Step 4 — activate the tenant so its jobs can publish, then finish. */
    public function activate(): void
    {
        $site = $this->requireSite();
        if ($site === null) {
            return;
        }

        if (! app(JobCaptureOnboarder::class)->activate($site)) {
            Notification::make()->title('Connect WordPress before activating.')->warning()->send();

            return;
        }

        Notification::make()->title("{$site->brand_name} is active — jobs will publish to their site.")->success()->send();
        $this->reset('siteId');
        session()->forget('job_capture_onboard_site_id');
    }

    private function requireSite(): ?Site
    {
        if (! self::canAccess()) {
            return null;
        }

        return $this->site;
    }

    private function user(): User
    {
        /** @var User $user */
        $user = Auth::user();

        return $user;
    }
}
