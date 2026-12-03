<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The tenant's product plan (Job Capture standalone vs. full Job Capture). Defaults to `jobcapture` so every
 * existing tenant is unchanged; the standalone Job Capture onboarding path stamps `job_capture`, and an
 * upgrade flips it to `jobcapture`. It's the upgrade lever — no data migration, since a Job Capture tenant
 * already carries the same Site + WordPress connection Job Capture uses.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sites', function (Blueprint $table): void {
            $table->string('product')->default('jobcapture')->after('status');
        });
    }

    public function down(): void
    {
        Schema::table('sites', function (Blueprint $table): void {
            $table->dropColumn('product');
        });
    }
};
