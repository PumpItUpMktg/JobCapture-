<?php

namespace App\Media;

use App\Enums\MediaKind;
use App\Models\Job;
use App\Models\Media;
use Illuminate\Support\Collection;

/**
 * Keeps a job's photo rows in `media` in step with its `photos` list. Every photo path (tech capture, office
 * backfill, library attach, relocate, restamp) still writes `photos`; the Job model calls this after each save,
 * so every path lands in `media` without each one being changed. A photo that leaves the list is soft-deleted
 * (its file stays for 30 days, then the purge removes it); one that comes back is restored.
 */
final class JobMediaMirror
{
    public function sync(Job $job): void
    {
        $rows = is_array($job->photos) ? array_values($job->photos) : [];

        /** @var Collection<string, Media> $existing */
        $existing = Media::query()->withoutGlobalScopes()->withTrashed()
            ->where('job_capture_id', $job->id)->where('kind', MediaKind::Photo->value)
            ->get()->keyBy('r2_key');

        $keep = [];
        foreach ($rows as $i => $row) {
            $key = (string) ($row['r2_key'] ?? '');
            if ($key === '') {
                continue;
            }
            $keep[] = $key;

            $attributes = [
                'sort' => $i,
                'sha256' => $row['hash'] ?? null,
                'alt_text' => $row['alt'] ?? null,
            ];

            $media = $existing->get($key);
            if ($media === null) {
                Media::query()->create($attributes + [
                    'site_id' => $job->site_id,
                    'job_capture_id' => $job->id,
                    'kind' => MediaKind::Photo,
                    'r2_key' => $key,
                    'mime' => 'image/jpeg',
                ]);

                continue;
            }

            if ($media->trashed()) {
                $media->restore();
            }
            $media->forceFill($attributes);
            if ($media->isDirty()) {
                $media->save();
            }
        }

        foreach ($existing as $key => $media) {
            if (! $media->trashed() && ! in_array($key, $keep, true)) {
                $media->delete();
            }
        }
    }

    /** The job was soft-deleted: its media goes with it, stamped with the same time so a restore can find it. */
    public function jobDeleted(Job $job): void
    {
        Media::query()->withoutGlobalScopes()->where('job_capture_id', $job->id)->whereNull('deleted_at')
            ->update(['deleted_at' => $job->deleted_at ?? now()]);
    }

    /** The job is being restored: bring back exactly the media its delete took with it. */
    public function jobRestoring(Job $job): void
    {
        if ($job->deleted_at === null) {
            return;
        }

        Media::query()->withoutGlobalScopes()->onlyTrashed()->where('job_capture_id', $job->id)
            ->where('deleted_at', $job->deleted_at)
            ->update(['deleted_at' => null]);
    }
}
