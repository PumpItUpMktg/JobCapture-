<?php

namespace App\Enums;

/** The four places a job publishes to, each tracked on its own. WordPress is required; the rest are optional. */
enum PublishSurfaceKind: string
{
    case Wordpress = 'wordpress';
    case Youtube = 'youtube';
    case Social = 'social';
    case ReviewRequest = 'review_request';

    public function label(): string
    {
        return match ($this) {
            self::Wordpress => 'WordPress',
            self::Youtube => 'YouTube',
            self::Social => 'Social',
            self::ReviewRequest => 'Review request',
        };
    }
}
