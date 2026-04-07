<?php
/**
 * get_activities_by_subproject.php
 * AJAX: ดึง activities ที่เคยใช้กับ sub_project นี้
 *       (ถ้า sub_project ใหม่ ก็คืน activities ทั้งหมดแทน)
 * วางที่ root: project-tracker/get_activities_by_subproject.php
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

$sub_project_id = filter_input(INPUT_GET, 'sub_project_id', FILTER_VALIDATE_INT);

if (!$sub_project_id || $sub_project_id < 1) {
    // ไม่มี sub_project → คืน activities ทั้งหมด
    $rows = $pdo->query("SELECT id, name FROM activities ORDER BY name")->fetchAll(PDO::FETCH_ASSOC);
} else {
    // ดึง activities ที่เคยใช้กับ sub_project นี้ก่อน (เรียงขึ้นมาก่อน)
    // แล้วตามด้วยที่ยังไม่เคยใช้
    $rows = $pdo->prepare("
        SELECT a.id, a.name,
               CASE WHEN pa.activity_id IS NOT NULL THEN 1 ELSE 0 END AS used_before
        FROM activities a
        LEFT JOIN (
            SELECT DISTINCT pa2.activity_id
            FROM project_activities pa2
            JOIN projects p ON pa2.project_id = p.id
            WHERE p.sub_project_id = ?
        ) pa ON a.id = pa.activity_id
        ORDER BY used_before DESC, a.name ASC
    ");
    $rows->execute([$sub_project_id]);
    $rows = $rows->fetchAll(PDO::FETCH_ASSOC);
}

echo json_encode(array_map(fn($r) => [
    'id'          => (int)$r['id'],
    'name'        => $r['name'],
    'used_before' => (bool)($r['used_before'] ?? false),
], $rows));