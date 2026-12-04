<?php

namespace App\Enums;

/** Whether the customer agreed to share the job (approved on a Joby estimate or invoice, or recorded by hand). No consent, no publish. */
enum ConsentStatus: string
{
    case Awaiting = 'awaiting';
    case Granted = 'granted';

    public function label(): string
    {
        return match ($this) {
            self::Awaiting => 'Awaiting consent',
            self::Granted => 'Consent given',
        };
    }
}
