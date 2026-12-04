<?php

namespace App\Jobs;

use App\JobCapture\Sync\UploadFinisher;
use App\Models\CaptureUpload;
use App\Support\CurrentSite;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/** Assemble, check, clean and store a fully received phone upload (off the request). */
class ProcessCaptureUpload implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public int $timeout = 600;

    public function __construct(public readonly string $uploadId) {}

    public function handle(UploadFinisher $finisher): void
    {
        $upload = CaptureUpload::query()->withoutGlobalScopes()->find($this->uploadId);
        if ($upload === null) {
            return;
        }

        $locked = CurrentSite::id();
        CurrentSite::set($upload->site_id);
        try {
            $finisher->finish($upload);
        } finally {
            $locked !== null ? CurrentSite::set($locked) : CurrentSite::clear();
        }
    }
}
