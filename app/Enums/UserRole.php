<?php

namespace App\Enums;

use PumpItUp\CoreTenancy\ClientRole;

enum UserRole: string
{
    /** All sites, unrestricted (the platform owner). Part of the internal Super Admin tier. */
    case Admin = 'admin';

    /** The admin panel, limited to sites carrying a Membership row (else, back-compat, all sites). Internal Super Admin tier. */
    case Operator = 'operator';

    /**
     * A client company's Owner: everything inside their own company, including billing, setup and who can do
     * what. Always membership-scoped; never sees another company. Permissions are fixed (see ClientRole).
     */
    case Owner = 'owner';

    /**
     * A client company's Manager: reviews, edits, publishes and repairs jobs. Their exact permissions are the
     * Manager defaults with the company Owner's overrides applied. Was "Site Admin" ('site_admin') before.
     */
    case Manager = 'manager';

    /** The white-labeled client portal only — never the admin panel. */
    case Client = 'client';

    /**
     * A field tech — a first-class platform account that signs in ONLY to the capture PWA (via a device
     * token, no password), never a Filament panel. Holding a User row (not just a device) means the
     * identity is unified: when a client moves from Job Capture to Launchpad, promoting a tech is a role
     * change, not a new account.
     */
    case Tech = 'tech';

    /** Roles that reach the operator admin panel. */
    public function isStaff(): bool
    {
        return $this === self::Admin || $this === self::Operator;
    }

    /**
     * The internal Super Admin tier (Pump It Up team): full authority including backend corrections,
     * credential management, user administration, and tenant lifecycle. Same set as {@see isStaff()}
     * today — a named alias so capability code reads by intent, not by legacy panel-access grouping.
     */
    public function isSuperAdmin(): bool
    {
        return $this === self::Admin || $this === self::Operator;
    }

    /** A client company's Owner or Manager: the roles that operate their own company in the admin panel. */
    public function isClientAdmin(): bool
    {
        return $this === self::Owner || $this === self::Manager;
    }

    /** The client-company role this maps to, or null for Pump It Up staff and the read-only portal. */
    public function clientRole(): ?ClientRole
    {
        return match ($this) {
            self::Owner => ClientRole::Owner,
            self::Manager => ClientRole::Manager,
            self::Tech => ClientRole::Tech,
            default => null,
        };
    }

    /** Human-facing name for admin surfaces (users list, role pickers, the "viewing as" banner). */
    public function label(): string
    {
        return match ($this) {
            self::Admin, self::Operator => 'Super Admin',
            self::Owner => 'Owner',
            self::Manager => 'Manager',
            self::Client => 'Client',
            self::Tech => 'Tech',
        };
    }
}
