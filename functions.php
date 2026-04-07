<?php
require_once __DIR__ . '/PHPMailer/src/PHPMailer.php';
require_once __DIR__ . '/PHPMailer/src/SMTP.php';
require_once __DIR__ . '/PHPMailer/src/Exception.php';

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;

function generateCSRFToken() {
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

function verifyCSRFToken($token) {
    return isset($_SESSION['csrf_token']) && hash_equals($_SESSION['csrf_token'], $token);
}

function sendMail($to, $subject, $message) {
    $mail = new PHPMailer(true);
    try {
        $mail->isSMTP();
        $mail->Host       = 'localhost';   // ใช้ Papercut สำหรับทดสอบ
        $mail->Port       = 25;
        $mail->SMTPAuth   = false;
        $mail->setFrom('no-reply@projecttracker.com', 'Project Tracker');
        $mail->addAddress($to);
        $mail->isHTML(true);
        $mail->Subject = $subject;
        $mail->Body    = $message;
        $mail->send();
        return true;
    } catch (Exception $e) {
        error_log("Mailer Error: " . $mail->ErrorInfo);
        return false;
    }
}

function isAdmin() {
    return isset($_SESSION['user_role']) && $_SESSION['user_role'] === 'admin';
}

function tableExists(PDO $pdo, string $tableName): bool {
    // Whitelist ป้องกัน SQL injection
    $allowed = [
        'project_logs','project_tags','project_files','project_likes',
        'project_images','kpi_indicators','project_kpi_results','tags',
        'comments','project_activities','projects','users','strategies',
        'sub_projects','activities','provinces','districts',
        'activity_logs',
    ];
    if (!in_array($tableName, $allowed, true)) return false;

    try {
        // ใช้ INFORMATION_SCHEMA แทนเพื่อไม่ให้เกิด Warning
        $stmt = $pdo->prepare(
            "SELECT COUNT(*) FROM information_schema.tables
             WHERE table_schema = DATABASE()
             AND table_name = ?"
        );
        $stmt->execute([$tableName]);
        return (int)$stmt->fetchColumn() > 0;
    } catch (PDOException $e) {
        return false;
    }
}

function calculateProgress($data, $pdo = null) {
    $score = 0;
    $total = 5; // province, district, strategy, sub_project, activities (นับรวมเป็น 1 หมวด)
    
    if (!empty($data['province_id'])) $score++;
    if (!empty($data['district_id'])) $score++;
    if (!empty($data['strategy_id'])) $score++;
    if (!empty($data['sub_project_id'])) $score++;
    
    // กิจกรรม: ถ้ามีอย่างน้อย 1 รายการ
    if (!empty($data['activity_ids']) && is_array($data['activity_ids']) && count($data['activity_ids']) > 0) {
        $score++;
    }
    
    return round(($score / $total) * 100);
}
?>