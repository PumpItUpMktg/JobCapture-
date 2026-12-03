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
        Schema::create('accounts', function (Blueprint $table): void {
            $table->ulid('id')->primary();
            $table->string('name');
            $table->string('type')->default('direct');
            $table->string('billing_reference')->nullable();
            $table->string('billing_email')->nullable();
            $table->timestamps();
            $table->string('brand_name')->nullable();
            $table->string('logo_url')->nullable();
            $table->string('primary_color')->nullable();
            $table->string('accent_color')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('accounts');
    }
};
