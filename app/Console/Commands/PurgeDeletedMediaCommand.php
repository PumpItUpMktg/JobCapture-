<?php

namespace App\Console\Commands;

use App\Models\Media;
use App\Publishing\TenantStorage;
use App\Support\CurrentSite;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;
use PumpItUp\Media\Retention;

/**
 * The daily purge, across every tenant: media soft-deleted more than 30 days ago loses its stored file and its
 * row for good. Nothing younger is touched, and a file another live row still points at is kept. Without
 * --execute it only reports what it would remove.
 */
class PurgeDeletedMediaCommand extends Command
{
    protected $signature = 'jobcapture:purge-media {--execute}';

    protected $description = 'Permanently remove media deleted more than 30 days ago (files and rows).';

    public function handle(): int
    {
        CurrentSite::clear();
        $execute = (bool) $this->option('execute');
        $disk = Storage::disk(TenantStorage::DISK);
        $cutoff = Retention::cutoff(now());
        $rows = 0;
        $files = 0;

        Media::query()->withoutGlobalScopes()->onlyTrashed()
            ->where('deleted_at', '<', $cutoff)
            ->chunkById(200, function ($batch) use ($execute, $disk, &$rows, &$files): void {
                foreach ($batch as $media) {
                    /** @var Media $media */
                    $key = (string) $media->r2_key;
                    $shared = $key !== '' && Media::query()->withoutGlobalScopes()
                        ->where('r2_key', $key)->whereKeyNot($media->getKey())->exists();

                    if ($execute) {
                        if ($key !== '' && ! $shared) {
                            $disk->delete($key);
                        }
                        $media->forceDelete();
                    }
                    $rows++;
                    $files += ($key !== '' && ! $shared) ? 1 : 0;
                }
            });

        $verb = $execute ? 'Purged' : 'Would purge';
        $this->info("{$verb} {$rows} media row(s) and {$files} file(s) deleted before {$cutoff->format('Y-m-d H:i')}.");

        return self::SUCCESS;
    }
}
