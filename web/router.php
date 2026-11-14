<?php
/**
 * Router for PHP's built-in server:  php -S 127.0.0.1:8080 -t web/public web/router.php
 * Serves only real files inside public/; everything else is a 404 (without it the
 * built-in server answers unknown paths with index.php).
 */
declare(strict_types=1);

$root = realpath(__DIR__ . '/public');
$path = rawurldecode((string) parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH));

if ($path === '/' || $path === '') {
    require $root . '/index.php';
    return true;
}

$file = realpath($root . $path);
$inside = $file !== false && str_starts_with($file, $root . DIRECTORY_SEPARATOR);
$hidden = (bool) preg_match('#/\.#', $path);

if ($inside && !$hidden && is_file($file)) {
    return false;   // let the server execute the .php file or send the static asset
}

http_response_code(404);
header('Content-Type: text/plain; charset=utf-8');
echo 'Not found';
return true;
