<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Which Pump It Up products each client company holds (Job Capture, Launchpad). One row per account and
 * product. Every account that exists today is a Job Capture client, so each one gets an active Job Capture
 * entitlement here — applied to all tenants at once.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('entitlements', function (Blueprint $table): void {
            $table->ulid('id')->primary();
            $table->foreignUlid('account_id')->constrained()->cascadeOnDelete();
            $table->string('product');
            $table->string('status')->default('active');
            $table->timestamp('starts_at')->nullable();
            $table->timestamp('ends_at')->nullable();
            $table->timestamps();
            $table->unique(['account_id', 'product']);
        });

        $now = now();
        DB::table('accounts')->orderBy('id')->pluck('id')->chunk(500)->each(function ($ids) use ($now): void {
            DB::table('entitlements')->insert($ids->map(fn (string $id): array => [
                'id' => (string) Str::ulid(),
                'account_id' => $id,
                'product' => 'job_capture',
                'status' => 'active',
                'starts_at' => $now,
                'created_at' => $now,
                'updated_at' => $now,
            ])->all());
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('entitlements');
    }
};
