<?php
declare(strict_types=1);

// Phones write GPS coordinates into videos. There is no video tool on the server, so the parts that can hold them
// are overwritten with zeros where they are. Nothing moves, so the video still plays and is not re-encoded.
// shortcut: data a camera hides inside the picture or sound stream itself is not found; that needs re-encoding.

// Boxes an MP4 or MOV needs for playback. Anything else at these levels is blanked.
const MP4_KEPT_BOXES = [
    'file' => ['ftyp', 'styp', 'pdin', 'moov', 'mdat', 'moof', 'mfra', 'sidx', 'ssix'],
    'moov' => ['mvhd', 'trak', 'mvex', 'iods'],
    'trak' => ['tkhd', 'tref', 'edts', 'mdia', 'tapt'],
    'mdia' => ['mdhd', 'hdlr', 'minf', 'elng'],
    'moof' => ['mfhd', 'traf'],
];
const MEDIA_MAX_ELEMENTS = 500000;
const MP4_MAX_TABLE_BYTES = 1048576;

/**
 * Blank the location and other hidden details in a video or WebP, in place.
 * Returns false, leaving the file as it was, when its structure cannot be read.
 */
function strip_media_metadata(string $path, string $mime): bool
{
    $file = @fopen($path, 'r+b');
    if ($file === false) {
        return false;
    }
    try {
        $size = (int)fstat($file)['size'];
        [$blank, $write] = match ($mime) {
            'video/mp4', 'video/quicktime' => mp4_metadata_edits($file, $size),
            'video/webm' => webm_metadata_edits($file, $size),
            'image/webp' => webp_metadata_edits($file, $size),
            default => throw new RuntimeException('Unsupported media type'),
        };
        // Overlapping ranges could otherwise make a small file cost hours of writing.
        if (array_sum($blank) > $size) {
            throw new RuntimeException('Media ranges overlap');
        }
        foreach ($blank as $offset => $length) {
            media_write($file, $offset, str_repeat("\0", $length));
        }
        foreach ($write as $offset => $bytes) {
            media_write($file, $offset, $bytes);
        }
        return true;
    } catch (RuntimeException $e) {
        return false;
    } finally {
        fclose($file);
    }
}

/** @param resource $file */
function media_read($file, int $offset, int $length): string
{
    $bytes = $length > 0 && fseek($file, $offset) === 0 ? fread($file, $length) : '';
    if (!is_string($bytes) || strlen($bytes) !== $length) {
        throw new RuntimeException('Media file ends too early');
    }
    return $bytes;
}

/** @param resource $file */
function media_write($file, int $offset, string $bytes): void
{
    if (fseek($file, $offset) !== 0 || fwrite($file, $bytes) !== strlen($bytes)) {
        throw new RuntimeException('Media file cannot be written');
    }
}

/**
 * The boxes between two offsets.
 *
 * @param resource $file
 * @return list<array{type: string, start: int, data: int, end: int}>
 */
function mp4_boxes($file, int $start, int $end): array
{
    $boxes = [];
    while ($end - $start >= 8) {
        $header = media_read($file, $start, 8);
        $length = (int)unpack('N', $header)[1];
        $data = $start + 8;
        if ($length === 1) {
            $length = (int)unpack('J', media_read($file, $data, 8))[1];
            $data += 8;
        } elseif ($length === 0) {
            $length = $end - $start;
        }
        if ($length < $data - $start || $length > $end - $start || count($boxes) >= MEDIA_MAX_ELEMENTS) {
            throw new RuntimeException('Invalid MP4 box');
        }
        $boxes[] = ['type' => substr($header, 4), 'start' => $start, 'data' => $data, 'end' => $start + $length];
        $start += $length;
    }
    return $boxes;
}

/**
 * @param resource $file
 * @return array{array<int, int>, array<int, string>} lengths to blank and bytes to write, both by offset
 */
function mp4_metadata_edits($file, int $size): array
{
    $blank = [];
    $write = [];
    $drop = static function (array $box) use (&$blank, &$write): void {
        $write[$box['start'] + 4] = 'free';
        $blank[$box['data']] = $box['end'] - $box['data'];
    };
    // Returns the boxes that stay, after marking the rest.
    $keep = static function (string $level, int $start, int $end) use ($file, $drop): array {
        $kept = [];
        foreach (mp4_boxes($file, $start, $end) as $box) {
            in_array($box['type'], MP4_KEPT_BOXES[$level], true) ? $kept[] = $box : $drop($box);
        }
        return $kept;
    };

    $videoTracks = 0;
    $droppedTracks = 0;
    $fragmented = false;
    foreach ($keep('file', 0, $size) as $top) {
        if ($top['type'] === 'moof') {
            $fragmented = true;
            $keep('moof', $top['data'], $top['end']);
        }
        if ($top['type'] !== 'moov') {
            continue;
        }
        foreach ($keep('moov', $top['data'], $top['end']) as $track) {
            if ($track['type'] !== 'trak') {
                continue;
            }
            $handler = mp4_track_handler($file, $track);
            // A timecode track (tmcd) only counts frames, so it is safe to keep.
            if (in_array($handler, ['vide', 'soun', 'tmcd'], true)) {
                $videoTracks += $handler === 'vide' ? 1 : 0;
                foreach ($keep('trak', $track['data'], $track['end']) as $part) {
                    if ($part['type'] === 'mdia') {
                        $keep('mdia', $part['data'], $part['end']);
                    }
                }
                continue;
            }
            // GPS logs are tracks of their own (GoPro, Android), and drones put them in subtitles.
            $droppedTracks++;
            foreach (mp4_sample_ranges($file, $track, $size) as $offset => $length) {
                $blank[$offset] = max($blank[$offset] ?? 0, $length);
            }
            $drop($track);
        }
    }
    if ($videoTracks === 0 || ($fragmented && $droppedTracks > 0)) {
        throw new RuntimeException('Unsupported MP4 layout');
    }
    return [$blank, $write];
}

/**
 * Follow a path of box types down from a box.
 *
 * @param resource $file
 */
function mp4_find($file, array $box, string ...$path): array
{
    foreach ($path as $type) {
        $matches = array_filter(mp4_boxes($file, $box['data'], $box['end']), static fn(array $child): bool => $child['type'] === $type);
        $box = reset($matches) ?: throw new RuntimeException("MP4 box {$type} is missing");
    }
    return $box;
}

/** @param resource $file */
function mp4_track_handler($file, array $track): string
{
    return media_read($file, mp4_find($file, $track, 'mdia', 'hdlr')['data'] + 8, 4);
}

/**
 * Where a track's samples sit in the file, as offset => length.
 *
 * @param resource $file
 * @return array<int, int>
 */
function mp4_sample_ranges($file, array $track, int $fileSize): array
{
    $tables = mp4_find($file, $track, 'mdia', 'minf', 'stbl');
    $read = static function (string $type) use ($file, $tables): string {
        $box = mp4_find($file, $tables, $type);
        if ($box['end'] - $box['data'] > MP4_MAX_TABLE_BYTES) {
            throw new RuntimeException('MP4 table is too large');
        }
        return media_read($file, $box['data'], $box['end'] - $box['data']);
    };
    $numbers = static fn(string $bytes, string $format = 'N'): array => $bytes === '' ? [] : array_values((array)unpack($format . '*', $bytes));

    $wide = in_array('co64', array_column(mp4_boxes($file, $tables['data'], $tables['end']), 'type'), true);
    $chunks = $numbers(substr($read($wide ? 'co64' : 'stco'), 8), $wide ? 'J' : 'N');
    $sizes = $numbers($read('stsz'));
    $runs = array_chunk(array_slice($numbers($read('stsc')), 2), 3);
    if (count($sizes) < 3 || ($chunks !== [] && $runs === [])) {
        throw new RuntimeException('Invalid MP4 sample tables');
    }
    $fixedSize = $sizes[1];
    $next = 3;
    $run = 0;
    $ranges = [];
    foreach ($chunks as $index => $offset) {
        while (isset($runs[$run + 1]) && $runs[$run + 1][0] <= $index + 1) {
            $run++;
        }
        $perChunk = $runs[$run][1] ?? 0;
        if ($fixedSize > 0) {
            $length = $perChunk * $fixedSize;
        } else {
            $length = array_sum(array_slice($sizes, $next, $perChunk));
            $next += $perChunk;
        }
        if ($length < 0 || $offset < 0 || $offset > $fileSize || $length > $fileSize - $offset) {
            throw new RuntimeException('MP4 samples are outside the file');
        }
        if ($length > 0) {
            $ranges[$offset] = max($ranges[$offset] ?? 0, $length);
        }
    }
    return $ranges;
}

/**
 * WebM keeps text details in Tags and files in Attachments.
 *
 * @param resource $file
 * @return array{array<int, int>, array<int, string>}
 */
function webm_metadata_edits($file, int $size): array
{
    $blank = [];
    $write = [];
    $offset = 0;
    for ($count = 0; $offset < $size; $count++) {
        if ($count >= MEDIA_MAX_ELEMENTS) {
            throw new RuntimeException('Too many WebM elements');
        }
        $head = media_read($file, $offset, min(12, $size - $offset));
        $idLength = ebml_length($head, 0, 4);
        $id = bin2hex(substr($head, 0, $idLength));
        $sizeLength = ebml_length($head, $idLength, 8);
        $value = ord($head[$idLength]) & ((1 << (8 - $sizeLength)) - 1);
        $unknown = $value === (1 << (8 - $sizeLength)) - 1;
        for ($i = 1; $i < $sizeLength; $i++) {
            $byte = ord($head[$idLength + $i]);
            $value = ($value << 8) | $byte;
            $unknown = $unknown && $byte === 0xFF;
        }
        $data = $offset + $idLength + $sizeLength;
        // Step into the Segment, and into clusters that a browser recorded without a length.
        if ($id === '18538067' || ($unknown && $id === '1f43b675')) {
            $offset = $data;
            continue;
        }
        if ($unknown || $value > $size - $data) {
            throw new RuntimeException('Invalid WebM element');
        }
        if (($id === '1254c367' || $id === '1941a469') && $value > 0) {
            if ($value === 1) {
                throw new RuntimeException('Invalid WebM element');
            }
            // One Void element fills the space, so the index entries that point here stay valid.
            $blank[$data] = $value;
            $write[$data] = $value < 9 ? "\xEC" . chr(0x80 | ($value - 2)) : "\xEC\x01" . substr(pack('J', $value - 9), 1);
        }
        $offset = $data + $value;
    }
    if ($size === 0) {
        throw new RuntimeException('Empty WebM');
    }
    return [$blank, $write];
}

/** Length in bytes of the EBML number at $at, from the position of its first set bit. */
function ebml_length(string $bytes, int $at, int $max): int
{
    $first = isset($bytes[$at]) ? ord($bytes[$at]) : 0;
    for ($length = 1; $length <= $max; $length++) {
        if ($first & (0x80 >> ($length - 1))) {
            if ($at + $length > strlen($bytes)) {
                break;
            }
            return $length;
        }
    }
    throw new RuntimeException('Invalid WebM number');
}

/**
 * @param resource $file
 * @return array{array<int, int>, array<int, string>}
 */
function webp_metadata_edits($file, int $size): array
{
    $header = media_read($file, 0, 12);
    if (!str_starts_with($header, 'RIFF') || substr($header, 8) !== 'WEBP') {
        throw new RuntimeException('Invalid WebP');
    }
    $blank = [];
    $write = [];
    for ($offset = 12, $count = 0; $size - $offset >= 8; $count++) {
        $chunk = media_read($file, $offset, 8);
        $id = substr($chunk, 0, 4);
        $length = (int)unpack('V', $chunk, 4)[1];
        if ($length > $size - $offset - 8 || $count >= MEDIA_MAX_ELEMENTS) {
            throw new RuntimeException('Invalid WebP chunk');
        }
        if ($id === 'VP8X') {
            // Clear the flags that promise EXIF and XMP chunks.
            $write[$offset + 8] = chr(ord(media_read($file, $offset + 8, 1)) & ~0x0C);
        } elseif (!in_array($id, ['VP8 ', 'VP8L', 'ALPH', 'ANIM', 'ANMF', 'ICCP'], true)) {
            $write[$offset] = 'JUNK';
            $blank[$offset + 8] = $length;
        }
        $offset += 8 + $length + $length % 2;
    }
    return [$blank, $write];
}
