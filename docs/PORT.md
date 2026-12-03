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
- `wordpress-plugin/pig-jobs`, `tests/Feature/JobCapture`

## Deliberately NOT copied
Content engine, silos, keywords, location/town pages, question lane, metrics providers, Elementor remnants,
client portal, citations, town-rank, geo grid, interview flow, Launchpad companion plugin + block theme.

## Remaining cuts (imports still pointing at Launchpad-only code)
Branding\ColorContrast ← StyleVariation (drop StyleVariation from Site) · Enums ContentKind/ContentStatus/PageType ·
JobPageTargets (links job pages into Launchpad location pages — becomes a no-op here) · RenderStatus/Content ←
SocialComposer/SocialSharer (keep the job branch only) · SiteResource ← EnsureTenantSelected · Places ←
ReviewsJobs (storefront resolver) · SitemapSubmitter/JobMetrics/WarmLiveMetrics/SubmitSitemap ← PublishedJobs ·
PingJobIndexNow ← JobPublisher · Local\Proof ← JobPageTargets · TownSourceResolver ← JobMetaBlobAssembler ·
SiteBranding ← ActiveTenant · PipelineMetrics ← JobHealthWidget · SiteHealthCounters ← ConnectionObserver ·
ServiceAreaResolver ← JobPageTargets · ProfilePicker ← SyncSocialChannels (copy).

## Then
1. `AppServiceProvider`: bind ClaudeClient, WordpressClientFactory, Geocoder, SocialProvider, ConnectionVerifier,
   TenantStorage; nothing else.
2. One Filament panel (`/admin`): tenant switcher, Setup (onboard client → connect WordPress → add tech →
   activate), Jobs board + review, Published, Connections (WordPress, social profile, Joby), Techs.
3. Migrations written fresh for this schema (no Launchpad history).
4. `pig-jobs` gains `launchpad/v1/status` so connect-and-verify passes on a site with only this plugin.
5. Joby intake: signed webhook + importer + backfill command.
