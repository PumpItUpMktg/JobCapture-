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
        Schema::create('library_photos', function (Blueprint $table): void {
            $table->ulid('id')->primary();
            $table->foreignUlid('account_id')->constrained()->cascadeOnDelete();
            $table->ulid('created_by_user_id')->nullable();
            $table->string('r2_key');
            $table->string('hash');
            $table->string('original_filename')->nullable();
            $table->string('content_type')->nullable();
            $table->unsignedInteger('width')->nullable();
            $table->unsignedInteger('height')->nullable();
            $table->unsignedInteger('byte_size')->nullable();
            $table->jsonb('tags')->nullable();
            $table->string('label')->nullable();
            $table->timestamps();
            $table->softDeletes();
            $table->index(['account_id', 'hash']);
            $table->index(['account_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('library_photos');
    }
};
