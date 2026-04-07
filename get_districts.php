<?php
require_once 'includes/config.php';

if (!isset($_GET['province_id']) || !is_numeric($_GET['province_id'])) {
    echo json_encode([]);
    exit;
}

$province_id = (int)$_GET['province_id'];
$stmt = $pdo->prepare("SELECT id, name FROM districts WHERE province_id = ? ORDER BY name");
$stmt->execute([$province_id]);
$districts = $stmt->fetchAll();

header('Content-Type: application/json');
echo json_encode($districts);
?>