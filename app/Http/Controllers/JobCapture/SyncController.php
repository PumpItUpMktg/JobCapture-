<?php

namespace App\Http\Controllers\JobCapture;

use App\Enums\JobStatus;
use App\Enums\MediaKind;
use App\Enums\MediaTag;
use App\Enums\UploadStatus;
use App\Http\Controllers\Controller;
use App\JobCapture\Sync\ResumableUploads;
use App\Models\CaptureUpload;
use App\Models\Job;
use App\Models\TechDevice;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * The phone's sync endpoints beyond job create: resumable media uploads and per-job status. Every route runs
 * behind the device token, which binds the tenant; a tech only ever sees and uploads to their own jobs.
 * Documented for the Expo app in docs/api/capture-sync.md.
 */
class SyncController extends Controller
{
    /** POST /capture/api/jobs/{job}/uploads — register a file (idempotent on `upload_key`). */
    public function register(Request $request, string $job, ResumableUploads $uploads): JsonResponse
    {
        $device = $this->device($request);
        $model = $this->job($device, $job);

        $maxBytes = (int) config('jobcapture.media.max_video_mb', 500) * 1024 * 1024;
        $data = $request->validate([
            'upload_key' => ['required', 'string', 'max:100'],
            'kind' => ['required', Rule::in([MediaKind::Photo->value, MediaKind::Video->value])],
            'tag' => ['nullable', Rule::enum(MediaTag::class)],
            'filename' => ['nullable', 'string', 'max:255'],
            'mime' => ['nullable', 'string', 'max:100'],
            'size' => ['required', 'integer', 'min:1', 'max:'.$maxBytes],
            'sha256' => ['nullable', 'string', 'regex:/^[a-fA-F0-9]{64}$/'],
        ]);

        $result = $uploads->register($model, $device, $data);

        return response()->json(
            $result['upload']->present() + ['chunk_size' => $this->chunkLimit()],
            $result['created'] ? 201 : 200,
        );
    }

    /** GET /capture/api/uploads/{upload} — where an upload stands; `offset` is where to resume. */
    public function show(Request $request, string $upload): JsonResponse
    {
        return response()->json($this->upload($this->device($request), $upload)->present());
    }

    /**
     * PATCH /capture/api/uploads/{upload} — one chunk, raw bytes in the body, its start in `Upload-Offset`.
     * 200 when kept (or already held), 409 with the current `offset` when out of order.
     */
    public function chunk(Request $request, string $upload, ResumableUploads $uploads): JsonResponse
    {
        $model = $this->upload($this->device($request), $upload);

        $offset = $request->header('Upload-Offset');
        if (! is_string($offset) || ! ctype_digit($offset)) {
            return response()->json(['message' => 'Upload-Offset header is required.'] + $model->present(), 400);
        }

        $bytes = $request->getContent();
        if (strlen($bytes) > $this->chunkLimit()) {
            return response()->json(['message' => 'Chunk too large.', 'chunk_size' => $this->chunkLimit()] + $model->present(), 413);
        }

        $result = $uploads->receive($model, (int) $offset, $bytes);

        return response()->json(['result' => $result->outcome] + $result->upload->present(), $result->httpStatus());
    }

    /** GET /capture/api/jobs/{job}/status — the job's review state and each upload's progress. */
    public function status(Request $request, string $job): JsonResponse
    {
        $model = $this->job($this->device($request), $job);
        $uploads = $model->uploads()->orderBy('created_at')->get();

        return response()->json([
            'id' => $model->id,
            'client_ref' => $model->client_ref,
            'status' => $model->status->value,
            'status_label' => $model->status->label(),
            'review' => $this->reviewState($model->status),
            'reject_reason' => $model->status === JobStatus::Rejected ? $model->reject_reason : null,
            'photo_count' => is_array($model->photos) ? count($model->photos) : 0,
            'video_count' => $model->media()->where('kind', MediaKind::Video->value)->count(),
            'uploads' => $uploads->map(fn (CaptureUpload $u): array => $u->present())->all(),
            'all_uploaded' => $uploads->every(fn (CaptureUpload $u): bool => $u->status === UploadStatus::Completed),
            'updated_at' => $model->updated_at?->toIso8601String(),
        ]);
    }

    /** The phone's simple view of review: with the office, approved, sent back, or live. */
    private function reviewState(JobStatus $status): string
    {
        return match ($status) {
            JobStatus::Approved, JobStatus::Publishing, JobStatus::PublishFailed => 'approved',
            JobStatus::Rejected => 'rejected',
            JobStatus::Published => 'published',
            JobStatus::PendingAssignment, JobStatus::Assigned => 'not_captured',
            default => 'in_review',
        };
    }

    private function chunkLimit(): int
    {
        return max(1, (int) config('jobcapture.media.max_chunk_mb', 8)) * 1024 * 1024;
    }

    private function job(TechDevice $device, string $id): Job
    {
        $job = Job::query()->where('tech_id', $device->id)->find($id);
        abort_if($job === null, 404, 'Job not found.');

        return $job;
    }

    private function upload(TechDevice $device, string $id): CaptureUpload
    {
        $upload = CaptureUpload::query()->find($id);
        abort_if($upload === null || $upload->tech_device_id !== $device->id, 404, 'Upload not found.');

        return $upload;
    }

    private function device(Request $request): TechDevice
    {
        $device = $request->attributes->get('tech_device');
        abort_unless($device instanceof TechDevice, 401);

        return $device;
    }
}
