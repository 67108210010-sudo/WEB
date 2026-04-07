<?php
require_once 'includes/config.php';

$error = '';

// ถ้า login อยู่แล้ว ไม่ต้องมาหน้านี้
if (isset($_SESSION['user_id'])) {
    header('Location: index.php');
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCSRFToken($_POST['csrf_token'] ?? '')) {
        die('Invalid CSRF token');
    }

    // --- Brute force protection ด้วย session counter ---
    $fail_key    = 'login_fail_' . md5($_SERVER['REMOTE_ADDR'] ?? '');
    $time_key    = 'login_fail_time_' . md5($_SERVER['REMOTE_ADDR'] ?? '');
    $max_attempt = 5;
    $lockout_sec = 15 * 60; // 15 นาที

    // ตรวจว่ายังอยู่ในช่วง lockout หรือเปล่า
    if (!empty($_SESSION[$time_key]) && (time() - $_SESSION[$time_key]) < $lockout_sec) {
        $remaining = $lockout_sec - (time() - $_SESSION[$time_key]);
        $error = 'พยายามเข้าสู่ระบบผิดหลายครั้งเกินไป กรุณารอ ' . ceil($remaining / 60) . ' นาที';
    } elseif (!empty($_SESSION[$time_key]) && (time() - $_SESSION[$time_key]) >= $lockout_sec) {
        // หมดเวลา lockout แล้ว รีเซ็ต
        unset($_SESSION[$fail_key], $_SESSION[$time_key]);
    }

    if (empty($error)) {
        $username = trim($_POST['username'] ?? '');
        $password = $_POST['password'] ?? '';

        if (empty($username) || empty($password)) {
            $error = 'กรุณากรอกชื่อผู้ใช้และรหัสผ่าน';
        } else {
            $stmt = $pdo->prepare("SELECT * FROM users WHERE username = ? OR email = ?");
            $stmt->execute([$username, $username]);
            $user = $stmt->fetch();

            if ($user && password_verify($password, $user['password'])) {
                // Login สำเร็จ — รีเซ็ต counter
                unset($_SESSION[$fail_key], $_SESSION[$time_key]);

                session_regenerate_id(true); // ป้องกัน session fixation
                $_SESSION['user_id']   = $user['id'];
                $_SESSION['username']  = $user['username'];
                $_SESSION['user_role'] = $user['role'];

                // rehash ถ้า algorithm เก่า
                if (password_needs_rehash($user['password'], PASSWORD_DEFAULT)) {
                    $pdo->prepare("UPDATE users SET password = ? WHERE id = ?")
                        ->execute([password_hash($password, PASSWORD_DEFAULT), $user['id']]);
                }

                header('Location: index.php');
                exit;
            } else {
                // Login ล้มเหลว — เพิ่ม counter
                $_SESSION[$fail_key] = ($_SESSION[$fail_key] ?? 0) + 1;
                if ($_SESSION[$fail_key] >= $max_attempt) {
                    $_SESSION[$time_key] = time();
                    $error = 'พยายามเข้าสู่ระบบผิดหลายครั้งเกินไป กรุณารอ 15 นาที';
                } else {
                    $remaining_attempts = $max_attempt - $_SESSION[$fail_key];
                    $error = 'ชื่อผู้ใช้หรือรหัสผ่านไม่ถูกต้อง (เหลือโอกาสอีก ' . $remaining_attempts . ' ครั้ง)';
                }
                // หน่วงเวลาเล็กน้อยป้องกัน timing attack
                usleep(500000); // 0.5 วินาที
            }
        }
    }
}
?>
<?php include 'includes/header.php'; ?>

<div class="row justify-content-center">
    <div class="col-md-5">
        <div class="card shadow-lg border-0 rounded-lg mt-5">
            <div class="card-header bg-white text-center py-4">
                <h3 class="fw-bold text-primary">เข้าสู่ระบบ</h3>
            </div>
            <div class="card-body p-4">
                <?php if ($error): ?>
                    <div class="alert alert-danger"><?= htmlspecialchars($error) ?></div>
                <?php endif; ?>
                <form method="post" autocomplete="on">
                    <input type="hidden" name="csrf_token" value="<?= generateCSRFToken() ?>">
                    <div class="mb-3">
                        <label for="username" class="form-label">ชื่อผู้ใช้หรืออีเมล</label>
                        <div class="input-group">
                            <span class="input-group-text"><i class="fas fa-user"></i></span>
                            <input type="text" class="form-control" id="username" name="username"
                                   value="<?= htmlspecialchars($_POST['username'] ?? '') ?>"
                                   required autofocus autocomplete="username" maxlength="100">
                        </div>
                    </div>
                    <div class="mb-3">
                        <label for="password" class="form-label">รหัสผ่าน</label>
                        <div class="input-group">
                            <span class="input-group-text"><i class="fas fa-lock"></i></span>
                            <input type="password" class="form-control" id="password" name="password"
                                   required autocomplete="current-password">
                        </div>
                    </div>
                    <button type="submit" class="btn btn-primary w-100 py-2">เข้าสู่ระบบ</button>
                </form>
                <div class="text-center mt-3">
                    <a href="register.php"       class="text-decoration-none">ยังไม่มีบัญชี? สมัครสมาชิก</a><br>
                    <a href="forgot_password.php" class="text-decoration-none">ลืมรหัสผ่าน?</a>
                </div>
            </div>
        </div>
    </div>
</div>

<?php include 'includes/footer.php'; ?>