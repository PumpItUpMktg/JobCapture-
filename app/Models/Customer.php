<?php

namespace App\Models;

use App\Models\Concerns\BelongsToSite;
use Database\Factories\CustomerFactory;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * The homeowner a job was done for, keyed on the tenant's Joby customer id. Name, phone, email and address are
 * encrypted at rest and never leave the console; only `display_name` ("Jane H."), city and state are shown.
 *
 * @property string $id
 * @property string $site_id
 * @property string|null $joby_customer_id
 * @property string|null $full_name
 * @property string|null $phone
 * @property string|null $email
 * @property string|null $address
 * @property string|null $city
 * @property string|null $state
 * @property string|null $display_name
 */
class Customer extends Model
{
    /** @use HasFactory<CustomerFactory> */
    use BelongsToSite, HasFactory, HasUlids;

    protected $guarded = [];

    /** @var list<string> */
    protected $hidden = ['full_name', 'phone', 'email', 'address'];

    /** @return HasMany<Job, $this> */
    public function jobs(): HasMany
    {
        return $this->hasMany(Job::class);
    }

    /** "Jane Homeowner" → "Jane H." — the only form of the name that may be shown. */
    public static function displayNameFor(?string $fullName): ?string
    {
        $parts = preg_split('/\s+/', trim((string) $fullName)) ?: [];
        $parts = array_values(array_filter($parts, fn (string $p): bool => $p !== ''));
        if ($parts === []) {
            return null;
        }
        if (count($parts) === 1) {
            return $parts[0];
        }

        return $parts[0].' '.mb_strtoupper(mb_substr((string) end($parts), 0, 1)).'.';
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'full_name' => 'encrypted',
            'phone' => 'encrypted',
            'email' => 'encrypted',
            'address' => 'encrypted',
        ];
    }
}
