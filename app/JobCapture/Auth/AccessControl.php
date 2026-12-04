<?php

namespace App\JobCapture\Auth;

use App\Enums\AuditAction;
use App\Models\Scopes\SiteScope;
use App\Models\TechDevice;
use App\Models\User;
use App\Security\Audit;

/**
 * Remote sign-out and lock-out. Signing a device out deletes its token, so the next API call from that phone
 * fails; captures still queued on the phone stay there until someone signs in again. Locking a person signs out
 * every device they have and keeps them out of every panel until unlocked.
 */
final class AccessControl
{
    public function __construct(
        private readonly TechRoster $roster,
        private readonly Audit $audit,
    ) {}

    public function signOutDevice(TechDevice $device, ?User $actor = null): void
    {
        $this->roster->revoke($device);

        $this->audit->log(AuditAction::DeviceSignedOut, $device, $actor?->id, [
            'site_id' => (string) $device->site_id,
            'user_id' => $device->user_id,
        ]);
    }

    public function lock(User $user, ?User $actor = null): int
    {
        $user->forceFill(['locked_at' => now()])->save();

        $devices = TechDevice::withoutGlobalScope(SiteScope::class)
            ->where('user_id', $user->id)
            ->whereNull('revoked_at')
            ->get();

        foreach ($devices as $device) {
            $this->roster->revoke($device);
        }

        // Any token not tied to a device (none today) goes too.
        $user->tokens()->delete();

        $this->audit->log(AuditAction::UserLocked, $user, $actor?->id, ['devices_signed_out' => $devices->count()]);

        return $devices->count();
    }

    public function unlock(User $user, ?User $actor = null): void
    {
        $user->forceFill(['locked_at' => null])->save();

        $this->audit->log(AuditAction::UserUnlocked, $user, $actor?->id);
    }
}
