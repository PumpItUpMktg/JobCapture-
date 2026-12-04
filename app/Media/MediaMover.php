<?php

namespace App\Media;

use App\Models\Account;
use App\Models\Job;
use App\Models\LibraryPhoto;
use App\Models\Media;
use App\Models\Site;
use App\Publishing\TenantStorage;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Moves stored media to where it belongs now, without breaking a single live link:
 *
 * - into the client's folder (`clients/{account}/…`) for files stored before client folders existed;
 * - into a client's dedicated bucket, when one is assigned.
 *
 * Each object is COPIED, the references (job photo lists, media rows, library photos) are pointed at the new
 * place, and the move is recorded in `media_moves`. The old copy stays, so pages already published keep
 * showing their images until the posts are re-pushed with the new links; `jobcapture:media-cleanup-moved`
 * deletes old copies after that. Job photo lists are updated without model events, so the media mirror never
 * sees a "removed" photo.
 */
final class MediaMover
{
    public function __construct(private readonly TenantStorage $storage) {}

    /**
     * Move every pre-client-folder file of the given accounts (all when empty) into `clients/{account}/…`.
     *
     * @param  list<string>  $accountIds
     * @return array{moved: int, missing: int, sites: list<string>}
     */
    public function moveToClientFolders(array $accountIds, bool $execute): array
    {
        $stats = ['moved' => 0, 'missing' => 0, 'sites' => []];
        $main = $this->storage->diskForAccount(null);

        $sites = Site::query()->withoutGlobalScopes()->whereNotNull('account_id')
            ->when($accountIds !== [], fn ($q) => $q->whereIn('account_id', $accountIds))
            ->get(['id', 'account_id']);

        foreach ($sites as $site) {
            $accountId = (string) $site->account_id;
            $plan = $this->legacyKeysForSite((string) $site->id);
            foreach ($plan as $from) {
                $to = $this->clientKey($from, $accountId);
                if (! $main->exists($from)) {
                    $stats['missing']++;

                    continue;
                }
                if ($execute) {
                    $this->copy($main, $this->storage->diskForAccount($accountId), $from, $to);
                    $this->repoint((string) $site->id, $from, $to);
                    $this->record($accountId, null, $from, $this->bucketOf($accountId), $to);
                }
                $stats['moved']++;
                $stats['sites'][] = (string) $site->id;
            }
        }

        foreach (Account::query()->when($accountIds !== [], fn ($q) => $q->whereIn('id', $accountIds))->pluck('id') as $accountId) {
            $library = LibraryPhoto::query()->withTrashed()->where('account_id', $accountId)->where('r2_key', 'not like', 'clients/%')->get();
            foreach ($library as $photo) {
                $from = (string) $photo->r2_key;
                $to = $this->clientKey($from, (string) $accountId);
                if (! $main->exists($from)) {
                    $stats['missing']++;

                    continue;
                }
                if ($execute) {
                    $this->copy($main, $this->storage->diskForAccount((string) $accountId), $from, $to);
                    $photo->forceFill(['r2_key' => $to])->save();
                    $this->record((string) $accountId, null, $from, $this->bucketOf((string) $accountId), $to);
                }
                $stats['moved']++;
            }
        }

        $stats['sites'] = array_values(array_unique($stats['sites']));

        return $stats;
    }

    /**
     * Give a client a dedicated bucket: copy everything in its folder there (same keys), then switch the account
     * over. Refused (null) while the client still has files outside its folder.
     *
     * @return array{moved: int, sites: list<string>}|null
     */
    public function moveAccountToBucket(Account $account, string $bucket, ?string $publicUrl, bool $execute): ?array
    {
        $accountId = (string) $account->id;
        $siteIds = Site::query()->withoutGlobalScopes()->where('account_id', $accountId)->pluck('id')->map('strval')->all();
        foreach ($siteIds as $siteId) {
            if ($this->legacyKeysForSite($siteId) !== []) {
                return null;
            }
        }

        $from = $this->storage->diskForAccount($accountId);
        $to = $this->storage->build($bucket, $publicUrl);
        $keys = $from->allFiles($this->storage->clientFolder($accountId));

        if ($execute) {
            $fromBucket = $this->bucketOf($accountId);
            foreach ($keys as $key) {
                $this->copy($from, $to, $key, $key);
                $this->record($accountId, $fromBucket, $key, $bucket, $key);
            }
            $account->forceFill(['media_bucket' => $bucket, 'media_public_url' => $publicUrl])->save();
            $this->storage->flush();
        }

        return ['moved' => count($keys), 'sites' => $siteIds];
    }

    /**
     * Delete the old copies of moves made more than $days days ago.
     *
     * @return int how many old copies were (or would be) deleted
     */
    public function cleanup(int $days, bool $execute): int
    {
        $count = 0;
        DB::table('media_moves')->whereNull('old_deleted_at')->where('created_at', '<', now()->subDays($days))
            ->orderBy('id')->chunkById(500, function ($moves) use ($execute, &$count): void {
                foreach ($moves as $move) {
                    if ($move->from_bucket === $move->to_bucket && $move->from_key === $move->to_key) {
                        continue;
                    }
                    if ($execute) {
                        $disk = $move->from_bucket === null
                            ? $this->storage->diskForAccount(null)
                            : $this->storage->build((string) $move->from_bucket, null);
                        $disk->delete((string) $move->from_key);
                        DB::table('media_moves')->where('id', $move->id)->update(['old_deleted_at' => now()]);
                    }
                    $count++;
                }
            });

        return $count;
    }

    /** `sites/{site}/…` → `clients/{account}/sites/{site}/…`; `accounts/{account}/…` → `clients/{account}/…`. */
    public function clientKey(string $key, string $accountId): string
    {
        $folder = $this->storage->clientFolder($accountId);
        $accountPrefix = 'accounts/'.$accountId.'/';

        return str_starts_with($key, $accountPrefix)
            ? $folder.'/'.substr($key, strlen($accountPrefix))
            : $folder.'/'.$key;
    }

    /** @return list<string> every stored key of the site that is not yet in a client folder */
    private function legacyKeysForSite(string $siteId): array
    {
        $keys = Media::query()->withoutGlobalScopes()->withTrashed()->where('site_id', $siteId)
            ->whereNotNull('r2_key')->where('r2_key', 'not like', 'clients/%')->pluck('r2_key')->all();

        Job::query()->withoutGlobalScopes()->where('site_id', $siteId)->whereNotNull('photos')->select(['id', 'photos'])
            ->chunkById(500, function ($jobs) use (&$keys): void {
                foreach ($jobs as $job) {
                    foreach (is_array($job->photos) ? $job->photos : [] as $photo) {
                        if (! str_starts_with($photo['r2_key'], 'clients/')) {
                            $keys[] = $photo['r2_key'];
                        }
                    }
                }
            });

        return array_values(array_unique(array_map('strval', $keys)));
    }

    /** Point every reference to $from at $to, without model events. */
    private function repoint(string $siteId, string $from, string $to): void
    {
        Media::query()->withoutGlobalScopes()->withTrashed()->where('site_id', $siteId)->where('r2_key', $from)
            ->toBase()->update(['r2_key' => $to]);

        Job::query()->withoutGlobalScopes()->where('site_id', $siteId)->whereNotNull('photos')->select(['id', 'photos'])
            ->chunkById(500, function ($jobs) use ($from, $to): void {
                foreach ($jobs as $job) {
                    $photos = is_array($job->photos) ? $job->photos : [];
                    $changed = false;
                    foreach ($photos as $i => $photo) {
                        if ($photo['r2_key'] === $from) {
                            $photos[$i]['r2_key'] = $to;
                            $changed = true;
                        }
                    }
                    if ($changed) {
                        DB::table('job_captures')->where('id', $job->id)->update(['photos' => json_encode($photos)]);
                    }
                }
            });
    }

    private function copy(FilesystemAdapter $from, FilesystemAdapter $to, string $fromKey, string $toKey): void
    {
        if ($to->exists($toKey)) {
            return;
        }
        $stream = $from->readStream($fromKey);
        if (! is_resource($stream)) {
            throw new RuntimeException("Could not read {$fromKey} for the move.");
        }
        try {
            $to->writeStream($toKey, $stream);
        } finally {
            if (is_resource($stream)) {
                fclose($stream);
            }
        }
    }

    private function record(?string $accountId, ?string $fromBucket, string $fromKey, ?string $toBucket, string $toKey): void
    {
        DB::table('media_moves')->insert([
            'id' => (string) Str::ulid(),
            'account_id' => $accountId,
            'from_bucket' => $fromBucket,
            'from_key' => $fromKey,
            'to_bucket' => $toBucket,
            'to_key' => $toKey,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function bucketOf(string $accountId): ?string
    {
        $bucket = trim((string) Account::query()->whereKey($accountId)->value('media_bucket'));

        return $bucket !== '' ? $bucket : null;
    }
}
