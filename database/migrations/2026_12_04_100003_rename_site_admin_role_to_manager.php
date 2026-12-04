<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * The client-side "Site Admin" role is now "Manager" (the plan's Tech / Manager / Owner roles). Rewrites the
 * stored value on every user and membership, across all tenants. Reversible.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('users')->where('role', 'site_admin')->update(['role' => 'manager']);
        DB::table('memberships')->where('role', 'site_admin')->update(['role' => 'manager']);
    }

    public function down(): void
    {
        DB::table('users')->where('role', 'manager')->update(['role' => 'site_admin']);
        DB::table('memberships')->where('role', 'manager')->update(['role' => 'site_admin']);
    }
};
