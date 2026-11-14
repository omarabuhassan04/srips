<?php
/** POST JSON {"uid": "..."} or {"all": true} -> deletes log records and their images. */
declare(strict_types=1);

require __DIR__ . '/../../src/bootstrap.php';
api_bootstrap('log.delete');
require_method('POST');
require_csrf();

$body = json_decode((string) file_get_contents('php://input'), true);
if (!is_array($body)) {
    json_error(400, 'bad_request', 'Expected a JSON body');
}
$pdo = db();

if (($body['all'] ?? false) === true) {
    $uids = $pdo->query('SELECT uid FROM analyses')->fetchAll(PDO::FETCH_COLUMN);
    $pdo->exec('DELETE FROM analyses');
    foreach ($uids as $uid) {
        delete_media($uid);
    }
    json_response(['ok' => true, 'deleted' => count($uids)]);
}

$uid = $body['uid'] ?? '';
if (!is_uid($uid)) {
    json_error(400, 'bad_uid', 'Invalid analysis id');
}
$stmt = $pdo->prepare('DELETE FROM analyses WHERE uid = ?');
$stmt->execute([$uid]);
if ($stmt->rowCount() === 0) {
    json_error(404, 'not_found', 'Analysis not found');
}
delete_media($uid);
json_response(['ok' => true, 'deleted' => 1]);
