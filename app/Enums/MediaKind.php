<?php

namespace App\Enums;

/** What a media file is: a photo, the job video, or the poster frame made on the phone. */
enum MediaKind: string
{
    case Photo = 'photo';
    case Video = 'video';
    case Poster = 'poster';

    public function label(): string
    {
        return match ($this) {
            self::Photo => 'Photo',
            self::Video => 'Video',
            self::Poster => 'Poster',
        };
    }
}
