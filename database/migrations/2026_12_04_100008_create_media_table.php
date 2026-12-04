<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * One row per photo, video or poster frame of a job. Originals live in R2 under the client's folder (`r2_key`);
 * the video also lives on the client's YouTube (`youtube_id`). Soft-deleted rows keep their file for 30 days.
 * The photo pipeline moves onto this table in the media package PR; until then jobs keep their `photos` list.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('media', function (Blueprint $table): void {
            $table->ulid('id')->primary();
            $table->foreignUlid('site_id')->constrained()->cascadeOnDelete();
            $table->foreignUlid('job_capture_id')->constrained('job_captures')->cascadeOnDelete();
            $table->string('kind');
            $table->string('tag')->nullable();
            $table->string('r2_key')->nullable();
            $table->string('mime')->nullable();
            $table->unsignedBigInteger('bytes')->nullable();
            $table->unsignedInteger('width')->nullable();
            $table->unsignedInteger('height')->nullable();
            $table->unsignedInteger('duration_seconds')->nullable();
            $table->string('sha256', 64)->nullable();
            $table->text('alt_text')->nullable();
            $table->string('youtube_id')->nullable();
            $table->unsignedSmallInteger('sort')->default(0);
            $table->timestamps();
            $table->softDeletes();
            $table->index(['job_capture_id', 'kind']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('media');
    }
};
