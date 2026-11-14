<?php
/** GET ?uid= -> one stored analysis with its detections. */
declare(strict_types=1);

require __DIR__ . '/../../src/bootstrap.php';
api_bootstrap('log.view');
require_method('GET');

$uid = $_GET['uid'] ?? '';
if (!is_uid($uid)) {
    json_error(400, 'bad_uid', 'Invalid analysis id');
}
$analysis = load_analysis($uid);
if ($analysis === null) {
    json_error(404, 'not_found', 'Analysis not found');
}
json_response(['ok' => true, 'analysis' => $analysis]);
