<?php
require_once 'includes/config.php';
require_once 'includes/auth.php';

$user_id = $_SESSION['user_id'] ?? 0;
if (!$user_id) {
    header('Location: login.php');
    exit;
}

$error = '';

// ดึงข้อมูลผู้ใช้ปัจจุบัน
$stmt = $pdo->prepare("SELECT username, email, avatar FROM users WHERE id = ?");
$stmt->execute([$user_id]);
$user = $stmt->fetch();

if (!$user) {
    session_destroy();
    header('Location: login.php');
    exit;
}

$current_username = $_POST['username'] ?? $user['username'];
$current_email    = $_POST['email']    ?? $user['email'];
$current_avatar   = $user['avatar'];

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_profile'])) {
    if (!verifyCSRFToken($_POST['csrf_token'] ?? '')) {
        die('Invalid CSRF token');
    }

    $new_username = trim($_POST['username'] ?? '');
    $new_email    = trim($_POST['email']    ?? '');

    if (empty($new_username) || empty($new_email)) {
        $error = 'กรุณากรอกข้อมูลให้ครบถ้วน';
    } elseif (!preg_match('/^[a-zA-Z0-9_\x{0E00}-\x{0E7F}]{3,32}$/u', $new_username)) {
        $error = 'ชื่อผู้ใช้ต้องมี 3–32 ตัว ใช้ได้เฉพาะตัวอักษร ตัวเลข และขีดล่าง';
    } elseif (!filter_var($new_email, FILTER_VALIDATE_EMAIL)) {
        $error = 'รูปแบบอีเมลไม่ถูกต้อง';
    } else {
        $need_check = ($new_username !== $user['username']) || ($new_email !== $user['email']);
        if ($need_check) {
            $stmt = $pdo->prepare("SELECT id FROM users WHERE (username = ? OR email = ?) AND id != ?");
            $stmt->execute([$new_username, $new_email, $user_id]);
            if ($stmt->fetch()) {
                $error = 'ชื่อผู้ใช้หรืออีเมลนี้มีผู้ใช้แล้ว';
            }
        }

        if (empty($error)) {
            $avatarPath = $user['avatar'];
            $uploadBaseDir = realpath($_SERVER['DOCUMENT_ROOT'] . '/project-tracker/uploads/avatars');

            // สร้างโฟลเดอร์ถ้ายังไม่มี
            if (!$uploadBaseDir) {
                mkdir($_SERVER['DOCUMENT_ROOT'] . '/project-tracker/uploads/avatars', 0755, true);
                $uploadBaseDir = realpath($_SERVER['DOCUMENT_ROOT'] . '/project-tracker/uploads/avatars');
            }

            if (isset($_FILES['avatar']) && $_FILES['avatar']['error'] === UPLOAD_ERR_OK) {
                $allowed    = ['jpg', 'jpeg', 'png', 'gif'];
                $ext        = strtolower(pathinfo($_FILES['avatar']['name'], PATHINFO_EXTENSION));
                $mimeAllowed = ['image/jpeg', 'image/png', 'image/gif'];

                // ตรวจสอบทั้ง extension และ MIME type จริง
                $finfo    = finfo_open(FILEINFO_MIME_TYPE);
                $mimeType = finfo_file($finfo, $_FILES['avatar']['tmp_name']);
                finfo_close($finfo);

                if (!in_array($ext, $allowed) || !in_array($mimeType, $mimeAllowed)) {
                    $error = 'อนุญาตเฉพาะไฟล์ JPG, PNG, GIF เท่านั้น';
                } elseif ($_FILES['avatar']['size'] > 2 * 1024 * 1024) {
                    $error = 'ขนาดไฟล์ต้องไม่เกิน 2MB';
                } else {
                    $filename   = 'avatar_' . $user_id . '_' . bin2hex(random_bytes(8)) . '.' . $ext;
                    $targetFile = $uploadBaseDir . DIRECTORY_SEPARATOR . $filename;

                    if (move_uploaded_file($_FILES['avatar']['tmp_name'], $targetFile)) {
                        // ลบรูปเก่าอย่างปลอดภัย — ตรวจสอบ path traversal ก่อน
                        if (!empty($avatarPath)) {
                            $oldFull = realpath($_SERVER['DOCUMENT_ROOT'] . '/project-tracker/' . $avatarPath);
                            if ($oldFull && strncmp($oldFull, $uploadBaseDir, strlen($uploadBaseDir)) === 0 && file_exists($oldFull)) {
                                unlink($oldFull);
                            }
                        }
                        $avatarPath = 'uploads/avatars/' . $filename;
                    } else {
                        $error = 'ไม่สามารถอัปโหลดไฟล์ได้';
                    }
                }
            }

            if (empty($error)) {
                $stmt = $pdo->prepare("UPDATE users SET username = ?, email = ?, avatar = ? WHERE id = ?");
                if ($stmt->execute([$new_username, $new_email, $avatarPath, $user_id])) {
                    $_SESSION['username'] = $new_username;
                    $_SESSION['message']  = 'อัปเดตโปรไฟล์สำเร็จ';
                    header('Location: profile.php');
                    exit;
                } else {
                    $error = 'เกิดข้อผิดพลาดในการบันทึก';
                }
            }
        }
    }
}
?>
<?php include 'includes/header.php'; ?>

<div class="row justify-content-center">
    <div class="col-md-8">
        <div class="card shadow border-0">
            <div class="card-header bg-white py-3">
                <h4 class="fw-bold mb-0"><i class="fas fa-edit me-2"></i>แก้ไขโปรไฟล์</h4>
            </div>
            <div class="card-body">
                <?php if ($error): ?>
                    <div class="alert alert-danger"><?= htmlspecialchars($error) ?></div>
                <?php endif; ?>

                <div class="row">
                    <div class="col-md-4 text-center mb-3">
                        <?php if (!empty($current_avatar) && file_exists($_SERVER['DOCUMENT_ROOT'] . '/project-tracker/' . $current_avatar)): ?>
                            <img src="/project-tracker/<?= htmlspecialchars($current_avatar) ?>" alt="avatar" class="img-fluid rounded-circle" style="width: 150px; height: 150px; object-fit: cover; border: 3px solid #8B4513;">
                        <?php else: ?>
                            <i class="fas fa-user-circle fa-6x text-secondary"></i>
                        <?php endif; ?>
                    </div>
                    <div class="col-md-8">
                        <form method="post" enctype="multipart/form-data">
                            <input type="hidden" name="csrf_token" value="<?= generateCSRFToken() ?>">
                            <div class="mb-3">
                                <label class="form-label">ชื่อผู้ใช้</label>
                                <input type="text" name="username" class="form-control" value="<?= htmlspecialchars($current_username) ?>" required maxlength="32">
                                <small class="text-muted">3–32 ตัวอักษร ตัวเลข หรือขีดล่าง</small>
                            </div>
                            <div class="mb-3">
                                <label class="form-label">อีเมล</label>
                                <input type="email" name="email" class="form-control" value="<?= htmlspecialchars($current_email) ?>" required>
                            </div>
                            <div class="mb-3">
                                <label class="form-label">รูปโปรไฟล์ (ไม่บังคับ)</label>
                                <input type="file" name="avatar" class="form-control" accept="image/jpeg,image/png,image/gif">
                                <small class="text-muted">ขนาดไม่เกิน 2MB (jpg, png, gif)</small>
                            </div>
                            <button type="submit" name="update_profile" class="btn btn-primary">บันทึกการเปลี่ยนแปลง</button>
                            <a href="profile.php" class="btn btn-outline-secondary">ยกเลิก</a>
                        </form>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<?php include 'includes/footer.php'; ?>