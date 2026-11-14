<?php
/** GET ?tz=<minutes east of UTC> -> headline metrics and the last 7 days by danger level. */
declare(strict_types=1);

require __DIR__ . '/../../src/bootstrap.php';
api_bootstrap('log.view');
require_method('GET');

$tz = min(840, max(-840, (int) ($_GET['tz'] ?? 0)));
$pdo = db();

$totals = $pdo->query(
    'SELECT COUNT(*) AS analyses,
            COALESCE(SUM(persons), 0) AS persons,
            COALESCE(SUM(animals), 0) AS animals,
            COALESCE(SUM(n_critical), 0) AS critical_detections,
            COALESCE(SUM(n_warning), 0) AS warning_detections,
            COALESCE(SUM(n_safe), 0) AS safe_detections,
            COALESCE(SUM(rail_detected), 0) AS rail_detected,
            AVG(total_ms) AS avg_ms,
            MAX(created_at) AS last_at
     FROM analyses'
)->fetch();

$byLevel = array_fill_keys(LEVELS, 0);
foreach ($pdo->query('SELECT level, COUNT(*) AS n FROM analyses GROUP BY level') as $row) {
    if (isset($byLevel[$row['level']])) {
        $byLevel[$row['level']] = (int) $row['n'];
    }
}

// Last 7 local days, oldest first, including days with no analyses.
$modifier = sprintf('%+d minutes', $tz);
$stmt = $pdo->prepare(
    "SELECT strftime('%Y-%m-%d', created_at, ?) AS day, level, COUNT(*) AS n
     FROM analyses
     WHERE created_at >= strftime('%Y-%m-%dT%H:%M:%SZ', 'now', '-8 days')
     GROUP BY day, level"
);
$stmt->execute([$modifier]);
$perDay = [];
foreach ($stmt as $row) {
    $perDay[$row['day']][$row['level']] = (int) $row['n'];
}
$days = [];
$now = time() + $tz * 60;
for ($i = 6; $i >= 0; $i--) {
    $day = gmdate('Y-m-d', $now - $i * 86400);
    $days[] = ['day' => $day] + array_merge(array_fill_keys(LEVELS, 0), $perDay[$day] ?? []);
}

json_response([
    'ok' => true,
    'analyses' => (int) $totals['analyses'],
    'persons' => (int) $totals['persons'],
    'animals' => (int) $totals['animals'],
    'critical_detections' => (int) $totals['critical_detections'],
    'warning_detections' => (int) $totals['warning_detections'],
    'safe_detections' => (int) $totals['safe_detections'],
    'rail_detected' => (int) $totals['rail_detected'],
    'avg_ms' => $totals['avg_ms'] === null ? null : (int) round((float) $totals['avg_ms']),
    'last_at' => $totals['last_at'],
    'by_level' => $byLevel,
    'days' => $days,
]);
