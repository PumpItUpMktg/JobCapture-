<?php

namespace App\JobCapture\Auth;

use App\Enums\UserRole;
use App\Models\Membership;
use App\Models\Scopes\SiteScope;
use App\Models\Scopes\VisibleTenantScope;
use App\Models\Site;
use App\Models\TechDevice;
use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Laravel\Sanctum\PersonalAccessToken;

/**
 * Mints and verifies tech capture-device credentials (§5). A tech proves identity once with a 6-digit code
 * (emailed with the invite link) and receives a long-lived Sanctum token the phone keeps, so the device stays
 * signed in with no PIN. Each device holds exactly one token, owned by the tech's user; revoking the device or
 * locking the user deletes it, and the next API call from that phone is refused. Only hashes are stored;
 * comparisons are constant-time.
 */
final class DeviceAuthenticator
{
    public const ABILITY = 'capture';

    /**
     * Issue a fresh 6-digit login code — store only its hash + expiry, return the plaintext for delivery.
     * Replaces any outstanding code (a new request invalidates the old).
     */
    public function issueLoginCode(TechDevice $device): string
    {
        $code = str_pad((string) random_int(0, 999_999), 6, '0', STR_PAD_LEFT);

        $device->forceFill([
            'login_code_hash' => $this->hash($code),
            'login_code_expires_at' => now()->addSeconds($this->codeTtlSeconds()),
        ])->save();

        return $code;
    }

    /**
     * Trade a valid code for the device's token. Single-use: the code is cleared, and any token the device
     * held before is deleted, so only the newest sign-in works.
     */
    public function redeemLoginCode(TechDevice $device, string $code): ?string
    {
        if (! $device->isActive()
            || $device->login_code_hash === null
            || $device->login_code_expires_at === null
            || $device->login_code_expires_at->isPast()
            || ! hash_equals($device->login_code_hash, $this->hash($code))
        ) {
            return null;
        }

        $user = $this->techUser($device);
        if ($user->isLocked()) {
            return null;
        }

        $this->dropToken($device);
        $token = $user->createToken('device:'.$device->id, [self::ABILITY]);

        $device->forceFill([
            'personal_access_token_id' => $token->accessToken->getKey(),
            'token_hash' => null,
            'login_code_hash' => null,
            'login_code_expires_at' => null,
            'last_active_at' => now(),
        ])->save();

        return $token->plainTextToken;
    }

    /** The active device a token belongs to, or null (unknown, revoked, or its user locked). */
    public function resolveToken(string $token): ?TechDevice
    {
        if (trim($token) === '') {
            return null;
        }

        $device = $this->deviceForSanctumToken($token) ?? $this->adoptLegacyToken($token);
        if ($device === null || ! $device->isActive() || $device->user?->isLocked() !== false) {
            return null;
        }

        $device->forceFill(['last_active_at' => now()])->save();
        PersonalAccessToken::query()->whereKey($device->personal_access_token_id)->update(['last_used_at' => now()]);

        return $device;
    }

    /** Delete the device's token: the phone is signed out on its next call. */
    public function dropToken(TechDevice $device): void
    {
        if ($device->personal_access_token_id !== null) {
            PersonalAccessToken::query()->whereKey($device->personal_access_token_id)->delete();
        }

        $device->forceFill(['personal_access_token_id' => null, 'token_hash' => null])->save();
    }

    private function deviceForSanctumToken(string $token): ?TechDevice
    {
        $accessToken = PersonalAccessToken::findToken($token);
        if (! $accessToken instanceof PersonalAccessToken || ! $accessToken->can(self::ABILITY)) {
            return null;
        }

        // The token is the tenant: look the device up past both tenant scopes, so a web session that happens to
        // be signed in (another company's console user) can never hide or swap the device the token names.
        return TechDevice::withoutGlobalScopes([SiteScope::class, VisibleTenantScope::class])
            ->where('personal_access_token_id', $accessToken->getKey())
            ->first();
    }

    /**
     * A phone signed in before Sanctum (and not carried over by the migration, e.g. a device with no tech
     * user yet) still holds a pre-Sanctum token. Accept it once and move it into Sanctum with the same hash,
     * so nobody in the field is signed out by the upgrade.
     */
    private function adoptLegacyToken(string $token): ?TechDevice
    {
        $device = TechDevice::withoutGlobalScopes([SiteScope::class, VisibleTenantScope::class])
            ->whereNull('personal_access_token_id')
            ->where('token_hash', $this->hash($token))
            ->first();

        if ($device === null || ! $device->isActive()) {
            return null;
        }

        $user = $this->techUser($device);
        $accessToken = $user->tokens()->create([
            'name' => 'device:'.$device->id,
            'token' => $this->hash($token),
            'abilities' => [self::ABILITY],
        ]);

        $device->forceFill(['personal_access_token_id' => $accessToken->getKey(), 'token_hash' => null])->save();
        Log::info('Adopted a pre-Sanctum device token', ['device' => $device->id]);

        return $device->fresh(['user']);
    }

    /** The tech's user account, created (with a company membership) for a device from before techs had one. */
    private function techUser(TechDevice $device): User
    {
        if ($device->user !== null) {
            return $device->user;
        }

        $user = User::create([
            'name' => (string) $device->name,
            'email' => 'tech-'.strtolower((string) Str::ulid()).'@device.local',
            'role' => UserRole::Tech,
            'password' => Hash::make(Str::password(32)),
        ]);

        $site = Site::query()->withoutGlobalScopes()->find($device->site_id);
        if ($site !== null) {
            Membership::query()->firstOrCreate(
                ['user_id' => $user->id, 'account_id' => $site->account_id, 'site_id' => $site->id],
                ['role' => UserRole::Tech->value],
            );
        }

        $device->forceFill(['user_id' => $user->id])->save();
        $device->setRelation('user', $user);

        return $user;
    }

    private function codeTtlSeconds(): int
    {
        // The config value is in minutes (it was read as seconds before, so codes died after 15 seconds).
        return 60 * (int) config('jobcapture.job_capture.login_code_ttl', 15);
    }

    private function hash(string $value): string
    {
        return hash('sha256', $value);
    }
}
