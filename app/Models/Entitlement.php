<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use PumpItUp\CoreTenancy\EntitlementStatus;
use PumpItUp\CoreTenancy\Product;

/**
 * One Pump It Up product a client company holds. An account has at most one row per product; adding a
 * Launchpad row to a Job Capture account is the whole conversion — no data moves.
 *
 * @property string $account_id
 * @property Product $product
 * @property EntitlementStatus $status
 * @property Carbon|null $starts_at
 * @property Carbon|null $ends_at
 */
class Entitlement extends Model
{
    use HasUlids;

    protected $guarded = [];

    /** @return BelongsTo<Account, $this> */
    public function account(): BelongsTo
    {
        return $this->belongsTo(Account::class);
    }

    /** Usable right now: an active or trial status, started, and not past its end date. */
    public function isCurrent(): bool
    {
        $now = now();

        return $this->status->grantsAccess()
            && ($this->starts_at === null || $this->starts_at->lte($now))
            && ($this->ends_at === null || $this->ends_at->gt($now));
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'product' => Product::class,
            'status' => EntitlementStatus::class,
            'starts_at' => 'datetime',
            'ends_at' => 'datetime',
        ];
    }
}
