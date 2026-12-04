<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Capture devices now sign in with Sanctum tokens, and a user can be locked out.
 *
 * Every signed-in device keeps working, across all tenants: the old token was stored as sha256(token), which
 * is exactly what Sanctum stores, so each live device's hash is copied into `personal_access_tokens` (owned by
 * the device's tech user) and linked back to the device. The phone keeps sending the same token.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tech_devices', function (Blueprint $table): void {
            $table->unsignedBigInteger('personal_access_token_id')->nullable()->index();
        });

        Schema::table('users', function (Blueprint $table): void {
            $table->timestamp('locked_at')->nullable();
        });

        $now = now();

        DB::table('tech_devices')
            ->whereNotNull('token_hash')
            ->whereNotNull('user_id')
            ->whereNull('revoked_at')
            ->orderBy('id')
            ->get(['id', 'user_id', 'token_hash'])
            ->each(function (object $device) use ($now): void {
                $tokenId = DB::table('personal_access_tokens')->insertGetId([
                    'tokenable_type' => 'App\\Models\\User',
                    'tokenable_id' => $device->user_id,
                    'name' => 'device:'.$device->id,
                    'token' => $device->token_hash,
                    'abilities' => '["capture"]',
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);

                DB::table('tech_devices')->where('id', $device->id)->update(['personal_access_token_id' => $tokenId]);
            });
    }

    public function down(): void
    {
        DB::table('personal_access_tokens')->where('name', 'like', 'device:%')->delete();

        Schema::table('tech_devices', function (Blueprint $table): void {
            $table->dropIndex(['personal_access_token_id']);
            $table->dropColumn('personal_access_token_id');
        });

        Schema::table('users', function (Blueprint $table): void {
            $table->dropColumn('locked_at');
        });
    }
};
