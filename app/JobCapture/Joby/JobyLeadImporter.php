<?php

namespace App\JobCapture\Joby;

use App\Enums\JobSource;
use App\Integrations\Joby\JobyClientFactory;
use App\JobCapture\Capture\CouldNotPlaceJobException;
use App\JobCapture\Capture\ManualJobData;
use App\JobCapture\Capture\ManualJobIntake;
use App\Models\Job;
use App\Models\Site;
use Illuminate\Support\Carbon;

/**
 * Turns a completed Joby lead into a captured Job through the SAME pipeline a manual backfill uses
 * ({@see ManualJobIntake}: geocode the address, store the photos, snapshot the job type, then geography +
 * enhancement off the request). What Joby contributes: the client's name, the service address, the job
 * type name, the tech's notes (lead notes + comments, newest last), the completion date (the status change),
 * and up to `max_photos` image files pulled through their ten-minute download links. Idempotent on the lead
 * id (`import_key` = joby:<id>): a retried webhook or a backfill never creates a second job.
 */
final class JobyLeadImporter
{
    public const KEY_PREFIX = 'joby:';

    public function __construct(
        private readonly JobyClientFactory $factory,
        private readonly ManualJobIntake $intake,
    ) {}

    /**
     * @return array{outcome: 'imported'|'duplicate'|'skipped'|'failed', job: ?Job, note: string}
     */
    public function import(Site $site, string $leadId, bool $force = false): array
    {
        $settings = JobySettings::forSite($site);
        if ($settings === null) {
            return ['outcome' => 'failed', 'job' => null, 'note' => 'no Joby connection for this client'];
        }
        $key = self::KEY_PREFIX.$leadId;
        $existing = Job::withoutGlobalScopes()->where('site_id', $site->id)->where('import_key', $key)->first();
        if ($existing !== null) {
            return ['outcome' => 'duplicate', 'job' => $existing, 'note' => 'already imported'];
        }

        $client = $this->factory->usingKey($settings->apiKey);
        $lead = $client->lead($leadId);
        if ($lead === []) {
            return ['outcome' => 'failed', 'job' => null, 'note' => 'lead not found in Joby'];
        }
        $status = isset($lead['status']) ? (string) $lead['status'] : null;
        if (! $force && ! $settings->isCompleted($status)) {
            return ['outcome' => 'skipped', 'job' => null, 'note' => 'lead status "'.($status ?? '—').'" is not the completed status ("'.($settings->completedStatus ?? 'not set').'")'];
        }

        $address = $this->address($lead);
        if ($address === '') {
            return ['outcome' => 'failed', 'job' => null, 'note' => 'lead has no service address'];
        }

        $jobTypeRaw = isset($lead['job_type']) ? trim((string) $lead['job_type']) : '';
        $mapped = $jobTypeRaw !== '' ? ($settings->jobTypeMap[mb_strtolower($jobTypeRaw)] ?? null) : null;
        $jobTypes = $jobTypeRaw !== '' ? [['label' => $jobTypeRaw, 'job_type_id' => $mapped]] : [];

        $data = new ManualJobData(
            clientName: $this->clientName($lead, $client),
            address: $address,
            performedAt: $this->performedAt($lead),
            rawDescription: $this->notes($lead, $client->leadComments($leadId)),
            jobTypes: $jobTypes,
            photos: $this->photos($client, $leadId),
            importKey: $key,
            source: JobSource::Joby,
            jobyJobId: $leadId,
            jobyJobTypeRaw: $jobTypeRaw !== '' ? $jobTypeRaw : null,
        );

        try {
            $job = $this->intake->intake($site, $data);
        } catch (CouldNotPlaceJobException $e) {
            return ['outcome' => 'failed', 'job' => null, 'note' => 'address could not be geocoded: '.$address];
        }

        return ['outcome' => 'imported', 'job' => $job, 'note' => 'imported as '.$job->id];
    }

    /** @param  array<string, mixed>  $lead */
    private function address(array $lead): string
    {
        $line = trim(implode(' ', array_filter([trim((string) ($lead['address'] ?? '')), trim((string) ($lead['unit'] ?? ''))])));
        $town = trim(implode(', ', array_filter([trim((string) ($lead['city'] ?? '')), trim(implode(' ', array_filter([trim((string) ($lead['state'] ?? '')), trim((string) ($lead['postal_code'] ?? ''))])))])));

        return trim(implode(', ', array_filter([$line, $town])));
    }

    /** @param  array<string, mixed>  $lead */
    private function clientName(array $lead, \App\Integrations\Joby\JobyClient $client): string
    {
        $name = trim(trim((string) ($lead['first_name'] ?? '')).' '.trim((string) ($lead['last_name'] ?? '')));
        if ($name === '' && isset($lead['client_id']) && (string) $lead['client_id'] !== '') {
            $c = $client->client((string) $lead['client_id']) ?? [];
            $name = trim(trim((string) ($c['first_name'] ?? '')).' '.trim((string) ($c['last_name'] ?? '')));
            if ($name === '') {
                $name = trim((string) ($c['company_name'] ?? ''));
            }
        }
        if ($name === '') {
            $name = trim((string) ($lead['company'] ?? ''));
        }

        return $name;
    }

    /** @param  array<string, mixed>  $lead */
    private function performedAt(array $lead): ?string
    {
        foreach (['status_changed_at', 'lead_end_datetime', 'lead_datetime', 'updated_at'] as $key) {
            $raw = isset($lead[$key]) ? trim((string) $lead[$key]) : '';
            if ($raw !== '') {
                try {
                    return Carbon::parse($raw)->toDateString();
                } catch (\Throwable) {
                    continue;
                }
            }
        }

        return null;
    }

    /**
     * The tech's words: the lead notes, then the comments oldest → newest, skipping System entries. Internal
     * notes stay internal.
     *
     * @param  array<string, mixed>  $lead
     * @param  list<array<string, mixed>>  $comments
     */
    private function notes(array $lead, array $comments): ?string
    {
        $parts = [];
        $notes = trim((string) ($lead['lead_notes'] ?? ''));
        if ($notes !== '') {
            $parts[] = $notes;
        }
        foreach (array_reverse($comments) as $comment) {
            $author = mb_strtolower(trim((string) ($comment['author'] ?? $comment['author_name'] ?? '')));
            if ($author === 'system') {
                continue;
            }
            $text = trim((string) ($comment['comment'] ?? $comment['text'] ?? $comment['body'] ?? ''));
            if ($text !== '') {
                $parts[] = $text;
            }
        }
        $joined = trim(implode("\n\n", $parts));

        return $joined !== '' ? $joined : null;
    }

    /**
     * Up to `max_photos` image files, newest first, pulled through their short-lived links. A file whose link
     * fails is skipped; PDFs and other documents are never photos.
     *
     * @return list<array{bytes: string, filename?: string}>
     */
    private function photos(\App\Integrations\Joby\JobyClient $client, string $leadId): array
    {
        $max = max(0, (int) config('jobcapture.joby.max_photos', 3));
        $out = [];
        foreach ($client->leadFiles($leadId) as $file) {
            if (count($out) >= $max) {
                break;
            }
            $url = trim((string) ($file['download_url'] ?? $file['url'] ?? $file['link'] ?? ''));
            $name = trim((string) ($file['file_name'] ?? $file['name'] ?? $file['title'] ?? ''));
            $mime = mb_strtolower(trim((string) ($file['content_type'] ?? $file['mime_type'] ?? $file['mime'] ?? '')));
            $isImage = str_starts_with($mime, 'image/')
                || ($mime === '' && preg_match('/\.(jpe?g|png|gif|webp|heic)$/i', $name) === 1);
            if ($url === '' || ! $isImage) {
                continue;
            }
            $bytes = $client->download($url);
            if ($bytes === null || $bytes === '') {
                continue;
            }
            $out[] = ['bytes' => $bytes, 'filename' => $name !== '' ? $name : 'joby-'.(count($out) + 1).'.jpg'];
        }

        return $out;
    }
}
