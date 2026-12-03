<?php

namespace App\Models;

use App\Enums\GeoApplicability;
use App\Enums\ServicePageTreatment;
use App\Enums\ServiceSiloRole;
use App\Models\Concerns\BelongsToSite;
use App\Models\Scopes\SiteScope;
use App\Support\CurrentSite;
use Database\Factories\ServiceFactory;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property string|null $short_description one-liner for hub cards
 * @property list<string>|null $symptoms "signs you need this" bullets (spoke-page hook)
 * @property list<string>|null $scope_items what's included (checked list)
 * @property list<string>|null $process_steps ordered steps; tenant default process when empty
 * @property list<string>|null $cost_factors what drives the price
 * @property array{low?: numeric, high?: numeric, unit?: string}|null $price_range optional honest range; absent ⇒ factors-only cost section
 * @property array{enabled?: bool, title?: string, option_a?: array{name?: string, points?: list<string>}, option_b?: array{name?: string, points?: list<string>}, verdict?: string}|null $comparison owner-triggered per spoke, off by default
 * @property bool $warranty_applicable pulls the warranty trust copy onto the page when true
 * @property bool $referral_mode the tenant refers this service, never performs it — suppresses price range, warranty, and the Service-provider schema, and swaps the CTA to a referral
 * @property ServiceSiloRole $silo_role pillar (core) vs supporting — drives silo + nav ranking
 * @property string|null $structure_home_cluster_id demand-derived home cluster (keyword-first)
 * @property bool $structure_home_flagged mapped to nearest cluster with no true match — needs review
 * @property bool $force_page owner guarantee: always build a page for this service (wins over demand)
 * @property string|null $forced_silo the topic (silo name) a force_page service's page lives under
 * @property string|null $parent_service_id the parent service this is grouped under (null = top-level; deferred-FK, self-ref)
 * @property ServicePageTreatment $page_treatment child treatment: its own page vs a section on the parent (default section)
 * @property int|null $group_order manual order within a group / among top-level services
 */
class Service extends Model
{
    /** @use HasFactory<ServiceFactory> */
    use BelongsToSite, HasFactory, HasUlids;

    protected $guarded = [];

    /**
     * Seed a new service's referral_mode from the tenant's default (ConversionConfig.referral_default) —
     * the single point EVERY service-creation path (intake collector, interview extractor, the Gathering
     * ServicesStep, and the ServiceResource create) flows through. It seeds ONLY when the caller didn't set
     * referral_mode explicitly, so the per-service flag stays authoritative, and it fires on `creating`
     * only, so changing the tenant default never retroactively alters an existing service.
     */
    protected static function booted(): void
    {
        static::creating(function (self $service): void {
            if (array_key_exists('referral_mode', $service->getAttributes())) {
                return; // explicit value wins — never override a caller's choice
            }

            $siteId = $service->site_id ?: CurrentSite::id();
            if ($siteId !== null && ConversionConfig::withoutGlobalScope(SiteScope::class)->where('site_id', $siteId)->value('referral_default')) {
                $service->referral_mode = true;
            }
        });
    }

    /**
     * The parent service this is grouped under (null = top-level). Deferred-FK / self-ref: resolved at
     * the model level, not a DB constraint (§1 convention).
     *
     * @return BelongsTo<Service, $this>
     */
    public function parentService(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_service_id');
    }

    /**
     * The sub-services grouped under this one, ordered by the manual group order then name.
     *
     * @return HasMany<Service, $this>
     */
    public function childServices(): HasMany
    {
        return $this->hasMany(self::class, 'parent_service_id')->orderBy('group_order')->orderBy('name');
    }

    /**
     * Whether this service renders as a HUB (category) page rather than a standalone service page — the
     * derived structural rule that replaces AI guessing: a service is a hub IFF it has ≥1 child treated
     * as its own PAGE. A service with no children, or only SECTION children, is a single service page
     * (its sections fold in) — so a service can never become a spoke-less "thin hub". Never stored; this
     * is the authority the structure writer and the build key on.
     */
    public function isHub(): bool
    {
        return $this->childServices()
            ->where('page_treatment', ServicePageTreatment::Page->value)
            ->exists();
    }

    /**
     * Whether this service may take sub-services — enforcing the 2-level cap: a service that is itself a
     * child (has a parent) can never be a parent. Guards the UI ("add sub-service") and the writer.
     */
    public function canHaveChildren(): bool
    {
        return $this->parent_service_id === null;
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'silo_role' => ServiceSiloRole::class,
            'page_treatment' => ServicePageTreatment::class,
            'group_order' => 'integer',
            'geo_applicability' => GeoApplicability::class,
            'peak_months' => 'array',
            'is_most_profitable' => 'boolean',
            'is_growth_priority' => 'boolean',
            'structure_home_flagged' => 'boolean',
            'force_page' => 'boolean',
            'symptoms' => 'array',
            'scope_items' => 'array',
            'process_steps' => 'array',
            'cost_factors' => 'array',
            'price_range' => 'array',
            'comparison' => 'array',
            'warranty_applicable' => 'boolean',
            'referral_mode' => 'boolean',
        ];
    }
}
