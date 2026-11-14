<?php
/**
 * Supervisor only.
 * GET  -> list of accounts.
 * POST JSON {"action": "create" | "update" | "reset_password" | "delete", ...}
 */
declare(strict_types=1);

require __DIR__ . '/../../src/bootstrap.php';
$me = api_bootstrap('users');
$pdo = db();

function list_users(PDO $pdo): array
{
    return array_map('user_public', $pdo->query('SELECT * FROM users ORDER BY role DESC, id')->fetchAll());
}

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'GET') {
    json_response(['ok' => true, 'users' => list_users($pdo), 'me' => $me['id']]);
}
require_method('POST');
require_csrf();

$body = json_decode((string) file_get_contents('php://input'), true);
if (!is_array($body)) {
    json_error(400, 'bad_request', 'Expected a JSON body');
}
$action = $body['action'] ?? '';

$target = null;
if ($action !== 'create') {
    $stmt = $pdo->prepare('SELECT * FROM users WHERE id = ?');
    $stmt->execute([(int) ($body['id'] ?? 0)]);
    $target = $stmt->fetch();
    if (!$target) {
        json_error(404, 'not_found', 'Account not found');
    }
}
$isSelf = $target && (int) $target['id'] === $me['id'];
/** True when $target is the only active supervisor left. */
$isLastSupervisor = $target && $target['role'] === 'supervisor' && (int) $target['active'] === 1
    && active_supervisor_count((int) $target['id']) === 0;

switch ($action) {
    case 'create':
        $username = valid_username($body['username'] ?? '');
        $name = valid_full_name($body['full_name'] ?? '');
        $role = valid_role($body['role'] ?? '');
        $password = valid_password($body['password'] ?? '');
        $exists = $pdo->prepare('SELECT 1 FROM users WHERE username = ?');
        $exists->execute([$username]);
        if ($exists->fetchColumn()) {
            json_error(409, 'username_taken', 'This username is already in use');
        }
        $pdo->prepare('INSERT INTO users (username, full_name, role, password_hash, created_at) VALUES (?,?,?,?,?)')
            ->execute([$username, $name, $role, password_hash($password, PASSWORD_DEFAULT), gmdate('Y-m-d\TH:i:s\Z')]);
        break;

    case 'update':
        $name = valid_full_name($body['full_name'] ?? '');
        $role = valid_role($body['role'] ?? '');
        $active = filter_var($body['active'] ?? true, FILTER_VALIDATE_BOOLEAN);
        $losesSupervisor = $role !== 'supervisor' || !$active;
        if ($isSelf && $losesSupervisor) {
            json_error(409, 'cannot_change_self', 'You cannot demote or disable your own account');
        }
        if ($isLastSupervisor && $losesSupervisor) {
            json_error(409, 'last_supervisor', 'At least one active supervisor is required');
        }
        $pdo->prepare('UPDATE users SET full_name = ?, role = ?, active = ? WHERE id = ?')
            ->execute([$name, $role, $active ? 1 : 0, $target['id']]);
        break;

    case 'reset_password':
        $password = valid_password($body['password'] ?? '');
        $pdo->prepare('UPDATE users SET password_hash = ? WHERE id = ?')
            ->execute([password_hash($password, PASSWORD_DEFAULT), $target['id']]);
        $pdo->prepare('DELETE FROM login_attempts WHERE username = ?')->execute([$target['username']]);
        break;

    case 'delete':
        if ($isSelf) {
            json_error(409, 'cannot_change_self', 'You cannot delete your own account');
        }
        if ($isLastSupervisor) {
            json_error(409, 'last_supervisor', 'At least one active supervisor is required');
        }
        $pdo->beginTransaction();
        $pdo->prepare('UPDATE analyses SET user_id = NULL WHERE user_id = ?')->execute([$target['id']]);
        $pdo->prepare('DELETE FROM users WHERE id = ?')->execute([$target['id']]);
        $pdo->commit();
        break;

    default:
        json_error(400, 'bad_request', 'Unknown action');
}

json_response(['ok' => true, 'users' => list_users($pdo), 'me' => $me['id']]);
