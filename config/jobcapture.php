<?php

return [
    'super_users' => array_values(array_filter(array_map(
        static fn (string $email): string => strtolower(trim($email)),
        explode(',', (string) env('JOBCAPTURE_SUPER_USERS', 'pumpitupmktg@gmail.com')),
    ))),

    /*
    |--------------------------------------------------------------------------
    | Client-dashboard metric sync queue
    |--------------------------------------------------------------------------
    |
    | The SyncSiteMetrics jobs (GSC / index / DataForSEO) default to a queue PER
    | provider (metrics:gsc, metrics:index, metrics:dataforseo) so a slow provider
    | can't starve a fast one at scale. That needs a worker consuming those queues.
    |
    | For a single-worker deployment, set JOBCAPTURE_METRICS_QUEUE=default and every
    | metric sync rides the normal `default` queue your standing worker already
    | processes — no per-queue worker configuration required. Leave it unset to keep
    | the per-provider isolation.
    */

    'geo_grid' => [
        'grid_size' => (int) env('JOBCAPTURE_GEO_GRID_SIZE', 7),          // odd; 7×7 = the Local Falcon parity size
        // Grid RADIUS in miles — center→edge, the way Local Falcon expresses a grid (NOT pin-to-pin spacing).
        // Pin spacing is DERIVED: spacing = radius ÷ ((grid_size−1)/2). 10mi/7×7 ⇒ 3.33mi spacing, the
        // footprint calibrated point-for-point against Local Falcon (Aug 2026). Per-location override lives
        // on locations.grid_spacing_miles.
        'radius_miles' => (float) env('JOBCAPTURE_GEO_GRID_RADIUS_MILES', 10),
        'zoom' => (int) env('JOBCAPTURE_GEO_GRID_ZOOM', 13),             // calibration constant (matches Local Falcon) — hold across scans
        'depth_cap' => (int) env('JOBCAPTURE_GEO_GRID_DEPTH', 20),       // rank depth; beyond it = not found
        'request_ceiling' => (int) env('JOBCAPTURE_GEO_GRID_REQUEST_CEILING', 5000),  // hard per-run abort (§7)
        'cost_per_request' => (float) env('JOBCAPTURE_GEO_GRID_COST_PER_REQUEST', 0.002),  // ESTIMATE — verify pricing
        'device' => env('JOBCAPTURE_GEO_GRID_DEVICE', 'desktop'),        // fixed device (calibration constant)
        'poll_interval_seconds' => (int) env('JOBCAPTURE_GEO_GRID_POLL_INTERVAL', 5),   // standard-mode task poll
        'poll_max_attempts' => (int) env('JOBCAPTURE_GEO_GRID_POLL_ATTEMPTS', 24),      // ~2 min ceiling per scan
        // Queue for scheduled coverage-scan jobs. Blank ⇒ the default queue (which the managed worker watches
        // — a named queue needs the worker's --queue list to include it, or these silently pile up).
        'queue' => env('JOBCAPTURE_GEO_GRID_QUEUE'),
        // Coverage scans are POSTED by one fast job, then COLLECTED incrementally by the IngestCoverageScans
        // sweep so a 100+ town county never overruns a single job's timeout. `ingest_batch` caps the task_get
        // calls per sweep run — reads run under `services.dataforseo.read_rate_limit_per_min` (600/min), so
        // 500 fits in under a minute and a 72-town GBP report lands in one run; the remainder is collected on
        // the next run. `pending_expiry_hours` finalizes a scan as `partial` if some tasks never became ready.
        'ingest_batch' => (int) env('JOBCAPTURE_GEO_GRID_INGEST_BATCH', 300),
        'pending_expiry_hours' => (int) env('JOBCAPTURE_GEO_GRID_PENDING_EXPIRY_HOURS', 24),
        // The coverage-plan keyword dropdown offers each silo's buyer-intent keywords (everything except
        // informational longtails), opportunity-ranked and capped to this many per silo — the main
        // transactional terms customers search, not a deep longtail dump.
        'dropdown_per_silo' => (int) env('JOBCAPTURE_GEO_GRID_DROPDOWN_PER_SILO', 10),
    ],

    /*
    |--------------------------------------------------------------------------
    | Header navigation menu mode (grouped nav)
    |--------------------------------------------------------------------------
    | Global thresholds (not per-site) the companion plugin reads from the pushed
    | site profile to pick the header services-menu rendering: a flat row up to
    | `flat_max` total service links, a grouped mega-menu above it, and overflow
    | of the top-level groups into a "More" menu above `group_overflow` groups.
    */

    'locations' => [
        'population_buckets' => [
            'large' => (int) env('JOBCAPTURE_POP_LARGE', 25000),
            'medium' => (int) env('JOBCAPTURE_POP_MEDIUM', 15000),
        ],

        // The 4-tier page-selection grouping (major/large/medium/small + ungrouped). Per-tenant
        // overridable on the Site (coverage_thresholds JSON); these are the platform defaults.
        // Inclusive floors: Major >= major, Large >= large, Medium >= medium, else Small;
        // population null => ungrouped (no tier).
        'size_tiers' => [
            'major' => (int) env('JOBCAPTURE_TIER_MAJOR', 50000),
            'large' => (int) env('JOBCAPTURE_TIER_LARGE', 30000),
            'medium' => (int) env('JOBCAPTURE_TIER_MEDIUM', 15000),
        ],

        // Proximity mode: a location drawn by DISTANCE builds through these ring steps (miles, ascending)
        // up to its outer reach — the nearest ring first, each further ring unlocking through the same
        // indexing gate the size tiers use. Town size plays no part in a proximity territory.
        'proximity_rings' => [5, 10, 15, 25],
    ],

    /*
    |--------------------------------------------------------------------------
    | Location-page drip (per-business local relevance)
    |--------------------------------------------------------------------------
    |
    | Town pages don't all build at once. The biggest towns (by Census population)
    | build immediately; the rest sit in reserve and "drip" live as each earns
    | enough local relevance for that specific business — competitor density,
    | review footprint, and local demand resolved per (site, town) through the
    | LocalSignalProvider seam, so no two sites use the same data.
    |
    | - auto_select_tiers: which size tiers are built immediately on first setup
    |   (county-drawn territories only — a proximity territory seeds its innermost ring).
    | - drip_threshold: the 0–1 relevance score a reserve town must reach to graduate.
    | - weights: how the normalized signals blend into the relevance score.
    |
    */

    'social' => [
        'enabled' => (bool) env('JOBCAPTURE_SOCIAL_ENABLED', true),
        'provider' => env('JOBCAPTURE_SOCIAL_PROVIDER', 'mock'),
        'utm' => (bool) env('JOBCAPTURE_SOCIAL_UTM', true),
        'utm_medium' => 'social',
        'excerpt_chars' => (int) env('JOBCAPTURE_SOCIAL_EXCERPT_CHARS', 320),
        'reshare_cooldown_days' => (int) env('JOBCAPTURE_SOCIAL_RESHARE_COOLDOWN_DAYS', 60),
        'slot_hour' => (int) env('JOBCAPTURE_SOCIAL_SLOT_HOUR', 14),   // UTC hour a capped channel's overflow posts at
        'default_max_per_day' => (int) env('JOBCAPTURE_SOCIAL_MAX_PER_DAY', 1),   // a newly synced channel's cap: one post a day, overflow carried to the next days
        'stale_after_days' => (int) env('JOBCAPTURE_SOCIAL_STALE_DAYS', 7),      // a job share still unsent this long after it queued is skipped, not posted stale
        // Upward movement in Search Console → a suggestion on the board (any one rule fires).
        'momentum' => [
            'impressions_ratio' => (float) env('JOBCAPTURE_SOCIAL_MOMENTUM_RATIO', 2.0),   // trailing 7d ≥ ratio × prior 7d …
            'impressions_min' => (int) env('JOBCAPTURE_SOCIAL_MOMENTUM_MIN', 30),          // … with at least this many impressions
            'position_gain' => (float) env('JOBCAPTURE_SOCIAL_MOMENTUM_GAIN', 3.0),        // average position improved by ≥ this …
            'position_within' => (float) env('JOBCAPTURE_SOCIAL_MOMENTUM_WITHIN', 20.0),   // … and now inside the top N
            'clicks_min' => (int) env('JOBCAPTURE_SOCIAL_MOMENTUM_CLICKS', 3),             // first clicks: ≥ this many after none
            'floor_impressions' => (int) env('JOBCAPTURE_SOCIAL_MOMENTUM_FLOOR', 20),      // a position / first-clicks swing needs this many trailing impressions to count (one impression at #1 is not a climb)
            'min_age_days' => (int) env('JOBCAPTURE_SOCIAL_MOMENTUM_MIN_AGE', 28),         // a post younger than this has nothing to move up from — skipped
            'max_per_day' => (int) env('JOBCAPTURE_SOCIAL_MOMENTUM_MAX_PER_DAY', 3),       // suggestions per site per run, strongest trailing-impression movers first (0 = no cap)
        ],
        // Heavy rain → an automatic re-share drawn from the rain pool, one per rain event, never the same post twice.
        'weather' => [
            'inches_1d' => (float) env('JOBCAPTURE_SOCIAL_RAIN_1D', 1.0),       // observed inches in the latest day …
            'inches_2d' => (float) env('JOBCAPTURE_SOCIAL_RAIN_2D', 1.5),       // … or over the latest two days
            'event_days' => (int) env('JOBCAPTURE_SOCIAL_RAIN_EVENT_DAYS', 3),  // one share per storm: no second fire inside this window
            'cooldown_days' => (int) env('JOBCAPTURE_SOCIAL_RAIN_COOLDOWN', 30),   // a post shared to a channel inside this is out of that channel's draw
            'terms' => ['sump pump', 'flood', 'water in the basement', 'basement water', 'running constantly', 'runs constantly', 'backup', 'check valve', 'heavy rain', 'storm', 'power outage', 'french drain', 'wet basement', 'seepage'],
            'leads' => [
                'Heavy rain is hitting {area} this week.',
                'Storms are soaking {area} — a good time to check the basement.',
                'After the rain we just had in {area}, a few things are worth knowing.',
                'Wet week in {area}. If the pump is running more than usual, read this.',
                'The rain gauge filled up fast in {area}.',
            ],
        ],
        // The planner's spotlight town on a GBP share: the opening line, {town} filled in (GBP only — the Page
        // and Instagram speak to the whole footprint). Drawn with weight toward striking-distance towns.
        'spotlight' => [
            'leads' => [
                'Serving {town} homeowners.',
                'For our {town} neighbors.',
                'A note for {town} basements.',
                '{town} homeowners: this one is worth a read.',
            ],
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | GSC time-series retention (rank-source split relay)
    |--------------------------------------------------------------------------
    | Search Console serves a rolling ~16-month window; anything older is gone
    | for good. We snapshot daily and NEVER overwrite, in a dual grain:
    |
    |  - gsc_url_daily        — one row per (site, date, url); GSC's NATIVE
    |    impression-weighted blended position (pulled with [date,page], so no
    |    client-side re-weighting can bias it). Retained indefinitely — the
    |    per-URL cohort series refresh signals depend on.
    |  - gsc_url_query_daily  — one row per (site, date, url, query, country,
    |    device); full grain kept for `query_grain_retention_days`, then rolled
    |    up into the monthly table and pruned.
    |  - gsc_url_query_monthly — the rollup target (impression-weighted monthly
    |    position); retained indefinitely for the long-term distinct-query and
    |    banded top-3/10/20 trends.
    |
    | Each sync re-pulls a short trailing window (`trailing_repull_days`) and
    | upserts on a grain hash, so GSC's ~3-day revisions + 2–3 day lag are
    | absorbed without ever double-counting. `row_limit` is the GSC page size
    | (max 25000); larger pulls paginate with startRow. `backfill_months` is the
    | one-time recovery depth.
    */
    // Question mining — the blog lane's demand feed. Reads the Search Console query store (gsc_url_query_daily,
    // first-party, already synced daily) for question-shaped queries real searchers typed, drops machine
    // traffic with three generic rules, clusters near-identical phrasings, and files the top N as "Questions"
    // candidates (or marks the post already ranking for a refresh). Report-first; the operator generates.
    /*
    |--------------------------------------------------------------------------
    | Coverage verdict (blog candidates against the posts already live)
    |--------------------------------------------------------------------------
    | Before any draft, every candidate is checked for a live post that already reads as its topic (title
    | against title, each detector signal to its own floor) and that post's Search Console standing. No twin →
    | author; a twin near the top with no fresh hook on the candidate → covered; any other twin → refresh (fold
    | the hook into the post that already earns). The verdict is a stamp (meta.coverage) + a board pill; the
    | operator still decides (Promote anyway / Refresh existing post / Dismiss).
    */

    // Queue for the WordPress-push jobs (PublishContent / PublishSilo / PublishRedirects / PublishJob /
    // UnpublishJob). Blank ⇒ the default queue. Set it (e.g. "publish") so a seconds-long push never waits
    // behind minutes-long drafts on `default` — the worker for that lane must then be started
    // (`queue:work --queue=publish`), or the Queue board shows the lane silent and nothing publishes.
    'publish' => [
        'queue' => env('JOBCAPTURE_PUBLISH_QUEUE'),
        // After a Job Capture job publishes, the pages that would show it (its services' pages, the location
        // pages within the neighbour radius) are re-pushed — once per site per window, so a batch of jobs
        // landing together re-pushes each page once. 0 = never re-push automatically.
        'job_repush_delay_minutes' => (int) env('JOBCAPTURE_JOB_REPUSH_DELAY_MINUTES', 5),
    ],

    // The capture PWA login code (email / SMS one-time code) lifetime, minutes.
    'job_capture' => [
        'login_code_ttl' => (int) env('JOB_CAPTURE_LOGIN_CODE_TTL', 15),
    ],

    // Media: the largest video a tech may upload, in megabytes. Videos are stored as recorded (no re-encode),
    // with location and device metadata stripped. Deleted media is purged after 30 days (pumpitup/media Retention).
    'media' => [
        'max_video_mb' => (int) env('JOBCAPTURE_MAX_VIDEO_MB', 500),
        // The largest single chunk the phone may send to a resumable upload, in megabytes.
        'max_chunk_mb' => (int) env('JOBCAPTURE_MAX_CHUNK_MB', 8),
    ],

    // Joby intake: a lead moving into the tenant's completed status imports as a captured job.
    'joby' => [
        'events' => ['lead.status_changed'],
        'signature_header' => env('JOBCAPTURE_JOBY_SIGNATURE_HEADER', 'X-Joby-Webhook-Signature'),
        'max_photos' => (int) env('JOBCAPTURE_JOBY_MAX_PHOTOS', 3),
    ],

    // Requests per minute before a 429. Sign-in counts per network address and per device; the API per device.
    'rate_limits' => [
        'sign_in_per_minute' => (int) env('JOBCAPTURE_SIGN_IN_PER_MINUTE', 10),
        'sign_in_per_device_per_minute' => (int) env('JOBCAPTURE_SIGN_IN_PER_DEVICE_PER_MINUTE', 5),
        'api_per_minute' => (int) env('JOBCAPTURE_API_PER_MINUTE', 120),
    ],
];
