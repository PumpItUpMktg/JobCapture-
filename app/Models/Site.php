<?php

namespace App\Models;

use App\Enums\ProductPlan;
use App\Enums\SiteStatus;
use App\Models\Scopes\VisibleSiteScope;
use Database\Factories\SiteFactory;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property SiteStatus $status
 * @property ProductPlan $product
 * @property int|null $budget_ceiling
 * @property array<string, int>|null $coverage_thresholds
 * @property int|null $sponsorship_budget_min dollars per year
 * @property int|null $sponsorship_budget_max
 * @property string|null $outreach_from_email the sender, on the tenant's own domain — never anything else
 * @property string|null $outreach_from_name
 * @property string|null $domain_url
 * @property string|null $gsc_property Search Console property to query for this tenant (from the shared Google grant)
 * @property string|null $bing_site_url Bing Webmaster Tools verified site URL to query for this tenant (agency BWT API key)
 * @property string|null $social_profile the tenant's profile in the posting provider (Upload-Post) — its GBP / Facebook / Instagram connect there
 * @property string|null $ga4_property GA4 property id to query for this tenant (from the shared Google grant)
 * @property string $brand_name
 * @property string|null $header_tone_override operator override for the header bar: 'light' | 'dark' | null (auto from logo)
 * @property string|null $chrome_synced_hash fingerprint of the last-pushed profile (drift detection)
 * @property string|null $phone corporate/main business phone (intake) — the site-wide number
 * @property string|null $emergency_phone corporate after-hours line (intake)
 * @property string|null $corporate_street corporate/site-wide address (intake), distinct from any Location's NAP
 * @property string|null $corporate_city
 * @property string|null $corporate_state
 * @property string|null $corporate_postal_code
 * @property string|null $license_number trust fact (gathering relay) — manual or interview-seeded
 * @property bool|null $insured trust fact — null = unknown, distinct from "no"
 * @property int|null $years_in_business trust fact
 * @property string|null $warranty_program trust fact
 * @property string|null $guarantees trust fact
 */
class Site extends Model
{
    /** @use HasFactory<SiteFactory> */
    use HasFactory, HasUlids;

    protected $guarded = [];

    protected static function booted(): void
    {
        // Gating layer 1: every Site query is limited to the actor's permitted set (no-op for admins /
        // no-membership operators / console). Portfolio, the switcher list, and tenant resolution all
        // flow through Site::query(), so a non-permitted site is invisible everywhere at once.
        static::addGlobalScope(new VisibleSiteScope);
    }

    /** @return BelongsTo<Account, $this> */
    public function account(): BelongsTo
    {
        return $this->belongsTo(Account::class);
    }

    /** @return HasMany<Membership, $this> */
    public function memberships(): HasMany
    {
        return $this->hasMany(Membership::class);
    }

    /** @return HasMany<Location, $this> */
    public function locations(): HasMany
    {
        return $this->hasMany(Location::class);
    }

    /** @return HasMany<Service, $this> */
    public function services(): HasMany
    {
        return $this->hasMany(Service::class);
    }

    /** @return HasMany<Connection, $this> */
    public function connections(): HasMany
    {
        return $this->hasMany(Connection::class);
    }

    public function isLive(): bool
    {
        return $this->status === SiteStatus::Live;
    }

    /**
     * The corporate / site-wide address as one display line — "10 Main St, Springfield, NJ 07081" —
     * assembled from the structured intake fields (street + city + state + postal). This is the
     * site-wide NAP address for the header/footer chrome, distinct from any physical Location's own
     * address. Null when no corporate address was captured (readers fall back to the primary location).
     */
    public function corporateAddressLine(): ?string
    {
        $street = trim((string) $this->corporate_street);
        $regionZip = trim(trim((string) $this->corporate_state).' '.trim((string) $this->corporate_postal_code));
        $cityRegion = implode(', ', array_filter([
            trim((string) $this->corporate_city),
            $regionZip,
        ], fn (string $p): bool => $p !== ''));

        $line = implode(', ', array_filter([$street, $cityRegion], fn (string $p): bool => $p !== ''));

        return $line !== '' ? $line : null;
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'slug_conventions' => 'array',
            'status' => SiteStatus::class,
            'product' => ProductPlan::class,
            'budget_ceiling' => 'integer',
            'coverage_thresholds' => 'array',
            'insured' => 'boolean',
            'years_in_business' => 'integer',
        ];
    }
}
