<?php
// ใช้ config.php เพื่อให้ session settings (cookie flags, lifetime) สอดคล้องกับทั้งระบบ
require_once 'includes/config.php';

header('Content-Type: application/json');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');
header('X-Content-Type-Options: nosniff');

echo json_encode(['logged_in' => isset($_SESSION['user_id'])]);
?>