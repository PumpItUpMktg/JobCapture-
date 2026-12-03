<?php

namespace App\Enums;

/**
 * What a tenant is signed up for. Job Capture is the one product today — the field-tech capture → write-up →
 * review → publish-to-their-WordPress loop. The enum stays so a second plan (a tier, an add-on) is a new case
 * and a flag flip, never a schema change.
 */
enum ProductPlan: string
{
    case JobCapture = 'job_capture';

    public function label(): string
    {
        return match ($this) {
            self::JobCapture => 'Job Capture',
        };
    }
}
