<?php

namespace App\JobCapture\Sync;

use App\Models\CaptureUpload;

/** What happened to one chunk: accepted, already had it, or out of order (the phone resumes from `offset`). */
final readonly class ChunkResult
{
    public const ACCEPTED = 'accepted';

    public const DUPLICATE = 'duplicate';

    public const CONFLICT = 'conflict';

    public function __construct(public string $outcome, public CaptureUpload $upload) {}

    public function httpStatus(): int
    {
        return $this->outcome === self::CONFLICT ? 409 : 200;
    }
}
