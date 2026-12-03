<?php

namespace App\Onboarding;

use App\Enums\ConnectionProvider;
use App\Integrations\Wordpress\WordpressClientFactory;
use App\Models\Connection;
use App\Models\Scopes\SiteScope;
use App\Models\Site;
use App\Operator\Controls\WordpressConnector;
use Throwable;

/**
 * Setup's WordPress step against the customer's OWN site. Two checks, both real: the credential authenticates
 * ({@see WordpressConnector} — verify-before-store, a bad credential is never saved), and the thing answering
 * is the JobCapture plugin (`jobcapture/v1/status` names itself; another plugin on the same namespace, or
 * nothing, is not "ready"). `prep()` runs both and reports each step so the page renders the checklist and
 * gates Activate on all-green. Nothing is installed on the customer's site — the plugin zip is theirs to add.
 */
class WordpressPrep
{
    public const PLUGIN = 'jobcapture';

    public function __construct(
        private readonly WordpressConnector $connector,
        private readonly WordpressClientFactory $factory,
    ) {}

    public function isConnected(Site $site): bool
    {
        return Connection::withoutGlobalScope(SiteScope::class)
            ->where('site_id', $site->id)
            ->where('provider', ConnectionProvider::WpAppPassword->value)
            ->where('status', 'active')
            ->exists();
    }

    /**
     * Connect + verify, then confirm the JobCapture plugin is the one answering.
     *
     * @param  array{base_url: string, username: string, app_password: string}  $input
     * @return array{ready: bool, steps: array<string, bool>, error: string|null, plugin_version: string|null}
     */
    public function prep(Site $site, array $input): array
    {
        try {
            $this->connector->connect($site->id, $input); // verify-before-store; throws with the exact reason
        } catch (Throwable $e) {
            return ['ready' => false, 'steps' => $this->steps(false, false), 'error' => $e->getMessage(), 'plugin_version' => null];
        }

        [$detected, $version, $error] = $this->plugin($site);

        return [
            'ready' => $detected,
            'steps' => $this->steps(true, $detected),
            'error' => $detected ? null : $error,
            'plugin_version' => $version,
        ];
    }

    /** @return array<string, bool> */
    public function status(Site $site): array
    {
        $connected = $this->isConnected($site);
        [$detected] = $connected ? $this->plugin($site) : [false, null, null];

        return $this->steps($connected, $detected);
    }

    /**
     * Ask the connected site what is answering on the JobCapture namespace.
     *
     * @return array{0: bool, 1: string|null, 2: string|null} [detected, plugin version, error when not]
     */
    private function plugin(Site $site): array
    {
        try {
            $status = $this->factory->forSite($site->fresh() ?? $site)->status();
        } catch (Throwable $e) {
            return [false, null, 'Connected, but the plugin status could not be read: '.$e->getMessage()];
        }

        $plugin = (string) ($status['plugin'] ?? '');
        $version = isset($status['plugin_version']) ? (string) $status['plugin_version'] : null;
        if ($plugin !== self::PLUGIN) {
            return [false, $version, 'Connected, but the JobCapture plugin is not what answered at /wp-json/jobcapture/v1/status'
                .($plugin !== '' ? " (found \"{$plugin}\")" : '').' — install and activate the JobCapture plugin on this site, then retry.'];
        }

        return [true, $version, null];
    }

    /** @return array<string, bool> */
    private function steps(bool $connected, bool $plugin): array
    {
        return [
            'Connected & verified' => $connected,
            'JobCapture plugin answering' => $plugin,
        ];
    }
}
