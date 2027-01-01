<?php
declare(strict_types=1);

// Location data hidden in uploaded videos and photos. Builds tiny files by hand, so it needs no ffmpeg.
// Run: php api/tests/media_metadata_test.php

require_once __DIR__ . '/../helpers/image_upload.php';

$failures = 0;
function check(bool $ok, string $what): void
{
    global $failures;
    if (!$ok) $failures++;
    echo ($ok ? 'PASS' : 'FAIL') . ": {$what}\n";
}

const SECRET = '+42.8864-078.8784/GPS-SECRET';
$dir = sys_get_temp_dir() . '/dm_media_' . bin2hex(random_bytes(4));
mkdir($dir);
register_shutdown_function(static function () use ($dir): void {
    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS),
        RecursiveIteratorIterator::CHILD_FIRST) as $entry) {
        $entry->isDir() ? rmdir((string)$entry) : unlink((string)$entry);
    }
    rmdir($dir);
});

function box(string $type, string $data): string
{
    return pack('N', strlen($data) + 8) . $type . $data;
}

/** One track whose single chunk holds two samples. */
function track(string $handler, int $chunkOffset, int $sampleSize, string $extra = ''): string
{
    $stbl = box('stbl', box('stsd', str_repeat("\0", 8))
        . box('stsc', pack('N5', 0, 1, 1, 2, 1))
        . box('stsz', pack('N3', 0, $sampleSize, 2))
        . box('stco', pack('N3', 0, 1, $chunkOffset)));
    return box('trak', box('tkhd', str_repeat("\0", 84))
        . box('mdia', box('mdhd', str_repeat("\0", 24))
            . box('hdlr', str_repeat("\0", 8) . $handler . str_repeat("\0", 13))
            . box('minf', $stbl))
        . $extra);
}

function strip(string $bytes, string $mime): ?string
{
    global $dir;
    $path = $dir . '/strip.bin';
    file_put_contents($path, $bytes);
    $ok = strip_media_metadata($path, $mime);
    clearstatcache();
    $after = (string)file_get_contents($path);
    check($ok || $after === $bytes, 'a refused file is left as it was');
    return $ok ? $after : null;
}

// --- MP4 / MOV ---
$ftyp = box('ftyp', 'isom' . pack('N', 0));
$frames = 'VIDEO-FRAMES-HERE';
$gpsSamples = str_pad(SECRET, 40, '!');
$mdat = box('mdat', $frames . $gpsSamples);
$framesAt = strlen($ftyp) + 8;
$videoTrack = track('vide', $framesAt, 8, box('udta', box("\xA9xyz", SECRET)));
$gpsTrack = track('meta', $framesAt + strlen($frames), 20);
$moov = box('moov', box('mvhd', str_repeat("\0", 100)) . $videoTrack . $gpsTrack
    . box('udta', box("\xA9xyz", SECRET)) . box('meta', SECRET));
$phoneVideo = $ftyp . $mdat . $moov . box('uuid', SECRET) . box('free', SECRET);

$clean = strip($phoneVideo, 'video/mp4');
check($clean !== null && !str_contains($clean, 'GPS-SECRET'), 'every copy of the location is gone from a phone video');
check($clean !== null && strlen($clean) === strlen($phoneVideo), 'the file keeps its length, so frame offsets still work');
check($clean !== null && str_contains($clean, $frames . str_repeat("\0", 40)), 'frames stay and only the GPS samples are blanked');
check($clean !== null && substr_count($clean, 'trak') === 1, 'the GPS track is dropped and the video track stays');
check($clean !== null && strip($clean, 'video/quicktime') === $clean, 'cleaning twice changes nothing');

// Editors and recorders add a timecode track, which only counts frames, and may save the video in fragments.
$fragmented = $ftyp . box('moov', $videoTrack . track('tmcd', $framesAt, 4) . box('udta', box("\xA9xyz", SECRET)))
    . box('moof', box('mfhd', str_repeat("\0", 8))) . $mdat;
$clean = strip($fragmented, 'video/mp4');
check($clean !== null && substr_count($clean, 'trak') === 2 && !str_contains($clean, "\xA9xyz") && str_contains($clean, $frames),
    'a fragmented video with a timecode track is accepted and cleaned');

foreach ([
    'cut off half way' => substr($phoneVideo, 0, -40),
    'without a video track' => $ftyp . $mdat . box('moov', $gpsTrack),
    'with GPS samples outside the file' => $ftyp . $mdat . box('moov', $videoTrack . track('meta', 90000000, 20)),
    'with a fragmented GPS track' => $ftyp . $mdat . $moov . box('moof', ''),
    'with a zero-length loop' => $ftyp . pack('N', 4) . 'moov',
    'that is not a video' => 'not a video at all',
] as $what => $bytes) {
    check(strip($bytes, 'video/mp4') === null, "a video {$what} is refused");
}
// 200,000 chunks that each blank the whole file would tie up the server.
$bomb = box('trak', box('mdia', box('hdlr', str_repeat("\0", 8) . 'meta') . box('minf', box('stbl',
    box('stsc', pack('N5', 0, 1, 1, 1, 1)) . box('stsz', pack('N3', 0, 500000, 200000))
    . box('stco', pack('N2', 0, 200000) . implode('', array_map(static fn($i) => pack('N', $i), range(1, 200000))))))));
$started = microtime(true);
check(strip($ftyp . $mdat . box('moov', $videoTrack . $bomb), 'video/mp4') === null && microtime(true) - $started < 3,
    'overlapping GPS chunks are refused quickly');

// --- WebM ---
$ebml = "\x1A\x45\xDF\xA3\x80";
$tags = "\x12\x54\xC3\x67" . chr(0x80 | strlen(SECRET)) . SECRET;
$cluster = "\x1F\x43\xB6\x75\xFF" . "\xE7\x81\x00" . "\xA3\x86FRAMES"; // unknown length, as browsers record
$webm = $ebml . "\x18\x53\x80\x67\x01\xFF\xFF\xFF\xFF\xFF\xFF\xFF" . $cluster . $tags;
$clean = strip($webm, 'video/webm');
check($clean !== null && !str_contains($clean, 'GPS-SECRET') && str_contains($clean, 'FRAMES') && strlen($clean) === strlen($webm),
    'a WebM loses its tags and keeps its frames');
check(strip(substr($webm, 0, -5), 'video/webm') === null, 'a cut-off WebM is refused');
$fixture = (string)file_get_contents(__DIR__ . '/fixtures/review-video.webm');
check(strip($fixture, 'video/webm') !== null, 'a real WebM is accepted');

// --- Animated WebP, which GD cannot redraw ---
$chunk = static fn(string $id, string $data): string => $id . pack('V', strlen($data)) . $data . (strlen($data) % 2 ? "\0" : '');
$body = 'WEBP' . $chunk('VP8X', "\x0E\0\0\0" . str_repeat("\0", 6)) . $chunk('ANIM', str_repeat("\0", 6))
    . $chunk('EXIF', SECRET) . $chunk('XMP ', SECRET . '!');
$webp = 'RIFF' . pack('V', strlen($body)) . $body;
file_put_contents($dir . '/anim.webp', $webp);
check(save_photo_without_metadata($dir . '/anim.webp', 'image/webp', $dir . '/anim-out.webp')
    && !str_contains((string)file_get_contents($dir . '/anim-out.webp'), 'GPS-SECRET')
    && ord(((string)file_get_contents($dir . '/anim-out.webp'))[20]) === 0x02,
    'an animated WebP is saved without its location');

// --- Cleaning files that are already stored ---
$uploads = $dir . '/uploads';
mkdir($uploads . '/images', 0755, true);
mkdir($uploads . '/media/review-images', 0755, true);
ob_start();
imagejpeg(imagecreatetruecolor(40, 20));
$plainJpeg = (string)ob_get_clean();
$exif = "Exif\0\0MM\0*\0\0\0\x08\0\x01\x01\x12\0\x03\0\0\0\x01\0\x06\0\0\0\0\0\0GPS-SECRET";
$gpsJpeg = substr($plainJpeg, 0, 2) . "\xFF\xE1" . pack('n', strlen($exif) + 2) . $exif . substr($plainJpeg, 2);
$stored = [
    'images/img_u1_old.jpg' => $gpsJpeg,
    'images/img_u1_clean.jpg' => $plainJpeg,
    'images/img_u1_broken.jpg' => substr($gpsJpeg, 0, 60),
    'images/notes.txt' => 'leave me',
    'media/review-images/review_u1_old.mp4' => $phoneVideo,
];
foreach ($stored as $name => $bytes) file_put_contents("{$uploads}/{$name}", $bytes);
$run = static function (string $flag = '') use ($uploads): array {
    putenv('DATA_UPLOADS_DIR=' . $uploads);
    exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/../database/clean_stored_media.php') . " {$flag} 2>&1", $lines, $code);
    clearstatcache();
    return [implode("\n", $lines), $code];
};
$read = static fn(string $name): string => (string)file_get_contents("{$uploads}/{$name}");

[$out, $code] = $run();
check(str_contains($out, '2 to clean') && array_filter($stored, static fn($bytes, $name) => $read($name) !== $bytes, ARRAY_FILTER_USE_BOTH) === [],
    'a trial run counts the files and changes none');
[$out, $code] = $run('--apply');
check(str_contains($out, '2 cleaned'), 'the real run cleans them');
check(!str_contains($read('images/img_u1_old.jpg'), 'GPS-SECRET')
    && array_slice((array)getimagesize("{$uploads}/images/img_u1_old.jpg"), 0, 2) === [20, 40], 'an old photo loses its location and stays upright');
check(!str_contains($read('media/review-images/review_u1_old.mp4'), 'GPS-SECRET')
    && str_contains($read('media/review-images/review_u1_old.mp4'), $frames), 'an old video loses its location and keeps its frames');
check($read('images/img_u1_clean.jpg') === $plainJpeg && $read('images/notes.txt') === 'leave me', 'clean files and other files are untouched');
check($code === 1 && str_contains($out, 'img_u1_broken.jpg') && $read('images/img_u1_broken.jpg') === $stored['images/img_u1_broken.jpg'],
    'a photo that cannot be read is named and left alone');
[$out] = $run('--apply');
check(str_contains($out, '0 cleaned'), 'a second run finds nothing to do');
check(count(glob($uploads . '/{images,media/review-images}/*', GLOB_BRACE) ?: []) === count($stored), 'no temporary files are left behind');

echo $failures === 0 ? "All media metadata tests passed\n" : "{$failures} failed\n";
exit($failures === 0 ? 0 : 1);
