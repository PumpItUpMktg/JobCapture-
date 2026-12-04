<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The phone sync API (Section 1 PR 6):
 *
 * - `job_captures.client_ref`: the phone's idempotency key for a capture, unique per tenant, so a re-sent job
 *   returns the job already made instead of a duplicate.
 * - `capture_uploads`: one resumable upload of a photo or video into a job. The phone sends the file in chunks
 *   at byte offsets; each chunk is kept in R2 under the tenant's folder until the last one arrives, then the file
 *   is assembled, checked against its size and SHA-256, cleaned and stored as media. Unique per job on the
 *   phone's `upload_key`, so re-registering the same file returns the same upload.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('job_captures', function (Blueprint $table): void {
            $table->string('client_ref', 100)->nullable();
            $table->unique(['site_id', 'client_ref']);
        });

        Schema::create('capture_uploads', function (Blueprint $table): void {
            $table->ulid('id')->primary();
            $table->foreignUlid('site_id')->constrained()->cascadeOnDelete();
            $table->foreignUlid('job_capture_id')->constrained('job_captures')->cascadeOnDelete();
            $table->ulid('tech_device_id')->nullable()->index();
            $table->string('upload_key', 100);
            $table->string('kind');
            $table->string('tag')->nullable();
            $table->string('filename')->nullable();
            $table->string('mime')->nullable();
            $table->unsignedBigInteger('size');
            $table->string('sha256', 64)->nullable();
            $table->unsignedBigInteger('received')->default(0);
            $table->json('parts')->nullable();
            $table->string('status')->default('receiving');
            $table->foreignUlid('media_id')->nullable()->constrained('media')->nullOnDelete();
            $table->text('error')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();
            $table->unique(['job_capture_id', 'upload_key']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('capture_uploads');
        Schema::table('job_captures', function (Blueprint $table): void {
            $table->dropUnique(['site_id', 'client_ref']);
            $table->dropColumn('client_ref');
        });
    }
};
