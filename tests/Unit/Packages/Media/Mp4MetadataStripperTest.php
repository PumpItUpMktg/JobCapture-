<?php

use PumpItUp\Media\Mp4MetadataStripper;
use PumpItUp\Media\Retention;

/** Copy a fixture to a temp file (the stripper works in place) and return its path. */
function videoFixture(string $name): string
{
    $path = tempnam(sys_get_temp_dir(), 'vid');
    copy(dirname(__DIR__, 3).'/fixtures/media/'.$name, $path);

    return $path;
}

/** The `mdat` box (the picture and sound) of a file. */
function mdatBox(string $bytes): string
{
    $at = strpos($bytes, 'mdat') - 4;
    $size = unpack('N', substr($bytes, $at, 4))[1];

    return substr($bytes, $at, $size);
}

it('strips the location, make and model from an iPhone-style QuickTime video and keeps it playable', function () {
    $path = videoFixture('phone-iphone.mov');
    $before = (string) file_get_contents($path);
    expect($before)->toContain('+51.5007-000.1246')->toContain('iPhone 15')->toContain('com.apple.quicktime.location');

    $info = (new Mp4MetadataStripper)->strip($path);
    $after = (string) file_get_contents($path);

    expect($info)->not->toBeNull()
        ->and($info->mime)->toBe('video/quicktime')
        ->and($info->extension)->toBe('mov')
        ->and($info->durationSeconds)->toBe(2)
        ->and([$info->width, $info->height])->toBe([64, 48])
        ->and($info->boxesRemoved)->toBeGreaterThan(0)
        ->and($after)->not->toContain('51.5007')->not->toContain('iPhone')->not->toContain('Apple')
        ->not->toContain('com.apple.quicktime')->not->toContain('Lavf')
        // Same length, picture data untouched: nothing moved, so every sample offset still holds.
        ->and(strlen($after))->toBe(strlen($before))
        ->and(mdatBox($after))->toBe(mdatBox($before));
});

it('strips the 3GPP location and user data from an Android-style MP4', function () {
    $path = videoFixture('phone-android.mp4');
    $before = (string) file_get_contents($path);
    expect($before)->toContain('loci')->toContain('udta');

    $info = (new Mp4MetadataStripper)->strip($path);
    $after = (string) file_get_contents($path);

    expect($info?->mime)->toBe('video/mp4')
        ->and($info?->extension)->toBe('mp4')
        ->and($after)->not->toContain('loci')->not->toContain('udta')->not->toContain('Lavf')
        ->and(strlen($after))->toBe(strlen($before));
});

it('zeroes the recording time', function () {
    $path = videoFixture('phone-iphone.mov');
    (new Mp4MetadataStripper)->strip($path);
    $bytes = (string) file_get_contents($path);
    $mvhd = strpos($bytes, 'mvhd');

    // version/flags (4) then creation + modification (4 + 4) on a version 0 box.
    expect(substr($bytes, $mvhd + 8, 8))->toBe(str_repeat("\0", 8));
});

it('refuses anything that is not an MP4 or QuickTime video', function (string $bytes) {
    $path = tempnam(sys_get_temp_dir(), 'vid');
    file_put_contents($path, $bytes);

    expect((new Mp4MetadataStripper)->strip($path))->toBeNull()
        ->and(file_get_contents($path))->toBe($bytes);
})->with([
    'a JPEG' => fn () => tinyJpeg(),
    'random bytes' => fn () => random_bytes(64),
    'an ftyp with no moov' => fn () => pack('N', 16).'ftypisom'.pack('N', 0).'isom',
    'empty' => fn () => '',
]);

it('purges only what was deleted more than 30 days ago', function () {
    $now = new DateTimeImmutable('2026-12-04 12:00:00');

    expect(Retention::PURGE_AFTER_DAYS)->toBe(30)
        ->and(Retention::cutoff($now)->format('Y-m-d H:i:s'))->toBe('2026-11-04 12:00:00');
});
