<?php
/**
 * admin/kpi_management.php
 * จัดการ KPI Indicators ของแต่ละกิจกรรม
 */
require_once '../includes/config.php';
require_once '../includes/auth.php';
if (!isAdmin()) { header('Location: ../index.php'); exit; }

$error = $success = '';
$csrf  = generateCSRFToken();

// ════ POST handler ════
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCSRFToken($_POST['csrf_token'] ?? '')) die('Invalid CSRF token');

    $action = $_POST['action'] ?? '';

    // เพิ่ม indicator
    if ($action === 'add_indicator') {
        $actId   = (int)$_POST['activity_id'];
        $name    = trim($_POST['name'] ?? '');
        $unit    = trim($_POST['unit'] ?? '');
        $target  = $_POST['default_target'] !== '' ? (float)$_POST['default_target'] : null;
        $mtype   = in_array($_POST['measure_type'],['number','percent','text']) ? $_POST['measure_type'] : 'number';
        $sort    = (int)($_POST['sort_order'] ?? 0);

        if (!$name || !$unit || !$actId) { $error = 'กรุณากรอกข้อมูลให้ครบ'; }
        else {
            $pdo->prepare("INSERT INTO kpi_indicators (activity_id,name,unit,default_target,measure_type,sort_order) VALUES (?,?,?,?,?,?)")
                ->execute([$actId,$name,$unit,$target,$mtype,$sort]);
            $success = "เพิ่มตัวชี้วัด \"$name\" สำเร็จ";
        }
    }

    // แก้ไข indicator
    elseif ($action === 'edit_indicator') {
        $id     = (int)$_POST['id'];
        $name   = trim($_POST['name'] ?? '');
        $unit   = trim($_POST['unit'] ?? '');
        $target = $_POST['default_target'] !== '' ? (float)$_POST['default_target'] : null;
        $mtype  = in_array($_POST['measure_type'],['number','percent','text']) ? $_POST['measure_type'] : 'number';
        $sort   = (int)($_POST['sort_order'] ?? 0);

        if (!$name || !$unit || !$id) { $error = 'ข้อมูลไม่ถูกต้อง'; }
        else {
            $pdo->prepare("UPDATE kpi_indicators SET name=?,unit=?,default_target=?,measure_type=?,sort_order=? WHERE id=?")
                ->execute([$name,$unit,$target,$mtype,$sort,$id]);
            $success = 'แก้ไขสำเร็จ';
        }
    }

    // ลบ indicator
    elseif ($action === 'delete_indicator') {
        $id = (int)$_POST['id'];
        if ($id > 0) {
            $pdo->prepare("DELETE FROM kpi_indicators WHERE id=?")->execute([$id]);
            $success = 'ลบสำเร็จ';
        }
    }
}

// ════ ดึงข้อมูล ════
$activities = $pdo->query("SELECT id, name FROM activities ORDER BY name")->fetchAll();

// ดึง indicators ทั้งหมด จัดกลุ่มตาม activity
$indicatorRows = $pdo->query("
    SELECT k.*, a.name AS activity_name
    FROM kpi_indicators k
    JOIN activities a ON k.activity_id = a.id
    ORDER BY a.name, k.sort_order, k.id
")->fetchAll();

$indicators = []; // [activity_id => [indicators]]
foreach ($indicatorRows as $row) {
    $indicators[$row['activity_id']][] = $row;
}

$mtypeLabel = ['number' => 'ตัวเลข', 'percent' => 'ร้อยละ (%)', 'text' => 'บรรยาย'];
?>
<?php include '../includes/header.php'; ?>
<style>
.kpi-card{background:#fff;border:1.5px solid #e8d5c4;border-radius:12px;margin-bottom:16px;overflow:hidden}
.kpi-card-head{background:#fdf6f0;padding:12px 16px;display:flex;align-items:center;justify-content:space-between;cursor:pointer;user-select:none}
.kpi-card-head h6{margin:0;font-weight:700;color:#3d2b1f;font-size:.9rem}
.kpi-card-head .act-icon{width:30px;height:30px;border-radius:8px;background:#8B4513;color:#fff;display:flex;align-items:center;justify-content:center;font-size:.7rem;font-weight:800;flex-shrink:0;margin-right:10px}
.kpi-indicator-row{display:flex;align-items:center;gap:10px;padding:10px 16px;border-bottom:1px solid #f5f0eb;transition:background .12s}
.kpi-indicator-row:last-child{border-bottom:none}
.kpi-indicator-row:hover{background:#fafafa}
.kpi-name{flex:1;font-size:.875rem;font-weight:600;color:#2d1a0e}
.kpi-meta{font-size:.75rem;color:#888}
.kpi-badge{font-size:.7rem;padding:2px 8px;border-radius:99px;font-weight:600}
.kpi-badge.number{background:#e3f2fd;color:#1565c0}
.kpi-badge.percent{background:#e8f5e9;color:#2e7d32}
.kpi-badge.text{background:#fce4ec;color:#880e4f}
.add-indicator-form{background:#f8f4f0;padding:16px;border-top:1px solid #f0e4d8}
.form-label{font-size:.8rem;font-weight:600;color:#3d2b1f}
.form-control,.form-select{border-color:#d4b896;font-size:.85rem}
.form-control:focus,.form-select:focus{border-color:#8B4513;box-shadow:0 0 0 3px rgba(139,69,19,.1)}
.btn-brown{background:#8B4513;color:#fff;border:none;font-weight:600;border-radius:8px}
.btn-brown:hover{background:#6b3410;color:#fff}
.empty-kpi{padding:16px;text-align:center;color:#bbb;font-size:.83rem}
</style>

<div class="d-flex justify-content-between align-items-center mb-4">
    <h5 class="fw-bold mb-0">
        <i class="fas fa-bullseye me-2" style="color:#8B4513"></i>จัดการ KPI Indicators
    </h5>
    <a href="index.php" class="btn btn-outline-secondary btn-sm">
        <i class="fas fa-arrow-left me-1"></i>กลับ Dashboard
    </a>
</div>

<?php if ($error): ?>
    <div class="alert alert-danger alert-dismissible fade show">
        <?= htmlspecialchars($error) ?>
        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
    </div>
<?php endif; ?>
<?php if ($success): ?>
    <div class="alert alert-success alert-dismissible fade show">
        <i class="fas fa-check-circle me-2"></i><?= htmlspecialchars($success) ?>
        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
    </div>
<?php endif; ?>

<!-- คำอธิบาย -->
<div class="alert mb-4" style="background:#fdf6f0;border:1.5px solid #e8d5c4;border-radius:10px">
    <i class="fas fa-info-circle me-2" style="color:#8B4513"></i>
    <strong>KPI Indicator คืออะไร?</strong>
    กำหนดว่าแต่ละกิจกรรมจะวัดผลสำเร็จด้วยอะไร เช่น กิจกรรม "ประชุมชี้แจง" อาจวัดด้วย "จำนวนผู้เข้าร่วม (คน)" และ "ร้อยละความพึงพอใจ (%)"
    เมื่อสร้างโครงการ ระบบจะดึง template เหล่านี้มาให้กรอกเป้าหมายและผลจริงโดยอัตโนมัติ
</div>

<!-- กิจกรรมแต่ละรายการ -->
<?php foreach ($activities as $act):
    $actIndicators = $indicators[$act['id']] ?? [];
    $ini = mb_strtoupper(mb_substr($act['name'], 0, 2));
?>
<div class="kpi-card">
    <!-- Header -->
    <div class="kpi-card-head" onclick="toggleCard(<?= $act['id'] ?>)">
        <div class="d-flex align-items-center">
            <div class="act-icon"><?= $ini ?></div>
            <h6><?= htmlspecialchars($act['name']) ?></h6>
        </div>
        <div class="d-flex align-items-center gap-2">
            <span class="badge" style="background:#e8d5c4;color:#6b3410;font-size:.72rem">
                <?= count($actIndicators) ?> ตัวชี้วัด
            </span>
            <i class="fas fa-chevron-down" id="chev-<?= $act['id'] ?>"
               style="color:#8B4513;transition:transform .2s;font-size:.8rem"></i>
        </div>
    </div>

    <!-- Body -->
    <div id="body-<?= $act['id'] ?>" style="display:none">
        <!-- indicator list -->
        <?php if (empty($actIndicators)): ?>
            <div class="empty-kpi">
                <i class="fas fa-plus-circle me-1"></i>ยังไม่มีตัวชี้วัด — เพิ่มด้านล่าง
            </div>
        <?php else: ?>
            <?php foreach ($actIndicators as $ind): ?>
            <div class="kpi-indicator-row" id="ind-row-<?= $ind['id'] ?>">
                <div class="d-flex flex-column flex-grow-1">
                    <span class="kpi-name"><?= htmlspecialchars($ind['name']) ?></span>
                    <span class="kpi-meta">
                        หน่วย: <strong><?= htmlspecialchars($ind['unit']) ?></strong>
                        <?php if ($ind['default_target'] !== null): ?>
                        &nbsp;·&nbsp; เป้าหมาย default: <strong><?= number_format($ind['default_target'],0) ?></strong>
                        <?php endif; ?>
                        &nbsp;·&nbsp; ลำดับ: <?= $ind['sort_order'] ?>
                    </span>
                </div>
                <span class="kpi-badge <?= $ind['measure_type'] ?>">
                    <?= $mtypeLabel[$ind['measure_type']] ?>
                </span>
                <button class="btn btn-sm btn-outline-warning py-0 px-2"
                        onclick="openEditModal(<?= htmlspecialchars(json_encode($ind)) ?>)">
                    <i class="fas fa-edit" style="font-size:.75rem"></i>
                </button>
                <form method="post" style="display:inline"
                      onsubmit="return confirm('ลบตัวชี้วัด &quot;<?= htmlspecialchars($ind['name'],ENT_QUOTES) ?>&quot;?')">
                    <input type="hidden" name="csrf_token" value="<?= $csrf ?>">
                    <input type="hidden" name="action"     value="delete_indicator">
                    <input type="hidden" name="id"         value="<?= $ind['id'] ?>">
                    <button type="submit" class="btn btn-sm btn-outline-danger py-0 px-2">
                        <i class="fas fa-trash" style="font-size:.75rem"></i>
                    </button>
                </form>
            </div>
            <?php endforeach; ?>
        <?php endif; ?>

        <!-- Add form -->
        <div class="add-indicator-form">
            <div class="fw-semibold mb-2" style="font-size:.8rem;color:#8B4513">
                <i class="fas fa-plus me-1"></i>เพิ่มตัวชี้วัดใหม่
            </div>
            <form method="post">
                <input type="hidden" name="csrf_token"  value="<?= $csrf ?>">
                <input type="hidden" name="action"      value="add_indicator">
                <input type="hidden" name="activity_id" value="<?= $act['id'] ?>">
                <div class="row g-2">
                    <div class="col-md-4">
                        <label class="form-label">ชื่อตัวชี้วัด *</label>
                        <input type="text" name="name" class="form-control form-control-sm"
                               placeholder="เช่น จำนวนผู้เข้าร่วม" maxlength="200" required>
                    </div>
                    <div class="col-md-2">
                        <label class="form-label">หน่วย *</label>
                        <input type="text" name="unit" class="form-control form-control-sm"
                               placeholder="คน, %, กม." maxlength="50" required>
                    </div>
                    <div class="col-md-2">
                        <label class="form-label">ประเภทวัด</label>
                        <select name="measure_type" class="form-select form-select-sm">
                            <option value="number">ตัวเลข</option>
                            <option value="percent">ร้อยละ (%)</option>
                            <option value="text">บรรยาย</option>
                        </select>
                    </div>
                    <div class="col-md-2">
                        <label class="form-label">เป้าหมาย default</label>
                        <input type="number" name="default_target" class="form-control form-control-sm"
                               placeholder="เช่น 30" min="0" step="0.01">
                    </div>
                    <div class="col-md-1">
                        <label class="form-label">ลำดับ</label>
                        <input type="number" name="sort_order" class="form-control form-control-sm"
                               value="<?= count($actIndicators) + 1 ?>" min="0">
                    </div>
                    <div class="col-md-1 d-flex align-items-end">
                        <button type="submit" class="btn btn-brown btn-sm w-100">
                            <i class="fas fa-plus"></i>
                        </button>
                    </div>
                </div>
            </form>
        </div>
    </div>
</div>
<?php endforeach; ?>

<!-- Edit Modal -->
<div class="modal fade" id="editIndModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content" style="border-radius:12px;border:none">
            <form method="post">
                <input type="hidden" name="csrf_token" value="<?= $csrf ?>">
                <input type="hidden" name="action"     value="edit_indicator">
                <input type="hidden" name="id"         id="edit_ind_id">
                <div class="modal-header" style="background:linear-gradient(135deg,#6b3410,#8B4513);color:#fff;border-radius:12px 12px 0 0">
                    <h6 class="modal-title fw-bold">แก้ไขตัวชี้วัด</h6>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <div class="mb-3">
                        <label class="form-label">ชื่อตัวชี้วัด *</label>
                        <input type="text" name="name" id="edit_ind_name"
                               class="form-control" required maxlength="200">
                    </div>
                    <div class="row g-2 mb-3">
                        <div class="col-md-4">
                            <label class="form-label">หน่วย *</label>
                            <input type="text" name="unit" id="edit_ind_unit"
                                   class="form-control" required maxlength="50">
                        </div>
                        <div class="col-md-4">
                            <label class="form-label">ประเภทวัด</label>
                            <select name="measure_type" id="edit_ind_mtype" class="form-select">
                                <option value="number">ตัวเลข</option>
                                <option value="percent">ร้อยละ (%)</option>
                                <option value="text">บรรยาย</option>
                            </select>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label">เป้าหมาย default</label>
                            <input type="number" name="default_target" id="edit_ind_target"
                                   class="form-control" min="0" step="0.01">
                        </div>
                    </div>
                    <div class="mb-2">
                        <label class="form-label">ลำดับการแสดง</label>
                        <input type="number" name="sort_order" id="edit_ind_sort"
                               class="form-control" min="0">
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-outline-secondary btn-sm" data-bs-dismiss="modal">ยกเลิก</button>
                    <button type="submit" class="btn btn-brown btn-sm">
                        <i class="fas fa-save me-1"></i>บันทึก
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
function toggleCard(id) {
    const body = document.getElementById('body-' + id);
    const chev = document.getElementById('chev-' + id);
    const open = body.style.display !== 'none';
    body.style.display = open ? 'none' : '';
    chev.style.transform = open ? '' : 'rotate(180deg)';
}

function openEditModal(ind) {
    document.getElementById('edit_ind_id').value     = ind.id;
    document.getElementById('edit_ind_name').value   = ind.name;
    document.getElementById('edit_ind_unit').value   = ind.unit;
    document.getElementById('edit_ind_mtype').value  = ind.measure_type;
    document.getElementById('edit_ind_target').value = ind.default_target ?? '';
    document.getElementById('edit_ind_sort').value   = ind.sort_order;
    new bootstrap.Modal(document.getElementById('editIndModal')).show();
}

// เปิด card แรกโดย default
document.addEventListener('DOMContentLoaded', () => {
    const first = document.querySelector('.kpi-card-head');
    if (first) first.click();
});
</script>

<?php include '../includes/footer.php'; ?>