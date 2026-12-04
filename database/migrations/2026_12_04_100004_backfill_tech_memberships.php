<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Techs were linked to a company only through their capture device. Give every existing tech user a
 * membership on their device's site (and so its company), across all tenants, so company permissions and
 * isolation apply to techs the same way as to Owners and Managers. New techs get one from TechProvisioner.
 */
return new class extends Migration
{
    public function up(): void
    {
        $now = now();

        $pairs = DB::table('tech_devices')
            ->join('sites', 'sites.id', '=', 'tech_devices.site_id')
            ->join('users', 'users.id', '=', 'tech_devices.user_id')
            ->where('users.role', 'tech')
            ->select('tech_devices.user_id', 'sites.account_id', 'tech_devices.site_id')
            ->distinct()
            ->get();

        foreach ($pairs as $pair) {
            $exists = DB::table('memberships')
                ->where('user_id', $pair->user_id)
                ->where('account_id', $pair->account_id)
                ->where('site_id', $pair->site_id)
                ->exists();

            if (! $exists) {
                DB::table('memberships')->insert([
                    'id' => (string) Str::ulid(),
                    'user_id' => $pair->user_id,
                    'account_id' => $pair->account_id,
                    'site_id' => $pair->site_id,
                    'role' => 'tech',
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }
        }
    }

    public function down(): void
    {
        // Memberships are left in place: removing them could strip access a person was given by hand.
    }
};
