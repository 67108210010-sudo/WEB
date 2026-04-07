<?php
require_once 'includes/config.php';

$error   = '';
$success = '';
$token   = trim($_GET['token'] ?? '');

if (empty($token) || strlen($token) > 128) {
    die('ไม่พบ token');
}

// ดึง users ที่ token ยังไม่หมดอายุ แล้วใช้ hash_equals เปรียบเทียบ
// (ป้องกัน timing attack ที่เกิดจากการใช้ = หรือ == โดยตรง)
$stmt = $pdo->prepare("SELECT id, reset_token FROM users WHERE reset_expiry > NOW() AND reset_token IS NOT NULL");
$stmt->execute();

$user = null;
foreach ($stmt->fetchAll() as $row) {
    if (hash_equals((string)$row['reset_token'], $token)) {
        $user = $row;
        break;
    }
}

if (!$user) {
    die('ลิงก์ไม่ถูกต้องหรือหมดอายุแล้ว กรุณา <a href="forgot_password.php">ขอลิงก์ใหม่</a>');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCSRFToken($_POST['csrf_token'] ?? '')) {
        die('Invalid CSRF token');
    }

    $password         = $_POST['password']         ?? '';
    $confirm_password = $_POST['confirm_password'] ?? '';

    if (empty($password) || strlen($password) < 8) {
        $error = 'รหัสผ่านต้องมีความยาวอย่างน้อย 8 ตัวอักษร';
    } elseif ($password !== $confirm_password) {
        $error = 'รหัสผ่านไม่ตรงกัน';
        // Invalidate token ทันทีเมื่อมีความพยายามที่ผิดพลาด เพื่อป้องกัน brute force
        $pdo->prepare("UPDATE users SET reset_token = NULL, reset_expiry = NULL WHERE id = ?")
            ->execute([$user['id']]);
        $user = null; // ทำให้ฟอร์มหายไปหลัง error นี้
    } else {
        $hashed = password_hash($password, PASSWORD_DEFAULT);
        $stmt   = $pdo->prepare("UPDATE users SET password = ?, reset_token = NULL, reset_expiry = NULL WHERE id = ?");
        if ($stmt->execute([$hashed, $user['id']])) {
            $success = 'เปลี่ยนรหัสผ่านสำเร็จ! <a href="login.php">คลิกที่นี่เพื่อเข้าสู่ระบบ</a>';
        } else {
            $error = 'เกิดข้อผิดพลาด กรุณาลองใหม่';
        }
    }
}
?>
<?php include 'includes/header.php'; ?>

<div class="row justify-content-center">
    <div class="col-md-5">
        <div class="card shadow-lg border-0 rounded-lg mt-5">
            <div class="card-header bg-white text-center py-4">
                <h3 class="fw-bold text-primary">ตั้งรหัสผ่านใหม่</h3>
            </div>
            <div class="card-body p-4">
                <?php if ($error): ?>
                    <div class="alert alert-danger"><?= htmlspecialchars($error) ?></div>
                <?php endif; ?>
                <?php if ($success): ?>
                    <div class="alert alert-success"><?= $success /* contains safe HTML link */ ?></div>
                <?php elseif ($user): ?>
                <form method="post" autocomplete="off">
                    <input type="hidden" name="csrf_token" value="<?= generateCSRFToken() ?>">
                    <div class="mb-3">
                        <label for="password" class="form-label">รหัสผ่านใหม่</label>
                        <div class="input-group">
                            <span class="input-group-text"><i class="fas fa-lock"></i></span>
                            <input type="password" class="form-control" id="password" name="password"
                                   minlength="8" required autocomplete="new-password">
                        </div>
                        <small class="text-muted">อย่างน้อย 8 ตัวอักษร</small>
                    </div>
                    <div class="mb-3">
                        <label for="confirm_password" class="form-label">ยืนยันรหัสผ่านใหม่</label>
                        <div class="input-group">
                            <span class="input-group-text"><i class="fas fa-lock"></i></span>
                            <input type="password" class="form-control" id="confirm_password" name="confirm_password"
                                   required autocomplete="new-password">
                        </div>
                    </div>
                    <button type="submit" class="btn btn-primary w-100 py-2">เปลี่ยนรหัสผ่าน</button>
                </form>
                <?php else: ?>
                    <div class="alert alert-warning">
                        ลิงก์นี้ถูกใช้งานแล้วหรือหมดอายุ <a href="forgot_password.php">ขอลิงก์ใหม่</a>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<?php include 'includes/footer.php'; ?>