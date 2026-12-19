<?php
declare(strict_types=1);

const UPLOAD_MAX_BYTES = 2 * 1024 * 1024;

/**
 * Save an uploaded photo outside the web root. Returns the stored file name, or null if none was sent.
 * Photos are served through a route that checks who is asking.
 */
function save_photo(string $field, string $folder): ?string
{
    $f = $_FILES[$field] ?? null;
    if (!$f || ($f['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
        return null;
    }
    if ($f['error'] !== UPLOAD_ERR_OK) {
        throw new UserError('The photo could not be uploaded.', [$field => 'The photo could not be uploaded. Use a JPG, PNG or WebP image under 2 MB.']);
    }
    if ($f['size'] > UPLOAD_MAX_BYTES) {
        throw new UserError('The photo is too large.', [$field => 'The photo is larger than 2 MB. Choose a smaller image.']);
    }
    $info = @getimagesize($f['tmp_name']);
    $ext = match ($info['mime'] ?? '') {
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/webp' => 'webp',
        default => null,
    };
    if ($ext === null) {
        throw new UserError('That file is not a photo.', [$field => 'That file is not a JPG, PNG or WebP image.']);
    }
    if (!preg_match('/^[a-z]+$/', $folder)) {
        throw new InvalidArgumentException('Bad folder');
    }
    $dir = storage_dir("uploads/$folder");
    $name = bin2hex(random_bytes(16)) . '.' . $ext;
    if (!move_uploaded_file($f['tmp_name'], "$dir/$name")) {
        throw new RuntimeException('Could not store the upload');
    }
    return $name;
}

function storage_dir(string $sub): string
{
    $root = config('storage_path', APP_ROOT . '/storage');
    $dir = rtrim($root, '/\\') . '/' . $sub;
    if (!is_dir($dir) && !mkdir($dir, 0770, true) && !is_dir($dir)) {
        throw new RuntimeException("Cannot create $dir");
    }
    return $dir;
}

function send_photo(string $folder, ?string $name): never
{
    if (!$name || !preg_match('/^[a-f0-9]{32}\.(jpg|png|webp)$/', $name)) {
        abort(404, 'Photo not found.');
    }
    $path = storage_dir("uploads/$folder") . '/' . $name;
    if (!is_file($path)) {
        abort(404, 'Photo not found.');
    }
    $types = ['jpg' => 'image/jpeg', 'png' => 'image/png', 'webp' => 'image/webp'];
    header('Content-Type: ' . $types[pathinfo($name, PATHINFO_EXTENSION)]);
    header('Content-Length: ' . filesize($path));
    header('Cache-Control: private, max-age=86400');
    header('X-Content-Type-Options: nosniff');
    readfile($path);
    exit;
}
