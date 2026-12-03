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
- Never commit secrets; every new config key goes in `.env.example` too.
- Bump the JobCapture plugin version (header + `JOBCAPTURE_VERSION`) on every zip handed out; name the zip with it.
- Everything for all tenants — no brand hardcoding.
- Jobs are plumbing, posts are a decision: a job shares on publish; nothing else posts on its own.
- GBP copy carries no phone numbers; the link is the Learn-more button. Client names never reach a published page.
