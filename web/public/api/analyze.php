<?php
/** POST multipart (image) -> runs the AI analysis, stores the result, returns the record. */
declare(strict_types=1);

require __DIR__ . '/../../src/bootstrap.php';
$user = api_bootstrap('analyze');
require_method('POST');
require_csrf();
set_time_limit(330);

// PHP drops the whole body when it exceeds post_max_size.
if (empty($_FILES) && (int) ($_SERVER['CONTENT_LENGTH'] ?? 0) > 0) {
    json_error(413, 'file_too_large', 'The image exceeds the size limit');
}
$file = $_FILES['image'] ?? null;
if (!is_array($file) || is_array($file['error'] ?? null)) {
    json_error(400, 'no_file', 'No image was uploaded');
}
if ($file['error'] !== UPLOAD_ERR_OK) {
    $tooBig = in_array($file['error'], [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true);
    json_error($tooBig ? 413 : 400, $tooBig ? 'file_too_large' : 'upload_failed', 'Upload failed');
}
if (!is_uploaded_file($file['tmp_name']) || $file['size'] <= 0) {
    json_error(400, 'no_file', 'No image was uploaded');
}
if ($file['size'] > MAX_UPLOAD_BYTES) {
    json_error(413, 'file_too_large', 'The image exceeds the size limit');
}

// Trust the file content, never the client-supplied type or extension.
$mime = (new finfo(FILEINFO_MIME_TYPE))->file($file['tmp_name']);
if (!in_array($mime, ALLOWED_MIME, true) || @getimagesize($file['tmp_name']) === false) {
    json_error(415, 'unsupported_type', 'Only JPEG, PNG, WebP and BMP images are accepted');
}

$filename = preg_replace('/[\x00-\x1F\x7F<>:"\/\\\\|?*]+/u', '_', basename((string) $file['name']));
$filename = mb_substr(trim((string) $filename) ?: 'image', 0, 120);

$settings = settings_get();
[$status, $result] = ai_request('/analyze', [
    'file' => new CURLFile($file['tmp_name'], $mime, 'upload'),
    'settings' => json_encode($settings),
]);

if ($status === 0) {
    json_error(503, 'ai_offline', 'The AI service is not running');
}
if ($status !== 200 || empty($result['ok'])) {
    json_error($status >= 400 ? $status : 502, (string) ($result['error'] ?? 'analysis_failed'), (string) ($result['message'] ?? ''));
}

$annotated = base64_decode((string) ($result['annotated_jpeg'] ?? ''), true);
$preview = base64_decode((string) ($result['preview_jpeg'] ?? ''), true);
if ($annotated === false || $preview === false || $annotated === '' || $preview === '') {
    json_error(502, 'ai_bad_response', 'The AI service returned no image');
}

$overall = $result['overall'] ?? [];
$level = in_array($overall['level'] ?? '', LEVELS, true) ? $overall['level'] : 'unknown';
$counts = $overall['counts'] ?? [];
$timing = $result['timing_ms'] ?? [];
$uid = bin2hex(random_bytes(12));

$pdo = db();
if (file_put_contents(media_path($uid, 'annotated'), $annotated) === false
    || file_put_contents(media_path($uid, 'original'), $preview) === false) {
    delete_media($uid);
    json_error(500, 'storage_failed', 'Could not store the result image');
}

try {
    $pdo->beginTransaction();
    $pdo->prepare(
        'INSERT INTO analyses (uid, created_at, filename, width, height, level, score, rail_detected,
            persons, animals, n_critical, n_warning, n_safe, n_unknown, total_ms, rail_ms, detect_ms,
            settings_json, model_json, user_id)
         VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)'
    )->execute([
        $uid,
        gmdate('Y-m-d\TH:i:s\Z'),
        $filename,
        (int) ($result['image']['width'] ?? 0),
        (int) ($result['image']['height'] ?? 0),
        $level,
        isset($overall['score']) ? (int) $overall['score'] : null,
        empty($result['rail']['detected']) ? 0 : 1,
        (int) ($overall['persons'] ?? 0),
        (int) ($overall['animals'] ?? 0),
        (int) ($counts['critical'] ?? 0),
        (int) ($counts['warning'] ?? 0),
        (int) ($counts['safe'] ?? 0),
        (int) ($counts['unknown'] ?? 0),
        isset($timing['total']) ? (int) $timing['total'] : null,
        isset($timing['rail']) ? (int) $timing['rail'] : null,
        isset($timing['detect']) ? (int) $timing['detect'] : null,
        json_encode($result['settings'] ?? $settings),
        json_encode($result['model'] ?? []),
        $user['id'],
    ]);
    $analysisId = (int) $pdo->lastInsertId();

    $insert = $pdo->prepare(
        'INSERT INTO detections (analysis_id, tag, category, label, confidence, x1, y1, x2, y2,
            distance_m, on_track, approximate, level, score)
         VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?)'
    );
    foreach (($result['detections'] ?? []) as $d) {
        $bbox = array_map('floatval', array_pad((array) ($d['bbox'] ?? []), 4, 0));
        $dLevel = in_array($d['level'] ?? '', ['safe', 'warning', 'critical', 'unknown'], true) ? $d['level'] : 'unknown';
        $insert->execute([
            $analysisId,
            mb_substr((string) ($d['id'] ?? '?'), 0, 8),
            ($d['category'] ?? '') === 'animal' ? 'animal' : 'person',
            mb_substr((string) ($d['label'] ?? 'person'), 0, 32),
            (float) ($d['confidence'] ?? 0),
            $bbox[0], $bbox[1], $bbox[2], $bbox[3],
            isset($d['distance_m']) ? (float) $d['distance_m'] : null,
            empty($d['on_track']) ? 0 : 1,
            empty($d['approximate']) ? 0 : 1,
            $dLevel,
            isset($d['score']) ? (int) $d['score'] : null,
        ]);
    }
    $pdo->commit();
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    delete_media($uid);
    throw $e;
}

json_response(['ok' => true, 'analysis' => load_analysis($uid)]);
