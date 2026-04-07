<?php
require_once __DIR__ . '/config.php';

// ── คำนวณ prefix path ──
// header.php ถูก include จากทั้ง root (/) และ /admin/
// ดังนั้นต้องรู้ว่าไฟล์ที่ include เราอยู่ที่ระดับไหน
$isAdminPage = strpos($_SERVER['PHP_SELF'], '/admin/') !== false;
$prefix      = $isAdminPage ? '../' : '';

// ── Role check ──
$isAdmin     = isset($_SESSION['user_role']) && $_SESSION['user_role'] === 'admin';
$isLoggedIn  = isset($_SESSION['user_id']);
$currentPage = basename($_SERVER['PHP_SELF']);

// ── avatar จาก session (ถ้าไม่มีให้ดึงจาก DB ครั้งเดียว) ──
if ($isLoggedIn && !isset($_SESSION['avatar'])) {
    $avStmt = $pdo->prepare("SELECT avatar FROM users WHERE id = ?");
    $avStmt->execute([$_SESSION['user_id']]);
    $_SESSION['avatar'] = $avStmt->fetchColumn() ?: null;
}
$avatarPath = $_SESSION['avatar'] ?? null;
$hasAvatar  = $avatarPath && file_exists($_SERVER['DOCUMENT_ROOT'] . '/project-tracker/' . $avatarPath);
?>
<!DOCTYPE html>
<html lang="th">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Project Tracker</title>

    <!-- Bootstrap 5 -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <!-- Font Awesome -->
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet">
    <!-- Google Fonts: Prompt (ภาษาไทย) -->
    <link href="https://fonts.googleapis.com/css2?family=Prompt:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <!-- AOS (animate on scroll) -->
    <link href="https://cdn.jsdelivr.net/npm/aos@2.3.4/dist/aos.css" rel="stylesheet">
    <!-- Custom CSS -->
    <link href="<?= $prefix ?>style.css" rel="stylesheet">

    <style>
        /* ── Navbar ── */
        .navbar-brand span { font-weight: 700; letter-spacing: -.3px; }
        .navbar .nav-link  { font-size: .88rem; font-weight: 500; padding: .45rem .75rem; border-radius: 7px; transition: background .15s; }
        .navbar .nav-link:hover { background: rgba(255,255,255,.12); }
        .navbar .nav-link.active { background: rgba(255,255,255,.18); font-weight: 600; }

        /* ── User avatar circle ── */
        .nav-avatar {
            width: 30px; height: 30px; border-radius: 50%;
            background: rgba(255,255,255,.22);
            display: flex; align-items: center; justify-content: center;
            font-size: .82rem; font-weight: 700; color: #fff;
            flex-shrink: 0;
        }
        .nav-avatar img { width: 100%; height: 100%; object-fit: cover; border-radius: 50%; }

        /* ── Role badge ── */
        .role-badge {
            font-size: .62rem; font-weight: 700; padding: 2px 8px;
            border-radius: 99px; letter-spacing: .03em;
        }
        .role-badge.admin { background: rgba(255,255,255,.28); color: #fff; }
        .role-badge.user  { background: rgba(255,255,255,.14); color: rgba(255,255,255,.85); }

        /* ── Dropdown ── */
        .user-dropdown { min-width: 210px; border-radius: 12px !important; border: none !important; box-shadow: 0 8px 30px rgba(0,0,0,.13) !important; overflow: hidden; }
        .user-dropdown .dropdown-header-box { background: #fdf6f0; padding: 12px 16px; border-bottom: 1px solid #f0e4d8; }
        .user-dropdown .dropdown-header-box .uname { font-size: .85rem; font-weight: 700; color: #2d1a0e; }
        .user-dropdown .dropdown-header-box .urole { font-size: .73rem; color: #aaa; margin-top: 1px; }
        .user-dropdown .dropdown-item { font-size: .85rem; padding: .45rem 1rem; transition: background .12s; }
        .user-dropdown .dropdown-item:hover { background: #fdf6f0; }
        .user-dropdown .dropdown-item i  { width: 18px; text-align: center; }
        .logout-btn {
            display: block; width: 100%; text-align: left;
            background: none; border: none; padding: .45rem 1rem;
            font-size: .85rem; color: #dc3545; cursor: pointer;
            transition: background .12s;
        }
        .logout-btn:hover { background: #fdecea; }
        .logout-btn i { width: 18px; text-align: center; }

        /* ── Main container ── */
        .main-content { padding: 28px 0 60px; }

        /* ── Alert flash ── */
        .flash-wrap { position: fixed; top: 70px; right: 16px; z-index: 1080; max-width: 360px; }
    </style>
</head>
<body>

<!-- ════════════════════════════════════
     NAVBAR
════════════════════════════════════ -->
<nav class="navbar navbar-expand-lg navbar-dark sticky-top" style="background: linear-gradient(135deg, #6b3410 0%, #8B4513 60%, #a0521a 100%); box-shadow: 0 2px 12px rgba(0,0,0,.18);">
    <div class="container-fluid px-4">

        <!-- Brand -->
        <a class="navbar-brand d-flex align-items-center gap-2" href="<?= $prefix ?>index.php">
            <i class="fas fa-tasks" style="font-size:1.1rem"></i>
            <span>Project Tracker</span>
        </a>

        <!-- Mobile toggle -->
        <button class="navbar-toggler border-0" type="button"
                data-bs-toggle="collapse" data-bs-target="#mainNavbar"
                aria-controls="mainNavbar" aria-expanded="false" aria-label="Toggle navigation">
            <span class="navbar-toggler-icon"></span>
        </button>

        <div class="collapse navbar-collapse" id="mainNavbar">

            <!-- ── Left nav links (แสดงทุก role) ── -->
            <ul class="navbar-nav me-auto gap-1">
                <li class="nav-item">
                    <a class="nav-link <?= $currentPage === 'index.php' ? 'active' : '' ?>"
                       href="<?= $prefix ?>index.php">
                        <i class="fas fa-home me-1"></i>หน้าหลัก
                    </a>
                </li>
                <li class="nav-item">
                    <a class="nav-link <?= $currentPage === 'search.php' ? 'active' : '' ?>"
                       href="<?= $prefix ?>search.php">
                        <i class="fas fa-search me-1"></i>ค้นหาขั้นสูง
                    </a>
                </li>

                <?php if ($isAdmin): ?>
                <!-- Admin-only nav link -->
                <li class="nav-item">
                    <a class="nav-link <?= $isAdminPage ? 'active' : '' ?>"
                       href="<?= $prefix ?>admin/index.php">
                        <i class="fas fa-tachometer-alt me-1"></i>Admin
                    </a>
                </li>
                <?php endif; ?>
            </ul>

            <!-- ── Right side ── -->
            <ul class="navbar-nav align-items-center gap-1">

                <?php if ($isLoggedIn): ?>
                <!-- ── User dropdown ── -->
                <li class="nav-item dropdown">
                    <a class="nav-link dropdown-toggle d-flex align-items-center gap-2 py-1 px-2"
                       href="#" role="button" data-bs-toggle="dropdown" aria-expanded="false"
                       style="border-radius: 8px">

                        <!-- Avatar -->
                        <div class="nav-avatar">
                            <?php if ($hasAvatar): ?>
                                <img src="/project-tracker/<?= htmlspecialchars($avatarPath) ?>"
                                     alt="avatar"
                                     style="border: 2px solid rgba(255,255,255,.5)">
                            <?php else: ?>
                                <?= mb_strtoupper(mb_substr($_SESSION['username'] ?? 'U', 0, 1)) ?>
                            <?php endif; ?>
                        </div>

                        <!-- ชื่อ + role badge -->
                        <span class="d-none d-md-inline" style="font-size:.88rem;max-width:120px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap">
                            <?= htmlspecialchars($_SESSION['username'] ?? '') ?>
                        </span>
                        <span class="role-badge <?= $isAdmin ? 'admin' : 'user' ?>">
                            <?= $isAdmin ? 'Admin' : 'User' ?>
                        </span>
                    </a>

                    <!-- Dropdown menu -->
                    <ul class="dropdown-menu dropdown-menu-end user-dropdown">

                        <!-- Profile header -->
                        <li>
                            <div class="dropdown-header-box">
                                <div class="uname"><?= htmlspecialchars($_SESSION['username'] ?? '') ?></div>
                                <div class="urole">
                                    <i class="fas fa-circle me-1" style="font-size:.45rem;vertical-align:middle;color:<?= $isAdmin ? '#198754' : '#0d6efd' ?>"></i>
                                    <?= $isAdmin ? 'ผู้ดูแลระบบ' : 'ผู้ใช้งานทั่วไป' ?>
                                </div>
                            </div>
                        </li>

                        <!-- ── ทุก role ── -->
                        <li>
                            <a class="dropdown-item" href="<?= $prefix ?>profile.php">
                                <i class="fas fa-user-circle me-2 text-muted"></i>โปรไฟล์ของฉัน
                            </a>
                        </li>
                        <li>
                            <a class="dropdown-item" href="<?= $prefix ?>change_password.php">
                                <i class="fas fa-key me-2 text-muted"></i>เปลี่ยนรหัสผ่าน
                            </a>
                        </li>

                        <!-- ── Admin เท่านั้น ── -->
                        <?php if ($isAdmin): ?>
                        <li><hr class="dropdown-divider my-1"></li>
                        <li>
                            <span class="dropdown-item text-muted disabled"
                                  style="font-size:.72rem;font-weight:700;letter-spacing:.05em;padding:.3rem 1rem">
                                การจัดการ
                            </span>
                        </li>
                        <li>
                            <a class="dropdown-item" href="<?= $prefix ?>admin/index.php">
                                <i class="fas fa-chart-pie me-2 text-muted"></i>Dashboard
                            </a>
                        </li>
                        <li>
                            <a class="dropdown-item" href="<?= $prefix ?>admin/projects.php">
                                <i class="fas fa-list me-2 text-muted"></i>จัดการโครงการ
                            </a>
                        </li>
                        <li>
                            <a class="dropdown-item" href="<?= $prefix ?>admin/users.php">
                                <i class="fas fa-users me-2 text-muted"></i>จัดการผู้ใช้
                            </a>
                        </li>
                        <li>
                            <a class="dropdown-item" href="<?= $prefix ?>admin/master_data.php">
                                <i class="fas fa-database me-2 text-muted"></i>ข้อมูลหลัก
                            </a>
                        </li>
                        <li>
                            <a class="dropdown-item" href="<?= $prefix ?>admin/export.php?format=pdf" target="_blank">
                                <i class="fas fa-file-pdf me-2 text-danger"></i>Export รายงาน
                            </a>
                        </li>
                        <?php endif; ?>

                        <li><hr class="dropdown-divider my-1"></li>

                        <!-- ── Logout (POST + CSRF) ── -->
                        <li>
                            <form method="post" action="<?= $prefix ?>logout.php" style="margin:0;padding:0">
                                <input type="hidden" name="csrf_token" value="<?= generateCSRFToken() ?>">
                                <button type="submit" class="logout-btn">
                                    <i class="fas fa-sign-out-alt me-2"></i>ออกจากระบบ
                                </button>
                            </form>
                        </li>
                    </ul>
                </li>

                <?php else: ?>
                <!-- ── ยังไม่ได้ login ── -->
                <li class="nav-item">
                    <a class="nav-link <?= $currentPage === 'login.php' ? 'active' : '' ?>"
                       href="<?= $prefix ?>login.php">
                        <i class="fas fa-sign-in-alt me-1"></i>เข้าสู่ระบบ
                    </a>
                </li>
                <li class="nav-item">
                    <a class="btn btn-sm ms-1"
                       href="<?= $prefix ?>register.php"
                       style="background:rgba(255,255,255,.18);color:#fff;border:1px solid rgba(255,255,255,.3);border-radius:8px;font-size:.85rem;padding:5px 14px">
                        <i class="fas fa-user-plus me-1"></i>สมัครสมาชิก
                    </a>
                </li>
                <?php endif; ?>

            </ul>
        </div><!-- /.navbar-collapse -->
    </div><!-- /.container-fluid -->
</nav>

<!-- Flash messages -->
<?php if (!empty($_SESSION['message'])): ?>
<div class="flash-wrap">
    <div class="alert alert-success alert-dismissible fade show shadow-sm" role="alert">
        <i class="fas fa-check-circle me-2"></i><?= htmlspecialchars($_SESSION['message']) ?>
        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
    </div>
</div>
<?php unset($_SESSION['message']); endif; ?>

<?php if (!empty($_SESSION['error'])): ?>
<div class="flash-wrap">
    <div class="alert alert-danger alert-dismissible fade show shadow-sm" role="alert">
        <i class="fas fa-exclamation-circle me-2"></i><?= htmlspecialchars($_SESSION['error']) ?>
        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
    </div>
</div>
<?php unset($_SESSION['error']); endif; ?>

<!-- Main content wrapper -->
<main class="main-content">
<div class="container">