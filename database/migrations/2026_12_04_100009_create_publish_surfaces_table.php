<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Each job publishes to four surfaces tracked separately: wordpress (required), youtube, social and
 * review_request. One row per job and surface with its own status, attempts, last error and external id.
 * Every job already live on WordPress, across all tenants, gets a `done` wordpress row here.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('publish_surfaces', function (Blueprint $table): void {
            $table->ulid('id')->primary();
            $table->foreignUlid('site_id')->constrained()->cascadeOnDelete();
            $table->foreignUlid('job_capture_id')->constrained('job_captures')->cascadeOnDelete();
            $table->string('surface');
            $table->string('status')->default('pending');
            $table->unsignedSmallInteger('attempts')->default(0);
            $table->text('last_error')->nullable();
            $table->string('external_id')->nullable();
            $table->timestamp('last_attempted_at')->nullable();
            $table->timestamp('done_at')->nullable();
            $table->timestamps();
            $table->unique(['job_capture_id', 'surface']);
            $table->index(['site_id', 'status']);
        });

        $now = now();
        DB::table('job_captures')
            ->whereNotNull('wp_post_id')
            ->orderBy('id')
            ->select(['id', 'site_id', 'wp_post_id', 'updated_at'])
            ->chunk(500, function ($jobs) use ($now): void {
                DB::table('publish_surfaces')->insert($jobs->map(fn (object $job): array => [
                    'id' => (string) Str::ulid(),
                    'site_id' => $job->site_id,
                    'job_capture_id' => $job->id,
                    'surface' => 'wordpress',
                    'status' => 'done',
                    'attempts' => 1,
                    'external_id' => (string) $job->wp_post_id,
                    'done_at' => $job->updated_at ?? $now,
                    'created_at' => $now,
                    'updated_at' => $now,
                ])->all());
            });
    }

    public function down(): void
    {
        Schema::dropIfExists('publish_surfaces');
    }
};
