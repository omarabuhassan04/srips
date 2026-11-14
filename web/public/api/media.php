<?php
/** GET ?uid=&kind=annotated|original|thumb[&download=1] -> stored result image.
 *  "thumb" is a small copy of the annotated image, made on first request and cached on disk. */
declare(strict_types=1);

require __DIR__ . '/../../src/bootstrap.php';
send_security_headers();
require_page_user('log.view');
session_write_close();

/** Writes a JPEG at most $width pixels wide. Returns false when GD is missing or the source is unreadable. */
function make_thumb(string $source, string $target, int $width = 640): bool
{
    if (!function_exists('imagecreatefromjpeg')) {
        return false;
    }
    $info = @getimagesize($source);
    if ($info === false || $info[0] < 1 || $info[1] < 1) {
        return false;
    }
    $src = @imagecreatefromjpeg($source);
    if ($src === false) {
        return false;
    }
    $w = min($width, $info[0]);
    $h = max(1, (int) round($info[1] * $w / $info[0]));
    $dst = imagecreatetruecolor($w, $h);
    imagecopyresampled($dst, $src, 0, 0, 0, 0, $w, $h, $info[0], $info[1]);
    $tmp = $target . '.' . bin2hex(random_bytes(4)) . '.tmp';
    $ok = imagejpeg($dst, $tmp, 82) && @rename($tmp, $target);
    if (!$ok && is_file($tmp)) {
        @unlink($tmp);
    }
    return $ok;
}

$uid = $_GET['uid'] ?? '';
$kind = $_GET['kind'] ?? 'annotated';
if (!is_uid($uid) || !in_array($kind, ['annotated', 'original', 'thumb'], true)) {
    http_response_code(400);
    exit;
}
if ($kind === 'thumb') {
    $source = media_path($uid, 'annotated');
    if (!is_file($source)) {
        http_response_code(404);
        exit;
    }
    $path = media_path($uid, 'thumb');
    if (!is_file($path) && !make_thumb($source, $path)) {
        $path = $source;     // no GD: fall back to the full image
    }
} else {
    $path = media_path($uid, $kind);
    if (!is_file($path)) {
        http_response_code(404);
        exit;
    }
}
header('Content-Type: image/jpeg');
header('Content-Length: ' . filesize($path));
header('Cache-Control: private, max-age=86400, immutable');
if (!empty($_GET['download'])) {
    header('Content-Disposition: attachment; filename="srips-' . $uid . '-' . $kind . '.jpg"');
}
readfile($path);
