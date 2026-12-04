<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * One R2 folder per client company, with an optional dedicated bucket per client:
 *
 * - `accounts.media_bucket` / `media_public_url`: when set, the client's files live in that bucket (same keys,
 *   same R2 credentials) and are served from that address. Empty = the main bucket.
 * - `media_moves`: every object moved (into the client folder, or into a dedicated bucket) with where it came
 *   from. The old copy is kept so links already published keep working until the posts are re-pushed; the
 *   cleanup command deletes old copies once that is done.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('accounts', function (Blueprint $table): void {
            $table->string('media_bucket')->nullable();
            $table->string('media_public_url')->nullable();
        });

        Schema::create('media_moves', function (Blueprint $table): void {
            $table->ulid('id')->primary();
            $table->foreignUlid('account_id')->nullable()->constrained()->nullOnDelete();
            $table->string('from_bucket')->nullable();
            $table->string('from_key');
            $table->string('to_bucket')->nullable();
            $table->string('to_key');
            $table->timestamp('old_deleted_at')->nullable();
            $table->timestamps();
            $table->index(['old_deleted_at', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('media_moves');
        Schema::table('accounts', fn (Blueprint $table) => $table->dropColumn(['media_bucket', 'media_public_url']));
    }
};
