<?php

namespace App\JobCapture\Sync;

use App\Enums\MediaKind;
use App\Enums\MediaTag;
use App\Enums\UploadStatus;
use App\Jobs\ProcessCaptureUpload;
use App\Models\CaptureUpload;
use App\Models\Job;
use App\Models\TechDevice;
use App\Publishing\TenantStorage;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

/**
 * Resumable, idempotent uploads from the phone. The phone registers a file (its own `upload_key`, kind, size,
 * SHA-256), then sends it in chunks at byte offsets, in order. A chunk at the current offset is kept and the
 * offset moves on; a chunk the server already holds (same offset, same length) is acknowledged without being
 * kept twice; anything else is refused with the current offset so the phone resumes from there. When the last
 * byte arrives the file is processed off the request ({@see ProcessCaptureUpload}).
 *
 * Chunks live in R2 under the tenant's folder, not on a web server's disk, so a resumed upload can land on any
 * instance.
 */
final class ResumableUploads
{
    /**
     * Register a file for upload, or return the one already registered under the same key for this job.
     *
     * @param  array{upload_key: string, kind: string, tag?: string|null, filename?: string|null, mime?: string|null, size: int, sha256?: string|null}  $data
     * @return array{upload: CaptureUpload, created: bool}
     */
    public function register(Job $job, TechDevice $device, array $data): array
    {
        $existing = $this->find($job, $data['upload_key']);
        if ($existing !== null) {
            return ['upload' => $existing, 'created' => false];
        }

        try {
            $upload = CaptureUpload::query()->create([
                'site_id' => $job->site_id,
                'job_capture_id' => $job->id,
                'tech_device_id' => $device->id,
                'upload_key' => $data['upload_key'],
                'kind' => MediaKind::from($data['kind']),
                'tag' => isset($data['tag']) ? MediaTag::from($data['tag']) : null,
                'filename' => $data['filename'] ?? null,
                'mime' => $data['mime'] ?? null,
                'size' => $data['size'],
                'sha256' => isset($data['sha256']) ? strtolower($data['sha256']) : null,
                'received' => 0,
                'parts' => [],
                'status' => UploadStatus::Receiving,
            ]);
        } catch (UniqueConstraintViolationException) {
            // The same registration raced in from a retry: hand back the one that won.
            return ['upload' => $this->find($job, $data['upload_key']) ?? throw new RuntimeException('Upload vanished.'), 'created' => false];
        }

        return ['upload' => $upload, 'created' => true];
    }

    /** Take one chunk that starts at $offset. */
    public function receive(CaptureUpload $upload, int $offset, string $bytes): ChunkResult
    {
        $result = DB::transaction(function () use ($upload, $offset, $bytes): ChunkResult {
            /** @var CaptureUpload $locked */
            $locked = CaptureUpload::query()->withoutGlobalScopes()->lockForUpdate()->findOrFail($upload->id);
            $length = strlen($bytes);
            $parts = $locked->parts ?? [];

            foreach ($parts as $part) {
                if ($part['offset'] === $offset && $part['length'] === $length) {
                    return new ChunkResult(ChunkResult::DUPLICATE, $locked);
                }
            }

            if ($locked->status !== UploadStatus::Receiving || $offset !== $locked->received || $length === 0
                || $offset + $length > $locked->size) {
                return new ChunkResult(ChunkResult::CONFLICT, $locked);
            }

            $key = $locked->partsPrefix().'/'.str_pad((string) $offset, 15, '0', STR_PAD_LEFT).'.part';
            Storage::disk(TenantStorage::DISK)->put($key, $bytes);

            $parts[] = ['offset' => $offset, 'length' => $length, 'key' => $key];
            $received = $offset + $length;
            $locked->forceFill([
                'parts' => $parts,
                'received' => $received,
                'status' => $received === $locked->size ? UploadStatus::Processing : UploadStatus::Receiving,
            ])->save();

            return new ChunkResult(ChunkResult::ACCEPTED, $locked);
        });

        if ($result->outcome === ChunkResult::ACCEPTED && $result->upload->status === UploadStatus::Processing) {
            ProcessCaptureUpload::dispatch($result->upload->id);
            $result->upload->refresh();
        }

        return $result;
    }

    private function find(Job $job, string $key): ?CaptureUpload
    {
        return CaptureUpload::query()->withoutGlobalScopes()
            ->where('job_capture_id', $job->id)->where('upload_key', $key)->first();
    }
}
