<?php

namespace App\JobCapture\Sync;

use App\Enums\MediaKind;
use App\Enums\UploadStatus;
use App\JobCapture\Photos\JobPhotoStore;
use App\Media\JobVideoStore;
use App\Models\CaptureUpload;
use App\Models\Job;
use App\Models\Media;
use App\Models\Site;
use App\Publishing\TenantStorage;
use Illuminate\Support\Facades\Storage;

/**
 * Turns a fully received upload into media: the chunks are joined into one temporary file, checked against the
 * registered size and SHA-256, then cleaned and stored through the same paths every other photo and video
 * takes (photos: {@see JobPhotoStore}; videos: {@see JobVideoStore}). The chunks are deleted once it completes
 * or fails; an unexpected error leaves them in place for the queue's retry.
 */
final class UploadFinisher
{
    public function __construct(
        private readonly JobPhotoStore $photos,
        private readonly JobVideoStore $videos,
    ) {}

    public function finish(CaptureUpload $upload): void
    {
        if ($upload->status !== UploadStatus::Processing) {
            return;
        }

        $path = tempnam(sys_get_temp_dir(), 'upl');
        try {
            $error = $this->assemble($upload, $path) ?? $this->store($upload, $path);
        } finally {
            @unlink($path);
        }

        // Only once there is an outcome: an exception above leaves the chunks for the queue's retry.
        $this->dropParts($upload);

        $upload->forceFill([
            'status' => $error === null ? UploadStatus::Completed : UploadStatus::Failed,
            'error' => $error,
            'completed_at' => now(),
        ])->save();
    }

    /** Join the chunks into $path; an error message when the file is not what the phone registered. */
    private function assemble(CaptureUpload $upload, string $path): ?string
    {
        $disk = Storage::disk(TenantStorage::DISK);
        $out = fopen($path, 'wb');
        if ($out === false) {
            return 'Could not open a temporary file.';
        }

        $parts = $upload->parts ?? [];
        usort($parts, fn (array $a, array $b): int => $a['offset'] <=> $b['offset']);
        try {
            foreach ($parts as $part) {
                $in = $disk->readStream($part['key']);
                if (! is_resource($in)) {
                    return 'A chunk is missing; send the file again.';
                }
                stream_copy_to_stream($in, $out);
                fclose($in);
            }
        } finally {
            fclose($out);
        }

        clearstatcache(true, $path);
        if (filesize($path) !== $upload->size) {
            return 'The file size does not match what was registered.';
        }
        if ($upload->sha256 !== null && hash_file('sha256', $path) !== $upload->sha256) {
            return 'The file checksum does not match; send the file again.';
        }

        return null;
    }

    private function store(CaptureUpload $upload, string $path): ?string
    {
        $job = Job::query()->withoutGlobalScopes()->findOrFail($upload->job_capture_id);

        if ($upload->kind === MediaKind::Video) {
            $media = $this->videos->store($job, $path, $upload->tag);
            if ($media === null) {
                return 'Not an MP4 or QuickTime video, or over the size limit.';
            }
            $upload->media_id = $media->id;

            return null;
        }

        $existing = is_array($job->photos) ? $job->photos : [];
        if (count($existing) >= Job::MAX_PHOTOS) {
            return 'This job already has '.Job::MAX_PHOTOS.' photos.';
        }

        $site = Site::query()->withoutGlobalScopes()->findOrFail($job->site_id);
        $rows = $this->photos->store($site, $job, [[
            'bytes' => (string) file_get_contents($path),
            'filename' => 'upload-'.strtolower($upload->id).'.jpg',
        ]], 1, count($existing));
        if ($rows === []) {
            return 'Not a photo that could be read.';
        }

        $job->forceFill(['photos' => [...$existing, ...$rows]])->save();
        $media = Media::query()->withoutGlobalScopes()->where('job_capture_id', $job->id)
            ->where('r2_key', $rows[0]['r2_key'])->first();
        if ($media !== null) {
            $media->forceFill(['tag' => $upload->tag])->save();
            $upload->media_id = $media->id;
        }

        return null;
    }

    private function dropParts(CaptureUpload $upload): void
    {
        $disk = Storage::disk(TenantStorage::DISK);
        foreach ($upload->parts ?? [] as $part) {
            $disk->delete($part['key']);
        }
    }
}
