<?php
require_once '../includes/config.php';
require_once '../includes/auth.php';
if (!isAdmin()) { header('Location: ../index.php'); exit; }

$error = $success = '';

// ════ POST handler ════
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCSRFToken($_POST['csrf_token'] ?? '')) die('Invalid CSRF token');
    $action = $_POST['action'] ?? '';
    $type   = $_POST['type']   ?? '';
    $name   = trim($_POST['name'] ?? '');
    $id     = (int)($_POST['id'] ?? 0);
    try {
        if ($action === 'add') {
            if (empty($name)) { $error = 'กรุณากรอกชื่อ'; }
            else {
                $color = preg_match('/^#[0-9A-Fa-f]{6}$/', $_POST['color'] ?? '') ? $_POST['color'] : '#6c757d';
                if      ($type === 'strategy')    $pdo->prepare("INSERT INTO strategies (name) VALUES (?)")->execute([$name]);
                elseif  ($type === 'sub_project') $pdo->prepare("INSERT INTO sub_projects (name) VALUES (?)")->execute([$name]);
                elseif  ($type === 'activity')    $pdo->prepare("INSERT INTO activities (name) VALUES (?)")->execute([$name]);
                elseif  ($type === 'tag')         $pdo->prepare("INSERT INTO tags (name, color) VALUES (?,?)")->execute([$name, $color]);
                $success = "เพิ่ม <strong>" . htmlspecialchars($name) . "</strong> สำเร็จ";
            }
        } elseif ($action === 'edit' && $id > 0 && !empty($name)) {
            $color = preg_match('/^#[0-9A-Fa-f]{6}$/', $_POST['color'] ?? '') ? $_POST['color'] : '#6c757d';
            if      ($type === 'strategy')    $pdo->prepare("UPDATE strategies SET name=? WHERE id=?")->execute([$name,$id]);
            elseif  ($type === 'sub_project') $pdo->prepare("UPDATE sub_projects SET name=? WHERE id=?")->execute([$name,$id]);
            elseif  ($type === 'activity')    $pdo->prepare("UPDATE activities SET name=? WHERE id=?")->execute([$name,$id]);
            elseif  ($type === 'tag')         $pdo->prepare("UPDATE tags SET name=?, color=? WHERE id=?")->execute([$name,$color,$id]);
            $success = "แก้ไข <strong>" . htmlspecialchars($name) . "</strong> สำเร็จ";
        } elseif ($action === 'delete' && $id > 0) {
            if      ($type === 'strategy')    $pdo->prepare("DELETE FROM strategies WHERE id=?")->execute([$id]);
            elseif  ($type === 'sub_project') $pdo->prepare("DELETE FROM sub_projects WHERE id=?")->execute([$id]);
            elseif  ($type === 'activity')    $pdo->prepare("DELETE FROM activities WHERE id=?")->execute([$id]);
            elseif  ($type === 'tag')         $pdo->prepare("DELETE FROM tags WHERE id=?")->execute([$id]);
            $success = 'ลบข้อมูลสำเร็จ';
        }
    } catch (PDOException $e) {
        $error = str_contains($e->getMessage(), 'Duplicate') ? 'ชื่อนี้มีอยู่แล้วในระบบ' : 'เกิดข้อผิดพลาด';
    }
}

// ── ดึงข้อมูล ──
$strategies   = $pdo->query("SELECT id,name FROM strategies ORDER BY name")->fetchAll();
$sub_projects = $pdo->query("SELECT id,name FROM sub_projects ORDER BY name")->fetchAll();
$activities   = $pdo->query("SELECT id,name FROM activities ORDER BY name")->fetchAll();
$tags = tableExists($pdo,'tags') ? $pdo->query("SELECT id,name,color FROM tags ORDER BY name")->fetchAll() : [];

$usedStrategy   = $pdo->query("SELECT strategy_id,COUNT(*) c FROM projects WHERE strategy_id IS NOT NULL GROUP BY strategy_id")->fetchAll(PDO::FETCH_KEY_PAIR);
$usedSubProject = $pdo->query("SELECT sub_project_id,COUNT(*) c FROM projects WHERE sub_project_id IS NOT NULL GROUP BY sub_project_id")->fetchAll(PDO::FETCH_KEY_PAIR);
$usedActivity   = $pdo->query("SELECT activity_id,COUNT(*) c FROM project_activities GROUP BY activity_id")->fetchAll(PDO::FETCH_KEY_PAIR);

// active tab (จาก GET หรือ default)
$activeTab = $_GET['tab'] ?? 'strategy';
if (!in_array($activeTab, ['strategy','sub','act','tag'])) $activeTab = 'strategy';

$csrf = generateCSRFToken();

// icon แต่ละ tab
$tabIcons = ['strategy'=>'fa-chess-knight','sub'=>'fa-project-diagram','act'=>'fa-tasks','tag'=>'fa-tags'];
$tabLabels = ['strategy'=>'กลยุทธ์','sub'=>'โครงการย่อย','act'=>'กิจกรรม','tag'=>'แท็ก'];
$tabCounts = ['strategy'=>count($strategies),'sub'=>count($sub_projects),'act'=>count($activities),'tag'=>count($tags)];
?>
<?php include '../includes/header.php'; ?>

<style>
/* ── Page layout ── */
.md-page { display: flex; gap: 24px; align-items: flex-start; }

/* ── Left sidebar: tab nav ── */
.md-sidenav {
    width: 220px;
    flex-shrink: 0;
    position: sticky;
    top: 80px;
}
.md-sidenav .page-title {
    font-size: .72rem; font-weight: 800; color: #a08060;
    letter-spacing: .1em; text-transform: uppercase;
    padding: 0 4px 10px; margin-bottom: 6px;
    border-bottom: 1.5px solid #f0e4d8;
}
.md-nav-btn {
    display: flex; align-items: center; gap: 10px;
    width: 100%; padding: 10px 14px; border: none;
    background: none; border-radius: 10px; cursor: pointer;
    transition: all .15s; text-align: left; color: #555;
    font-size: .875rem; font-weight: 500; margin-bottom: 3px;
    text-decoration: none;
}
.md-nav-btn:hover { background: #fdf6f0; color: #8B4513; }
.md-nav-btn.active {
    background: linear-gradient(135deg, #8B4513, #a0521a);
    color: #fff; font-weight: 700;
    box-shadow: 0 3px 10px rgba(139,69,19,.25);
}
.md-nav-btn .nav-icon {
    width: 28px; height: 28px; border-radius: 7px;
    background: rgba(139,69,19,.1); display: flex;
    align-items: center; justify-content: center;
    font-size: .75rem; flex-shrink: 0; transition: background .15s;
}
.md-nav-btn.active .nav-icon { background: rgba(255,255,255,.2); color: #fff; }
.md-nav-btn .nav-label { flex: 1; }
.md-nav-btn .nav-count {
    font-size: .68rem; font-weight: 700;
    background: rgba(139,69,19,.12); color: #8B4513;
    border-radius: 99px; padding: 1px 8px; min-width: 24px; text-align: center;
}
.md-nav-btn.active .nav-count { background: rgba(255,255,255,.25); color: #fff; }

/* ── Right content ── */
.md-content { flex: 1; min-width: 0; }

/* ── Content card ── */
.md-card {
    background: #fff;
    border-radius: 14px;
    border: 1.5px solid #f0e4d8;
    box-shadow: 0 2px 16px rgba(139,69,19,.06);
    overflow: hidden;
}
.md-card-header {
    padding: 18px 22px 14px;
    border-bottom: 1.5px solid #f5f0eb;
    background: linear-gradient(135deg, #fdf6f0 0%, #faf4ef 100%);
    display: flex; align-items: center; justify-content: space-between;
}
.md-card-header .header-icon {
    width: 38px; height: 38px; border-radius: 10px;
    background: linear-gradient(135deg, #8B4513, #a0521a);
    color: #fff; display: flex; align-items: center;
    justify-content: center; font-size: .9rem; margin-right: 12px;
    box-shadow: 0 3px 8px rgba(139,69,19,.3);
}
.md-card-header h5 { font-size: 1rem; font-weight: 700; color: #2d1a0e; margin: 0; }
.md-card-header .subtitle { font-size: .78rem; color: #a08060; margin-top: 1px; }

/* ── Add form ── */
.add-section {
    padding: 16px 22px;
    background: #fdf9f6;
    border-bottom: 1.5px solid #f5f0eb;
}
.add-section .form-control,
.add-section .form-select {
    border-color: #e8d5c4; font-size: .875rem;
    border-radius: 9px; transition: border-color .15s, box-shadow .15s;
}
.add-section .form-control:focus,
.add-section .form-select:focus {
    border-color: #8B4513;
    box-shadow: 0 0 0 3px rgba(139,69,19,.1);
}
.btn-add {
    background: linear-gradient(135deg, #8B4513, #a0521a);
    color: #fff; border: none; border-radius: 9px;
    font-weight: 600; font-size: .875rem;
    padding: 8px 18px; transition: all .15s;
    box-shadow: 0 2px 8px rgba(139,69,19,.2);
}
.btn-add:hover { background: linear-gradient(135deg, #7a3a10, #8B4513); color: #fff; transform: translateY(-1px); box-shadow: 0 4px 12px rgba(139,69,19,.3); }
.btn-add:active { transform: translateY(0); }

/* ── Item list ── */
.item-list { padding: 8px 0; }
.item-row {
    display: flex; align-items: center; gap: 10px;
    padding: 10px 22px; transition: background .12s;
    border-bottom: 1px solid #faf5f0;
}
.item-row:last-child { border-bottom: none; }
.item-row:hover { background: #fdf6f0; }
.item-num {
    width: 22px; height: 22px; border-radius: 6px;
    background: #f0e8e0; color: #a07050; font-size: .68rem;
    font-weight: 800; display: flex; align-items: center;
    justify-content: center; flex-shrink: 0;
}
.item-name { flex: 1; font-size: .875rem; font-weight: 500; color: #2d1a0e; }
.item-used {
    font-size: .72rem; color: #b09080;
    background: #f5ede6; border-radius: 99px;
    padding: 2px 9px; font-weight: 600;
}
.item-used.has-projects { background: #e8f5e9; color: #2e7d32; }
.btn-edit-sm, .btn-del-sm {
    width: 30px; height: 30px; border-radius: 8px;
    border: 1.5px solid; display: flex; align-items: center;
    justify-content: center; cursor: pointer; font-size: .75rem;
    transition: all .12s; background: none; flex-shrink: 0;
}
.btn-edit-sm { border-color: #f0c040; color: #d09000; }
.btn-edit-sm:hover { background: #fffbea; border-color: #d09000; }
.btn-del-sm { border-color: #f0b0b0; color: #c0392b; }
.btn-del-sm:hover { background: #fdecea; border-color: #c0392b; }

/* ── Empty state ── */
.empty-state {
    padding: 40px 20px; text-align: center; color: #c0a898;
}
.empty-state i { font-size: 2.5rem; margin-bottom: 10px; opacity: .4; }
.empty-state p { font-size: .85rem; margin: 0; }

/* ── Tag specific ── */
.tag-dot {
    width: 16px; height: 16px; border-radius: 50%;
    border: 2px solid rgba(0,0,0,.08); flex-shrink: 0;
}
.tag-pill-preview {
    display: inline-flex; align-items: center; gap: 5px;
    padding: 3px 10px; border-radius: 99px;
    font-size: .75rem; font-weight: 600;
}

/* ── Modal ── */
.md-modal .modal-content {
    border: none; border-radius: 14px;
    box-shadow: 0 20px 60px rgba(0,0,0,.18);
}
.md-modal .modal-header {
    background: linear-gradient(135deg, #6b3410, #8B4513);
    color: #fff; border-radius: 14px 14px 0 0; padding: 14px 20px;
}
.md-modal .modal-header .btn-close { filter: invert(1); }
.md-modal .modal-title { font-size: .95rem; font-weight: 700; }
.md-modal .form-control, .md-modal .form-select {
    border-color: #e8d5c4; border-radius: 9px;
}
.md-modal .form-control:focus, .md-modal .form-select:focus {
    border-color: #8B4513; box-shadow: 0 0 0 3px rgba(139,69,19,.1);
}
.btn-save {
    background: linear-gradient(135deg, #8B4513, #a0521a);
    color: #fff; border: none; border-radius: 9px;
    font-weight: 600; padding: 8px 20px;
}
.btn-save:hover { background: linear-gradient(135deg, #7a3a10, #8B4513); color: #fff; }

@media (max-width: 768px) {
    .md-page { flex-direction: column; }
    .md-sidenav { width: 100%; position: static; }
    .md-sidenav { display: flex; gap: 6px; flex-wrap: wrap; }
    .md-nav-btn { flex: 1; min-width: 120px; }
}
</style>

<!-- Page header -->
<div class="d-flex justify-content-between align-items-center mb-4">
    <div>
        <h4 class="fw-bold mb-1" style="color:#2d1a0e">
            <i class="fas fa-database me-2" style="color:#8B4513"></i>จัดการข้อมูลหลัก
        </h4>
        <p class="text-muted mb-0" style="font-size:.82rem">
            จัดการกลยุทธ์ โครงการย่อย กิจกรรม และแท็กสำหรับระบบ
        </p>
    </div>
    <a href="index.php" class="btn btn-outline-secondary btn-sm">
        <i class="fas fa-arrow-left me-1"></i>กลับ Dashboard
    </a>
</div>

<?php if ($error): ?>
<div class="alert alert-danger alert-dismissible fade show rounded-3 shadow-sm mb-4" role="alert">
    <i class="fas fa-exclamation-circle me-2"></i><?= $error ?>
    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
</div>
<?php endif; ?>
<?php if ($success): ?>
<div class="alert alert-success alert-dismissible fade show rounded-3 shadow-sm mb-4" role="alert">
    <i class="fas fa-check-circle me-2"></i><?= $success ?>
    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
</div>
<?php endif; ?>

<!-- Main layout -->
<div class="md-page">

    <!-- ══ Left: sidenav ══ -->
    <div class="md-sidenav">
        <div class="page-title">หมวดหมู่ข้อมูล</div>

        <?php
        $navItems = [
            ['id'=>'strategy', 'icon'=>'fa-chess-knight', 'label'=>'กลยุทธ์',      'desc'=>'เป้าหมายหลัก'],
            ['id'=>'sub',      'icon'=>'fa-layer-group',  'label'=>'โครงการย่อย', 'desc'=>'แผนงานย่อย'],
            ['id'=>'act',      'icon'=>'fa-tasks',        'label'=>'กิจกรรม',      'desc'=>'รายการดำเนินการ'],
            ['id'=>'tag',      'icon'=>'fa-tags',         'label'=>'แท็ก',         'desc'=>'ป้ายกำกับ'],
        ];
        foreach ($navItems as $nav):
            $isActive = $activeTab === $nav['id'];
            $count    = $tabCounts[$nav['id']];
        ?>
        <button class="md-nav-btn <?= $isActive ? 'active' : '' ?>"
                onclick="switchTab('<?= $nav['id'] ?>')">
            <span class="nav-icon"><i class="fas <?= $nav['icon'] ?>"></i></span>
            <span class="nav-label">
                <div><?= $nav['label'] ?></div>
                <div style="font-size:.68rem;opacity:.7;font-weight:400"><?= $nav['desc'] ?></div>
            </span>
            <span class="nav-count"><?= $count ?></span>
        </button>
        <?php endforeach; ?>

        <!-- Summary stats -->
        <div class="mt-4 p-3 rounded-3" style="background:#fdf6f0;border:1.5px solid #f0e4d8">
            <div style="font-size:.7rem;font-weight:700;color:#a08060;letter-spacing:.08em;text-transform:uppercase;margin-bottom:10px">ภาพรวม</div>
            <?php
            $totalProjects = (int)$pdo->query("SELECT COUNT(*) FROM projects")->fetchColumn();
            $totalActivities = (int)$pdo->query("SELECT COUNT(*) FROM project_activities")->fetchColumn();
            ?>
            <div class="d-flex justify-content-between mb-1">
                <span style="font-size:.78rem;color:#888">โครงการทั้งหมด</span>
                <strong style="font-size:.82rem;color:#2d1a0e"><?= $totalProjects ?></strong>
            </div>
            <div class="d-flex justify-content-between">
                <span style="font-size:.78rem;color:#888">กิจกรรมทั้งหมด</span>
                <strong style="font-size:.82rem;color:#2d1a0e"><?= $totalActivities ?></strong>
            </div>
        </div>
    </div>

    <!-- ══ Right: content ══ -->
    <div class="md-content">

        <!-- ─── TAB: กลยุทธ์ ─── -->
        <div class="md-tab-panel <?= $activeTab==='strategy' ? '' : 'd-none' ?>" id="panel-strategy">
            <div class="md-card">
                <div class="md-card-header">
                    <div class="d-flex align-items-center">
                        <div class="header-icon"><i class="fas fa-chess-knight"></i></div>
                        <div>
                            <h5>กลยุทธ์</h5>
                            <div class="subtitle">ทิศทางและเป้าหมายหลักของโครงการ</div>
                        </div>
                    </div>
                    <span class="badge" style="background:#8B4513;font-size:.8rem;padding:6px 12px;border-radius:8px">
                        <?= count($strategies) ?> รายการ
                    </span>
                </div>
                <div class="add-section">
                    <form method="post" class="d-flex gap-2 align-items-end">
                        <input type="hidden" name="csrf_token" value="<?= $csrf ?>">
                        <input type="hidden" name="action" value="add">
                        <input type="hidden" name="type" value="strategy">
                        <div class="flex-grow-1">
                            <label class="form-label small fw-semibold mb-1" style="color:#6b3410">ชื่อกลยุทธ์ใหม่</label>
                            <input type="text" name="name" class="form-control"
                                   placeholder="เช่น กลยุทธ์เชิงรุก" maxlength="200" required>
                        </div>
                        <button type="submit" class="btn-add">
                            <i class="fas fa-plus me-1"></i>เพิ่ม
                        </button>
                    </form>
                </div>
                <div class="item-list">
                    <?php if (empty($strategies)): ?>
                    <div class="empty-state">
                        <i class="fas fa-chess-knight d-block"></i>
                        <p>ยังไม่มีกลยุทธ์ — เพิ่มรายการแรกด้านบน</p>
                    </div>
                    <?php else: foreach ($strategies as $i => $r):
                        $used = $usedStrategy[$r['id']] ?? 0; ?>
                    <div class="item-row">
                        <div class="item-num"><?= $i+1 ?></div>
                        <span class="item-name"><?= htmlspecialchars($r['name']) ?></span>
                        <span class="item-used <?= $used > 0 ? 'has-projects' : '' ?>">
                            <?= $used ?> โครงการ
                        </span>
                        <button class="btn-edit-sm" onclick="openEdit('strategy',<?= $r['id'] ?>,<?= htmlspecialchars(json_encode($r['name'])) ?>)">
                            <i class="fas fa-pen"></i>
                        </button>
                        <form method="post" style="display:inline" onsubmit="return confirm('ลบกลยุทธ์ &quot;<?= htmlspecialchars($r['name'],ENT_QUOTES) ?>&quot;?')">
                            <input type="hidden" name="csrf_token" value="<?= $csrf ?>">
                            <input type="hidden" name="action" value="delete">
                            <input type="hidden" name="type" value="strategy">
                            <input type="hidden" name="id" value="<?= $r['id'] ?>">
                            <button type="submit" class="btn-del-sm"><i class="fas fa-trash"></i></button>
                        </form>
                    </div>
                    <?php endforeach; endif; ?>
                </div>
            </div>
        </div>

        <!-- ─── TAB: โครงการย่อย ─── -->
        <div class="md-tab-panel <?= $activeTab==='sub' ? '' : 'd-none' ?>" id="panel-sub">
            <div class="md-card">
                <div class="md-card-header">
                    <div class="d-flex align-items-center">
                        <div class="header-icon"><i class="fas fa-layer-group"></i></div>
                        <div>
                            <h5>โครงการย่อย</h5>
                            <div class="subtitle">แผนงานย่อยภายใต้แต่ละกลยุทธ์</div>
                        </div>
                    </div>
                    <span class="badge" style="background:#8B4513;font-size:.8rem;padding:6px 12px;border-radius:8px">
                        <?= count($sub_projects) ?> รายการ
                    </span>
                </div>
                <div class="add-section">
                    <form method="post" class="d-flex gap-2 align-items-end">
                        <input type="hidden" name="csrf_token" value="<?= $csrf ?>">
                        <input type="hidden" name="action" value="add">
                        <input type="hidden" name="type" value="sub_project">
                        <div class="flex-grow-1">
                            <label class="form-label small fw-semibold mb-1" style="color:#6b3410">ชื่อโครงการย่อยใหม่</label>
                            <input type="text" name="name" class="form-control"
                                   placeholder="เช่น โครงการพัฒนาแหล่งน้ำ" maxlength="200" required>
                        </div>
                        <button type="submit" class="btn-add">
                            <i class="fas fa-plus me-1"></i>เพิ่ม
                        </button>
                    </form>
                </div>
                <div class="item-list">
                    <?php if (empty($sub_projects)): ?>
                    <div class="empty-state">
                        <i class="fas fa-layer-group d-block"></i>
                        <p>ยังไม่มีโครงการย่อย — เพิ่มรายการแรกด้านบน</p>
                    </div>
                    <?php else: foreach ($sub_projects as $i => $r):
                        $used = $usedSubProject[$r['id']] ?? 0; ?>
                    <div class="item-row">
                        <div class="item-num"><?= $i+1 ?></div>
                        <span class="item-name"><?= htmlspecialchars($r['name']) ?></span>
                        <span class="item-used <?= $used > 0 ? 'has-projects' : '' ?>">
                            <?= $used ?> โครงการ
                        </span>
                        <button class="btn-edit-sm" onclick="openEdit('sub_project',<?= $r['id'] ?>,<?= htmlspecialchars(json_encode($r['name'])) ?>)">
                            <i class="fas fa-pen"></i>
                        </button>
                        <form method="post" style="display:inline" onsubmit="return confirm('ลบโครงการย่อย &quot;<?= htmlspecialchars($r['name'],ENT_QUOTES) ?>&quot;?')">
                            <input type="hidden" name="csrf_token" value="<?= $csrf ?>">
                            <input type="hidden" name="action" value="delete">
                            <input type="hidden" name="type" value="sub_project">
                            <input type="hidden" name="id" value="<?= $r['id'] ?>">
                            <button type="submit" class="btn-del-sm"><i class="fas fa-trash"></i></button>
                        </form>
                    </div>
                    <?php endforeach; endif; ?>
                </div>
            </div>
        </div>

        <!-- ─── TAB: กิจกรรม ─── -->
        <div class="md-tab-panel <?= $activeTab==='act' ? '' : 'd-none' ?>" id="panel-act">
            <div class="md-card">
                <div class="md-card-header">
                    <div class="d-flex align-items-center">
                        <div class="header-icon"><i class="fas fa-tasks"></i></div>
                        <div>
                            <h5>กิจกรรม</h5>
                            <div class="subtitle">รายการกิจกรรมที่ใช้ในโครงการ</div>
                        </div>
                    </div>
                    <span class="badge" style="background:#8B4513;font-size:.8rem;padding:6px 12px;border-radius:8px">
                        <?= count($activities) ?> รายการ
                    </span>
                </div>
                <div class="add-section">
                    <form method="post" class="d-flex gap-2 align-items-end">
                        <input type="hidden" name="csrf_token" value="<?= $csrf ?>">
                        <input type="hidden" name="action" value="add">
                        <input type="hidden" name="type" value="activity">
                        <div class="flex-grow-1">
                            <label class="form-label small fw-semibold mb-1" style="color:#6b3410">ชื่อกิจกรรมใหม่</label>
                            <input type="text" name="name" class="form-control"
                                   placeholder="เช่น จัดประชุมชี้แจง" maxlength="200" required>
                        </div>
                        <button type="submit" class="btn-add">
                            <i class="fas fa-plus me-1"></i>เพิ่ม
                        </button>
                    </form>
                </div>
                <div class="item-list">
                    <?php if (empty($activities)): ?>
                    <div class="empty-state">
                        <i class="fas fa-tasks d-block"></i>
                        <p>ยังไม่มีกิจกรรม — เพิ่มรายการแรกด้านบน</p>
                    </div>
                    <?php else: foreach ($activities as $i => $r):
                        $used = $usedActivity[$r['id']] ?? 0; ?>
                    <div class="item-row">
                        <div class="item-num"><?= $i+1 ?></div>
                        <span class="item-name"><?= htmlspecialchars($r['name']) ?></span>
                        <span class="item-used <?= $used > 0 ? 'has-projects' : '' ?>">
                            <?= $used ?> โครงการ
                        </span>
                        <button class="btn-edit-sm" onclick="openEdit('activity',<?= $r['id'] ?>,<?= htmlspecialchars(json_encode($r['name'])) ?>)">
                            <i class="fas fa-pen"></i>
                        </button>
                        <form method="post" style="display:inline" onsubmit="return confirm('ลบกิจกรรม &quot;<?= htmlspecialchars($r['name'],ENT_QUOTES) ?>&quot;?')">
                            <input type="hidden" name="csrf_token" value="<?= $csrf ?>">
                            <input type="hidden" name="action" value="delete">
                            <input type="hidden" name="type" value="activity">
                            <input type="hidden" name="id" value="<?= $r['id'] ?>">
                            <button type="submit" class="btn-del-sm"><i class="fas fa-trash"></i></button>
                        </form>
                    </div>
                    <?php endforeach; endif; ?>
                </div>
            </div>
        </div>

        <!-- ─── TAB: แท็ก ─── -->
        <div class="md-tab-panel <?= $activeTab==='tag' ? '' : 'd-none' ?>" id="panel-tag">
            <div class="md-card">
                <div class="md-card-header">
                    <div class="d-flex align-items-center">
                        <div class="header-icon"><i class="fas fa-tags"></i></div>
                        <div>
                            <h5>แท็ก</h5>
                            <div class="subtitle">ป้ายกำกับสีสำหรับจัดหมวดโครงการ</div>
                        </div>
                    </div>
                    <span class="badge" style="background:#8B4513;font-size:.8rem;padding:6px 12px;border-radius:8px">
                        <?= count($tags) ?> รายการ
                    </span>
                </div>
                <div class="add-section">
                    <form method="post">
                        <input type="hidden" name="csrf_token" value="<?= $csrf ?>">
                        <input type="hidden" name="action" value="add">
                        <input type="hidden" name="type" value="tag">
                        <div class="row g-2 align-items-end">
                            <div class="col">
                                <label class="form-label small fw-semibold mb-1" style="color:#6b3410">ชื่อแท็กใหม่</label>
                                <input type="text" name="name" class="form-control"
                                       placeholder="เช่น เร่งด่วน" maxlength="100" required>
                            </div>
                            <div class="col-auto">
                                <label class="form-label small fw-semibold mb-1" style="color:#6b3410">สี</label>
                                <input type="color" name="color" id="newTagColor"
                                       class="form-control form-control-color"
                                       value="#8B4513" style="width:52px;height:38px;border-radius:9px;border-color:#e8d5c4">
                            </div>
                            <div class="col-auto">
                                <button type="submit" class="btn-add">
                                    <i class="fas fa-plus me-1"></i>เพิ่มแท็ก
                                </button>
                            </div>
                        </div>
                    </form>
                </div>
                <div class="item-list">
                    <?php if (empty($tags)): ?>
                    <div class="empty-state">
                        <i class="fas fa-tags d-block"></i>
                        <p>ยังไม่มีแท็ก — เพิ่มรายการแรกด้านบน</p>
                    </div>
                    <?php else: foreach ($tags as $i => $tag):
                        $safeName  = htmlspecialchars($tag['name'],ENT_QUOTES);
                        $safeColor = htmlspecialchars($tag['color']); ?>
                    <div class="item-row">
                        <div class="item-num"><?= $i+1 ?></div>
                        <div class="tag-dot" style="background:<?= $safeColor ?>"></div>
                        <span class="item-name">
                            <span class="tag-pill-preview"
                                  style="background:<?= $safeColor ?>18;color:<?= $safeColor ?>;border:1.5px solid <?= $safeColor ?>30">
                                <?= htmlspecialchars($tag['name']) ?>
                            </span>
                        </span>
                        <button class="btn-edit-sm" onclick="openEditTag(<?= $tag['id'] ?>,<?= json_encode($tag['name']) ?>,<?= json_encode($tag['color']) ?>)">
                            <i class="fas fa-pen"></i>
                        </button>
                        <form method="post" style="display:inline" onsubmit="return confirm('ลบแท็ก &quot;<?= $safeName ?>&quot;?')">
                            <input type="hidden" name="csrf_token" value="<?= $csrf ?>">
                            <input type="hidden" name="action" value="delete">
                            <input type="hidden" name="type" value="tag">
                            <input type="hidden" name="id" value="<?= $tag['id'] ?>">
                            <button type="submit" class="btn-del-sm"><i class="fas fa-trash"></i></button>
                        </form>
                    </div>
                    <?php endforeach; endif; ?>
                </div>
            </div>
        </div>

    </div><!-- /.md-content -->
</div><!-- /.md-page -->

<!-- ── Edit Modal ── -->
<div class="modal fade md-modal" id="editModal" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <form method="post">
                <input type="hidden" name="csrf_token" value="<?= $csrf ?>">
                <input type="hidden" name="action" value="edit">
                <input type="hidden" name="type" id="m_type">
                <input type="hidden" name="id"   id="m_id">
                <div class="modal-header">
                    <span class="modal-title">
                        <i class="fas fa-pen me-2"></i>แก้ไขข้อมูล
                    </span>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body p-4">
                    <div class="mb-3">
                        <label class="form-label fw-semibold small" style="color:#6b3410">ชื่อ</label>
                        <input type="text" name="name" id="m_name" class="form-control" required maxlength="200">
                    </div>
                    <div id="m_color_wrap" style="display:none">
                        <label class="form-label fw-semibold small" style="color:#6b3410">สี</label>
                        <div class="d-flex align-items-center gap-3">
                            <input type="color" name="color" id="m_color"
                                   class="form-control form-control-color"
                                   style="width:60px;height:40px;border-radius:9px;border-color:#e8d5c4">
                            <span id="m_tag_preview" class="tag-pill-preview" style="font-size:.82rem">ตัวอย่างแท็ก</span>
                        </div>
                    </div>
                </div>
                <div class="modal-footer" style="border-top:1.5px solid #f0e4d8">
                    <button type="button" class="btn btn-outline-secondary btn-sm" data-bs-dismiss="modal">ยกเลิก</button>
                    <button type="submit" class="btn-save btn-sm">
                        <i class="fas fa-save me-1"></i>บันทึก
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
// ── Tab switching ──
function switchTab(id) {
    // hide all panels
    document.querySelectorAll('.md-tab-panel').forEach(p => p.classList.add('d-none'));
    document.querySelectorAll('.md-nav-btn').forEach(b => b.classList.remove('active'));
    // show target
    document.getElementById('panel-' + id).classList.remove('d-none');
    document.querySelector(`[onclick="switchTab('${id}')"]`).classList.add('active');
    // scroll to top of content
    window.scrollTo({ top: 0, behavior: 'smooth' });
    // update URL without reload
    history.replaceState(null, '', `?tab=${id}`);
}

// ── Edit modal ──
function openEdit(type, id, name) {
    document.getElementById('m_type').value = type;
    document.getElementById('m_id').value   = id;
    document.getElementById('m_name').value = name;
    document.getElementById('m_color_wrap').style.display = 'none';
    new bootstrap.Modal(document.getElementById('editModal')).show();
}
function openEditTag(id, name, color) {
    document.getElementById('m_type').value  = 'tag';
    document.getElementById('m_id').value    = id;
    document.getElementById('m_name').value  = name;
    document.getElementById('m_color').value = color;
    document.getElementById('m_color_wrap').style.display = '';
    updateTagPreview(name, color);
    new bootstrap.Modal(document.getElementById('editModal')).show();
}
function updateTagPreview(name, color) {
    const el = document.getElementById('m_tag_preview');
    el.textContent = name || 'ตัวอย่าง';
    el.style.background = color + '20';
    el.style.color = color;
    el.style.border = `1.5px solid ${color}40`;
}
document.getElementById('m_color')?.addEventListener('input', function() {
    const name = document.getElementById('m_name').value;
    updateTagPreview(name, this.value);
});
document.getElementById('m_name')?.addEventListener('input', function() {
    const color = document.getElementById('m_color')?.value;
    if (color) updateTagPreview(this.value, color);
});
</script>

<?php include '../includes/footer.php'; ?>