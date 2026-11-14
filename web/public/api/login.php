<?php
/** POST JSON {"username","password"} -> signs in.  POST JSON {"logout":true} -> signs out. */
declare(strict_types=1);

require __DIR__ . '/../../src/bootstrap.php';
api_bootstrap('', false);
require_method('POST');
require_csrf();

$body = json_decode((string) file_get_contents('php://input'), true);
if (!is_array($body)) {
    json_error(400, 'bad_request', 'Expected a JSON body');
}

if (($body['logout'] ?? false) === true) {
    logout();
    json_response(['ok' => true]);
}

$result = attempt_login((string) ($body['username'] ?? ''), (string) ($body['password'] ?? ''));
if (is_string($result)) {
    usleep(random_int(150000, 350000));   // slow down guessing
    json_error($result === 'too_many_attempts' ? 429 : 401, $result, 'Sign-in failed');
}
json_response(['ok' => true, 'user' => ['full_name' => $result['full_name'], 'role' => $result['role']]]);
