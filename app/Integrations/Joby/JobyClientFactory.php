<?php

namespace App\Integrations\Joby;

use App\Enums\ConnectionProvider;
use App\Models\Connection;
use App\Models\Scopes\SiteScope;
use App\Models\Site;
use Illuminate\Contracts\Container\Container;
use Illuminate\Http\Client\Factory as Http;

/**
 * Builds the Joby client for a tenant from its `joby` Connection (API key in the encrypted credentials), or
 * from a key the operator just typed (connect-and-verify before anything is stored). Tests bind
 * {@see JobyClient} in the container and this factory hands that binding back untouched.
 */
final class JobyClientFactory
{
    public function __construct(private readonly Container $container, private readonly Http $http) {}

    public function forSite(Site $site): JobyClient
    {
        $connection = Connection::withoutGlobalScope(SiteScope::class)
            ->where('site_id', $site->id)
            ->where('provider', ConnectionProvider::Joby->value)
            ->where('status', 'active')
            ->first();
        if ($connection === null) {
            throw new JobyException('This client has no Joby connection — add the API key under Setup → Joby.');
        }
        $credentials = is_array($connection->credentials) ? $connection->credentials : [];

        return $this->usingKey((string) ($credentials['api_key'] ?? ''));
    }

    public function usingKey(string $apiKey): JobyClient
    {
        if ($this->container->bound(JobyClient::class)) {
            return $this->container->make(JobyClient::class);   // the test double
        }
        if (trim($apiKey) === '') {
            throw new JobyException('The Joby API key is empty.');
        }

        return new HttpJobyClient(
            $this->http,
            trim($apiKey),
            (string) config('services.joby.base_url', 'https://api.joby.io/v1'),
            (int) config('services.joby.timeout', 30),
        );
    }
}
