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
        Schema::create('job_captures', function (Blueprint $table): void {
            $table->ulid('id')->primary();
            $table->foreignUlid('site_id')->constrained()->cascadeOnDelete();
            $table->string('source')->default('manual');
            $table->string('status')->default('captured');
            $table->ulid('tech_id')->nullable()->index();
            $table->string('client_name_full')->nullable();
            $table->string('client_name_display')->nullable();
            $table->string('address_true')->nullable();
            $table->decimal('lat_true', 10, 7)->nullable();
            $table->decimal('lng_true', 10, 7)->nullable();
            $table->decimal('lat_jittered', 10, 7)->nullable();
            $table->decimal('lng_jittered', 10, 7)->nullable();
            $table->foreignUlid('job_city_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignUlid('job_county_id')->nullable()->constrained()->nullOnDelete();
            $table->json('photos')->nullable();
            $table->unsignedTinyInteger('primary_photo_index')->default(0);
            $table->text('raw_description')->nullable();
            $table->text('source_description')->nullable();
            $table->text('enhanced_description')->nullable();
            $table->string('post_title')->nullable();
            $table->string('meta_description', 320)->nullable();
            $table->string('joby_job_id')->nullable()->index();
            $table->string('joby_job_type_raw')->nullable();
            $table->unsignedBigInteger('wp_post_id')->nullable();
            $table->string('last_publish_error')->nullable();
            $table->softDeletes();
            $table->timestamps();
            $table->index(['site_id', 'status']);
            $table->text('reject_reason')->nullable();
            $table->date('performed_at')->nullable();
            $table->boolean('facts_only')->default(false);
            $table->string('write_up_angle', 40)->nullable();
            $table->ulid('similar_to_job_id')->nullable();
            $table->string('import_key')->nullable();
            $table->index(['site_id', 'import_key']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('job_captures');
    }
};
