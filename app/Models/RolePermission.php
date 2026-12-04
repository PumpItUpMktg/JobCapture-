<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use PumpItUp\CoreTenancy\ClientRole;

/**
 * A company Owner's override of one permission for one role (Manager or Tech). Only differences from the
 * role's defaults are stored; no row means the default applies.
 *
 * @property string $account_id
 * @property ClientRole $role
 * @property string $permission
 * @property bool $granted
 */
class RolePermission extends Model
{
    use HasUlids;

    protected $guarded = [];

    /** @return BelongsTo<Account, $this> */
    public function account(): BelongsTo
    {
        return $this->belongsTo(Account::class);
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'role' => ClientRole::class,
            'granted' => 'boolean',
        ];
    }
}
