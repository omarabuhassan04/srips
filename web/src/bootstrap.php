<?php
/**
 * SRIPS - shared bootstrap for every PHP entry point.
 * Configuration, security headers, session/CSRF, SQLite access and the AI service client.
 */
declare(strict_types=1);

const APP_ROOT = __DIR__ . '/..';
const STORAGE_DIR = APP_ROOT . '/storage';
const RESULTS_DIR = STORAGE_DIR . '/results';
const DB_PATH = STORAGE_DIR . '/railway_guard.sqlite';

const MAX_UPLOAD_BYTES = 40 * 1024 * 1024;
const ALLOWED_MIME = ['image/jpeg', 'image/png', 'image/webp', 'image/bmp', 'image/x-ms-bmp'];
const LEVELS = ['clear', 'safe', 'warning', 'critical', 'unknown'];

/** Operator settings: default, minimum, maximum. Booleans use null bounds. */
const SETTINGS_SCHEMA = [
    'gauge_m'        => [1.435, 0.5, 2.0],
    'critical_m'     => [1.25, 0.2, 10.0],
    'warning_m'      => [3.0, 0.5, 30.0],
    'confidence'     => [0.35, 0.05, 0.95],
    'high_accuracy'  => [false, null, null],
    'detect_animals' => [true, null, null],
];

require __DIR__ . '/auth.php';

function ai_url(): string
{
    $url = getenv('RG_AI_URL');
    return rtrim($url !== false && $url !== '' ? $url : 'http://127.0.0.1:8765', '/');
}

function send_security_headers(): void
{
    header('X-Content-Type-Options: nosniff');
    header('X-Frame-Options: DENY');
    header('Referrer-Policy: same-origin');
    header("Content-Security-Policy: default-src 'self'; img-src 'self' data: blob:; "
        . "style-src 'self' 'unsafe-inline' https://fonts.googleapis.com; font-src 'self' https://fonts.gstatic.com; "
        . "script-src 'self'; connect-src 'self'; frame-ancestors 'none'; base-uri 'self'; form-action 'self'");
}

function start_session(): void
{
    if (session_status() === PHP_SESSION_ACTIVE) {
        return;
    }
    session_name('srips_session');
    // Behind a hosting proxy the request reaches PHP as plain HTTP; the proxy says the visitor used HTTPS.
    $https = ($_SERVER['HTTPS'] ?? '') === 'on' || ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https';
    session_set_cookie_params(['httponly' => true, 'samesite' => 'Strict', 'path' => '/', 'secure' => $https]);
    session_start();
}

function csrf_token(): string
{
    start_session();
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf'];
}

function json_response(array $data, int $status = 200): never
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}

function json_error(int $status, string $code, string $message = ''): never
{
    json_response(['ok' => false, 'error' => $code, 'message' => $message], $status);
}

function require_method(string $method): void
{
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== $method) {
        header('Allow: ' . $method);
        json_error(405, 'method_not_allowed', "Use $method");
    }
}

/** Every state-changing request must carry the session's CSRF token. */
function require_csrf(): void
{
    $sent = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
    $token = csrf_token();
    session_write_close();   // do not hold the session lock during long requests
    if (!is_string($sent) || $sent === '' || !hash_equals($token, $sent)) {
        json_error(403, 'bad_csrf', 'Session expired, reload the page');
    }
}

/**
 * Common start of every API endpoint. Unless $auth is false the caller must be signed in,
 * and must hold $permission when one is given.
 */
function api_bootstrap(string $permission = '', bool $auth = true): ?array
{
    send_security_headers();
    set_exception_handler(static function (Throwable $e): void {
        error_log('[srips] ' . $e);
        json_error(500, 'server_error', 'Internal error');
    });
    $user = $auth ? require_api_user($permission) : null;
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'GET') {
        session_write_close();   // read-only requests must not hold the session lock
    }
    return $user;
}

function db(): PDO
{
    static $pdo = null;
    if ($pdo instanceof PDO) {
        return $pdo;
    }
    foreach ([STORAGE_DIR, RESULTS_DIR] as $dir) {
        if (!is_dir($dir) && !mkdir($dir, 0775, true) && !is_dir($dir)) {
            throw new RuntimeException("Cannot create $dir");
        }
    }
    $pdo = new PDO('sqlite:' . DB_PATH, null, null, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    ]);
    $pdo->exec('PRAGMA journal_mode = WAL');
    $pdo->exec('PRAGMA foreign_keys = ON');
    $pdo->exec('PRAGMA busy_timeout = 5000');
    $pdo->exec(<<<'SQL'
        CREATE TABLE IF NOT EXISTS analyses (
            id            INTEGER PRIMARY KEY AUTOINCREMENT,
            uid           TEXT NOT NULL UNIQUE,
            created_at    TEXT NOT NULL,
            filename      TEXT NOT NULL,
            width         INTEGER NOT NULL,
            height        INTEGER NOT NULL,
            level         TEXT NOT NULL,
            score         INTEGER,
            rail_detected INTEGER NOT NULL,
            persons       INTEGER NOT NULL DEFAULT 0,
            animals       INTEGER NOT NULL DEFAULT 0,
            n_critical    INTEGER NOT NULL DEFAULT 0,
            n_warning     INTEGER NOT NULL DEFAULT 0,
            n_safe        INTEGER NOT NULL DEFAULT 0,
            n_unknown     INTEGER NOT NULL DEFAULT 0,
            total_ms      INTEGER,
            rail_ms       INTEGER,
            detect_ms     INTEGER,
            settings_json TEXT,
            model_json    TEXT
        );
        CREATE TABLE IF NOT EXISTS detections (
            id          INTEGER PRIMARY KEY AUTOINCREMENT,
            analysis_id INTEGER NOT NULL REFERENCES analyses(id) ON DELETE CASCADE,
            tag         TEXT NOT NULL,
            category    TEXT NOT NULL,
            label       TEXT NOT NULL,
            confidence  REAL NOT NULL,
            x1 REAL NOT NULL, y1 REAL NOT NULL, x2 REAL NOT NULL, y2 REAL NOT NULL,
            distance_m  REAL,
            on_track    INTEGER NOT NULL DEFAULT 0,
            approximate INTEGER NOT NULL DEFAULT 0,
            level       TEXT NOT NULL,
            score       INTEGER
        );
        CREATE TABLE IF NOT EXISTS settings (
            key   TEXT PRIMARY KEY,
            value TEXT NOT NULL
        );
        CREATE INDEX IF NOT EXISTS idx_analyses_created ON analyses(created_at);
        CREATE INDEX IF NOT EXISTS idx_analyses_level ON analyses(level);
        CREATE INDEX IF NOT EXISTS idx_detections_analysis ON detections(analysis_id);
    SQL);
    auth_schema($pdo);
    return $pdo;
}

/** Validate and clamp a settings array against SETTINGS_SCHEMA. Unknown keys are dropped. */
function settings_normalize(array $input): array
{
    $out = [];
    foreach (SETTINGS_SCHEMA as $key => [$default, $min, $max]) {
        $value = $input[$key] ?? $default;
        if (is_bool($default)) {
            $out[$key] = filter_var($value, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE) ?? $default;
        } else {
            $number = is_numeric($value) ? (float) $value : (float) $default;
            $out[$key] = round(min(max($number, (float) $min), (float) $max), 3);
        }
    }
    if ($out['warning_m'] <= $out['critical_m']) {
        $out['warning_m'] = round($out['critical_m'] + 0.5, 3);
    }
    return $out;
}

function settings_get(): array
{
    $stored = [];
    foreach (db()->query('SELECT key, value FROM settings') as $row) {
        $stored[$row['key']] = json_decode($row['value'], true);
    }
    return settings_normalize($stored);
}

function settings_save(array $input): array
{
    $settings = settings_normalize($input);
    $pdo = db();
    $pdo->beginTransaction();
    $stmt = $pdo->prepare('INSERT INTO settings(key, value) VALUES(?, ?) '
        . 'ON CONFLICT(key) DO UPDATE SET value = excluded.value');
    foreach ($settings as $key => $value) {
        $stmt->execute([$key, json_encode($value)]);
    }
    $pdo->commit();
    return $settings;
}

/**
 * Call the AI service. Returns [httpStatus, decodedBody]. Status 0 means the service
 * could not be reached at all.
 */
function ai_request(string $path, ?array $multipart = null, int $timeout = 300): array
{
    $ch = curl_init(ai_url() . $path);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CONNECTTIMEOUT => 3,
        CURLOPT_TIMEOUT => $timeout,
        CURLOPT_HTTPHEADER => ['Accept: application/json', 'Expect:'],
    ]);
    if ($multipart !== null) {
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, $multipart);
    }
    $body = curl_exec($ch);
    $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
    if ($body === false) {
        return [0, ['ok' => false, 'error' => 'ai_offline', 'message' => curl_error($ch)]];
    }
    $data = json_decode((string) $body, true);
    if (!is_array($data)) {
        return [$status ?: 502, ['ok' => false, 'error' => 'ai_bad_response', 'message' => 'Invalid response from AI service']];
    }
    return [$status, $data];
}

function media_path(string $uid, string $kind): string
{
    return RESULTS_DIR . '/' . $uid . '_' . $kind . '.jpg';
}

function is_uid(mixed $value): bool
{
    return is_string($value) && preg_match('/^[a-f0-9]{24}$/', $value) === 1;
}

/** Shape one analysis row (plus its detections) the way the dashboard expects it. */
function analysis_payload(array $row, ?array $detections = null): array
{
    $payload = [
        'uid' => $row['uid'],
        'created_at' => $row['created_at'],
        'filename' => $row['filename'],
        'analyst' => $row['analyst'] ?? null,
        'width' => (int) $row['width'],
        'height' => (int) $row['height'],
        'level' => $row['level'],
        'score' => $row['score'] === null ? null : (int) $row['score'],
        'rail_detected' => (bool) $row['rail_detected'],
        'persons' => (int) $row['persons'],
        'animals' => (int) $row['animals'],
        'counts' => [
            'critical' => (int) $row['n_critical'],
            'warning' => (int) $row['n_warning'],
            'safe' => (int) $row['n_safe'],
            'unknown' => (int) $row['n_unknown'],
        ],
        'timing_ms' => [
            'total' => $row['total_ms'] === null ? null : (int) $row['total_ms'],
            'rail' => $row['rail_ms'] === null ? null : (int) $row['rail_ms'],
            'detect' => $row['detect_ms'] === null ? null : (int) $row['detect_ms'],
        ],
        'images' => [
            'annotated' => 'api/media.php?uid=' . $row['uid'] . '&kind=annotated',
            'original' => 'api/media.php?uid=' . $row['uid'] . '&kind=original',
        ],
    ];
    if ($detections !== null) {
        $payload['settings'] = json_decode((string) $row['settings_json'], true) ?: [];
        $payload['model'] = json_decode((string) $row['model_json'], true) ?: [];
        $payload['detections'] = array_map(static fn (array $d): array => [
            'tag' => $d['tag'],
            'category' => $d['category'],
            'label' => $d['label'],
            'bbox' => [(float) $d['x1'], (float) $d['y1'], (float) $d['x2'], (float) $d['y2']],
            'distance_m' => $d['distance_m'] === null ? null : (float) $d['distance_m'],
            'on_track' => (bool) $d['on_track'],
            'approximate' => (bool) $d['approximate'],
            'level' => $d['level'],
            'score' => $d['score'] === null ? null : (int) $d['score'],
        ], $detections);
    }
    return $payload;
}

function load_analysis(string $uid): ?array
{
    $stmt = db()->prepare('SELECT a.*, u.full_name AS analyst FROM analyses a LEFT JOIN users u ON u.id = a.user_id WHERE a.uid = ?');
    $stmt->execute([$uid]);
    $row = $stmt->fetch();
    if (!$row) {
        return null;
    }
    $det = db()->prepare('SELECT * FROM detections WHERE analysis_id = ? ORDER BY id');
    $det->execute([$row['id']]);
    return analysis_payload($row, $det->fetchAll());
}

function delete_media(string $uid): void
{
    foreach (['annotated', 'original', 'thumb'] as $kind) {
        $path = media_path($uid, $kind);
        if (is_file($path)) {
            @unlink($path);
        }
    }
}
