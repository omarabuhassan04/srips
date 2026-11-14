<?php
/** POST JSON {"current","new"} -> the signed-in user changes their own password. */
declare(strict_types=1);

require __DIR__ . '/../../src/bootstrap.php';
$me = api_bootstrap();
require_method('POST');
require_csrf();

$body = json_decode((string) file_get_contents('php://input'), true);
if (!is_array($body)) {
    json_error(400, 'bad_request', 'Expected a JSON body');
}
$new = valid_password($body['new'] ?? '');

$stmt = db()->prepare('SELECT password_hash FROM users WHERE id = ?');
$stmt->execute([$me['id']]);
if (!password_verify((string) ($body['current'] ?? ''), (string) $stmt->fetchColumn())) {
    usleep(random_int(150000, 350000));
    json_error(403, 'wrong_password', 'The current password is not correct');
}
db()->prepare('UPDATE users SET password_hash = ? WHERE id = ?')
    ->execute([password_hash($new, PASSWORD_DEFAULT), $me['id']]);
json_response(['ok' => true]);
