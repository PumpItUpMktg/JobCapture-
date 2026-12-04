<?php

namespace App\Models;

use App\Enums\MediaKind;
use App\Enums\MediaTag;
use App\Enums\UploadStatus;
use App\Models\Concerns\BelongsToSite;
use App\Publishing\TenantStorage;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * One resumable upload of a photo or video from the phone into a job. Chunks arrive at byte offsets and are
 * kept under the client's folder (`clients/{account}/sites/{site}/uploads/{upload}/`) in R2 until the file is whole; then it is assembled, checked and
 * stored as {@see Media}.
 *
 * @property string $id
 * @property string $site_id
 * @property string $job_capture_id
 * @property string|null $tech_device_id
 * @property string $upload_key
 * @property MediaKind $kind
 * @property MediaTag|null $tag
 * @property string|null $filename
 * @property string|null $mime
 * @property int $size
 * @property string|null $sha256
 * @property int $received
 * @property list<array{offset: int, length: int, key: string}>|null $parts
 * @property UploadStatus $status
 * @property string|null $media_id
 * @property string|null $error
 * @property Carbon|null $completed_at
 */
class CaptureUpload extends Model
{
    use BelongsToSite, HasUlids;

    protected $guarded = [];

    /** @return BelongsTo<Job, $this> */
    public function job(): BelongsTo
    {
        return $this->belongsTo(Job::class, 'job_capture_id');
    }

    /** @return BelongsTo<Media, $this> */
    public function media(): BelongsTo
    {
        return $this->belongsTo(Media::class);
    }

    /** The R2 folder holding this upload's chunks until it is assembled. */
    public function partsPrefix(): string
    {
        return app(TenantStorage::class)->prefixForSiteId($this->site_id).'/uploads/'.$this->id;
    }

    /** @return array<string, mixed> what the phone sees */
    public function present(): array
    {
        return [
            'id' => $this->id,
            'upload_key' => $this->upload_key,
            'kind' => $this->kind->value,
            'tag' => $this->tag?->value,
            'size' => $this->size,
            'offset' => $this->received,
            'status' => $this->status->value,
            'media_id' => $this->media_id,
            'error' => $this->error,
        ];
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'kind' => MediaKind::class,
            'tag' => MediaTag::class,
            'status' => UploadStatus::class,
            'size' => 'integer',
            'received' => 'integer',
            'parts' => 'array',
            'completed_at' => 'datetime',
        ];
    }
}
