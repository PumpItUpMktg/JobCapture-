<?php

namespace App\Media;

use App\Enums\MediaKind;
use App\Enums\MediaTag;
use App\Models\Job;
use App\Models\Media;
use App\Models\Site;
use App\Publishing\TenantStorage;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use PumpItUp\Media\Mp4MetadataStripper;

/**
 * Stores a job's video: the location, device and editing metadata are stripped in place first
 * ({@see Mp4MetadataStripper}), then the file goes to R2 under the client's job folder
 * (`sites/{site}/jobs/{job}/video-{ulid}.mp4|mov`) and a `media` row records it. A file that is not an MP4 /
 * QuickTime video, or is over the size limit, is refused and never stored.
 */
final class JobVideoStore
{
    public function __construct(
        private readonly TenantStorage $storage,
        private readonly Mp4MetadataStripper $stripper,
    ) {}

    /** $path is a local temporary file; it is modified in place. Null when refused. */
    public function store(Job $job, string $path, ?MediaTag $tag = null): ?Media
    {
        $bytes = @filesize($path);
        $limit = (int) config('jobcapture.media.max_video_mb', 500) * 1024 * 1024;
        if ($bytes === false || $bytes === 0 || $bytes > $limit) {
            Log::warning('Job video refused: empty or over the size limit.', ['job_id' => $job->id, 'bytes' => $bytes]);

            return null;
        }

        $info = $this->stripper->strip($path);
        if ($info === null) {
            Log::warning('Job video refused: not an MP4 or QuickTime file.', ['job_id' => $job->id]);

            return null;
        }

        $site = Site::query()->withoutGlobalScopes()->findOrFail($job->site_id);
        $key = $this->storage->prefixFor($site).'/jobs/'.$job->id.'/video-'.Str::lower((string) Str::ulid()).'.'.$info->extension;

        $stream = fopen($path, 'rb');
        if ($stream === false) {
            return null;
        }
        try {
            Storage::disk(TenantStorage::DISK)->writeStream($key, $stream);
        } finally {
            if (is_resource($stream)) {
                fclose($stream);
            }
        }

        return Media::query()->create([
            'site_id' => $job->site_id,
            'job_capture_id' => $job->id,
            'kind' => MediaKind::Video,
            'tag' => $tag,
            'r2_key' => $key,
            'mime' => $info->mime,
            'bytes' => (int) filesize($path),
            'width' => $info->width,
            'height' => $info->height,
            'duration_seconds' => $info->durationSeconds,
            'sha256' => hash_file('sha256', $path) ?: null,
            'sort' => (int) Media::query()->withoutGlobalScopes()->where('job_capture_id', $job->id)->max('sort') + 1,
        ]);
    }
}
