<?php

namespace PumpItUp\CoreTenancy;

enum EntitlementStatus: string
{
    case Active = 'active';
    case Trialing = 'trialing';
    case Suspended = 'suspended';
    case Cancelled = 'cancelled';

    /** Whether the product is usable right now (suspended and cancelled are not). */
    public function grantsAccess(): bool
    {
        return $this === self::Active || $this === self::Trialing;
    }

    public function label(): string
    {
        return match ($this) {
            self::Active => 'Active',
            self::Trialing => 'Trial',
            self::Suspended => 'Suspended',
            self::Cancelled => 'Cancelled',
        };
    }
}
