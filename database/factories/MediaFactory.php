<?php

namespace Database\Factories;

use App\Enums\MediaKind;
use App\Enums\MediaTag;
use App\Models\Job;
use App\Models\Media;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Media>
 */
class MediaFactory extends Factory
{
    protected $model = Media::class;

    /** @return array<string, mixed> */
    public function definition(): array
    {
        $hash = hash('sha256', fake()->unique()->uuid());

        return [
            'job_capture_id' => Job::factory(),
            'site_id' => fn (array $attributes): string => (string) Job::withoutGlobalScopes()->findOrFail($attributes['job_capture_id'])->site_id,
            'kind' => MediaKind::Photo,
            'tag' => fake()->randomElement(MediaTag::cases()),
            'r2_key' => 'media/'.$hash.'.jpg',
            'mime' => 'image/jpeg',
            'bytes' => fake()->numberBetween(80_000, 4_000_000),
            'width' => 1600,
            'height' => 1200,
            'sha256' => $hash,
            'alt_text' => fake()->sentence(6),
            'sort' => 0,
        ];
    }

    public function video(): static
    {
        return $this->state(fn (): array => [
            'kind' => MediaKind::Video, 'tag' => null, 'mime' => 'video/mp4', 'duration_seconds' => 45,
            'width' => 1920, 'height' => 1080,
        ]);
    }
}
