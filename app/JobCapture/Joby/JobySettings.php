<?php

namespace App\JobCapture\Joby;

use App\Enums\ConnectionProvider;
use App\Models\Connection;
use App\Models\Scopes\SiteScope;
use App\Models\Site;

/**
 * A tenant's Joby settings, kept on its `joby` Connection: the API key (encrypted with the rest of the
 * credentials), the lead status that means "the job is done" (account-defined, so it is picked, never
 * assumed), the webhook subscription (id + signing secret), and how Joby's job-type names map to this
 * tenant's job types (unmapped names pass through as the label).
 */
final class JobySettings
{
    /**
     * @param  array<string, string>  $jobTypeMap  Joby job_type name (lower-cased) → our JobType id
     */
    public function __construct(
        public readonly string $apiKey,
        public readonly ?string $completedStatus,
        public readonly ?string $webhookId,
        public readonly ?string $webhookSecret,
        public readonly array $jobTypeMap = [],
    ) {}

    public static function forSite(Site $site): ?self
    {
        $connection = self::connection($site);
        if ($connection === null) {
            return null;
        }
        $c = is_array($connection->credentials) ? $connection->credentials : [];
        $map = [];
        foreach ((array) ($c['job_type_map'] ?? []) as $name => $id) {
            if (is_string($name) && is_string($id) && $id !== '') {
                $map[mb_strtolower(trim($name))] = $id;
            }
        }

        return new self(
            (string) ($c['api_key'] ?? ''),
            isset($c['completed_status']) && (string) $c['completed_status'] !== '' ? (string) $c['completed_status'] : null,
            isset($c['webhook_id']) && (string) $c['webhook_id'] !== '' ? (string) $c['webhook_id'] : null,
            isset($c['webhook_secret']) && (string) $c['webhook_secret'] !== '' ? (string) $c['webhook_secret'] : null,
            $map,
        );
    }

    public static function connection(Site $site): ?Connection
    {
        return Connection::withoutGlobalScope(SiteScope::class)
            ->where('site_id', $site->id)
            ->where('provider', ConnectionProvider::Joby->value)
            ->where('status', 'active')
            ->first();
    }

    /** Does this lead status name mean "done" for the tenant? Case-insensitive on the trimmed name. */
    public function isCompleted(?string $status): bool
    {
        return $this->completedStatus !== null && $status !== null
            && mb_strtolower(trim($status)) === mb_strtolower(trim($this->completedStatus));
    }
}
