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
        Schema::create('social_channels', function (Blueprint $table): void {
            $table->ulid('id')->primary();
            $table->foreignUlid('site_id')->constrained()->cascadeOnDelete();
            $table->foreignUlid('location_id')->nullable()->constrained()->nullOnDelete();
            $table->string('network', 20);
            $table->string('provider', 30)->default('someposter');
            $table->string('provider_channel_id');
            $table->string('label')->nullable();
            $table->boolean('enabled')->default(true);
            $table->unsignedSmallInteger('max_per_day')->nullable();
            $table->timestamps();
            $table->unique(['site_id', 'network', 'provider_channel_id']);
            $table->index(['site_id', 'network', 'enabled']);
            $table->string('provider_name')->nullable();
            $table->string('provider_address')->nullable();
            $table->string('provider_place_id')->nullable();
            $table->timestamp('synced_at')->nullable();
            $table->boolean('location_locked')->default(false);
            $table->string('provider_account', 120)->nullable();
            $table->timestamp('ignored_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('social_channels');
    }
};
