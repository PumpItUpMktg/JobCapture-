<?php

namespace App\Console\Commands;

use App\Media\MediaMover;
use Illuminate\Console\Command;

/**
 * Delete the old copies left behind by media moves, once the posts that linked to them have been re-pushed.
 * Only moves older than --days (default 14) are touched. Without --execute it only counts.
 */
class CleanupMovedMediaCommand extends Command
{
    protected $signature = 'jobcapture:media-cleanup-moved {--days=14} {--execute}';

    protected $description = 'Delete old copies of moved media (after posts were re-pushed).';

    public function handle(MediaMover $mover): int
    {
        $execute = (bool) $this->option('execute');
        $count = $mover->cleanup(max(1, (int) $this->option('days')), $execute);
        $this->info(($execute ? 'Deleted' : 'Would delete')." {$count} old file(s).");

        return self::SUCCESS;
    }
}
