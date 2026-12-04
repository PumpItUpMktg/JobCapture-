<?php

use App\Filament\Console\Pages\TeamDevices;
use App\JobCapture\Auth\AccessControl;
use App\JobCapture\Auth\DeviceAuthenticator;
use App\JobCapture\Auth\TechProvisioner;
use App\Mail\TechCaptureInviteMail;
use App\Models\Account;
use App\Models\Membership;
use App\Models\Site;
use App\Models\TechDevice;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\Mail;
use Laravel\Sanctum\PersonalAccessToken;
use Livewire\Livewire;

/** A company with a site and an Owner. */
function accessCompany(): array
{
    $account = Account::factory()->create();
    $site = Site::factory()->create(['account_id' => $account->id]);
    $owner = User::factory()->owner()->create();
    Membership::create(['user_id' => $owner->id, 'account_id' => $account->id, 'role' => 'owner']);

    return [$account, $site, $owner];
}

/** Sign a device in through the API the phone uses, returning its bearer token. */
function signInDevice(TechDevice $device): string
{
    $code = test()->postJson('/capture/api/auth/request-code', ['device' => $device->id])->assertOk()->json('code');

    return (string) test()->postJson('/capture/api/auth/redeem', ['device' => $device->id, 'code' => $code])
        ->assertOk()->json('token');
}

it('turns an emailed invite into a Sanctum token that keeps the phone signed in', function () {
    Mail::fake();
    [, $site] = accessCompany();

    $device = app(TechProvisioner::class)->provision($site->id, 'Mike R.', null, 'mike@example.com')['device'];
    Mail::assertSent(TechCaptureInviteMail::class);

    $token = signInDevice($device);
    $device->refresh();

    expect($device->personal_access_token_id)->not->toBeNull()
        ->and(PersonalAccessToken::findToken($token)?->tokenable_id)->toBe($device->user_id);

    $this->travel(90)->days();
    $this->getJson('/capture/api/jobs', ['Authorization' => 'Bearer '.$token])->assertOk();
});

it('keeps a phone signed in from before Sanctum working, and moves it over', function () {
    [, $site] = accessCompany();
    $device = TechDevice::factory()->create(['site_id' => $site->id, 'token_hash' => hash('sha256', 'old-phone-token')]);

    $this->getJson('/capture/api/jobs', ['Authorization' => 'Bearer old-phone-token'])->assertOk();

    $device->refresh();
    expect($device->personal_access_token_id)->not->toBeNull()
        ->and($device->token_hash)->toBeNull()
        ->and($device->user?->companyAccount()?->id)->toBe($site->account_id);

    $this->getJson('/capture/api/jobs', ['Authorization' => 'Bearer old-phone-token'])->assertOk();
});

it('signs one device out remotely: its next call fails, others keep working', function () {
    [, $site, $owner] = accessCompany();
    $provisioner = app(TechProvisioner::class);
    $a = $provisioner->provision($site->id, 'Tech A')['device'];
    $b = $provisioner->provision($site->id, 'Tech B')['device'];
    $tokenA = signInDevice($a);
    $tokenB = signInDevice($b);

    app(AccessControl::class)->signOutDevice($a->fresh(), $owner);

    $this->getJson('/capture/api/jobs', ['Authorization' => 'Bearer '.$tokenA])->assertUnauthorized();
    $this->getJson('/capture/api/jobs', ['Authorization' => 'Bearer '.$tokenB])->assertOk();
    expect(PersonalAccessToken::query()->count())->toBe(1);
});

it('locks a person out: every device signed out, no new sign-in, no panel', function () {
    [, $site, $owner] = accessCompany();
    $device = app(TechProvisioner::class)->provision($site->id, 'Tech A')['device'];
    $token = signInDevice($device);
    $tech = $device->user;

    app(AccessControl::class)->lock($tech, $owner);

    $this->getJson('/capture/api/jobs', ['Authorization' => 'Bearer '.$token])->assertUnauthorized();
    expect(TechDevice::query()->withoutGlobalScopes()->find($device->id)->revoked_at)->not->toBeNull();

    // Even reactivated, a locked person can't redeem a code.
    $auth = app(DeviceAuthenticator::class);
    $device->refresh()->forceFill(['revoked_at' => null])->save();
    expect($auth->redeemLoginCode($device->fresh(), $auth->issueLoginCode($device)))->toBeNull();

    $manager = User::factory()->manager()->create();
    app(AccessControl::class)->lock($manager);
    expect($manager->fresh()->canAccessPanel(Filament::getPanel('admin')))->toBeFalse();

    app(AccessControl::class)->unlock($manager);
    expect($manager->fresh()->canAccessPanel(Filament::getPanel('admin')))->toBeTrue();
});

it('rate limits sign-in attempts per device', function () {
    $device = TechDevice::factory()->create();

    foreach (range(1, 5) as $i) {
        $this->postJson('/capture/api/auth/redeem', ['device' => $device->id, 'code' => '000000'])->assertUnauthorized();
    }

    $this->postJson('/capture/api/auth/redeem', ['device' => $device->id, 'code' => '000000'])->assertStatus(429);
});

it('rate limits the capture API per device', function () {
    config()->set('jobcapture.rate_limits.api_per_minute', 3);
    [, $site] = accessCompany();
    $token = signInDevice(app(TechProvisioner::class)->provision($site->id, 'Tech A')['device']);

    foreach (range(1, 3) as $i) {
        $this->getJson('/capture/api/jobs', ['Authorization' => 'Bearer '.$token])->assertOk();
    }

    $this->getJson('/capture/api/jobs', ['Authorization' => 'Bearer '.$token])->assertStatus(429);
});

it('keeps a sign-in code valid for its full lifetime in minutes', function () {
    $device = TechDevice::factory()->create();
    $auth = app(DeviceAuthenticator::class);

    $code = $auth->issueLoginCode($device);
    $this->travel(10)->minutes();
    expect($auth->redeemLoginCode($device->fresh(), $code))->toBeString();

    $code = $auth->issueLoginCode($device->fresh());
    $this->travel(16)->minutes();
    expect($auth->redeemLoginCode($device->fresh(), $code))->toBeNull();
});

it('lets an Owner manage their own devices and people, not another company’s', function () {
    [, $site, $owner] = accessCompany();
    [, $otherSite] = accessCompany();
    $mine = app(TechProvisioner::class)->provision($site->id, 'Mine')['device'];
    $theirs = app(TechProvisioner::class)->provision($otherSite->id, 'Theirs')['device'];
    $mineToken = signInDevice($mine);
    $theirToken = signInDevice($theirs);

    $this->actingAs($owner);
    expect(TeamDevices::canAccess())->toBeTrue();

    $page = new TeamDevices;
    $page->mount();
    $page->signOut($theirs->id);
    $page->lock($theirs->user_id);
    $page->signOut($mine->id);
    // Read the page as the Owner before the API calls below, which make the phone's tech the request user.
    $people = collect($page->people)->pluck('name');

    $this->getJson('/capture/api/jobs', ['Authorization' => 'Bearer '.$theirToken])->assertOk();
    $this->getJson('/capture/api/jobs', ['Authorization' => 'Bearer '.$mineToken])->assertUnauthorized();
    expect($theirs->user->fresh()->isLocked())->toBeFalse()
        ->and($people)->toContain('Mine')->not->toContain('Theirs');
});

it('never lets a Manager lock an Owner, or anyone lock themselves', function () {
    [$account, , $owner] = accessCompany();
    $manager = User::factory()->manager()->create();
    Membership::create(['user_id' => $manager->id, 'account_id' => $account->id, 'role' => 'manager']);

    $this->actingAs($manager);
    $page = new TeamDevices;
    $page->mount();
    $page->lock($owner->id);
    $page->lock($manager->id);

    expect($owner->fresh()->isLocked())->toBeFalse()
        ->and($manager->fresh()->isLocked())->toBeFalse();
});

it('keeps Techs out of the devices screen', function () {
    [, $site] = accessCompany();
    $tech = app(TechProvisioner::class)->provision($site->id, 'Tech A')['device']->user;

    $this->actingAs($tech);
    expect(TeamDevices::canAccess())->toBeFalse();
});

it('renders the devices screen', function () {
    [, $site, $owner] = accessCompany();
    app(TechProvisioner::class)->provision($site->id, 'Visible Tech');
    $this->actingAs($owner);
    Filament::setCurrentPanel(Filament::getPanel('admin'));

    Livewire::test(TeamDevices::class)->assertSee('Visible Tech')->assertOk();
});
