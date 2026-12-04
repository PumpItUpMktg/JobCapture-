<?php

namespace App\Models;

use App\Enums\MediaKind;
use App\Enums\MediaTag;
use App\Models\Concerns\BelongsToSite;
use Database\Factories\MediaFactory;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * One photo, video or poster frame of a job. The original lives in R2 under the client's folder; a video also
 * lives on the client's own YouTube channel. A soft-deleted row keeps its file for 30 days, then the purge
 * removes both.
 *
 * @property string $id
 * @property string $site_id
 * @property string $job_capture_id
 * @property MediaKind $kind
 * @property MediaTag|null $tag
 * @property string|null $r2_key
 * @property string|null $mime
 * @property int|null $bytes
 * @property int|null $width
 * @property int|null $height
 * @property int|null $duration_seconds
 * @property string|null $sha256
 * @property string|null $alt_text
 * @property string|null $youtube_id
 * @property int $sort
 */
class Media extends Model
{
    /** @use HasFactory<MediaFactory> */
    use BelongsToSite, HasFactory, HasUlids, SoftDeletes;

    protected $table = 'media';

    protected $guarded = [];

    /** @return BelongsTo<Job, $this> */
    public function job(): BelongsTo
    {
        return $this->belongsTo(Job::class, 'job_capture_id');
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'kind' => MediaKind::class,
            'tag' => MediaTag::class,
            'bytes' => 'integer',
            'width' => 'integer',
            'height' => 'integer',
            'duration_seconds' => 'integer',
            'sort' => 'integer',
        ];
    }
}
