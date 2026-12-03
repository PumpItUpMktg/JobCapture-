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
        Schema::create('job_types', function (Blueprint $table): void {
            $table->ulid('id')->primary();
            $table->foreignUlid('site_id')->constrained()->cascadeOnDelete();
            $table->string('label');
            $table->string('slug');
            $table->ulid('silo_id')->nullable()->index();
            $table->string('source')->default('native');
            $table->timestamps();
            $table->unique(['site_id', 'slug']);
            $table->ulid('service_id')->nullable()->index();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('job_types');
    }
};
