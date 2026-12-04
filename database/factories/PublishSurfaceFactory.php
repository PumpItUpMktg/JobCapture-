<?php

namespace Database\Factories;

use App\Enums\PublishSurfaceKind;
use App\Enums\PublishSurfaceStatus;
use App\Models\Job;
use App\Models\PublishSurface;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<PublishSurface>
 */
class PublishSurfaceFactory extends Factory
{
    protected $model = PublishSurface::class;

    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'job_capture_id' => Job::factory(),
            'site_id' => fn (array $attributes): string => (string) Job::withoutGlobalScopes()->findOrFail($attributes['job_capture_id'])->site_id,
            'surface' => PublishSurfaceKind::Wordpress,
            'status' => PublishSurfaceStatus::Pending,
            'attempts' => 0,
        ];
    }

    public function surface(PublishSurfaceKind $surface): static
    {
        return $this->state(fn (): array => ['surface' => $surface]);
    }

    public function done(string $externalId = '101'): static
    {
        return $this->state(fn (): array => [
            'status' => PublishSurfaceStatus::Done, 'attempts' => 1, 'external_id' => $externalId, 'done_at' => now(),
        ]);
    }
}
