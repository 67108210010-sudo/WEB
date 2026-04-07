<?php
require_once 'includes/config.php';
require_once 'includes/auth.php';

header('Content-Type: application/json; charset=utf-8');
header('X-Content-Type-Options: nosniff');

// ต้อง login ก่อนจึงจะ search ได้ (ป้องกัน enumeration โดยคนนอก)
if (!isset($_SESSION['user_id'])) {
    http_response_code(401);
    echo json_encode([]);
    exit;
}

$term = trim($_GET['term'] ?? '');
if (mb_strlen($term) < 1) {
    echo json_encode([]);
    exit;
}

// จำกัดความยาว input
if (mb_strlen($term) > 100) {
    echo json_encode([]);
    exit;
}

$stmt = $pdo->prepare("SELECT id, name FROM activities WHERE name LIKE ? ORDER BY name LIMIT 20");
$stmt->execute(["%$term%"]);
$results = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Select2 ต้องการรูปแบบ { id: 1, text: 'ชื่อ' }
$formatted = [];
foreach ($results as $row) {
    $formatted[] = ['id' => (int)$row['id'], 'text' => $row['name']];
}

echo json_encode($formatted);
?>