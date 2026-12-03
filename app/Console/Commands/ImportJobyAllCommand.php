<?php

namespace App\Console\Commands;

use App\Enums\ConnectionProvider;
use App\Models\Connection;
use App\Models\Scopes\SiteScope;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Artisan;

/** The daily sweep: run the Joby import for every tenant with an active Joby connection. */
class ImportJobyAllCommand extends Command
{
    protected $signature = 'jobcapture:import-joby-all {--since=3} {--execute}';

    protected $description = 'Run jobcapture:import-joby for every tenant with a Joby connection.';

    public function handle(): int
    {
        $siteIds = Connection::withoutGlobalScope(SiteScope::class)
            ->where('provider', ConnectionProvider::Joby->value)->where('status', 'active')
            ->pluck('site_id')->unique()->values();
        foreach ($siteIds as $siteId) {
            $this->line("<info>{$siteId}</info>");
            Artisan::call('jobcapture:import-joby', array_filter(['site' => (string) $siteId, '--since' => (int) $this->option('since'), '--execute' => (bool) $this->option('execute')]), $this->output);
        }
        $this->info($siteIds->count().' tenant(s) swept.');

        return self::SUCCESS;
    }
}
