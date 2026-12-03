# Job Capture

Field techs capture a finished job on their phone (photos + a few facts) → the control plane geocodes it,
writes a facts-only description with Claude, queues it for review → the operator approves → it publishes to the
customer's **own WordPress site** through the standalone **PIG Jobs** plugin (`wordpress-plugin/pig-jobs`) →
the job is shared to the office's Google Business Profile and the brand's Facebook/Instagram.

Multi-tenant from day one (Account → Site → Locations, Services, Job Types, Techs). No tenant is seeded;
customers are onboarded through the console. Extracted from PIT-Launchpad (Dec 2026); the Launchpad copy
keeps running for Sump Pump Gurus until that tenant is migrated.

## Status — scaffold, not yet booting

The Job Capture module and its direct dependencies have been copied in from PIT-Launchpad. Remaining before
first green CI (tracked in `docs/PORT.md`): rewrite `AppServiceProvider` + one Filament panel provider for
this product; cut the 21 remaining references into the content engine (`Content`, `PageType`,
`JobPageTargets`, `SocialComposer`'s post branch, `PublishedJobs` metrics); slim `Site` / `User` / `Location`
/ `Service`; write fresh migrations; port the Pest suite; generate `composer.lock`.

## Stack

Laravel 13 · PHP 8.4 · PostgreSQL · Filament v5 · Pest 4 · Larastan · Pint · Vite. Photos on Cloudflare R2.
Claude for the write-up. US Census geocoder. Upload-Post for GBP / Facebook / Instagram.

## Commands

```bash
composer install && npm install
cp .env.example .env && php artisan key:generate
php artisan migrate
composer run dev
./vendor/bin/pest · ./vendor/bin/pint --test · ./vendor/bin/phpstan analyse
```
