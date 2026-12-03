<?php

namespace App\JobCapture\Joby;

use App\Enums\ConnectionProvider;
use App\Integrations\Joby\JobyClientFactory;
use App\Integrations\Joby\JobyException;
use App\Models\Connection;
use App\Models\Scopes\SiteScope;
use App\Models\Site;
use Illuminate\Support\Facades\URL;

/**
 * Connect a tenant to Joby, verify-before-store: the key is proven by reading the account's lead statuses
 * (the cheapest leads:read call, and the list the operator picks the "completed" status from) before it is
 * written to the vault. Then subscribe the webhook — Joby returns the signing secret exactly once, so it is
 * stored on the same Connection — and keep the settings (completed status, job-type map) there too.
 */
final class JobyConnector
{
    public function __construct(private readonly JobyClientFactory $factory) {}

    /**
     * @return list<array{id: string, name: string, active: bool}> the account's lead statuses, proving the key
     *
     * @throws JobyException when the key does not authenticate or lacks leads:read
     */
    public function connect(Site $site, string $apiKey): array
    {
        $statuses = $this->factory->usingKey($apiKey)->leadStatuses();   // throws on a bad key / missing scope

        $existing = JobySettings::connection($site);
        $credentials = is_array($existing?->credentials) ? $existing->credentials : [];
        $credentials['api_key'] = trim($apiKey);

        Connection::withoutGlobalScope(SiteScope::class)->updateOrCreate(
            ['site_id' => $site->id, 'provider' => ConnectionProvider::Joby->value],
            ['credentials' => $credentials, 'status' => 'active', 'compromised' => false, 'compromised_reason' => null, 'exposed_at' => null, 'last_rotated_at' => now()],
        );

        return $statuses;
    }

    /** Record which lead status means the job is done, and (optionally) the Joby job-type → JobType map. */
    public function settings(Site $site, ?string $completedStatus, ?array $jobTypeMap = null): void
    {
        $this->update($site, function (array $c) use ($completedStatus, $jobTypeMap): array {
            $c['completed_status'] = $completedStatus !== null && trim($completedStatus) !== '' ? trim($completedStatus) : null;
            if ($jobTypeMap !== null) {
                $c['job_type_map'] = $jobTypeMap;
            }

            return $c;
        });
    }

    /** Subscribe this tenant's webhook (one per tenant; a previous subscription is deleted first). */
    public function subscribe(Site $site): string
    {
        $settings = JobySettings::forSite($site) ?? throw new JobyException('Connect Joby before subscribing.');
        $client = $this->factory->usingKey($settings->apiKey);
        if ($settings->webhookId !== null) {
            $client->deleteWebhook($settings->webhookId);
        }
        $created = $client->createWebhook(
            URL::route('integrations.joby', ['site' => $site->id]),
            (array) config('jobcapture.joby.events', ['lead.status_changed']),
            'JobCapture — '.$site->brand_name,
        );
        $this->update($site, function (array $c) use ($created): array {
            $c['webhook_id'] = $created['id'];
            $c['webhook_secret'] = $created['secret'];

            return $c;
        });

        return $created['id'];
    }

    public function unsubscribe(Site $site): void
    {
        $settings = JobySettings::forSite($site);
        if ($settings?->webhookId === null) {
            return;
        }
        $this->factory->usingKey($settings->apiKey)->deleteWebhook($settings->webhookId);
        $this->update($site, function (array $c): array {
            unset($c['webhook_id'], $c['webhook_secret']);

            return $c;
        });
    }

    /** @return array{delivered: bool, status_code: ?int, error: ?string} */
    public function test(Site $site): array
    {
        $settings = JobySettings::forSite($site);
        if ($settings?->webhookId === null) {
            throw new JobyException('No webhook is subscribed for this client yet.');
        }

        return $this->factory->usingKey($settings->apiKey)->testWebhook($settings->webhookId);
    }

    /** @param  callable(array<string, mixed>): array<string, mixed>  $change */
    private function update(Site $site, callable $change): void
    {
        $connection = JobySettings::connection($site) ?? throw new JobyException('Connect Joby first.');
        $credentials = is_array($connection->credentials) ? $connection->credentials : [];
        $connection->forceFill(['credentials' => $change($credentials)])->save();
    }
}
