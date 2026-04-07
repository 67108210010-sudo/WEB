<?php
require_once 'includes/config.php';
require_once 'includes/auth.php';

header('Content-Type: application/json; charset=utf-8');
header('X-Content-Type-Options: nosniff');

// ต้อง login ก่อนจึงจะ search ได้
if (!isset($_SESSION['user_id'])) {
    http_response_code(401);
    echo json_encode([]);
    exit;
}

$term = trim($_GET['term'] ?? '');
if (mb_strlen($term) < 2) {
    echo json_encode([]);
    exit;
}

if (mb_strlen($term) > 100) {
    echo json_encode([]);
    exit;
}

$stmt = $pdo->prepare("SELECT id, name FROM sub_projects WHERE name LIKE ? ORDER BY name LIMIT 10");
$stmt->execute(["%$term%"]);
$results = $stmt->fetchAll(PDO::FETCH_ASSOC);

// cast id ให้เป็น int ป้องกัน type confusion
$out = array_map(fn($r) => ['id' => (int)$r['id'], 'name' => $r['name']], $results);

echo json_encode($out);
?>