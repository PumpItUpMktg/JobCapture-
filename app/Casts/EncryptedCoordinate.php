<?php

namespace App\Casts;

use Illuminate\Contracts\Database\Eloquent\CastsAttributes;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Crypt;

/**
 * A latitude or longitude encrypted at rest. Reads back as a 7-decimal string, exactly as the old `decimal:7`
 * cast did, so callers that do `(float) $job->lat_true` keep working.
 *
 * @implements CastsAttributes<string|null, float|int|string|null>
 */
class EncryptedCoordinate implements CastsAttributes
{
    public function get(Model $model, string $key, mixed $value, array $attributes): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }

        return number_format((float) Crypt::decryptString((string) $value), 7, '.', '');
    }

    public function set(Model $model, string $key, mixed $value, array $attributes): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }

        return Crypt::encryptString(number_format((float) $value, 7, '.', ''));
    }
}
