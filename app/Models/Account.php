<?php

namespace App\Models;

use App\Enums\AccountType;
use Database\Factories\AccountFactory;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use InvalidArgumentException;
use PumpItUp\CoreTenancy\ClientRole;
use PumpItUp\CoreTenancy\EntitlementStatus;
use PumpItUp\CoreTenancy\Permission;
use PumpItUp\CoreTenancy\PermissionSet;
use PumpItUp\CoreTenancy\Product;

/**
 * @property string $name
 * @property string|null $brand_name
 * @property string|null $logo_url
 * @property string|null $primary_color
 * @property string|null $accent_color
 * @property string|null $media_bucket a dedicated R2 bucket for this client's files (empty = the main bucket)
 * @property string|null $media_public_url the public address of that bucket (e.g. https://media.client.com)
 * @property bool $data_licensing_opt_in off unless the company Owner opts in; nothing is built on it yet
 */
class Account extends Model
{
    /** @use HasFactory<AccountFactory> */
    use HasFactory, HasUlids;

    /**
     * The white-label brand the §7c client panel shows — the agency's, never
     * Job Capture's. Falls back to the account name and brand defaults.
     *
     * @return array{name: string, logo_url: string|null, primary: string, accent: string}
     */
    public function branding(): array
    {
        return [
            'name' => (string) ($this->brand_name ?: $this->name),
            'logo_url' => $this->logo_url,
            'primary' => (string) ($this->primary_color ?: '#0B2545'),
            'accent' => (string) ($this->accent_color ?: '#5BC0EB'),
        ];
    }

    protected $guarded = [];

    /** @return HasMany<Site, $this> */
    public function sites(): HasMany
    {
        return $this->hasMany(Site::class);
    }

    /** @return HasMany<Membership, $this> */
    public function memberships(): HasMany
    {
        return $this->hasMany(Membership::class);
    }

    /** @return BelongsToMany<User, $this> */
    public function users(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'memberships')
            ->withPivot(['role', 'site_id'])
            ->withTimestamps();
    }

    /** @return HasMany<Entitlement, $this> */
    public function entitlements(): HasMany
    {
        return $this->hasMany(Entitlement::class);
    }

    /** @return HasMany<RolePermission, $this> */
    public function rolePermissions(): HasMany
    {
        return $this->hasMany(RolePermission::class);
    }

    /** Whether this company can use a product right now. */
    public function hasProduct(Product $product): bool
    {
        return $this->entitlements
            ->first(fn (Entitlement $e): bool => $e->product === $product)
            ?->isCurrent() ?? false;
    }

    /**
     * Give this company a product (or reactivate it). Idempotent: one row per product, updated in place.
     */
    public function entitle(Product $product, EntitlementStatus $status = EntitlementStatus::Active): Entitlement
    {
        $entitlement = $this->entitlements()->updateOrCreate(
            ['product' => $product->value],
            ['status' => $status->value, 'starts_at' => now(), 'ends_at' => null],
        );

        $this->unsetRelation('entitlements');

        return $entitlement;
    }

    /** What a role may do in this company: the role defaults with this company's overrides applied. */
    public function permissionsFor(ClientRole $role): PermissionSet
    {
        $overrides = $this->rolePermissions
            ->filter(fn (RolePermission $row): bool => $row->role === $role)
            ->mapWithKeys(fn (RolePermission $row): array => [$row->permission => $row->granted])
            ->all();

        return new PermissionSet($role, $overrides);
    }

    /**
     * Set one permission for a configurable role (Manager, Tech). Setting it back to the role's default removes
     * the override row, so only real differences are stored. The Owner's permissions cannot be changed.
     */
    public function setPermission(ClientRole $role, Permission $permission, bool $granted): void
    {
        if (! $role->isConfigurable()) {
            throw new InvalidArgumentException("The {$role->label()} role's permissions are fixed.");
        }

        $isDefault = in_array($permission, $role->defaults(), true) === $granted;
        $match = ['role' => $role->value, 'permission' => $permission->value];

        if ($isDefault) {
            $this->rolePermissions()->where($match)->delete();
        } else {
            $this->rolePermissions()->updateOrCreate($match, ['granted' => $granted]);
        }

        $this->unsetRelation('rolePermissions');
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'type' => AccountType::class,
            'data_licensing_opt_in' => 'boolean',
        ];
    }
}
