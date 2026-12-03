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
        Schema::create('locations', function (Blueprint $table): void {
            $table->ulid('id')->primary();
            $table->foreignUlid('site_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->string('address')->nullable();
            $table->string('phone')->nullable();
            $table->string('email')->nullable();
            $table->json('hours')->nullable();
            $table->boolean('is_storefront')->default(false);
            $table->string('booking_url')->nullable();
            $table->timestamps();
            $table->string('place_id')->nullable()->index();
            $table->string('gbp_url')->nullable();
            $table->decimal('lat', 10, 7)->nullable();
            $table->decimal('lng', 10, 7)->nullable();
            $table->jsonb('address_components')->nullable();
            $table->unsignedSmallInteger('coverage_radius')->nullable();
            $table->boolean('geocode_failed')->default(false);
            $table->string('home_county_geoid')->nullable();
            $table->json('county_geoids')->nullable();
            $table->decimal('latitude', 10, 7)->nullable();
            $table->decimal('longitude', 10, 7)->nullable();
            $table->timestamp('geocoded_at')->nullable();
            $table->json('served_towns')->nullable();
            $table->text('market_notes')->nullable();
            $table->json('grounding_cache')->nullable();
            $table->string('primary_category')->nullable();
            $table->json('coverage_suggestions')->nullable();
            $table->ulid('merged_into_id')->nullable()->index();
            $table->decimal('grid_spacing_miles', 4, 2)->nullable();
            $table->string('website')->nullable();
            $table->boolean('publish_held')->default(false);
            $table->string('home_geo_id', 12)->nullable()->index();
            $table->string('coverage_mode', 12)->default('county');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('locations');
    }
};
