<?php
require_once 'includes/config.php';

// ป้องกัน CSRF logout attack — รับเฉพาะ POST พร้อม token
// (ถ้า logout ผ่าน GET link ธรรมดา ให้แสดงหน้ายืนยันก่อน)
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCSRFToken($_POST['csrf_token'] ?? '')) {
        die('Invalid CSRF token');
    }
    // ทำลาย session อย่างสมบูรณ์
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $params = session_get_cookie_params();
        setcookie(
            session_name(),
            '',
            time() - 42000,
            $params['path'],
            $params['domain'],
            $params['secure'],
            $params['httponly']
        );
    }
    session_destroy();

    header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
    header('Pragma: no-cache');
    header('Expires: Thu, 01 Jan 1970 00:00:00 GMT');
    header('Location: login.php');
    exit;
}

// GET request — แสดงหน้ายืนยันก่อน logout
?>
<?php include 'includes/header.php'; ?>

<div class="row justify-content-center mt-5">
    <div class="col-md-4">
        <div class="card shadow border-0 text-center p-4">
            <i class="fas fa-sign-out-alt fa-3x text-danger mb-3"></i>
            <h5 class="fw-bold mb-3">ยืนยันการออกจากระบบ?</h5>
            <form method="post" action="logout.php">
                <input type="hidden" name="csrf_token" value="<?= generateCSRFToken() ?>">
                <button type="submit" class="btn btn-danger me-2">ออกจากระบบ</button>
                <a href="index.php" class="btn btn-outline-secondary">ยกเลิก</a>
            </form>
        </div>
    </div>
</div>

<?php include 'includes/footer.php'; ?>