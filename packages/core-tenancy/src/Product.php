<?php

namespace PumpItUp\CoreTenancy;

/**
 * The Pump It Up products a client company can be entitled to. One account holds one entitlement row per
 * product, so moving a Job Capture client onto Launchpad is adding a row, never moving data.
 */
enum Product: string
{
    case JobCapture = 'job_capture';
    case Launchpad = 'launchpad';

    public function label(): string
    {
        return match ($this) {
            self::JobCapture => 'Job Capture',
            self::Launchpad => 'Launchpad',
        };
    }
}
