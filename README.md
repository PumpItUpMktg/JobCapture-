# Job Capture

Field techs capture a finished job on their phone (photos + a few facts) → the control plane geocodes it,
writes a facts-only description with Claude, queues it for review → the operator approves → it publishes to the
customer's **own WordPress site** through the standalone **JobCapture** plugin (`wordpress-plugin/jobcapture`) →
the job is shared to the office's Google Business Profile and the brand's Facebook/Instagram.

Multi-tenant from day one (Account → Site → Locations, Services, Job Types, Techs). No tenant is seeded;
customers are onboarded through the console. Extracted from PIT-Launchpad (Dec 2026); the Launchpad copy
keeps running for Sump Pump Gurus until that tenant is migrated.

## Status

Boots, migrates on PostgreSQL and passes its suite in CI (115 tests). Extraction from Launchpad is complete:
every content-engine reference was cut in PR #1. What's next, in order (see `docs/PORT.md`): JobCapture
`/status` so Setup verifies against a customer's own WordPress (this PR) → an end-to-end Setup test against a
JobCapture-only site → fresh consolidated migrations → the Joby intake (signed webhook + importer + backfill).

## Stack

Laravel 13 · PHP 8.4 · PostgreSQL · Filament v5 · Pest 4 · Larastan · Pint · Vite. Photos on Cloudflare R2.
Claude for the write-up. US Census geocoder. Upload-Post for GBP / Facebook / Instagram.

## Layout

- The Laravel app lives at the repo root (that is where Laravel Cloud builds and deploys it).
- `packages/` holds the shared Composer packages (`pumpitup/*`) that Job Capture and Launchpad both use; the root
  `composer.json` requires them through a path repository. See `packages/README.md`.
- `wordpress-plugin/jobcapture` is the WordPress plugin.

## Operations

- **Queue:** Redis, run by Horizon. Two supervisors: `default` (drafts, geocoding, imports; 900s timeout) and
  `publish` (WordPress pushes; 120s). Dashboard at `/horizon`, Super Admins only. On Laravel Cloud: attach a
  Redis/Valkey cache resource and run `php artisan horizon` as the worker process instead of `queue:work`.
- **Errors:** Flare. Set `FLARE_KEY`; `php artisan flare:test` sends a test report.

## Commands

```bash
composer install && npm install
cp .env.example .env && php artisan key:generate
php artisan migrate
composer run dev
php artisan horizon            # queue worker (needs Redis)
./vendor/bin/pest · ./vendor/bin/pint --test · ./vendor/bin/phpstan analyse
```

Before every `php artisan migrate`, `LegacyMigrationAdopter` bridges a database built before the schema was
consolidated (it rewrites only the `migrations` table, never app tables); it is a no-op everywhere else. Run it by
hand with `php artisan jobcapture:adopt-consolidated-migrations --dry-run`.
