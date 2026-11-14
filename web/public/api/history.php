<?php
/** GET ?level=&page=&per_page= -> paginated detection log, newest first. */
declare(strict_types=1);

require __DIR__ . '/../../src/bootstrap.php';
api_bootstrap('log.view');
require_method('GET');

$level = $_GET['level'] ?? '';
$page = max(1, (int) ($_GET['page'] ?? 1));
$perPage = min(50, max(1, (int) ($_GET['per_page'] ?? 10)));

$where = '';
$params = [];
if (is_string($level) && in_array($level, LEVELS, true)) {
    $where = 'WHERE a.level = ?';
    $params[] = $level;
}

$count = db()->prepare("SELECT COUNT(*) FROM analyses a $where");
$count->execute($params);
$total = (int) $count->fetchColumn();
$pages = max(1, (int) ceil($total / $perPage));
$page = min($page, $pages);

$stmt = db()->prepare(
    "SELECT a.*, u.full_name AS analyst FROM analyses a LEFT JOIN users u ON u.id = a.user_id
     $where ORDER BY a.id DESC LIMIT ? OFFSET ?"
);
$stmt->execute([...$params, $perPage, ($page - 1) * $perPage]);

json_response([
    'ok' => true,
    'total' => $total,
    'page' => $page,
    'pages' => $pages,
    'per_page' => $perPage,
    'items' => array_map(static fn (array $row): array => analysis_payload($row), $stmt->fetchAll()),
]);
