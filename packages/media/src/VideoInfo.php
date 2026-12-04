<?php

namespace PumpItUp\Media;

/** What the stripper learned about a video while cleaning it. */
final readonly class VideoInfo
{
    public function __construct(
        public string $mime,
        public string $extension,
        public ?int $durationSeconds,
        public ?int $width,
        public ?int $height,
        /** How many metadata boxes (location, maker, XMP, user data) were blanked. */
        public int $boxesRemoved,
    ) {}
}
