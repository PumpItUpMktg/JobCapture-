<?php

use App\Enums\JobStatus;
use App\Enums\MediaKind;
use App\Enums\MediaTag;
use App\JobCapture\Auth\DeviceAuthenticator;
use App\Jobs\EnhanceJob;
use App\Jobs\ResolveJobGeography;
use App\Models\CaptureUpload;
use App\Models\Job;
use App\Models\Media;
use App\Models\TechDevice;
use App\Publishing\TenantStorage;
use App\Support\CurrentSite;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;

beforeEach(function (): void {
    Storage::fake('r2');
    Queue::fake([ResolveJobGeography::class, EnhanceJob::class]); // uploads still process (sync queue)
    $this->device = TechDevice::factory()->create();
    $this->token = syncToken($this->device);
});

afterEach(fn () => CurrentSite::clear());

function syncToken(TechDevice $device): string
{
    $auth = app(DeviceAuthenticator::class);
    $code = $auth->issueLoginCode($device); // before fresh(): the reloaded device must carry the new code

    return (string) $auth->redeemLoginCode($device->fresh(), $code);
}

/** Send one raw chunk the way the phone does. */
function sendChunk(string $token, string $uploadId, int $offset, string $bytes): TestResponse
{
    return test()->call('PATCH', '/capture/api/uploads/'.$uploadId, [], [], [], [
        'HTTP_AUTHORIZATION' => 'Bearer '.$token,
        'HTTP_UPLOAD_OFFSET' => (string) $offset,
        'HTTP_ACCEPT' => 'application/json',
        'CONTENT_TYPE' => 'application/offset+octet-stream',
    ], $bytes);
}

function syncJob(TechDevice $device, string $token, string $key = 'phone-job-1'): string
{
    return (string) test()->withToken($token)->withHeader('Idempotency-Key', $key)
        ->postJson('/capture/api/jobs', ['raw_description' => 'Replaced a sump pump.'])->json('id');
}

test('re-sending the same job never creates a duplicate', function () {
    $first = $this->withToken($this->token)->withHeader('Idempotency-Key', 'phone-job-1')
        ->postJson('/capture/api/jobs', ['raw_description' => 'Replaced a sump pump.'])
        ->assertCreated()->assertJson(['replayed' => false, 'client_ref' => 'phone-job-1']);

    $this->withToken($this->token)->withHeader('Idempotency-Key', 'phone-job-1')
        ->postJson('/capture/api/jobs', ['raw_description' => 'Replaced a sump pump.'])
        ->assertOk()->assertJson(['id' => $first->json('id'), 'replayed' => true]);

    // The key can also travel in the body.
    $this->withToken($this->token)->postJson('/capture/api/jobs', ['raw_description' => 'x', 'client_ref' => 'phone-job-1'])
        ->assertOk()->assertJson(['id' => $first->json('id')]);

    $this->withToken($this->token)->withHeader('Idempotency-Key', 'phone-job-2')
        ->postJson('/capture/api/jobs', ['raw_description' => 'Another job.'])->assertCreated();

    expect(Job::withoutGlobalScopes()->where('site_id', $this->device->site_id)->count())->toBe(2);

    // Keys are per company: another tenant's phone using the same key gets its own job.
    CurrentSite::clear(); // the last request left the first company locked
    $other = TechDevice::factory()->create();
    $this->withToken(syncToken($other))->withHeader('Idempotency-Key', 'phone-job-1')
        ->postJson('/capture/api/jobs', ['raw_description' => 'Elsewhere.'])->assertCreated();
});

test('a photo arrives in chunks, re-sent chunks are not duplicated, and it lands as tagged media', function () {
    $jobId = syncJob($this->device, $this->token);
    $photo = tinyJpeg(40, 30);
    $register = fn () => $this->withToken($this->token)->postJson("/capture/api/jobs/{$jobId}/uploads", [
        'upload_key' => 'photo-1', 'kind' => 'photo', 'tag' => 'before', 'filename' => 'IMG_0001.JPG',
        'size' => strlen($photo), 'sha256' => hash('sha256', $photo),
    ]);

    $upload = $register()->assertCreated()->assertJson(['offset' => 0, 'status' => 'receiving'])->json();
    $register()->assertOk()->assertJson(['id' => $upload['id']]); // re-registering returns the same upload

    [$a, $b, $c] = str_split($photo, (int) ceil(strlen($photo) / 3));
    sendChunk($this->token, $upload['id'], 0, $a)->assertOk()->assertJson(['result' => 'accepted', 'offset' => strlen($a)]);
    sendChunk($this->token, $upload['id'], 0, $a)->assertOk()->assertJson(['result' => 'duplicate', 'offset' => strlen($a)]);
    sendChunk($this->token, $upload['id'], strlen($a) + strlen($b), $c)->assertStatus(409)->assertJson(['offset' => strlen($a)]);
    sendChunk($this->token, $upload['id'], strlen($a), $b)->assertOk();
    sendChunk($this->token, $upload['id'], strlen($a) + strlen($b), $c)->assertOk()->assertJson(['status' => 'completed']);

    $media = Media::query()->withoutGlobalScopes()->where('job_capture_id', $jobId)->sole();
    expect($media->kind)->toBe(MediaKind::Photo)
        ->and($media->tag)->toBe(MediaTag::Before)
        ->and($media->r2_key)->toStartWith(app(TenantStorage::class)->prefixForSiteId($this->device->site_id).'/jobs/'.$jobId.'/')
        ->and(CaptureUpload::query()->withoutGlobalScopes()->find($upload['id'])->media_id)->toBe($media->id)
        ->and(Storage::disk('r2')->allFiles(app(TenantStorage::class)->prefixForSiteId($this->device->site_id).'/uploads'))->toBe([]); // chunks cleaned up

    // A chunk re-sent after completion is still just acknowledged.
    sendChunk($this->token, $upload['id'], 0, $a)->assertOk()->assertJson(['result' => 'duplicate', 'status' => 'completed']);
});

test('an upload interrupted mid-file resumes from the last chunk, and a video is stripped on arrival', function () {
    $jobId = syncJob($this->device, $this->token);
    $video = (string) file_get_contents(dirname(__DIR__, 2).'/fixtures/media/phone-iphone.mov');
    $id = $this->withToken($this->token)->postJson("/capture/api/jobs/{$jobId}/uploads", [
        'upload_key' => 'video-1', 'kind' => 'video', 'tag' => 'after', 'size' => strlen($video), 'sha256' => hash('sha256', $video),
    ])->assertCreated()->json('id');

    $chunks = str_split($video, 1000);
    sendChunk($this->token, $id, 0, $chunks[0])->assertOk();
    sendChunk($this->token, $id, 1000, $chunks[1])->assertOk();
    // The connection drops here. The phone comes back and asks where to resume.
    $offset = $this->withToken($this->token)->getJson('/capture/api/uploads/'.$id)->assertOk()
        ->assertJson(['status' => 'receiving'])->json('offset');
    expect($offset)->toBe(2000);

    foreach (array_slice($chunks, 2) as $chunk) {
        sendChunk($this->token, $id, $offset, $chunk)->assertOk();
        $offset += strlen($chunk);
    }

    $media = Media::query()->withoutGlobalScopes()->where('job_capture_id', $jobId)->sole();
    expect($this->withToken($this->token)->getJson('/capture/api/uploads/'.$id)->json('status'))->toBe('completed')
        ->and($media->kind)->toBe(MediaKind::Video)
        ->and($media->tag)->toBe(MediaTag::After)
        ->and((string) Storage::disk('r2')->get($media->r2_key))->not->toContain('51.5007')->not->toContain('iPhone');
});

test('a file that does not match its checksum fails and stores nothing', function () {
    $jobId = syncJob($this->device, $this->token);
    $photo = tinyJpeg();
    $id = $this->withToken($this->token)->postJson("/capture/api/jobs/{$jobId}/uploads", [
        'upload_key' => 'p', 'kind' => 'photo', 'size' => strlen($photo), 'sha256' => str_repeat('0', 64),
    ])->json('id');

    sendChunk($this->token, $id, 0, $photo)->assertOk()->assertJson(['status' => 'failed'])
        ->assertJsonPath('error', 'The file checksum does not match; send the file again.');
    expect(Media::query()->withoutGlobalScopes()->where('job_capture_id', $jobId)->exists())->toBeFalse();
});

test('a fourth photo is refused, and an oversize chunk is turned away', function () {
    $jobId = syncJob($this->device, $this->token);
    Job::withoutGlobalScopes()->find($jobId)->update(['photos' => [['r2_key' => 'a'], ['r2_key' => 'b'], ['r2_key' => 'c']]]);
    $photo = tinyJpeg();
    $id = $this->withToken($this->token)->postJson("/capture/api/jobs/{$jobId}/uploads", [
        'upload_key' => 'p4', 'kind' => 'photo', 'size' => strlen($photo),
    ])->json('id');
    sendChunk($this->token, $id, 0, $photo)->assertOk()->assertJson(['status' => 'failed']);

    config(['jobcapture.media.max_chunk_mb' => 1]);
    $big = str_repeat('x', 1024 * 1024 + 1);
    $bigId = $this->withToken($this->token)->postJson("/capture/api/jobs/{$jobId}/uploads", [
        'upload_key' => 'big', 'kind' => 'video', 'size' => strlen($big),
    ])->json('id');
    sendChunk($this->token, $bigId, 0, $big)->assertStatus(413);
    sendChunk($this->token, $bigId, 0, 'abc')->assertOk(); // a chunk within the limit is taken
    $this->withToken($this->token)->call('PATCH', '/capture/api/uploads/'.$bigId, [], [], [], ['HTTP_AUTHORIZATION' => 'Bearer '.$this->token], 'x')
        ->assertStatus(400);
});

test('the status endpoint shows the job\'s review state and each upload\'s progress', function () {
    $jobId = syncJob($this->device, $this->token);
    $photo = tinyJpeg();
    $id = $this->withToken($this->token)->postJson("/capture/api/jobs/{$jobId}/uploads", [
        'upload_key' => 'p', 'kind' => 'photo', 'size' => strlen($photo),
    ])->json('id');

    $this->withToken($this->token)->getJson("/capture/api/jobs/{$jobId}/status")->assertOk()
        ->assertJson(['id' => $jobId, 'client_ref' => 'phone-job-1', 'status' => 'captured', 'review' => 'in_review', 'all_uploaded' => false])
        ->assertJsonPath('uploads.0.offset', 0);

    sendChunk($this->token, $id, 0, $photo);
    Job::withoutGlobalScopes()->find($jobId)->update(['status' => JobStatus::Rejected, 'reject_reason' => 'Add an after photo']);

    $this->withToken($this->token)->getJson("/capture/api/jobs/{$jobId}/status")->assertOk()
        ->assertJson(['review' => 'rejected', 'reject_reason' => 'Add an after photo', 'photo_count' => 1, 'all_uploaded' => true])
        ->assertJsonPath('uploads.0.status', 'completed');
});

test('a tech never sees or uploads to another tech\'s or another company\'s job', function () {
    $jobId = syncJob($this->device, $this->token);
    $id = $this->withToken($this->token)->postJson("/capture/api/jobs/{$jobId}/uploads", [
        'upload_key' => 'p', 'kind' => 'photo', 'size' => 10,
    ])->json('id');

    CurrentSite::clear(); // the last request left this company locked
    $sameCompany = TechDevice::factory()->create(['site_id' => $this->device->site_id]);
    $otherCompany = TechDevice::factory()->create();
    $tokens = [syncToken($sameCompany), syncToken($otherCompany)];
    foreach ($tokens as $token) {
        $this->withToken($token)->getJson("/capture/api/jobs/{$jobId}/status")->assertNotFound();
        $this->withToken($token)->postJson("/capture/api/jobs/{$jobId}/uploads", ['upload_key' => 'x', 'kind' => 'photo', 'size' => 1])->assertNotFound();
        $this->withToken($token)->getJson('/capture/api/uploads/'.$id)->assertNotFound();
        sendChunk($token, $id, 0, 'abc')->assertNotFound();
    }

    $this->withoutToken()->getJson("/capture/api/jobs/{$jobId}/status")->assertUnauthorized();
});
