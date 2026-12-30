<?php
declare(strict_types=1);

// Remove hidden location data from photos and videos uploaded before uploads were cleaned.
//   php api/database/clean_stored_media.php           counts the files, changes nothing
//   php api/database/clean_stored_media.php --apply   cleans them; the originals are not kept

if (php_sapi_name() !== 'cli') {
    http_response_code(403);
    exit("CLI only\n");
}

require_once __DIR__ . '/../helpers/image_upload.php';

/** True when a JPEG or PNG carries EXIF, XMP, IPTC or text details. */
function stored_photo_has_metadata(string $bytes, string $mime): bool
{
    $markers = $mime === 'image/png'
        ? ['eXIf', 'iTXt', 'tEXt', 'zTXt']
        : ["Exif\0\0", 'http://ns.adobe.com/', "Photoshop 3.0\0"];
    foreach ($markers as $marker) {
        if (str_contains($bytes, $marker)) {
            return true;
        }
    }
    return false;
}

/** Write a cleaned copy of $path to $copy. Returns null when there is nothing to clean, false when it cannot be read. */
function clean_media_copy(string $path, string $mime, string $copy): ?bool
{
    if ($mime === 'image/jpeg' || $mime === 'image/png') {
        if (!stored_photo_has_metadata((string)file_get_contents($path), $mime)) {
            return null;
        }
        return uploaded_image_dimensions_are_safe($path, $mime)
            && save_photo_without_metadata($path, $mime, $copy)
            && @getimagesize($copy) !== false;
    }
    if (!copy($path, $copy) || !strip_media_metadata($copy, $mime)) {
        return false;
    }
    return md5_file($copy) === md5_file($path) ? null : true;
}

$apply = in_array('--apply', $argv, true);
$types = ['image/jpeg', 'image/png', 'image/webp', 'video/mp4', 'video/webm', 'video/quicktime'];
$finfo = new finfo(FILEINFO_MIME_TYPE);
$checked = 0;
$cleaned = 0;
$failed = [];

foreach ([data_images_dir(), data_media_dir()] as $root) {
    if (!is_dir($root)) {
        continue;
    }
    // List first: the loop below adds and renames files in these folders.
    $files = iterator_to_array(new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS)), false);
    foreach ($files as $file) {
        $path = $file->getPathname();
        if (!$file->isFile() || $file->isLink()) {
            continue;
        }
        $mime = (string)$finfo->file($path);
        if (!in_array($mime, $types, true)) {
            continue;
        }
        $checked++;
        // Beside the original, so the rename replaces it in one step.
        $copy = $apply ? $path . '.cleaning' : (string)tempnam(sys_get_temp_dir(), 'dm_clean');
        $result = clean_media_copy($path, $mime, $copy);
        if ($result === true && $apply) {
            // Run as root on the server, but the web server owns the uploads.
            @chmod($copy, $file->getPerms() & 0777);
            @chown($copy, $file->getOwner());
            $result = rename($copy, $path);
        }
        if (is_file($copy)) {
            unlink($copy);
        }
        if ($result === true) {
            $cleaned++;
        } elseif ($result === false) {
            $failed[] = $path;
        }
    }
}

echo "{$checked} photos and videos checked, {$cleaned} " . ($apply ? 'cleaned' : 'to clean (run again with --apply)') . "\n";
foreach ($failed as $path) {
    echo "Could not be read, left as it was: {$path}\n";
}
exit($failed === [] ? 0 : 1);
