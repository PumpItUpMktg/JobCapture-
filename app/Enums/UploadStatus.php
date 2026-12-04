<?php

namespace App\Enums;

/** Where a resumable phone upload stands. */
enum UploadStatus: string
{
    /** Chunks are still arriving. */
    case Receiving = 'receiving';
    /** Every byte is in; the file is being checked, cleaned and stored. */
    case Processing = 'processing';
    /** Stored as media. */
    case Completed = 'completed';
    /** Refused (checksum mismatch, not a photo or video, photo limit reached). `error` says why. */
    case Failed = 'failed';

    public function isFinal(): bool
    {
        return $this === self::Completed || $this === self::Failed;
    }
}
