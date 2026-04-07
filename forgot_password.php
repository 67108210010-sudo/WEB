<?php
require_once 'includes/config.php';

$error = '';
$success = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCSRFToken($_POST['csrf_token'] ?? '')) {
        die('Invalid CSRF token');
    }

    $email = trim($_POST['email']);

    if (empty($email) || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error = 'กรุณากรอกอีเมลที่ถูกต้อง';
    } else {
        $stmt = $pdo->prepare("SELECT id FROM users WHERE email = ?");
        $stmt->execute([$email]);
        $user = $stmt->fetch();

        if ($user) {
            $token = bin2hex(random_bytes(32));
            $expiry = date('Y-m-d H:i:s', strtotime('+1 hour'));

            $stmt = $pdo->prepare("UPDATE users SET reset_token = ?, reset_expiry = ? WHERE email = ?");
            $stmt->execute([$token, $expiry, $email]);

            $resetLink = "http://" . $_SERVER['HTTP_HOST'] . "/project-tracker/reset_password.php?token=" . urlencode($token);
            $subject = "รีเซ็ตรหัสผ่านสำหรับ Project Tracker";
            $message = "<p>สวัสดี คุณได้รับคำขอรีเซ็ตรหัสผ่านสำหรับบัญชีของคุณ</p>
                        <p>คลิกลิงก์ด้านล่างเพื่อตั้งรหัสผ่านใหม่ (ลิงก์นี้ใช้ได้ 1 ชั่วโมง):</p>
                        <p><a href='$resetLink'>$resetLink</a></p>
                        <p>ถ้าคุณไม่ได้เป็นผู้ขอ กรุณาไม่ต้องทำอะไร</p>";

            if (sendMail($email, $subject, $message)) {
                $success = "เราได้ส่งลิงก์รีเซ็ตรหัสผ่านไปยังอีเมลของคุณแล้ว";
            } else {
                $error = "ไม่สามารถส่งอีเมลได้ กรุณาลองใหม่ภายหลัง";
                $stmt = $pdo->prepare("UPDATE users SET reset_token = NULL, reset_expiry = NULL WHERE email = ?");
                $stmt->execute([$email]);
            }
        } else {
            $success = "ถ้าอีเมลนี้มีในระบบ เราจะส่งลิงก์รีเซ็ตรหัสผ่านไปให้";
        }
    }
}
?>
<?php include 'includes/header.php'; ?>

<div class="row justify-content-center">
    <div class="col-md-5">
        <div class="card shadow-lg border-0 rounded-lg mt-5">
            <div class="card-header bg-white text-center py-4">
                <h3 class="fw-bold text-primary">ลืมรหัสผ่าน?</h3>
            </div>
            <div class="card-body p-4">
                <?php if ($error): ?>
                    <div class="alert alert-danger"><?= $error ?></div>
                <?php endif; ?>
                <?php if ($success): ?>
                    <div class="alert alert-success"><?= $success ?></div>
                <?php else: ?>
                <form method="post">
                    <input type="hidden" name="csrf_token" value="<?= generateCSRFToken() ?>">
                    <div class="mb-3">
                        <label for="email" class="form-label">อีเมลที่ลงทะเบียนไว้</label>
                        <div class="input-group">
                            <span class="input-group-text"><i class="fas fa-envelope"></i></span>
                            <input type="email" class="form-control" id="email" name="email" required>
                        </div>
                    </div>
                    <button type="submit" class="btn btn-primary w-100 py-2">ส่งลิงก์รีเซ็ตรหัสผ่าน</button>
                </form>
                <div class="text-center mt-3">
                    <a href="login.php" class="text-decoration-none">กลับไปหน้าเข้าสู่ระบบ</a>
                </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<?php include 'includes/footer.php'; ?>