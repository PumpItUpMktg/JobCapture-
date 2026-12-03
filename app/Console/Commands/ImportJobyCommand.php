<?php

namespace App\Console\Commands;

use App\Integrations\Joby\JobyClientFactory;
use App\JobCapture\Joby\JobyLeadImporter;
use App\JobCapture\Joby\JobySettings;
use App\Models\Job;
use App\Models\Site;
use App\Support\SiteFinder;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;

/**
 * Pull a tenant's completed Joby leads — the first import for a new connection, and the daily safety net
 * under the webhook (a missed delivery never loses a job). Report-first: lists what would import, what is
 * already here, what has no address; --execute imports. Idempotent on the lead id.
 */
class ImportJobyCommand extends Command
{
    protected $signature = 'jobcapture:import-joby {site : Site id, brand name, or domain}
        {--since=30 : Only leads whose status changed in the last N days}
        {--limit=200 : At most this many leads}
        {--execute : Import (default: report only)}';

    protected $description = 'Import completed Joby leads for a client as captured jobs (report-first; --execute to import).';

    public function handle(JobyClientFactory $factory, JobyLeadImporter $importer): int
    {
        $matches = SiteFinder::matches(trim((string) $this->argument('site')));
        if ($matches->count() !== 1) {
            $this->error($matches->isEmpty() ? 'No site matches.' : 'Ambiguous site — re-run with the id.');

            return self::FAILURE;
        }
        /** @var Site $site */
        $site = $matches->first();
        $settings = JobySettings::forSite($site);
        if ($settings === null || $settings->completedStatus === null) {
            $this->error('This client has no Joby connection with a completed status set (Setup → Joby).');

            return self::FAILURE;
        }
        $since = Carbon::now()->subDays(max(1, (int) $this->option('since')));
        $limit = max(1, (int) $this->option('limit'));
        $execute = (bool) $this->option('execute');

        $this->info(($execute ? 'EXECUTE' : 'Read-only')." · {$site->brand_name} · Joby leads in status \"{$settings->completedStatus}\" changed since {$since->toDateString()}");
        $client = $factory->usingKey($settings->apiKey);
        $leads = [];
        $cursor = null;
        do {
            $page = $client->leads(array_filter(['status' => $settings->completedStatus, 'status_changed_since' => $since->toIso8601String(), 'limit' => min(100, $limit), 'cursor' => $cursor]));
            foreach ($page['data'] as $lead) {
                $leads[] = $lead;
                if (count($leads) >= $limit) {
                    break 2;
                }
            }
            $cursor = $page['next_cursor'];
        } while ($cursor !== null && $page['data'] !== []);

        $counts = ['imported' => 0, 'duplicate' => 0, 'skipped' => 0, 'failed' => 0, 'would import' => 0];
        foreach ($leads as $lead) {
            $id = (string) ($lead['id'] ?? '');
            $label = trim(($lead['first_name'] ?? '').' '.($lead['last_name'] ?? '')).' · '.($lead['job_type'] ?? '—').' · '.($lead['city'] ?? '');
            if ($id === '') {
                continue;
            }
            if (! $execute) {
                $exists = Job::withoutGlobalScopes()->where('site_id', $site->id)->where('import_key', JobyLeadImporter::KEY_PREFIX.$id)->exists();
                $this->line('  '.($exists ? '<comment>already</comment> ' : '<info>import</info>  ').$label);
                $counts[$exists ? 'duplicate' : 'would import']++;

                continue;
            }
            $result = $importer->import($site, $id);
            $counts[$result['outcome']]++;
            $this->line("  <info>{$result['outcome']}</info>  {$label} — {$result['note']}");
        }

        $this->newLine();
        $this->info(count($leads).' lead(s) read · '.implode(' · ', array_map(fn ($k, $v) => "{$k} {$v}", array_keys($counts), $counts)));
        if (! $execute) {
            $this->comment('Report only — nothing imported. Re-run with --execute.');
        }

        return self::SUCCESS;
    }
}
