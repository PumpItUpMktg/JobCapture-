<?php

namespace App\Console\Commands;

use App\Enums\JobStatus;
use App\Jobs\PublishJob;
use App\Models\Job;
use App\Support\CurrentSite;
use Illuminate\Console\Command;

/**
 * Re-push every live job to its WordPress site, so the posts pick up anything the app now builds differently
 * (for example image links after the media domain changes). Across all tenants unless --site narrows it.
 * Publishing is an upsert by job id and never re-shares to social, so this only refreshes posts. Without
 * --execute it only counts.
 */
class RepublishLiveJobsCommand extends Command
{
    protected $signature = 'jobcapture:republish-live {--site=* : Only these site ids} {--execute}';

    protected $description = 'Re-push every published job to WordPress (refreshes image links); never re-shares.';

    public function handle(): int
    {
        CurrentSite::clear();
        $sites = array_values(array_filter((array) $this->option('site')));

        $query = Job::query()->withoutGlobalScopes()->whereNull('deleted_at')
            ->where('status', JobStatus::Published->value)
            ->when($sites !== [], fn ($q) => $q->whereIn('site_id', $sites));

        $count = 0;
        $query->orderBy('id')->select(['id'])->chunkById(500, function ($jobs) use (&$count): void {
            foreach ($jobs as $job) {
                if ($this->option('execute')) {
                    PublishJob::dispatch((string) $job->id);
                }
                $count++;
            }
        });

        $this->info(($this->option('execute') ? 'Queued' : 'Would queue')." {$count} live job(s) for a re-push.");

        return self::SUCCESS;
    }
}
