<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Joby webhook deliveries as received — the audit trail of the intake, and the idempotency key for retries. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('joby_events', function (Blueprint $table): void {
            $table->ulid('id')->primary();
            $table->foreignUlid('site_id')->constrained()->cascadeOnDelete();
            $table->string('event_id')->nullable();
            $table->string('event', 64);
            $table->string('lead_id')->nullable()->index();
            $table->string('lead_status')->nullable();
            $table->json('payload');
            $table->string('outcome', 24)->default('ignored');
            $table->string('note', 500)->nullable();
            $table->foreignUlid('job_id')->nullable()->constrained('job_captures')->nullOnDelete();
            $table->timestamp('received_at');
            $table->timestamp('processed_at')->nullable();
            $table->timestamps();
            $table->unique(['site_id', 'event_id']);
            $table->index(['site_id', 'received_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('joby_events');
    }
};
