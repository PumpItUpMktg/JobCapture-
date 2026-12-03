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
        Schema::create('services', function (Blueprint $table): void {
            $table->ulid('id')->primary();
            $table->foreignUlid('site_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->text('description')->nullable();
            $table->text('scope')->nullable();
            $table->string('silo_role')->default('supporting');
            $table->string('gbp_service_type_id')->nullable();
            $table->string('pricing_posture')->nullable();
            $table->boolean('is_most_profitable')->default(false);
            $table->boolean('is_growth_priority')->default(false);
            $table->string('primary_cta_intent')->nullable();
            $table->string('geo_applicability')->default('all');
            $table->json('peak_months')->nullable();
            $table->timestamps();
            $table->string('short_description')->nullable();
            $table->json('symptoms')->nullable();
            $table->json('scope_items')->nullable();
            $table->json('process_steps')->nullable();
            $table->json('cost_factors')->nullable();
            $table->json('price_range')->nullable();
            $table->json('comparison')->nullable();
            $table->boolean('warranty_applicable')->default(false);
            $table->foreignUlid('structure_home_cluster_id')->nullable();
            $table->boolean('structure_home_flagged')->default(false);
            $table->boolean('force_page')->default(false);
            $table->string('forced_silo')->nullable();
            $table->char('parent_service_id', 26)->nullable()->index();
            $table->string('page_treatment')->default('section');
            $table->integer('group_order')->nullable();
            $table->boolean('referral_mode')->default(false);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('services');
    }
};
