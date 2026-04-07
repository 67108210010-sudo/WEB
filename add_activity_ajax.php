<?php
require_once 'includes/config.php';
require_once 'includes/auth.php';

// ตั้ง Content-Type ก่อน output ใดๆ
header('Content-Type: application/json; charset=utf-8');
header('X-Content-Type-Options: nosniff');

if (!isAdmin()) {
    http_response_code(403);
    echo json_encode(['error' => 'Unauthorized']);
    exit;
}

// ตรวจสอบ CSRF token
if (!isset($_POST['csrf_token']) || !verifyCSRFToken($_POST['csrf_token'])) {
    http_response_code(400);
    echo json_encode(['error' => 'Invalid CSRF token']);
    exit;
}

// Rate limiting — ป้องกันการเพิ่มกิจกรรมถี่เกินไป
$rate_key = 'add_activity_' . $_SESSION['user_id'];
$rate_max = 20; // สูงสุด 20 ครั้งต่อนาที
$now      = time();

if (!isset($_SESSION[$rate_key])) {
    $_SESSION[$rate_key] = ['count' => 0, 'start' => $now];
}
if ($now - $_SESSION[$rate_key]['start'] > 60) {
    // รีเซ็ตทุก 1 นาที
    $_SESSION[$rate_key] = ['count' => 0, 'start' => $now];
}
$_SESSION[$rate_key]['count']++;

if ($_SESSION[$rate_key]['count'] > $rate_max) {
    http_response_code(429);
    echo json_encode(['error' => 'Too many requests กรุณารอสักครู่']);
    exit;
}

$name        = trim($_POST['name']        ?? '');
$description = trim($_POST['description'] ?? '');

if (empty($name)) {
    http_response_code(400);
    echo json_encode(['error' => 'กรุณากรอกชื่อกิจกรรม']);
    exit;
}

if (mb_strlen($name) > 200) {
    http_response_code(400);
    echo json_encode(['error' => 'ชื่อกิจกรรมยาวเกินไป (ไม่เกิน 200 ตัวอักษร)']);
    exit;
}

try {
    // ตรวจสอบว่ามีชื่อนี้อยู่แล้วหรือไม่
    $stmt = $pdo->prepare("SELECT id FROM activities WHERE name = ?");
    $stmt->execute([$name]);
    $existing = $stmt->fetch();

    if ($existing) {
        echo json_encode(['id' => $existing['id'], 'name' => $name, 'message' => 'กิจกรรมนี้มีอยู่แล้ว']);
        exit;
    }

    // เพิ่มใหม่
    $stmt = $pdo->prepare("INSERT INTO activities (name) VALUES (?)");
    $stmt->execute([$name]);
    $newId = $pdo->lastInsertId();

    echo json_encode(['id' => $newId, 'name' => $name, 'message' => 'เพิ่มกิจกรรมสำเร็จ']);
} catch (Exception $e) {
    http_response_code(500);
    // ไม่เปิดเผย error detail ให้ผู้ใช้เห็น
    error_log('add_activity error: ' . $e->getMessage());
    echo json_encode(['error' => 'เกิดข้อผิดพลาดภายใน กรุณาลองใหม่']);
}
?>