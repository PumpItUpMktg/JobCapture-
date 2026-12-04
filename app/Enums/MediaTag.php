<?php

namespace App\Enums;

/** Before / after tag a tech puts on a photo. */
enum MediaTag: string
{
    case Before = 'before';
    case After = 'after';

    public function label(): string
    {
        return match ($this) {
            self::Before => 'Before',
            self::After => 'After',
        };
    }
}
