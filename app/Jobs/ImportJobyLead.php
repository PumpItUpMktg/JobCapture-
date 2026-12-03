<?php

namespace App\Jobs;

use App\JobCapture\Joby\JobyLeadImporter;
use App\Models\JobyEvent;
use App\Models\Scopes\SiteScope;
use App\Models\Site;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

/** Import one completed Joby lead on the worker (photo downloads + geocoding never run inside the webhook request). */
final class ImportJobyLead implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $tries = 2;

    public int $uniqueFor = 600;

    public function __construct(public readonly string $siteId, public readonly string $leadId, public readonly ?string $eventId = null, public readonly bool $force = false) {}

    public function uniqueId(): string
    {
        return $this->siteId.':'.$this->leadId;
    }

    public function handle(JobyLeadImporter $importer): void
    {
        $site = Site::withoutGlobalScopes()->find($this->siteId);
        if ($site === null) {
            return;
        }
        try {
            $result = $importer->import($site, $this->leadId, $this->force);
        } catch (Throwable $e) {
            $this->stamp(['outcome' => 'failed', 'note' => mb_substr($e->getMessage(), 0, 500)]);
            throw $e;
        }
        $this->stamp(['outcome' => $result['outcome'], 'note' => mb_substr($result['note'], 0, 500), 'job_id' => $result['job']?->id]);
    }

    /** @param  array<string, mixed>  $attributes */
    private function stamp(array $attributes): void
    {
        if ($this->eventId === null) {
            return;
        }
        JobyEvent::withoutGlobalScope(SiteScope::class)->whereKey($this->eventId)->update($attributes + ['processed_at' => now()]);
    }
}
