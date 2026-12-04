<?php

namespace App\Console\Commands;

use App\Media\MediaMover;
use App\Support\CurrentSite;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Artisan;

/**
 * One-time move of files stored before client folders into `clients/{account}/…`, for every client (or the
 * --account ids given). Copies, repoints, keeps the old copy. With --republish it then re-pushes the affected
 * clients' live jobs so their posts use the new links. Without --execute it only counts.
 */
class MoveMediaToClientFoldersCommand extends Command
{
    protected $signature = 'jobcapture:media-move-to-client-folders {--account=*} {--execute} {--republish}';

    protected $description = 'Move media stored before client folders into clients/{account}/ (keeps old copies).';

    public function handle(MediaMover $mover): int
    {
        CurrentSite::clear();
        $execute = (bool) $this->option('execute');
        $stats = $mover->moveToClientFolders(array_values(array_filter((array) $this->option('account'))), $execute);

        $this->info(($execute ? 'Moved' : 'Would move')." {$stats['moved']} file(s) into client folders; {$stats['missing']} referenced file(s) not found in the bucket.");

        if ($execute && $this->option('republish') && $stats['sites'] !== []) {
            Artisan::call('jobcapture:republish-live', ['--site' => $stats['sites'], '--execute' => true], $this->output);
        } elseif ($execute && $stats['sites'] !== []) {
            $this->line('Next: php artisan jobcapture:republish-live --execute, then jobcapture:media-cleanup-moved after the posts show the new links.');
        }

        return self::SUCCESS;
    }
}
