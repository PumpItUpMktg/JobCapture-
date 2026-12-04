# CLAUDE.md — Job Capture

Standalone, multi-tenant Laravel 13 app: field-tech job capture → Claude write-up → operator review → publish to
the customer's own WordPress via the JobCapture plugin → GBP / Facebook / Instagram share. Extracted from
PIT-Launchpad; see `docs/PORT.md` for what moved, what was cut, and what is left.

## Rules carried over from Launchpad (mandatory)
- Push early, push always; WIP-push before any pause. Verify `git fetch` state on session start.
- No MCP write is real until a read confirms it (merge → `merged: true`, PR → number exists).
- PR descriptions carry the spec well enough to rebuild from.
- Gate before commit: `pint --test`, `phpstan analyse`, `php artisan test`; CI is the gate when vendor is missing.
- Backed enums in `app/Enums`, ULID keys, `BelongsToSite` on every tenant-scoped model, `SiteScope` global scope.
- Shared code goes in `packages/<name>` (`pumpitup/<name>`, `PumpItUp\<Name>\`), never importing `App\`.
- Client companies: one Account per company, Sites under it. Products are `entitlements` rows (pumpitup/core-tenancy
  `Product`). Client roles are Owner / Manager / Tech; what each may do is `ClientRole::defaults()` plus the company
  Owner's `role_permissions` overrides. Check them through policies (`$user->can(...)`) or
  `User::hasCompanyPermission()`, never by comparing roles. Only the Super Admin tier crosses companies.
- Laravel-native tooling first: Flare for errors, Horizon on Redis for queues.
- Never commit secrets; every new config key goes in `.env.example` too.
- Bump the JobCapture plugin version (header + `JOBCAPTURE_VERSION`) on every zip handed out; name the zip with it.
- Everything for all tenants — no brand hardcoding.
- Jobs are plumbing, posts are a decision: a job shares on publish; nothing else posts on its own.
- GBP copy carries no phone numbers; the link is the Learn-more button. Client names never reach a published page.

## Joby intake (per tenant, optional)
- A tenant's Joby credentials live on its `joby` Connection (encrypted): `api_key`, `completed_status`, `webhook_id`,
  `webhook_secret`, `job_type_map`. Never in env. `JobySettings::forSite` reads them; `JobyConnector` writes them.
- The key is proven before it is stored (`connect()` calls `/lead_statuses`); the operator picks the "done" status
  from that list — it is account-defined, never assumed.
- Imports are idempotent on `import_key = joby:<lead id>` and go through `ManualJobIntake`, so a Joby job is a
  captured job like any other (enhance → review → publish → share). Nothing drafts or publishes on its own.
- The webhook fails closed (no header / no secret / bad HMAC → 401); every accepted delivery is a `JobyEvent` row.
  `jobcapture:import-joby-all --execute` (daily 04:40) is the safety net under it.
- Tests bind `Tests\Support\FakeJobyClient` to `JobyClient`; `JobyClientFactory` hands a bound client back untouched.
