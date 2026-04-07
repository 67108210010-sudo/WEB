<?php
/**
 * get_kpi_indicators.php
 * AJAX: ดึง KPI indicators ของ activity ที่กำหนด
 * วางที่ root: project-tracker/get_kpi_indicators.php
 *
 * GET params:
 *   activity_id (int) — id ของ activity ที่ต้องการ
 *
 * Response: JSON array ของ indicators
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

$activity_id = filter_input(INPUT_GET, 'activity_id', FILTER_VALIDATE_INT);
if (!$activity_id || $activity_id < 1) {
    echo json_encode([]);
    exit;
}

$stmt = $pdo->prepare("
    SELECT id, name, unit, default_target, measure_type, sort_order
    FROM kpi_indicators
    WHERE activity_id = ?
    ORDER BY sort_order, id
");
$stmt->execute([$activity_id]);
$rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

echo json_encode(array_map(fn($r) => [
    'id'             => (int)$r['id'],
    'name'           => $r['name'],
    'unit'           => $r['unit'],
    'default_target' => $r['default_target'] !== null ? (float)$r['default_target'] : null,
    'measure_type'   => $r['measure_type'],
    'sort_order'     => (int)$r['sort_order'],
], $rows));