<?php

namespace PumpItUp\Media;

/**
 * Removes identifying metadata from an MP4 / QuickTime (.mov) video in place, without re-encoding and without
 * moving a single byte of picture or sound.
 *
 * Phones put the recording location, the device make and model, the software and editing history in
 * metadata boxes: `udta` (Android's `©xyz` location, encoder tags), `meta` (Apple's
 * `com.apple.quicktime.location.ISO6709`, make, model) and `uuid` / `XMP_` (XMP packets). Each one found at the
 * top level or inside `moov` / `trak` / `mdia` / `minf` is turned into a `free` box of the same size with its
 * contents zeroed. Because no box changes size, every sample offset in the file stays valid, so the video plays
 * exactly as before. The creation and modification times in `mvhd`, `tkhd` and `mdhd` are zeroed too.
 *
 * Works on a file path and reads only box headers, so a large video never has to fit in memory.
 */
final class Mp4MetadataStripper
{
    /** Boxes that carry metadata and are blanked wherever they are found. */
    private const STRIP = ['udta', 'meta', 'uuid', 'XMP_'];

    /** Container boxes searched for metadata boxes. */
    private const DESCEND = ['moov', 'trak', 'mdia', 'minf'];

    /** Boxes whose creation / modification times are zeroed. */
    private const TIMESTAMPED = ['mvhd', 'tkhd', 'mdhd'];

    private const CHUNK = 1 << 20;

    /**
     * Strip the file at $path in place. Returns what was learned, or null when the file is not an MP4 /
     * QuickTime video (no `ftyp` first, or no `moov`), in which case the file must not be stored.
     */
    public function strip(string $path): ?VideoInfo
    {
        $handle = @fopen($path, 'r+b');
        if ($handle === false) {
            return null;
        }

        try {
            $stat = fstat($handle);
            $size = $stat !== false ? (int) $stat['size'] : 0;
            $first = $this->header($handle, 0, $size);
            if ($first === null || $first['type'] !== 'ftyp') {
                return null;
            }
            fseek($handle, $first['body']);
            $brand = (string) fread($handle, 4);

            $state = ['moov' => false, 'removed' => 0, 'timescale' => null, 'duration' => null, 'width' => null, 'height' => null];
            $this->walk($handle, 0, $size, $state, topLevel: true);
            if (! $state['moov']) {
                return null;
            }

            $quicktime = $brand === 'qt  ';
            $seconds = $state['timescale'] > 0 && $state['duration'] !== null
                ? (int) round($state['duration'] / $state['timescale'])
                : null;

            return new VideoInfo(
                mime: $quicktime ? 'video/quicktime' : 'video/mp4',
                extension: $quicktime ? 'mov' : 'mp4',
                durationSeconds: $seconds,
                width: $state['width'],
                height: $state['height'],
                boxesRemoved: $state['removed'],
            );
        } finally {
            fclose($handle);
        }
    }

    /**
     * @param  resource  $handle
     * @param  array{moov: bool, removed: int, timescale: ?int, duration: ?int, width: ?int, height: ?int}  $state
     */
    private function walk($handle, int $start, int $end, array &$state, bool $topLevel = false): void
    {
        $offset = $start;
        while ($offset + 8 <= $end) {
            $box = $this->header($handle, $offset, $end);
            if ($box === null) {
                return;
            }

            $type = $box['type'];
            if ($topLevel && $type === 'moov') {
                $state['moov'] = true;
            }

            if (in_array($type, self::STRIP, true)) {
                $this->blank($handle, $box);
                $state['removed']++;
            } elseif (in_array($type, self::DESCEND, true)) {
                $this->walk($handle, $box['body'], $box['end'], $state);
            } elseif (in_array($type, self::TIMESTAMPED, true)) {
                $this->readAndClearTimes($handle, $box, $state);
            }

            $offset = $box['end'];
        }
    }

    /**
     * @param  resource  $handle
     * @return array{type: string, start: int, body: int, end: int}|null
     */
    private function header($handle, int $offset, int $limit): ?array
    {
        fseek($handle, $offset);
        $raw = fread($handle, 8);
        if (! is_string($raw) || strlen($raw) < 8) {
            return null;
        }

        $size = unpack('N', substr($raw, 0, 4))[1];
        $type = substr($raw, 4, 4);
        $body = $offset + 8;

        if ($size === 1) {
            $large = fread($handle, 8);
            if (! is_string($large) || strlen($large) < 8) {
                return null;
            }
            $size = unpack('J', $large)[1];
            $body += 8;
        } elseif ($size === 0) {
            $size = $limit - $offset;
        }

        if ($size < $body - $offset || $offset + $size > $limit) {
            return null;
        }

        return ['type' => $type, 'start' => $offset, 'body' => $body, 'end' => $offset + $size];
    }

    /**
     * Turn the box into a `free` box of the same length with zeroed contents.
     *
     * @param  resource  $handle
     * @param  array{type: string, start: int, body: int, end: int}  $box
     */
    private function blank($handle, array $box): void
    {
        fseek($handle, $box['start'] + 4);
        fwrite($handle, 'free');

        fseek($handle, $box['body']);
        $remaining = $box['end'] - $box['body'];
        while ($remaining > 0) {
            $n = min($remaining, self::CHUNK);
            fwrite($handle, str_repeat("\0", $n));
            $remaining -= $n;
        }
    }

    /**
     * Zero the creation / modification times of an mvhd / tkhd / mdhd box, and read the duration (mvhd) and the
     * picture size (the first tkhd that has one).
     *
     * @param  resource  $handle
     * @param  array{type: string, start: int, body: int, end: int}  $box
     * @param  array{moov: bool, removed: int, timescale: ?int, duration: ?int, width: ?int, height: ?int}  $state
     */
    private function readAndClearTimes($handle, array $box, array &$state): void
    {
        fseek($handle, $box['body']);
        $versionByte = fread($handle, 1);
        if (! is_string($versionByte) || $versionByte === '') {
            return;
        }
        $wide = ord($versionByte) === 1;
        $timeBytes = $wide ? 8 : 4;

        // version (1) + flags (3), then creation and modification times.
        fseek($handle, $box['body'] + 4);
        fwrite($handle, str_repeat("\0", $timeBytes * 2));

        $afterTimes = $box['body'] + 4 + $timeBytes * 2;

        if ($box['type'] === 'mvhd') {
            fseek($handle, $afterTimes);
            $raw = fread($handle, 4 + $timeBytes);
            if (is_string($raw) && strlen($raw) === 4 + $timeBytes) {
                $state['timescale'] = (int) unpack('N', substr($raw, 0, 4))[1];
                $state['duration'] = (int) ($wide ? unpack('J', substr($raw, 4))[1] : unpack('N', substr($raw, 4))[1]);
            }
        }

        if ($box['type'] === 'tkhd' && $state['width'] === null && $box['end'] - $box['body'] >= 8) {
            // Width and height are the last 8 bytes, 16.16 fixed point.
            fseek($handle, $box['end'] - 8);
            $raw = fread($handle, 8);
            if (is_string($raw) && strlen($raw) === 8) {
                $width = ((int) unpack('N', substr($raw, 0, 4))[1]) >> 16;
                $height = ((int) unpack('N', substr($raw, 4, 4))[1]) >> 16;
                if ($width > 0 && $height > 0) {
                    $state['width'] = $width;
                    $state['height'] = $height;
                }
            }
        }
    }
}
