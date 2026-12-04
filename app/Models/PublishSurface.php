<?php

namespace App\Models;

use App\Enums\PublishSurfaceKind;
use App\Enums\PublishSurfaceStatus;
use App\Models\Concerns\BelongsToSite;
use Database\Factories\PublishSurfaceFactory;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Where one job stands on one publish surface (WordPress, YouTube, social, review request). Each surface has
 * its own status, attempt count, last error and external id, so one failing never blocks or hides another.
 *
 * @property string $id
 * @property string $site_id
 * @property string $job_capture_id
 * @property PublishSurfaceKind $surface
 * @property PublishSurfaceStatus $status
 * @property int $attempts
 * @property string|null $last_error
 * @property string|null $external_id
 * @property Carbon|null $last_attempted_at
 * @property Carbon|null $done_at
 */
class PublishSurface extends Model
{
    /** @use HasFactory<PublishSurfaceFactory> */
    use BelongsToSite, HasFactory, HasUlids;

    protected $guarded = [];

    /** @return BelongsTo<Job, $this> */
    public function job(): BelongsTo
    {
        return $this->belongsTo(Job::class, 'job_capture_id');
    }

    /** Record one attempt's outcome: done with its external id, or failed with the error. */
    public function recordAttempt(bool $succeeded, ?string $externalId = null, ?string $error = null): void
    {
        $this->forceFill([
            'attempts' => $this->attempts + 1,
            'last_attempted_at' => now(),
            'status' => $succeeded ? PublishSurfaceStatus::Done : PublishSurfaceStatus::Failed,
            'external_id' => $succeeded ? ($externalId ?? $this->external_id) : $this->external_id,
            'last_error' => $succeeded ? null : $error,
            'done_at' => $succeeded ? now() : $this->done_at,
        ])->save();
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'surface' => PublishSurfaceKind::class,
            'status' => PublishSurfaceStatus::class,
            'attempts' => 'integer',
            'last_attempted_at' => 'datetime',
            'done_at' => 'datetime',
        ];
    }
}
