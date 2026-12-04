<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Every existing job photo, across all tenants, gets its `media` row. From here on the Job model keeps the two
 * in step after each save. A deleted job's photos come across soft-deleted with the job's delete time, so the
 * 30-day purge treats them like any other deleted media. Safe to re-run: a photo that already has a row is
 * skipped.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('job_captures')->whereNotNull('photos')->orderBy('id')
            ->select(['id', 'site_id', 'photos', 'deleted_at'])
            ->chunk(200, function ($jobs): void {
                $now = now();
                $insert = [];
                foreach ($jobs as $job) {
                    $photos = json_decode((string) $job->photos, true);
                    if (! is_array($photos)) {
                        continue;
                    }
                    $have = DB::table('media')->where('job_capture_id', $job->id)->pluck('r2_key')->all();
                    foreach (array_values($photos) as $i => $photo) {
                        $key = is_array($photo) ? (string) ($photo['r2_key'] ?? '') : '';
                        if ($key === '' || in_array($key, $have, true)) {
                            continue;
                        }
                        $have[] = $key;
                        $insert[] = [
                            'id' => (string) Str::ulid(),
                            'site_id' => $job->site_id,
                            'job_capture_id' => $job->id,
                            'kind' => 'photo',
                            'tag' => null,
                            'r2_key' => $key,
                            'mime' => 'image/jpeg',
                            'sha256' => isset($photo['hash']) ? (string) $photo['hash'] : null,
                            'alt_text' => isset($photo['alt']) ? (string) $photo['alt'] : null,
                            'sort' => $i,
                            'created_at' => $now,
                            'updated_at' => $now,
                            'deleted_at' => $job->deleted_at,
                        ];
                    }
                }
                foreach (array_chunk($insert, 500) as $rows) {
                    DB::table('media')->insert($rows);
                }
            });
    }

    public function down(): void
    {
        // The rows mirror `photos`, which is untouched; nothing to undo.
    }
};
