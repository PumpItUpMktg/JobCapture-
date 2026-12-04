# Shared packages

Composer packages shared by Job Capture and Launchpad. Each folder here is one package, required by the app
through the path repository in the root `composer.json` (`"url": "packages/*"`), symlinked into `vendor/`.

- Vendor name `pumpitup/<package>`, namespace `PumpItUp\<Package>\`.
- A package never reaches into `App\`; the app depends on packages, never the other way round.
- Service providers are auto-discovered through `extra.laravel.providers` in the package's `composer.json`.
- Tests for a package live in the app's suite under `tests/Unit/Packages/<Package>` so CI runs them with everything else.

Planned packages (see the Job Capture plan): `core-tenancy`, `geo`, `content-enhancement`, `media`, `wp-agent`,
`posting`, `joby`, `billing`. `support` proves the wiring; `core-tenancy` holds products, client roles and permissions; `media` strips video metadata in place and owns the
30-day retention rule.
