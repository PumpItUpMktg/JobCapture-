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
        Schema::create('coverage_areas', function (Blueprint $table): void {
            $table->ulid('id')->primary();
            $table->foreignUlid('site_id')->constrained()->cascadeOnDelete();
            $table->string('geo_id');
            $table->string('name');
            $table->string('type')->default('place');
            $table->string('state', 2)->nullable();
            $table->decimal('lat', 10, 7)->nullable();
            $table->decimal('lng', 10, 7)->nullable();
            $table->decimal('distance_miles', 6, 2)->nullable();
            $table->json('source_location_ids')->nullable();
            $table->timestamps();
            $table->unique(['site_id', 'geo_id']);
            $table->string('source')->default('radius');
            $table->unsignedInteger('population')->nullable();
            $table->string('size_tier')->nullable();
            $table->boolean('page_selected')->default(false);
            $table->string('band', 16)->nullable();
            $table->json('local_sources')->nullable();
            $table->timestamp('local_sources_resolved_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('coverage_areas');
    }
};
