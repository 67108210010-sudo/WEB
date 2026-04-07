<?php
require_once '../includes/config.php';
require_once '../includes/auth.php';

if (!isAdmin()) {
    header('Location: ../index.php');
    exit;
}

// ── เปลี่ยน role ──
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['change_role'])) {
    if (!verifyCSRFToken($_POST['csrf_token'] ?? '')) {
        die('Invalid CSRF token');
    }
    $userId  = (int)$_POST['user_id'];
    $newRole = in_array($_POST['role'], ['user','admin']) ? $_POST['role'] : 'user';

    // ป้องกันการลด role ตัวเอง
    if ($userId !== (int)$_SESSION['user_id']) {
        $pdo->prepare("UPDATE users SET role = ? WHERE id = ?")
            ->execute([$newRole, $userId]);
        $_SESSION['message'] = 'เปลี่ยนบทบาทผู้ใช้สำเร็จ';
    } else {
        $_SESSION['error'] = 'ไม่สามารถเปลี่ยน role ของตัวเองได้';
    }
    header('Location: users.php');
    exit;
}

// ── ลบผู้ใช้ ──
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['delete_user'])) {
    if (!verifyCSRFToken($_POST['csrf_token'] ?? '')) {
        die('Invalid CSRF token');
    }
    $id = (int)$_POST['delete_user'];
    if ($id !== (int)$_SESSION['user_id']) {
        $pdo->prepare("DELETE FROM users WHERE id = ?")->execute([$id]);
        $_SESSION['message'] = 'ลบผู้ใช้สำเร็จ';
    } else {
        $_SESSION['error'] = 'ไม่สามารถลบบัญชีตัวเองได้';
    }
    header('Location: users.php');
    exit;
}

$users = $pdo->query(
    "SELECT id, username, email, role, created_at FROM users ORDER BY created_at DESC"
)->fetchAll();
?>
<?php include '../includes/header.php'; ?>

<div class="card shadow-sm border-0">
    <div class="card-header bg-white py-3">
        <h5 class="mb-0 fw-bold"><i class="fas fa-users-cog me-2"></i>จัดการผู้ใช้</h5>
    </div>
    <div class="card-body p-0">
        <?php if (isset($_SESSION['message'])): ?>
            <div class="alert alert-success m-3">
                <?= htmlspecialchars($_SESSION['message']); unset($_SESSION['message']); ?>
            </div>
        <?php endif; ?>
        <?php if (isset($_SESSION['error'])): ?>
            <div class="alert alert-danger m-3">
                <?= htmlspecialchars($_SESSION['error']); unset($_SESSION['error']); ?>
            </div>
        <?php endif; ?>

        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead class="bg-light">
                    <tr>
                        <th>ID</th>
                        <th>ชื่อผู้ใช้</th>
                        <th>อีเมล</th>
                        <th>บทบาท</th>
                        <th>สมัครเมื่อ</th>
                        <th class="text-end">จัดการ</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($users as $user): ?>
                    <tr>
                        <td><?= (int)$user['id'] ?></td>
                        <td><?= htmlspecialchars($user['username']) ?></td>
                        <td><?= htmlspecialchars($user['email']) ?></td>
                        <td>
                            <?php if ((int)$user['id'] === (int)$_SESSION['user_id']): ?>
                                <span class="badge bg-primary">Admin (ตัวเอง)</span>
                            <?php else: ?>
                            <form method="post" style="display:inline">
                                <input type="hidden" name="csrf_token" value="<?= generateCSRFToken() ?>">
                                <input type="hidden" name="user_id"    value="<?= (int)$user['id'] ?>">
                                <input type="hidden" name="change_role" value="1">
                                <select name="role" onchange="this.form.submit()"
                                        class="form-select form-select-sm"
                                        style="width:auto;display:inline-block">
                                    <option value="user"  <?= $user['role']==='user' ?'selected':'' ?>>User</option>
                                    <option value="admin" <?= $user['role']==='admin'?'selected':'' ?>>Admin</option>
                                </select>
                            </form>
                            <?php endif; ?>
                        </td>
                        <td><?= date('d/m/Y', strtotime($user['created_at'])) ?></td>
                        <td class="text-end">
                            <?php if ((int)$user['id'] !== (int)$_SESSION['user_id']): ?>
                            <form method="post" style="display:inline"
                                  onsubmit="return confirm('แน่ใจที่จะลบผู้ใช้ <?= htmlspecialchars($user['username'], ENT_QUOTES) ?>?')">
                                <input type="hidden" name="csrf_token"   value="<?= generateCSRFToken() ?>">
                                <input type="hidden" name="delete_user"  value="<?= (int)$user['id'] ?>">
                                <button type="submit" class="btn btn-sm btn-outline-danger">
                                    <i class="fas fa-trash"></i>
                                </button>
                            </form>
                            <?php else: ?>
                                <span class="badge bg-secondary">ตัวเอง</span>
                            <?php endif; ?>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<?php include '../includes/footer.php'; ?>