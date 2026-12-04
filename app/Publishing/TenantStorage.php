<?php

namespace App\Publishing;

use App\Models\Account;
use App\Models\Site;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

/**
 * Where every client's media lives in R2: one folder per client company, `clients/{account}/…`, with each
 * site's jobs under `clients/{account}/sites/{site}/jobs/{job}/` and the reusable library under
 * `clients/{account}/library/`.
 *
 * By default all clients share the main bucket (the `r2` disk, `R2_BUCKET` / `R2_PUBLIC_URL`). A client can be
 * given a dedicated bucket (`accounts.media_bucket` + `accounts.media_public_url`); its files then live in that
 * bucket under the same keys, through the same R2 credentials. The bucket is chosen from the key itself
 * (`clients/{account}/…`), so a stored key always resolves to the right place. Keys written before the client
 * folders existed (`sites/…`, `accounts/…`) still resolve to the main bucket until they are moved
 * (`jobcapture:media-move-to-client-folders`).
 */
class TenantStorage
{
    public const DISK = 'r2';

    /** @var array<string, array{bucket: ?string, url: ?string}> */
    private array $accounts = [];

    /** @var array<string, FilesystemAdapter> */
    private array $disks = [];

    /** The client's folder for one site: `clients/{account}/sites/{site}`. */
    public function prefixFor(Site $site): string
    {
        return $this->clientFolder($site->account_id).'/sites/'.$site->id;
    }

    public function prefixForSiteId(string $siteId): string
    {
        $site = Site::query()->withoutGlobalScopes()->find($siteId);

        return $site !== null ? $this->prefixFor($site) : 'sites/'.$siteId;
    }

    /** `clients/{account}`; a site with no account (never expected) keeps the old per-site layout. */
    public function clientFolder(?string $accountId): string
    {
        return $accountId !== null && $accountId !== '' ? 'clients/'.$accountId : 'unassigned';
    }

    /** Store image bytes for a site and return the object key. */
    public function put(Site $site, string $filename, string $bytes): string
    {
        $key = $this->prefixFor($site).'/'.$this->sanitize($filename);
        $this->disk($key)->put($key, $bytes);

        return $key;
    }

    /** Store a job photo under `clients/{account}/sites/{site}/jobs/{job}/{file}`. */
    public function putForJob(Site $site, string $jobId, string $filename, string $bytes): string
    {
        $key = $this->prefixFor($site).'/jobs/'.$jobId.'/'.$this->sanitize($filename);
        $this->disk($key)->put($key, $bytes);

        return $key;
    }

    /** Store a reusable library original under `clients/{account}/library/{file}`. */
    public function putForLibrary(Account $account, string $filename, string $bytes): string
    {
        $key = $this->clientFolder((string) $account->id).'/library/'.$this->sanitize($filename);
        $this->disk($key)->put($key, $bytes);

        return $key;
    }

    /** The filesystem holding this key: the client's dedicated bucket when it has one, else the main bucket. */
    public function disk(string $key): FilesystemAdapter
    {
        return $this->diskForAccount($this->accountIdOf($key));
    }

    public function diskForAccount(?string $accountId): FilesystemAdapter
    {
        $target = $accountId !== null ? $this->target($accountId) : ['bucket' => null, 'url' => null];
        $disk = $target['bucket'] === null
            ? Storage::disk(self::DISK)
            : ($this->disks[$target['bucket']] ??= $this->build($target['bucket'], $target['url']));

        if (! $disk instanceof FilesystemAdapter) {
            throw new RuntimeException('The media disk is not a filesystem adapter.');
        }

        return $disk;
    }

    /** A disk for a dedicated bucket: the main R2 settings with another bucket and public address. */
    public function build(string $bucket, ?string $publicUrl): FilesystemAdapter
    {
        $config = array_merge((array) config('filesystems.disks.'.self::DISK), ['bucket' => $bucket, 'url' => $publicUrl]);
        if (($config['driver'] ?? null) === 'local') {
            // Local development and tests: each bucket is a folder beside the main one.
            $config['root'] = rtrim((string) ($config['root'] ?? storage_path('app')), '/').'-buckets/'.$bucket;
        }
        $disk = Storage::build($config);
        if (! $disk instanceof FilesystemAdapter) {
            throw new RuntimeException('The media disk is not a filesystem adapter.');
        }

        return $disk;
    }

    /** The public URL of a stored key ('' when the bucket has no public address, e.g. in tests). */
    public function url(string $key): string
    {
        if ($key === '') {
            return '';
        }
        try {
            return $this->disk($key)->url($key);
        } catch (Throwable) {
            return '';
        }
    }

    /** The account a key belongs to (`clients/{account}/…`), or null for a key from before client folders. */
    public function accountIdOf(string $key): ?string
    {
        if (! str_starts_with($key, 'clients/')) {
            return null;
        }
        $id = explode('/', $key)[1] ?? '';

        return $id !== '' ? $id : null;
    }

    /** Forget cached bucket settings (after an account's bucket changes). */
    public function flush(): void
    {
        $this->accounts = [];
        $this->disks = [];
    }

    /** @return array{bucket: ?string, url: ?string} */
    private function target(string $accountId): array
    {
        if (! isset($this->accounts[$accountId])) {
            $account = Account::query()->find($accountId, ['id', 'media_bucket', 'media_public_url']);
            $bucket = $account !== null ? trim((string) $account->media_bucket) : '';
            $this->accounts[$accountId] = [
                'bucket' => $bucket !== '' ? $bucket : null,
                'url' => $account !== null && trim((string) $account->media_public_url) !== '' ? (string) $account->media_public_url : null,
            ];
        }

        return $this->accounts[$accountId];
    }

    private function sanitize(string $filename): string
    {
        $ext = pathinfo($filename, PATHINFO_EXTENSION);
        $base = Str::slug(pathinfo($filename, PATHINFO_FILENAME)) ?: 'image';

        return $ext !== '' ? "{$base}.{$ext}" : $base;
    }
}
