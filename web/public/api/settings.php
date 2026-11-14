<?php
/** GET -> current settings.  POST JSON -> validate, save and return them. */
declare(strict_types=1);

require __DIR__ . '/../../src/bootstrap.php';
api_bootstrap('settings');

$limits = [];
foreach (SETTINGS_SCHEMA as $key => [$default, $min, $max]) {
    $limits[$key] = ['default' => $default, 'min' => $min, 'max' => $max];
}

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'GET') {
    json_response(['ok' => true, 'settings' => settings_get(), 'limits' => $limits]);
}
require_method('POST');
require_csrf();

$body = json_decode((string) file_get_contents('php://input'), true);
if (!is_array($body)) {
    json_error(400, 'bad_request', 'Expected a JSON body');
}
$input = ($body['reset'] ?? false) === true ? [] : $body;
json_response(['ok' => true, 'settings' => settings_save($input), 'limits' => $limits]);
