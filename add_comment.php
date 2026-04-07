<?php
require_once 'includes/config.php';
require_once 'includes/auth.php';

// ตรวจสอบว่า login อยู่ก่อนเสมอ
if (!isset($_SESSION['user_id'])) {
    http_response_code(403);
    header('Location: login.php');
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCSRFToken($_POST['csrf_token'] ?? '')) {
        die('Invalid CSRF token');
    }

    // validate project_id ให้เป็น integer เท่านั้น
    $project_id = filter_input(INPUT_POST, 'project_id', FILTER_VALIDATE_INT);
    if (!$project_id || $project_id < 1) {
        $_SESSION['error'] = 'โครงการไม่ถูกต้อง';
        header('Location: index.php');
        exit;
    }

    // ตรวจสอบว่าโครงการนี้มีอยู่จริง
    $stmt = $pdo->prepare("SELECT id FROM projects WHERE id = ?");
    $stmt->execute([$project_id]);
    if (!$stmt->fetch()) {
        $_SESSION['error'] = 'ไม่พบโครงการ';
        header('Location: index.php');
        exit;
    }

    $content = trim($_POST['content'] ?? '');

    if (empty($content)) {
        $_SESSION['error'] = 'กรุณาใส่ความคิดเห็น';
        header("Location: project.php?id=$project_id");
        exit;
    }

    // จำกัดความยาวของ comment
    if (mb_strlen($content) > 2000) {
        $_SESSION['error'] = 'ความคิดเห็นยาวเกินไป (ไม่เกิน 2,000 ตัวอักษร)';
        header("Location: project.php?id=$project_id");
        exit;
    }

    $stmt = $pdo->prepare("INSERT INTO comments (project_id, user_id, content) VALUES (?, ?, ?)");
    $stmt->execute([$project_id, $_SESSION['user_id'], $content]);

    header("Location: project.php?id=$project_id");
    exit;
} else {
    header('Location: index.php');
    exit;
}
?>