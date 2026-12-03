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
        Schema::create('job_cities', function (Blueprint $table): void {
            $table->ulid('id')->primary();
            $table->string('place_geoid')->unique();
            $table->foreignUlid('job_county_id')->nullable()->constrained()->nullOnDelete();
            $table->string('name');
            $table->string('state', 2)->nullable();
            $table->string('type')->default('place');
            $table->decimal('lat', 10, 7)->nullable();
            $table->decimal('lng', 10, 7)->nullable();
            $table->unsignedInteger('population')->nullable();
            $table->string('size_tier')->nullable();
            $table->string('slug')->unique();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('job_cities');
    }
};
