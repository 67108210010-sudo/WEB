<?php
/**
 * get_subprojects_by_strategy.php
 * AJAX: ดึง sub_projects ตาม strategy_id
 * วางที่ root: project-tracker/get_subprojects_by_strategy.php
 */
require_once 'includes/config.php';
require_once 'includes/auth.php';

header('Content-Type: application/json; charset=utf-8');
header('X-Content-Type-Options: nosniff');

if (!isset($_SESSION['user_id'])) {
    http_response_code(401);
    echo json_encode([]);
    exit;
}

$strategy_id = filter_input(INPUT_GET, 'strategy_id', FILTER_VALIDATE_INT);
if (!$strategy_id || $strategy_id < 1) {
    echo json_encode([]);
    exit;
}

$stmt = $pdo->prepare("
    SELECT id, name
    FROM sub_projects
    WHERE strategy_id = ?
    ORDER BY name
");
$stmt->execute([$strategy_id]);
$rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

echo json_encode(array_map(fn($r) => [
    'id'   => (int)$r['id'],
    'name' => $r['name'],
], $rows));