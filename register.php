<?php
require_once 'includes/config.php';

$error   = '';
$success = '';

// ถ้า login อยู่แล้ว ไม่ต้องมาหน้านี้
if (isset($_SESSION['user_id'])) {
    header('Location: index.php');
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCSRFToken($_POST['csrf_token'] ?? '')) {
        die('Invalid CSRF token');
    }

    $username         = trim($_POST['username'] ?? '');
    $email            = trim($_POST['email']    ?? '');
    $password         = $_POST['password']         ?? '';
    $confirm_password = $_POST['confirm_password'] ?? '';

    if (empty($username) || empty($email) || empty($password)) {
        $error = 'กรุณากรอกข้อมูลให้ครบถ้วน';
    } elseif (!preg_match('/^[a-zA-Z0-9_\x{0E00}-\x{0E7F}]{3,32}$/u', $username)) {
        $error = 'ชื่อผู้ใช้ต้องมี 3–32 ตัว ใช้ได้เฉพาะตัวอักษร ตัวเลข และขีดล่าง';
    } elseif ($password !== $confirm_password) {
        $error = 'รหัสผ่านไม่ตรงกัน';
    } elseif (strlen($password) < 8) {
        $error = 'รหัสผ่านต้องมีความยาวอย่างน้อย 8 ตัวอักษร';
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error = 'รูปแบบอีเมลไม่ถูกต้อง';
    } else {
        // ตรวจสอบ username และ email ซ้ำ
        $stmt = $pdo->prepare("SELECT id, username FROM users WHERE username = ? OR email = ?");
        $stmt->execute([$username, $email]);
        $row = $stmt->fetch();

        if ($row) {
            if (strtolower($row['username']) === strtolower($username)) {
                $error = 'ชื่อผู้ใช้นี้มีในระบบแล้ว';
            } else {
                $error = 'อีเมลนี้มีในระบบแล้ว';
            }
        } else {
            $hashed = password_hash($password, PASSWORD_DEFAULT);
            $stmt = $pdo->prepare("INSERT INTO users (username, email, password, role) VALUES (?, ?, ?, 'user')");
            if ($stmt->execute([$username, $email, $hashed])) {
                $success = 'สมัครสมาชิกสำเร็จ! <a href="login.php">คลิกที่นี่เพื่อเข้าสู่ระบบ</a>';
            } else {
                $error = 'เกิดข้อผิดพลาด กรุณาลองใหม่';
            }
        }
    }
}
?>
<?php include 'includes/header.php'; ?>

<div class="row justify-content-center">
    <div class="col-md-6">
        <div class="card shadow-lg border-0 rounded-lg mt-4">
            <div class="card-header bg-white text-center py-4">
                <h3 class="fw-bold text-primary">สมัครสมาชิก</h3>
            </div>
            <div class="card-body p-4">
                <?php if ($error): ?>
                    <div class="alert alert-danger"><?= htmlspecialchars($error) ?></div>
                <?php endif; ?>
                <?php if ($success): ?>
                    <div class="alert alert-success"><?= $success /* contains safe HTML link */ ?></div>
                <?php else: ?>
                <form method="post" autocomplete="on">
                    <input type="hidden" name="csrf_token" value="<?= generateCSRFToken() ?>">
                    <div class="mb-3">
                        <label for="username" class="form-label">ชื่อผู้ใช้</label>
                        <div class="input-group">
                            <span class="input-group-text"><i class="fas fa-user"></i></span>
                            <input type="text" class="form-control" id="username" name="username"
                                   value="<?= htmlspecialchars($_POST['username'] ?? '') ?>"
                                   required minlength="3" maxlength="32" autocomplete="username">
                        </div>
                        <small class="text-muted">3–32 ตัวอักษร ตัวเลข หรือขีดล่าง</small>
                    </div>
                    <div class="mb-3">
                        <label for="email" class="form-label">อีเมล</label>
                        <div class="input-group">
                            <span class="input-group-text"><i class="fas fa-envelope"></i></span>
                            <input type="email" class="form-control" id="email" name="email"
                                   value="<?= htmlspecialchars($_POST['email'] ?? '') ?>"
                                   required autocomplete="email">
                        </div>
                    </div>
                    <div class="mb-3">
                        <label for="password" class="form-label">รหัสผ่าน</label>
                        <div class="input-group">
                            <span class="input-group-text"><i class="fas fa-lock"></i></span>
                            <input type="password" class="form-control" id="password" name="password"
                                   minlength="8" required autocomplete="new-password">
                        </div>
                        <small class="text-muted">อย่างน้อย 8 ตัวอักษร</small>
                    </div>
                    <div class="mb-3">
                        <label for="confirm_password" class="form-label">ยืนยันรหัสผ่าน</label>
                        <div class="input-group">
                            <span class="input-group-text"><i class="fas fa-lock"></i></span>
                            <input type="password" class="form-control" id="confirm_password" name="confirm_password"
                                   required autocomplete="new-password">
                        </div>
                    </div>
                    <button type="submit" class="btn btn-primary w-100 py-2">สมัครสมาชิก</button>
                </form>
                <div class="text-center mt-3">
                    <a href="login.php" class="text-decoration-none">มีบัญชีอยู่แล้ว? เข้าสู่ระบบ</a>
                </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<?php include 'includes/footer.php'; ?>