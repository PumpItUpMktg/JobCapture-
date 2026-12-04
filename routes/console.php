<?php

use Illuminate\Support\Facades\Schedule;

// Channels come from the posting provider, never typed in: re-read every tenant's GBP / Page / Instagram
// listings daily so a new office or a dropped listing is reflected before the next share.
Schedule::command('jobcapture:sync-social-channels --all')->dailyAt('05:20')->withoutOverlapping()->onOneServer();

// Joby safety net: a missed webhook never loses a job — re-pull each connected tenant's completed leads daily.
Schedule::command('jobcapture:import-joby-all --execute')->dailyAt('04:40')->withoutOverlapping()->onOneServer();

// Horizon's metrics graphs need a snapshot every five minutes.
Schedule::command('horizon:snapshot')->everyFiveMinutes()->onOneServer();

// Deleted photos and videos are kept 30 days (undo window), then their files and rows are removed for good.
Schedule::command('jobcapture:purge-media --execute')->dailyAt('03:50')->withoutOverlapping()->onOneServer();
