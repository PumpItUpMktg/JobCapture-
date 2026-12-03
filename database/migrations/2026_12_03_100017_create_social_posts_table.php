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
        Schema::create('social_posts', function (Blueprint $table): void {
            $table->ulid('id')->primary();
            $table->foreignUlid('site_id')->constrained()->cascadeOnDelete();
            $table->foreignUlid('social_channel_id')->constrained('social_channels')->cascadeOnDelete();
            $table->string('subject_type', 20);
            $table->ulid('subject_id');
            $table->string('network', 20);
            $table->string('trigger', 30);
            $table->string('status', 20)->default('queued');
            $table->text('copy');
            $table->json('hashtags')->nullable();
            $table->string('image_url', 2048)->nullable();
            $table->string('link', 2048)->nullable();
            $table->string('cta', 30)->nullable();
            $table->timestamp('scheduled_for')->nullable();
            $table->string('provider_post_id')->nullable();
            $table->string('permalink', 2048)->nullable();
            $table->text('error')->nullable();
            $table->json('snapshot')->nullable();
            $table->timestamp('sent_at')->nullable();
            $table->timestamps();
            $table->index(['site_id', 'status', 'created_at']);
            $table->index(['subject_type', 'subject_id']);
            $table->index(['social_channel_id', 'status', 'scheduled_for']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('social_posts');
    }
};
