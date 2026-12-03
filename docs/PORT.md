# Port from PIT-Launchpad — working notes

Decisions (Eric, 2026-12-03): standalone product in its own repo; v1 = capture → review → publish **plus social
share on publish**; no tenant seeded (multi-tenant, onboard later); Joby import is built here, not in Launchpad;
job-page metrics (Search Console / IndexNow / GA) are out of v1.

## Copied as-is (to be trimmed where they reach the content engine)
- `app/JobCapture/**` (Auth, Capture, Enhancement, Geography, Onboarding, Photos, Publishing, Review, Types)
- Capture PWA: `app/Http/Controllers/JobCapture`, `AuthenticateTechDevice`, `resources/views/capture`
- Queue jobs: EnhanceJob, PublishJob, RepushJobPages, ResolveJobGeography, ShareJobSocially, UnpublishJob,
  SendSocialPost, SyncSocialChannels
- Models: Job, JobCity, JobCounty, JobType, JobTypeAssignment, TechDevice, LibraryPhoto, Account, Site, User,
  Location, Service, CoverageArea, Connection, SocialChannel, SocialPost, SocialSuggestion, AuditLog
- Integrations: Wordpress client, Claude client, Census geocoder, Social provider (Upload-Post + mock),
  TenantStorage, credential vault, connection verifier
- Console surfaces: JobsBoard, JobReview, JobCaptureSetup, PublishedJobs, ReviewsJobs concern, JobHealthWidget
- `wordpress-plugin/jobcapture`, `tests/Feature/JobCapture`

## Deliberately NOT copied
Content engine, silos, keywords, location/town pages, question lane, metrics providers, Elementor remnants,
client portal, citations, town-rank, geo grid, interview flow, Launchpad companion plugin + block theme.

## Cuts made (PR #1)
Every import into Launchpad-only code is gone: JobPageTargets + RepushJobPages removed; SocialComposer /
SocialSharer keep the job branch only; IndexNow, sitemap and job-page metrics out; Places address suggestions
return none (hook kept); ActiveTenant reads the Account logo; StyleVariation, ConnectionObserver counters and
SocialSuggestion dropped; Site / Service / User / JobType slimmed; a slim ConsolePage; migrations copied for
this schema with the blocks that touched other tables removed; Pest bootstrap + FakeClaudeClient double.

## Then
1. `AppServiceProvider`: bind ClaudeClient, WordpressClientFactory, Geocoder, SocialProvider, ConnectionVerifier,
   TenantStorage; nothing else.
2. One Filament panel (`/admin`): tenant switcher, Setup (onboard client → connect WordPress → add tech →
   activate), Jobs board + review, Published, Connections (WordPress, social profile, Joby), Techs.
3. ✅ Migrations written fresh for this schema: one `create_*` per table in dependency order (Dec 3, 2026), no Launchpad history.
4. ✅ `jobcapture` 0.3.0: `jobcapture/v1/status` + `/auth-check`, so connect-and-verify passes on a site with only this plugin.
5. ✅ Joby intake (`app/Integrations/Joby`, `app/JobCapture/Joby`): connect verify-before-store (`GET /lead_statuses`
   proves the key), settings on the `joby` Connection (completed status, webhook id + secret, job-type map), a
   signed webhook (`POST /integrations/joby/{site}`, HMAC-SHA256, fails closed, `joby_events` ledger, duplicate
   deliveries answered from it), `JobyLeadImporter` through `ManualJobIntake` (idempotent on `joby:<lead id>`,
   image files only, lead notes + tech comments, never `notes_internal`), `jobcapture:import-joby` report-first
   backfill + the daily `import-joby-all` safety net. Setup's optional Joby card drives it; a review card shows
   "from Joby". Not yet: CompanyCam photos, Joby task/invoice events, a per-tenant "pause imports".
