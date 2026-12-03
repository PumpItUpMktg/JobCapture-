<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * JobCapture schema, consolidated (Dec 2026): one create per table, in dependency order. Columns were carried
 * over from the Launchpad migrations this app was extracted from; nothing here has shipped to a tenant yet.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('job_capture_job_type', function (Blueprint $table): void {
            $table->ulid('id')->primary();
            $table->foreignUlid('job_capture_id')->constrained()->cascadeOnDelete();
            $table->ulid('job_type_id')->nullable()->index();
            $table->string('label');
            $table->string('slug');
            $table->timestamps();
            $table->unique(['job_capture_id', 'slug']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('job_capture_job_type');
    }
};
