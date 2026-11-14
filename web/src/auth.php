<?php
/**
 * SRIPS - accounts, sessions and permissions.
 *
 * Two roles with fixed permissions:
 *   supervisor: everything (analysis, full log, export, delete, settings, user management)
 *   employee:   analyse images and view the detection log
 */
declare(strict_types=1);

const ROLES = ['supervisor', 'employee'];
const PERMISSIONS = [
    'supervisor' => ['analyze', 'log.view', 'log.delete', 'settings', 'users'],
    'employee'   => ['analyze', 'log.view'],
];
const PASSWORD_MIN_LENGTH = 8;
const LOGIN_MAX_FAILURES = 5;        // per username ...
const LOGIN_WINDOW_SECONDS = 600;    // ... within this window
const ACCOUNTS_FILE = APP_ROOT . '/../ACCOUNTS.txt';

function auth_schema(PDO $pdo): void
{
    $pdo->exec(<<<'SQL'
        CREATE TABLE IF NOT EXISTS users (
            id            INTEGER PRIMARY KEY AUTOINCREMENT,
            username      TEXT NOT NULL UNIQUE,
            full_name     TEXT NOT NULL,
            role          TEXT NOT NULL,
            password_hash TEXT NOT NULL,
            active        INTEGER NOT NULL DEFAULT 1,
            created_at    TEXT NOT NULL,
            last_login_at TEXT
        );
        CREATE TABLE IF NOT EXISTS login_attempts (
            id       INTEGER PRIMARY KEY AUTOINCREMENT,
            username TEXT NOT NULL,
            at       INTEGER NOT NULL
        );
        CREATE INDEX IF NOT EXISTS idx_attempts_user ON login_attempts(username, at);
    SQL);

    $columns = array_column($pdo->query('PRAGMA table_info(analyses)')->fetchAll(), 'name');
    if (!in_array('user_id', $columns, true)) {
        $pdo->exec('ALTER TABLE analyses ADD COLUMN user_id INTEGER');
    }
    if ((int) $pdo->query('SELECT COUNT(*) FROM users')->fetchColumn() === 0) {
        seed_accounts($pdo);
    }
}

function random_password(int $length = 12): string
{
    $alphabet = 'ABCDEFGHJKLMNPQRSTUVWXYZabcdefghijkmnpqrstuvwxyz23456789';   // no look-alikes
    $out = '';
    for ($i = 0; $i < $length; $i++) {
        $out .= $alphabet[random_int(0, strlen($alphabet) - 1)];
    }
    return $out;
}

/** First run: create one supervisor and two employees with random passwords, saved to ACCOUNTS.txt. */
function seed_accounts(PDO $pdo): void
{
    $accounts = [
        ['supervisor', 'المشرف', 'supervisor'],
        ['employee1', 'موظف 1', 'employee'],
        ['employee2', 'موظف 2', 'employee'],
    ];
    $lines = [
        'SRIPS - initial accounts / الحسابات الأولية',
        'Created ' . gmdate('Y-m-d H:i') . ' UTC. Change these passwords after the first sign-in',
        '(user menu > change password), then delete this file.',
        '',
        str_pad('Role', 12) . str_pad('Username', 14) . 'Password',
        str_repeat('-', 40),
    ];
    $rows = [];
    foreach ($accounts as [$username, $name, $role]) {
        // On a hosted copy the owner sets SRIPS_PASSWORD_<USERNAME> as a secret, because nobody can read
        // ACCOUNTS.txt inside the container. Such passwords are never written to the file.
        $given = getenv('SRIPS_PASSWORD_' . strtoupper($username));
        $fromEnv = is_string($given) && strlen($given) >= 8;
        $password = $fromEnv ? $given : random_password();
        $rows[] = [$username, $name, $role, password_hash($password, PASSWORD_DEFAULT)];
        $lines[] = str_pad($role, 12) . str_pad($username, 14) . ($fromEnv ? '(set by SRIPS_PASSWORD_' . strtoupper($username) . ')' : $password);
    }
    // Write the file first: accounts whose passwords nobody knows would lock everyone out.
    if (file_put_contents(ACCOUNTS_FILE, implode(PHP_EOL, $lines) . PHP_EOL, LOCK_EX) === false) {
        throw new RuntimeException('Cannot write ' . ACCOUNTS_FILE);
    }
    $insert = $pdo->prepare('INSERT INTO users (username, full_name, role, password_hash, created_at) VALUES (?,?,?,?,?)');
    foreach ($rows as [$username, $name, $role, $hash]) {
        $insert->execute([$username, $name, $role, $hash, gmdate('Y-m-d\TH:i:s\Z')]);
    }
}

/** The signed-in, still-active user, or null. */
function current_user(): ?array
{
    static $user = false;
    if ($user !== false) {
        return $user;
    }
    start_session();
    $id = $_SESSION['uid'] ?? null;
    if (!is_int($id)) {
        return $user = null;
    }
    $stmt = db()->prepare('SELECT id, username, full_name, role FROM users WHERE id = ? AND active = 1');
    $stmt->execute([$id]);
    $row = $stmt->fetch();
    if (!$row || !in_array($row['role'], ROLES, true)) {
        unset($_SESSION['uid']);
        return $user = null;
    }
    $row['id'] = (int) $row['id'];
    $row['permissions'] = PERMISSIONS[$row['role']];
    return $user = $row;
}

function user_can(string $permission): bool
{
    $user = current_user();
    return $user !== null && in_array($permission, $user['permissions'], true);
}

/** For API endpoints: 401 when signed out, 403 when the role lacks the permission. */
function require_api_user(string $permission = ''): array
{
    $user = current_user();
    if ($user === null) {
        json_error(401, 'not_signed_in', 'Sign in first');
    }
    if ($permission !== '' && !in_array($permission, $user['permissions'], true)) {
        json_error(403, 'forbidden', 'Your account is not allowed to do this');
    }
    return $user;
}

/** For pages and file downloads: redirect to the sign-in page, or 403. */
function require_page_user(string $permission = ''): array
{
    $user = current_user();
    if ($user === null) {
        header('Location: /login.php', true, 302);
        exit;
    }
    if ($permission !== '' && !in_array($permission, $user['permissions'], true)) {
        http_response_code(403);
        header('Content-Type: text/plain; charset=utf-8');
        exit('Forbidden');
    }
    return $user;
}

function login_is_throttled(string $username): bool
{
    $stmt = db()->prepare('SELECT COUNT(*) FROM login_attempts WHERE username = ? AND at > ?');
    $stmt->execute([$username, time() - LOGIN_WINDOW_SECONDS]);
    return (int) $stmt->fetchColumn() >= LOGIN_MAX_FAILURES;
}

/** Returns the user row on success, or an error code. */
function attempt_login(string $username, string $password): array|string
{
    $username = strtolower(trim($username));
    $pdo = db();
    $pdo->prepare('DELETE FROM login_attempts WHERE at <= ?')->execute([time() - LOGIN_WINDOW_SECONDS]);
    if ($username === '' || $password === '') {
        return 'bad_credentials';
    }
    if (login_is_throttled($username)) {
        return 'too_many_attempts';
    }
    $stmt = $pdo->prepare('SELECT * FROM users WHERE username = ?');
    $stmt->execute([$username]);
    $row = $stmt->fetch();
    // Verify against a dummy hash for unknown users so both cases take the same time.
    $hash = $row['password_hash'] ?? '$2y$10$usesomesillystringfore7hnbRJHxXVLeakoG8K30oukPsA.ztMG';
    if (!password_verify($password, $hash) || !$row) {
        $pdo->prepare('INSERT INTO login_attempts (username, at) VALUES (?, ?)')->execute([$username, time()]);
        return 'bad_credentials';
    }
    if (!(int) $row['active']) {
        return 'account_disabled';
    }
    $pdo->prepare('DELETE FROM login_attempts WHERE username = ?')->execute([$username]);
    $pdo->prepare('UPDATE users SET last_login_at = ? WHERE id = ?')->execute([gmdate('Y-m-d\TH:i:s\Z'), $row['id']]);
    if (password_needs_rehash($row['password_hash'], PASSWORD_DEFAULT)) {
        $pdo->prepare('UPDATE users SET password_hash = ? WHERE id = ?')
            ->execute([password_hash($password, PASSWORD_DEFAULT), $row['id']]);
    }

    start_session();
    session_regenerate_id(true);                      // no session fixation
    $_SESSION['uid'] = (int) $row['id'];
    $_SESSION['csrf'] = bin2hex(random_bytes(32));
    return $row;
}

function logout(): void
{
    start_session();
    $_SESSION = [];
    $params = session_get_cookie_params();
    setcookie(session_name(), '', ['expires' => time() - 3600, 'path' => $params['path'], 'httponly' => true, 'samesite' => 'Strict']);
    session_destroy();
}

function active_supervisor_count(?int $exceptId = null): int
{
    $stmt = db()->prepare("SELECT COUNT(*) FROM users WHERE role = 'supervisor' AND active = 1 AND id != ?");
    $stmt->execute([$exceptId ?? 0]);
    return (int) $stmt->fetchColumn();
}

function user_public(array $row): array
{
    return [
        'id' => (int) $row['id'],
        'username' => $row['username'],
        'full_name' => $row['full_name'],
        'role' => $row['role'],
        'active' => (bool) $row['active'],
        'created_at' => $row['created_at'],
        'last_login_at' => $row['last_login_at'],
    ];
}

/** Validation helpers return the cleaned value or call json_error. */
function valid_username(mixed $value): string
{
    $value = strtolower(trim((string) $value));
    if (preg_match('/^[a-z0-9._-]{3,32}$/', $value) !== 1) {
        json_error(422, 'bad_username', 'Username: 3-32 letters, digits, dot, dash or underscore');
    }
    return $value;
}

function valid_full_name(mixed $value): string
{
    $value = trim(preg_replace('/[\x00-\x1F\x7F]+/u', ' ', (string) $value) ?? '');
    if (mb_strlen($value) < 2 || mb_strlen($value) > 60) {
        json_error(422, 'bad_name', 'Name: 2-60 characters');
    }
    return $value;
}

function valid_role(mixed $value): string
{
    if (!in_array($value, ROLES, true)) {
        json_error(422, 'bad_role', 'Unknown role');
    }
    return $value;
}

function valid_password(mixed $value): string
{
    $value = (string) $value;
    if (strlen($value) < PASSWORD_MIN_LENGTH || strlen($value) > 200) {
        json_error(422, 'weak_password', 'Password: at least ' . PASSWORD_MIN_LENGTH . ' characters');
    }
    return $value;
}
