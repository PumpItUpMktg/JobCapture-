<?php

return [
    'postmark' => [
        'token' => env('POSTMARK_TOKEN'),
    ],

    // The write-up model. One text client (ClaudeClientFactory::default); vision is optional.
    'anthropic' => [
        'key' => env('ANTHROPIC_API_KEY'),
        'base_url' => env('ANTHROPIC_BASE_URL', 'https://api.anthropic.com'),
        'model' => env('ANTHROPIC_MODEL', 'claude-opus-4-8'),
        'scoring_model' => env('ANTHROPIC_SCORING_MODEL', env('ANTHROPIC_MODEL', 'claude-opus-4-8')),
        'drafting_model' => env('ANTHROPIC_DRAFTING_MODEL', env('ANTHROPIC_MODEL', 'claude-opus-4-8')),
        'vision_model' => env('ANTHROPIC_VISION_MODEL'),
        'geo_model' => env('ANTHROPIC_GEO_MODEL', env('ANTHROPIC_MODEL', 'claude-opus-4-8')),
        'geo_web_search_max_uses' => (int) env('ANTHROPIC_GEO_MAX_USES', 3),
        'max_tokens' => (int) env('ANTHROPIC_MAX_TOKENS', 4096),
        'drafting_max_tokens' => (int) env('ANTHROPIC_DRAFTING_MAX_TOKENS', 8192),
        'drafting_thinking_budget' => (int) env('ANTHROPIC_DRAFTING_THINKING_BUDGET', 2048),
        'expander_max_tokens' => (int) env('ANTHROPIC_EXPANDER_MAX_TOKENS', 8192),
        'max_retries' => (int) env('ANTHROPIC_MAX_RETRIES', 2),
        'timeout' => (int) env('ANTHROPIC_TIMEOUT', 120),
    ],

    // Geocoding: US Census (keyless) with Google as the optional primary when a Maps key is set.
    'census' => [
        'key' => env('CENSUS_API_KEY'),
        'acs_year' => env('CENSUS_ACS_YEAR', '2022'),
        'geocoder_url' => env('CENSUS_GEOCODER_URL', 'https://geocoding.geo.census.gov/geocoder'),
        'geocoder_benchmark' => env('CENSUS_GEOCODER_BENCHMARK', 'Public_AR_Current'),
        'geocoder_timeout' => (int) env('CENSUS_GEOCODER_TIMEOUT', 15),
        'tigerweb_url' => env('CENSUS_TIGERWEB_URL', 'https://tigerweb.geo.census.gov/arcgis/rest/services/TIGERweb'),
        'tigerweb_places_layer' => (int) env('CENSUS_TIGERWEB_PLACES_LAYER', 28),
        'tigerweb_cousub_layer' => (int) env('CENSUS_TIGERWEB_COUSUB_LAYER', 22),
        'tigerweb_counties_layer' => (int) env('CENSUS_TIGERWEB_COUNTIES_LAYER', 82),
        'tigerweb_timeout' => (int) env('CENSUS_TIGERWEB_TIMEOUT', 30),
    ],
    'google' => [
        'maps_api_key' => env('GOOGLE_MAPS_API_KEY'),
        'geocoder_url' => env('GOOGLE_GEOCODER_URL', 'https://maps.googleapis.com/maps/api/geocode/json'),
    ],

    // Social share on publish — Upload-Post, one agency account, a profile per tenant.
    'upload_post' => [
        'api_key' => env('UPLOAD_POST_API_KEY'),
        'base_url' => env('UPLOAD_POST_BASE_URL', 'https://api.upload-post.com'),
        'timeout' => (int) env('UPLOAD_POST_TIMEOUT', 60),
    ],

    // Joby CRM (per-tenant API key lives on the tenant's Connection; these are transport defaults).
    'joby' => [
        'base_url' => env('JOBY_BASE_URL', 'https://api.joby.io/v1'),
        'timeout' => (int) env('JOBY_TIMEOUT', 30),
    ],

    // Photos: Cloudflare R2 (S3 API).
    'r2' => [
        'key' => env('R2_ACCESS_KEY_ID'),
        'secret' => env('R2_SECRET_ACCESS_KEY'),
        'bucket' => env('R2_BUCKET'),
        'endpoint' => env('R2_ENDPOINT'),
        'public_url' => env('R2_PUBLIC_URL'),
        'region' => env('R2_DEFAULT_REGION', 'auto'),
    ],
];
