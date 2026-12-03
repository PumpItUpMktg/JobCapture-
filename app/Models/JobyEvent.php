<?php

namespace App\Models;

use App\Models\Concerns\BelongsToSite;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * One Joby webhook delivery, as received: the record of what Joby told us and what we did with it. Keyed on
 * Joby's delivery / event id when it sends one so a retried delivery is answered without a second import.
 *
 * @property string $id
 * @property string $site_id
 * @property string|null $event_id
 * @property string $event
 * @property string|null $lead_id
 * @property string|null $lead_status
 * @property array<string, mixed> $payload
 * @property string $outcome  imported | skipped | queued | ignored | duplicate | failed
 * @property string|null $note
 * @property string|null $job_id
 * @property Carbon $received_at
 * @property Carbon|null $processed_at
 */
class JobyEvent extends Model
{
    use BelongsToSite, HasUlids;

    protected $guarded = [];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['payload' => 'array', 'received_at' => 'datetime', 'processed_at' => 'datetime'];
    }
}
