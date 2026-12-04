<?php

namespace PumpItUp\Media;

use DateTimeImmutable;
use DateTimeInterface;

/**
 * How long a deleted file is kept before it is purged for good. A soft-deleted media row and its stored file
 * survive this many days (so an accidental delete can be undone), then the scheduled purge removes both.
 */
final class Retention
{
    public const PURGE_AFTER_DAYS = 30;

    /** Rows deleted before this moment are due for purging. */
    public static function cutoff(?DateTimeInterface $now = null): DateTimeImmutable
    {
        $now = $now !== null ? DateTimeImmutable::createFromInterface($now) : new DateTimeImmutable;

        return $now->modify('-'.self::PURGE_AFTER_DAYS.' days');
    }
}
