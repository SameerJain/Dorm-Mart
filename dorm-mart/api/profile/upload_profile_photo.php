<?php
declare(strict_types=1);

require_once __DIR__ . '/../helpers/api_bootstrap.php';
require_once __DIR__ . '/../auth/auth_handle.php';
require_once __DIR__ . '/../helpers/image_upload.php';

init_json_endpoint('POST');

try {
    $userId = require_login();
    require_csrf_token($_POST['csrf_token'] ?? null);
    require_upload_quota($userId, 'profile_photo');

    $file = extract_upload();
    if ($file === null) {
        json_response(['success' => false, 'error' => 'Image file is required'], 400);
    }

    $uploadError = $file['error'] ?? UPLOAD_ERR_NO_FILE;
    if ($uploadError !== UPLOAD_ERR_OK) {
        http_response_code(400);
        $errorMsg = 'Failed to upload profile photo';
        switch ($uploadError) {
            case UPLOAD_ERR_INI_SIZE:
            case UPLOAD_ERR_FORM_SIZE:
                $errorMsg = 'File is too large. Maximum file size is 10 MB.';
                break;
            case UPLOAD_ERR_PARTIAL:
                $errorMsg = 'File was only partially uploaded. Please try again.';
                break;
            case UPLOAD_ERR_NO_FILE:
                $errorMsg = 'No file was uploaded.';
                break;
            case UPLOAD_ERR_NO_TMP_DIR:
                $errorMsg = 'Server error: Missing temporary directory.';
                break;
            case UPLOAD_ERR_CANT_WRITE:
                $errorMsg = 'Server error: Failed to write file to disk.';
                break;
            case UPLOAD_ERR_EXTENSION:
                $errorMsg = 'File upload was stopped by a PHP extension.';
                break;
        }
        json_response(['success' => false, 'error' => $errorMsg], 400);
    }

    if (!is_uploaded_file($file['tmp_name'])) {
        json_response(['success' => false, 'error' => 'Invalid upload source'], 400);
    }

    $maxBytes  = 10 * 1024 * 1024; // 10 MB - reasonable limit for profile photos
    $allowed = [
        'image/jpeg' => 'jpg',
        'image/png'  => 'png',
        'image/webp' => 'webp',
        // Note: GIF removed to match frontend restrictions - profile photos don't need animation
    ];
    $imageInfo = uploaded_image_info($file, $maxBytes, $allowed);
    if (!$imageInfo['ok']) {
        $message = $imageInfo['error'] === 'image_too_large'
            ? 'Profile photo must be 10 MB or smaller'
            : 'Unsupported image format';
        json_response(['success' => false, 'error' => $message], $imageInfo['status']);
    }

    $imageDirFs   = rtrim(data_images_dir(), '/\\') . DIRECTORY_SEPARATOR;
    $imageBaseUrl = '/images';

    if (!is_dir($imageDirFs) && !@mkdir($imageDirFs, 0775, true) && !is_dir($imageDirFs)) {
        throw new RuntimeException('Unable to create images directory');
    }

    $filename   = sprintf('profile_%d_%s.%s', $userId, bin2hex(random_bytes(8)), $imageInfo['extension']);
    $destPath   = $imageDirFs . $filename;
    $publicPath = $imageBaseUrl . '/' . $filename;

    if (!save_photo_without_metadata($imageInfo['tmp_name'], $imageInfo['mime'], $destPath, 800)
        && !@move_uploaded_file($imageInfo['tmp_name'], $destPath)) {
        json_response(['success' => false, 'error' => 'Could not save uploaded photo'], 500);
    }

    json_response([
        'success'   => true,
        'image_url' => $publicPath,
    ]);
} catch (Throwable $e) {
    error_log('upload_profile_photo.php error: ' . $e->getMessage());
    json_response(['success' => false, 'error' => 'Internal server error'], 500);
}

function extract_upload(): ?array
{
    $candidates = ['photo', 'avatar', 'image', 'file'];
    foreach ($candidates as $key) {
        if (!empty($_FILES[$key]) && is_array($_FILES[$key])) {
            return $_FILES[$key];
        }
    }
    if (!empty($_FILES)) {
        $file = reset($_FILES);
        if (is_array($file)) {
            return $file;
        }
    }
    return null;
}
