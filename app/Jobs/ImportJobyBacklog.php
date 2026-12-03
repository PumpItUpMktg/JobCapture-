<?php

namespace App\Jobs;

use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Artisan;

/** The Setup card's "Import last N days": runs the backfill command on the worker, never in the web request. */
final class ImportJobyBacklog implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $timeout = 900;

    public int $uniqueFor = 900;

    public function __construct(public readonly string $siteId, public readonly int $sinceDays = 30) {}

    public function uniqueId(): string
    {
        return $this->siteId;
    }

    public function handle(): void
    {
        Artisan::call('jobcapture:import-joby', ['site' => $this->siteId, '--since' => $this->sinceDays, '--execute' => true]);
    }
}
