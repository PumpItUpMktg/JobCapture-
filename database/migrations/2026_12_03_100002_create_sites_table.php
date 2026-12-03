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
        Schema::create('sites', function (Blueprint $table): void {
            $table->ulid('id')->primary();
            $table->foreignUlid('account_id')->constrained()->cascadeOnDelete();
            $table->string('brand_name');
            $table->string('legal_name')->nullable();
            $table->string('dba')->nullable();
            $table->string('tagline')->nullable();
            $table->string('domain_url')->nullable();
            $table->json('slug_conventions')->nullable();
            $table->string('status')->default('active');
            $table->timestamps();
            $table->json('coverage_thresholds')->nullable();
            $table->string('license_number')->nullable();
            $table->boolean('insured')->nullable();
            $table->unsignedSmallInteger('years_in_business')->nullable();
            $table->text('warranty_program')->nullable();
            $table->text('guarantees')->nullable();
            $table->string('corporate_street')->nullable();
            $table->string('corporate_city')->nullable();
            $table->string('corporate_state')->nullable();
            $table->string('corporate_postal_code')->nullable();
            $table->string('product')->default('jobcapture');
            $table->string('social_profile')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sites');
    }
};
