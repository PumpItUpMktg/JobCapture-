<?php

use Illuminate\Support\Facades\Schedule;

// Channels come from the posting provider, never typed in: re-read every tenant's GBP / Page / Instagram
// listings daily so a new office or a dropped listing is reflected before the next share.
Schedule::command('jobcapture:sync-social-channels --all')->dailyAt('05:20')->withoutOverlapping()->onOneServer();
