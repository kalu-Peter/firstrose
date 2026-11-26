<?php
/**
 * Upload one property photo.
 *   POST multipart/form-data, field "file" (JPEG, PNG or WebP, max 10 MB)
 *   → {path, width, height}   — add `path` to the property's images list and save.
 *
 * Large photos are scaled down to 2000px on the long side when the server has GD.
 */
require_once __DIR__ . '/../../cors.php';
require_once __DIR__ . '/../../auth.php';
require_once __DIR__ . '/../../lib/properties.php';

allow_methods('POST');
require_admin();

const MAX_BYTES = 10 * 1024 * 1024;
const MAX_EDGE  = 2000;
const TYPES     = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];

$f = $_FILES['file'] ?? null;
if (!$f) {
    // PHP drops the whole body when it exceeds post_max_size
    json_error('No file received. It may be larger than the server allows (' . ini_get('post_max_size') . ').', 413);
}
if ($f['error'] !== UPLOAD_ERR_OK) {
    $msg = [
        UPLOAD_ERR_INI_SIZE  => 'The photo is larger than the server allows (' . ini_get('upload_max_filesize') . ').',
        UPLOAD_ERR_FORM_SIZE => 'The photo is too large.',
        UPLOAD_ERR_PARTIAL   => 'The upload was interrupted. Please try again.',
        UPLOAD_ERR_NO_FILE   => 'No file was selected.',
    ][$f['error']] ?? 'Upload failed (code ' . $f['error'] . ').';
    json_error($msg, 400);
}
if ($f['size'] > MAX_BYTES) json_error('Photos must be 10 MB or smaller.', 413);

$mime = (new finfo(FILEINFO_MIME_TYPE))->file($f['tmp_name']);
if (!isset(TYPES[$mime])) json_error('Only JPEG, PNG or WebP photos are allowed.', 415);
$info = @getimagesize($f['tmp_name']);
if (!$info) json_error('That file is not a valid image.', 415);
[$w, $h] = $info;

$rel = UPLOAD_DIR . '/' . date('Y/m') . '/' . bin2hex(random_bytes(10)) . '.' . TYPES[$mime];
$abs = __DIR__ . '/../../' . $rel;
if (!is_dir(dirname($abs)) && !@mkdir(dirname($abs), 0755, true)) json_error('Server could not create the upload folder.', 500);

// Downscale big photos (keeps pages fast); re-encoding also strips EXIF/GPS data
$resized = false;
if (extension_loaded('gd') && max($w, $h) > MAX_EDGE) {
    $src = match ($mime) {
        'image/jpeg' => @imagecreatefromjpeg($f['tmp_name']),
        'image/png'  => @imagecreatefrompng($f['tmp_name']),
        'image/webp' => function_exists('imagecreatefromwebp') ? @imagecreatefromwebp($f['tmp_name']) : false,
    };
    if ($src) {
        // Respect phone camera orientation
        if ($mime === 'image/jpeg' && function_exists('exif_read_data')) {
            $o = (int) (@exif_read_data($f['tmp_name'])['Orientation'] ?? 1);
            $rot = [3 => 180, 6 => -90, 8 => 90][$o] ?? 0;
            if ($rot) { $src = imagerotate($src, $rot, 0); [$w, $h] = [imagesx($src), imagesy($src)]; }
        }
        $scale = MAX_EDGE / max($w, $h);
        [$nw, $nh] = [(int) round($w * $scale), (int) round($h * $scale)];
        $dst = imagecreatetruecolor($nw, $nh);
        if ($mime !== 'image/jpeg') { imagealphablending($dst, false); imagesavealpha($dst, true); }
        imagecopyresampled($dst, $src, 0, 0, 0, 0, $nw, $nh, $w, $h);
        $resized = match ($mime) {
            'image/jpeg' => imagejpeg($dst, $abs, 82),
            'image/png'  => imagepng($dst, $abs, 7),
            'image/webp' => imagewebp($dst, $abs, 82),
        };
        if ($resized) [$w, $h] = [$nw, $nh];
    }
}
if (!$resized && !move_uploaded_file($f['tmp_name'], $abs)) json_error('Server could not save the photo.', 500);
@chmod($abs, 0644);

json_out(['path' => $rel, 'width' => $w, 'height' => $h], 201);
