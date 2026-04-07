<?php
require_once 'includes/config.php';
require_once 'includes/auth.php';

$user_id = $_SESSION['user_id'] ?? 0;
if (!$user_id) {
    header('Location: login.php');
    exit;
}

// ดึงข้อมูลผู้ใช้ปัจจุบัน
$stmt = $pdo->prepare("SELECT username, email, avatar, created_at FROM users WHERE id = ?");
$stmt->execute([$user_id]);
$user = $stmt->fetch();

// ตรวจสอบว่ามีข้อมูลผู้ใช้หรือไม่
if (!$user) {
    // ไม่พบผู้ใช้ในฐานข้อมูล → ทำลาย session และแจ้งเตือน
    session_destroy();
    $_SESSION['error'] = 'ไม่พบข้อมูลผู้ใช้ กรุณาเข้าสู่ระบบอีกครั้ง';
    header('Location: login.php');
    exit;
}

// กำหนดค่าเริ่มต้นให้กับตัวแปร (ป้องกัน Warning หากคอลัมน์ใดหายไป)
$username = $user['username'] ?? 'ไม่ระบุ';
$email = $user['email'] ?? 'ไม่ระบุ';
$avatar = $user['avatar'] ?? null;
$created_at = $user['created_at'] ?? null;
$formatted_date = $created_at ? date('d/m/Y H:i', strtotime($created_at)) : 'ไม่ทราบวันที่';
?>
<?php include 'includes/header.php'; ?>

<?php if (isset($_SESSION['message'])): ?>
    <div class="alert alert-success alert-dismissible fade show" role="alert">
        <?= $_SESSION['message']; unset($_SESSION['message']); ?>
        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
    </div>
<?php endif; ?>

<div class="row justify-content-center">
    <div class="col-md-8">
        <div class="card shadow border-0">
            <div class="card-header bg-white py-3 d-flex justify-content-between align-items-center">
                <h4 class="fw-bold mb-0"><i class="fas fa-user-circle me-2"></i>โปรไฟล์ของฉัน</h4>
                <a href="edit_profile.php" class="btn btn-primary">
                    <i class="fas fa-edit me-1"></i>แก้ไขโปรไฟล์
                </a>
            </div>
            <div class="card-body">
                <div class="row">
                    <div class="col-md-4 text-center mb-3">
                        <?php if (!empty($avatar) && file_exists($_SERVER['DOCUMENT_ROOT'] . '/project-tracker/' . $avatar)): ?>
                            <img src="/project-tracker/<?= htmlspecialchars($avatar) ?>" alt="avatar" class="img-fluid rounded-circle" style="width: 150px; height: 150px; object-fit: cover; border: 3px solid #8B4513;">
                        <?php else: ?>
                            <i class="fas fa-user-circle fa-6x text-secondary"></i>
                        <?php endif; ?>
                    </div>
                    <div class="col-md-8">
                        <table class="table table-borderless">
                            <tr>
                                <th style="width: 30%;">ชื่อผู้ใช้:</th>
                                <td><?= htmlspecialchars($username) ?></td>
                            </tr>
                            <tr>
                                <th>อีเมล:</th>
                                <td><?= htmlspecialchars($email) ?></td>
                            </tr>
                            <tr>
                                <th>สมัครเมื่อ:</th>
                                <td><?= htmlspecialchars($formatted_date) ?></td>
                            </tr>
                        </table>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<?php include 'includes/footer.php'; ?>