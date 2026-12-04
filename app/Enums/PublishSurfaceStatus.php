<?php

namespace App\Enums;

/** Where one surface of a job's publish stands. Failures retry with backoff, then wait in the repair view. */
enum PublishSurfaceStatus: string
{
    case Pending = 'pending';
    case Done = 'done';
    case Failed = 'failed';

    public function label(): string
    {
        return match ($this) {
            self::Pending => 'Pending',
            self::Done => 'Done',
            self::Failed => 'Failed',
        };
    }
}
