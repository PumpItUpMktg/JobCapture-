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
        Schema::create('connections', function (Blueprint $table): void {
            $table->ulid('id')->primary();
            $table->foreignUlid('site_id')->constrained()->cascadeOnDelete();
            $table->string('provider');
            $table->text('credentials')->nullable();
            $table->json('scopes')->nullable();
            $table->string('status')->default('active');
            $table->timestamp('last_rotated_at')->nullable();
            $table->timestamps();
            $table->unique(['site_id', 'provider']);
            $table->boolean('compromised')->default(true);
            $table->string('compromised_reason')->nullable();
            $table->timestamp('exposed_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('connections');
    }
};
