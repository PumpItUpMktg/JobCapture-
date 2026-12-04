<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Core data model, part 2 (Section 1 PR 4), applied to every tenant:
 *
 * - The customer's full name, the real address and the real coordinates on each job are encrypted at rest.
 *   Each column is rebuilt as text and every existing value is encrypted with the app key; reads go through
 *   Laravel's `encrypted` cast (coordinates through EncryptedCoordinate). Only the jittered coordinates and the
 *   display name stay plain, because they are the public ones.
 * - Jobs gain: the store (`location_id`), the Joby customer (`customer_id`) and consent status and proof.
 *   Consent is recorded here; Section 3 turns on the publish gate.
 * - Accounts gain the data-licensing opt-in, off by default (nothing is built on it; it keeps the door open).
 * - Connections gain `last_checked_at` for the health checks.
 */
return new class extends Migration
{
    /** @var array<string, string> column => how it was declared before */
    private const ENCRYPTED = [
        'client_name_full' => 'string',
        'address_true' => 'string',
        'lat_true' => 'decimal',
        'lng_true' => 'decimal',
    ];

    public function up(): void
    {
        foreach (array_keys(self::ENCRYPTED) as $column) {
            $this->rebuild($column, encrypt: true);
        }

        Schema::table('job_captures', function (Blueprint $table): void {
            $table->foreignUlid('location_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignUlid('customer_id')->nullable()->constrained()->nullOnDelete();
            $table->string('consent_status')->nullable();
            $table->string('consent_source')->nullable();
            $table->timestamp('consent_at')->nullable();
            $table->string('consent_reference')->nullable();
        });

        Schema::table('accounts', function (Blueprint $table): void {
            $table->boolean('data_licensing_opt_in')->default(false);
        });

        Schema::table('connections', function (Blueprint $table): void {
            $table->timestamp('last_checked_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('connections', fn (Blueprint $table) => $table->dropColumn('last_checked_at'));
        Schema::table('accounts', fn (Blueprint $table) => $table->dropColumn('data_licensing_opt_in'));

        Schema::table('job_captures', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('location_id');
            $table->dropConstrainedForeignId('customer_id');
            $table->dropColumn(['consent_status', 'consent_source', 'consent_at', 'consent_reference']);
        });

        foreach (array_keys(self::ENCRYPTED) as $column) {
            $this->rebuild($column, encrypt: false);
        }
    }

    /** Swap a column for a new one holding the encrypted (or, going down, decrypted) values. */
    private function rebuild(string $column, bool $encrypt): void
    {
        $tmp = $column.'_next';

        Schema::table('job_captures', function (Blueprint $table) use ($column, $tmp, $encrypt): void {
            if ($encrypt) {
                $table->text($tmp)->nullable();
            } elseif (self::ENCRYPTED[$column] === 'decimal') {
                $table->decimal($tmp, 10, 7)->nullable();
            } else {
                $table->string($tmp)->nullable();
            }
        });

        DB::table('job_captures')->whereNotNull($column)->orderBy('id')->select(['id', $column])
            ->chunk(500, function ($rows) use ($column, $tmp, $encrypt): void {
                foreach ($rows as $row) {
                    $value = (string) $row->{$column};
                    DB::table('job_captures')->where('id', $row->id)->update([
                        $tmp => $encrypt ? Crypt::encryptString($value) : Crypt::decryptString($value),
                    ]);
                }
            });

        Schema::table('job_captures', fn (Blueprint $table) => $table->dropColumn($column));
        Schema::table('job_captures', fn (Blueprint $table) => $table->renameColumn($tmp, $column));
    }
};
