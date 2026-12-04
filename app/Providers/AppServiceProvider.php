<?php

namespace App\Providers;

use App\Enums\AuditAction;
use App\Integrations\Census\CensusGeocoder;
use App\Integrations\Census\CensusPopulation;
use App\Integrations\Census\Geocoder;
use App\Integrations\Census\GoogleGeocoder;
use App\Integrations\Census\MunicipalityGazetteer;
use App\Integrations\Census\TigerwebGazetteer;
use App\Integrations\Claude\ClaudeClient;
use App\Integrations\Claude\ClaudeClientFactory;
use App\Models\User;
use App\Security\Audit;
use App\Security\Verification\ConnectionVerifier;
use App\Security\Verification\WordpressConnectionVerifier;
use App\Social\Provider\MockSocialProvider;
use App\Social\Provider\SocialProvider;
use App\Social\Provider\UploadPostSocialProvider;
use App\Support\CurrentSite;
use App\Support\Database\LegacyMigrationAdopter;
use App\Support\Tenancy\ResetTenantOnJobBoundary;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Console\Events\CommandStarting;
use Illuminate\Contracts\Cache\Repository as CacheRepository;
use Illuminate\Http\Client\Factory;
use Illuminate\Http\Client\Factory as Http;
use Illuminate\Http\Request;
use Illuminate\Queue\Events\JobFailed;
use Illuminate\Queue\Events\JobProcessed;
use Illuminate\Queue\Events\JobProcessing;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;
use RuntimeException;

/**
 * Job Capture's container wiring — every vendor sits behind an interface so tests bind a mock and CI makes
 * no network call: Claude (write-up), the geocoder (Census, Google when keyed), the TIGERweb gazetteer +
 * ACS population (town / county placement), the social posting transport (Upload-Post or the recording
 * mock), and the WordPress-backed connection verifier.
 */
class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(CurrentSite::class);

        $this->app->bind(ClaudeClient::class, fn ($app) => $app->make(ClaudeClientFactory::class)->default());

        $this->app->bind(MunicipalityGazetteer::class, fn () => new TigerwebGazetteer(
            $this->app->make(Http::class),
            (string) config('services.census.tigerweb_url'),
            (int) config('services.census.tigerweb_places_layer'),
            (int) config('services.census.tigerweb_cousub_layer'),
            (int) config('services.census.tigerweb_timeout', 30),
            (int) config('services.census.tigerweb_counties_layer', 82),
        ));
        $this->app->bind(CensusPopulation::class, fn () => new CensusPopulation(
            $this->app->make(Http::class),
            $this->app->make(CacheRepository::class),
            (string) config('services.census.key', ''),
            (string) config('services.census.acs_year', '2022'),
        ));
        $this->app->bind(Geocoder::class, function () {
            $census = new CensusGeocoder(
                $this->app->make(Http::class),
                (string) config('services.census.geocoder_url'),
                (string) config('services.census.geocoder_benchmark', 'Public_AR_Current'),
                (int) config('services.census.geocoder_timeout', 15),
            );
            $key = (string) config('services.google.maps_api_key', '');
            if ($key === '') {
                return $census;
            }

            return new GoogleGeocoder(
                $this->app->make(Http::class),
                $key,
                (string) config('services.google.geocoder_url', 'https://maps.googleapis.com/maps/api/geocode/json'),
                $census,
                (int) config('services.census.geocoder_timeout', 15),
            );
        });

        $this->app->singleton(SocialProvider::class, function (): SocialProvider {
            if (UploadPostSocialProvider::configured()) {
                return new UploadPostSocialProvider(
                    http: $this->app->make(Http::class),
                    apiKey: (string) config('services.upload_post.api_key'),
                    baseUrl: (string) config('services.upload_post.base_url', 'https://api.upload-post.com'),
                    timeout: (int) config('services.upload_post.timeout', 60),
                );
            }

            return new MockSocialProvider;
        });

        $this->app->singleton(ConnectionVerifier::class, WordpressConnectionVerifier::class);
    }

    public function boot(): void
    {
        $this->configureRateLimits();

        // Every link the app makes (tech sign-in links, emails, the API base) is built from APP_URL. In
        // production it is always https, even though TLS ends at the load balancer in front of the app.
        URL::forceHttps($this->app->isProduction());

        // A database built before the schema was consolidated is bridged before `migrate` computes what is
        // pending, so a deploy needs no extra command. No-op on a fresh or already-adopted database.
        Event::listen(CommandStarting::class, function (CommandStarting $event): void {
            if ($event->command !== 'migrate') {
                return;
            }
            $result = $this->app->make(LegacyMigrationAdopter::class)->adopt();
            if ($result['status'] === 'refused') {
                throw new RuntimeException($result['message']);
            }
            if ($result['status'] === 'adopted') {
                $event->output->writeln("<info>{$result['message']}</info>");
            }
        });

        $this->app->make(Factory::class)->globalOptions([
            'timeout' => 15,
            'connect_timeout' => 5,
        ]);

        // A queue worker serves many tenants: CurrentSite is reset at every job boundary.
        Event::listen(JobProcessing::class, [ResetTenantOnJobBoundary::class, 'processing']);
        Event::listen(JobProcessed::class, [ResetTenantOnJobBoundary::class, 'processed']);
        Event::listen(JobFailed::class, [ResetTenantOnJobBoundary::class, 'failed']);

        User::updated(function (User $user): void {
            if (! $user->wasChanged('role')) {
                return;
            }
            app(Audit::class)->log(AuditAction::RoleChanged, $user, Auth::id(), [
                'from' => $user->getRawOriginal('role'),
                'to' => $user->role->value,
            ]);
        });
    }

    /**
     * Capture sign-in (request a code, redeem it) is limited per network address and per device, so a code
     * can't be guessed by brute force; the capture API is limited per signed-in device. Over the limit = 429.
     */
    private function configureRateLimits(): void
    {
        RateLimiter::for('capture-sign-in', fn (Request $request): array => [
            Limit::perMinute((int) config('jobcapture.rate_limits.sign_in_per_minute', 10))->by('ip:'.$request->ip()),
            Limit::perMinute((int) config('jobcapture.rate_limits.sign_in_per_device_per_minute', 5))
                ->by('device:'.(string) $request->input('device')),
        ]);

        RateLimiter::for('capture-api', function (Request $request): Limit {
            $device = $request->attributes->get('tech_device');

            return Limit::perMinute((int) config('jobcapture.rate_limits.api_per_minute', 120))
                ->by($device !== null ? 'device:'.$device->getKey() : 'ip:'.$request->ip());
        });
    }
}
