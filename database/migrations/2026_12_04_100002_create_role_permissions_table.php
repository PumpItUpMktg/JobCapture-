<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A company Owner's overrides of what Managers and Techs may do. Only differences from the role defaults
 * (pumpitup/core-tenancy ClientRole::defaults) are stored, so an empty table means every company runs on
 * the defaults.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('role_permissions', function (Blueprint $table): void {
            $table->ulid('id')->primary();
            $table->foreignUlid('account_id')->constrained()->cascadeOnDelete();
            $table->string('role');
            $table->string('permission');
            $table->boolean('granted');
            $table->timestamps();
            $table->unique(['account_id', 'role', 'permission']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('role_permissions');
    }
};
