<?php
require_once '../includes/config.php';
require_once '../includes/auth.php';

if (!isAdmin()) {
    header('Location: ../index.php');
    exit;
}

$error = '';

// ── ดึงข้อมูล lookup ──
$provinces      = $pdo->query("SELECT * FROM provinces ORDER BY name")->fetchAll();
$strategies     = $pdo->query("SELECT * FROM strategies ORDER BY name")->fetchAll();
$all_activities = $pdo->query("SELECT id, name FROM activities ORDER BY name")->fetchAll();

// ── ฟังก์ชันลบรูปเก่า ──
function deleteOldImage(PDO $pdo, int $id): void {
    $stmt = $pdo->prepare("SELECT image_path FROM projects WHERE id = ?");
    $stmt->execute([$id]);
    $proj = $stmt->fetch();
    if ($proj && !empty($proj['image_path'])) {
        $file = $_SERVER['DOCUMENT_ROOT'] . '/project-tracker/' . $proj['image_path'];
        if (file_exists($file)) unlink($file);
    }
}


// ── ฟังก์ชัน upload รูป ──
function uploadProjectImage(array $files): ?string {
    if (empty($files['name'][0])) return null;
    $allowed  = ['jpg','jpeg','png','gif'];
    $ext      = strtolower(pathinfo($files['name'][0], PATHINFO_EXTENSION));
    $finfo    = finfo_open(FILEINFO_MIME_TYPE);
    $mime     = finfo_file($finfo, $files['tmp_name'][0]);
    finfo_close($finfo);
    $mimeOk   = in_array($mime, ['image/jpeg','image/png','image/gif']);
    if (!in_array($ext, $allowed) || !$mimeOk) return null;
    if ($files['size'][0] > 2 * 1024 * 1024)   return null;

    $targetDir = $_SERVER['DOCUMENT_ROOT'] . '/project-tracker/uploads/projects/';
    if (!is_dir($targetDir)) mkdir($targetDir, 0755, true);
    $filename = 'project_' . bin2hex(random_bytes(8)) . '.' . $ext;
    if (!move_uploaded_file($files['tmp_name'][0], $targetDir . $filename)) return null;
    return 'uploads/projects/' . $filename;
}

// ════════════════════════════════════════════════
//  ตรวจสอบ columns และ Auto-migrate (ทำก่อนสิ่งอื่น)
// ════════════════════════════════════════════════
$_hasStatusCol     = false;
$_hasWeightCol     = false;
$_hasBudgetCol     = false;

// ── status column ──
try {
    $pdo->query("SELECT status FROM project_activities LIMIT 1");
    $_hasStatusCol = true;
} catch (PDOException $e) {
    try {
        $pdo->exec("ALTER TABLE project_activities
            ADD COLUMN status ENUM('ยังไม่เริ่ม','กำลังดำเนินการ','เสร็จสิ้น','ยกเลิก')
            NOT NULL DEFAULT 'ยังไม่เริ่ม' AFTER end_date");
        $_hasStatusCol = true;
    } catch (PDOException $e2) { $_hasStatusCol = false; }
}

// ── weight / weight_result columns (แทน kpi_target/kpi_result) ──
try {
    $pdo->query("SELECT weight FROM project_activities LIMIT 1");
    $_hasWeightCol = true;
} catch (PDOException $e) {
    try {
        $pdo->exec("ALTER TABLE project_activities
            ADD COLUMN weight        DECIMAL(8,2) NOT NULL DEFAULT 0 AFTER kpi_result,
            ADD COLUMN weight_result DECIMAL(8,2) NOT NULL DEFAULT 0 AFTER weight");
        $_hasWeightCol = true;
    } catch (PDOException $e2) { $_hasWeightCol = false; }
}

// ── budget_plan / budget_actual columns ──
try {
    $pdo->query("SELECT budget_plan FROM project_activities LIMIT 1");
    $_hasBudgetCol = true;
} catch (PDOException $e) {
    try {
        $pdo->exec("ALTER TABLE project_activities
            ADD COLUMN budget_plan   BIGINT NOT NULL DEFAULT 0 AFTER weight_result,
            ADD COLUMN budget_actual BIGINT NOT NULL DEFAULT 0 AFTER budget_plan");
        $_hasBudgetCol = true;
    } catch (PDOException $e2) { $_hasBudgetCol = false; }
}

// ════════════════════════════════════════════════
//  POST handler
// ════════════════════════════════════════════════
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    if (!verifyCSRFToken($_POST['csrf_token'] ?? '')) {
        die('Invalid CSRF token');
    }

    // ── เพิ่ม / แก้ไข ──
    if (in_array($_POST['action'], ['add','edit'])) {
        $is_edit = ($_POST['action'] === 'edit');
        $id      = $is_edit ? (int)$_POST['id'] : null;

        $name           = trim($_POST['name'] ?? '');
        // ถ้าไม่ได้กรอกชื่อโครงการ (cascade mode) — ใช้ชื่อโครงการย่อยแทน
        if (empty($name) && !empty($_POST['sub_project_id'])) {
            $spRow = $pdo->prepare("SELECT name FROM sub_projects WHERE id=?");
            $spRow->execute([(int)$_POST['sub_project_id']]);
            $name = trim($spRow->fetchColumn() ?: '');
        }
        $description    = trim($_POST['description'] ?? '');
        $status         = $_POST['status'] ?? 'วางแผน';
        $province_id    = !empty($_POST['province_id'])    ? (int)$_POST['province_id']    : null;
        $district_id    = !empty($_POST['district_id'])    ? (int)$_POST['district_id']    : null;
        $strategy_id    = !empty($_POST['strategy_id'])    ? (int)$_POST['strategy_id']    : null;
        $sub_project_id = !empty($_POST['sub_project_id']) ? (int)$_POST['sub_project_id'] : null;

        // รับค่าจาก activity_selector component (3-level cascade)
        $activity_ids      = array_map('intval', $_POST['activities'] ?? []);
        $activity_details  = $_POST['activity_details']   ?? [];
        $activity_kpi      = $_POST['activity_kpi']       ?? [];   // legacy (เก็บไว้ backward compat)
        $activity_kpi_res  = $_POST['activity_kpi_result']?? [];
        $activity_weight   = $_POST['activity_weight']      ?? [];
        $activity_wres     = $_POST['activity_weight_result']?? [];
        $activity_budget   = $_POST['activity_budget_plan'] ?? [];
        $activity_bactual  = $_POST['activity_budget_actual']?? [];
        $activity_start    = $_POST['activity_start']     ?? [];
        $activity_end      = $_POST['activity_end']       ?? [];
        $activity_status   = $_POST['activity_status']    ?? [];

        // คำนวณ progress
        // 1) ถ้า JS ส่ง progress_manual มา (จากการกดปุ่มคำนวณ) → ใช้ค่านั้น
        // 2) ถ้าไม่มี → คำนวณจาก activity_status เอง
        $manual_prog = $_POST['progress_manual'] ?? '';
        if ($manual_prog !== '' && is_numeric($manual_prog)) {
            $progress = max(0, min(100, (int)$manual_prog));
        } else {
            // คำนวณ server-side แบบน้ำหนัก: Σ(weight_result) / Σ(weight) × 100
            $total_weight  = 0;
            $done_weight   = 0;
            foreach ($activity_ids as $aid) {
                $w  = (float)($activity_weight[(string)$aid] ?? $activity_weight[$aid] ?? 0);
                $wr = (float)($activity_wres[(string)$aid]   ?? $activity_wres[$aid]   ?? 0);
                $total_weight += $w;
                $done_weight  += $wr;
                // fallback: ถ้าไม่มี weight_result แต่สถานะ=เสร็จสิ้น ให้ใช้ weight แทน
                if ($wr == 0) {
                    $actStatus = $activity_status[(string)$aid] ?? $activity_status[$aid] ?? '';
                    if ($actStatus === 'เสร็จสิ้น') $done_weight += $w;
                }
            }
            if ($total_weight > 0) {
                $progress = (int)round(($done_weight / $total_weight) * 100);
            } elseif (count($activity_ids) > 0) {
                // fallback count-based ถ้าไม่มีน้ำหนัก
                $done_acts = 0;
                foreach ($activity_ids as $aid) {
                    $actStatus = $activity_status[(string)$aid] ?? $activity_status[$aid] ?? '';
                    if ($actStatus === 'เสร็จสิ้น') $done_acts++;
                }
                $progress = (int)round($done_acts / count($activity_ids) * 100);
            } elseif ($is_edit) {
                // ไม่มีกิจกรรมส่งมา → คงค่าเดิม
                $keepProg = $pdo->prepare("SELECT progress FROM projects WHERE id=?");
                $keepProg->execute([$id]);
                $progress = (int)($keepProg->fetchColumn() ?? 0);
            } else {
                $progress = 0;
            }
        }

        $pdo->beginTransaction();
        try {
            $imagePath = null;
            if (!empty($_FILES['images']['name'][0])) {
                $imagePath = uploadProjectImage($_FILES['images']);
            }

            if ($is_edit) {
                // รูปเก่า
                $oldRow = $pdo->prepare("SELECT image_path FROM projects WHERE id = ?");
                $oldRow->execute([$id]);
                $oldImg = $oldRow->fetchColumn();
                if (!$imagePath) {
                    $imagePath = $oldImg; // คงรูปเดิม
                } elseif ($oldImg) {
                    $oldFull = $_SERVER['DOCUMENT_ROOT'] . '/project-tracker/' . $oldImg;
                    if (file_exists($oldFull)) unlink($oldFull);
                }

                $pdo->prepare("UPDATE projects SET
                    name=?, description=?, status=?, progress=?,
                    province_id=?, district_id=?, strategy_id=?, sub_project_id=?,
                    image_path=?, updated_at=NOW()
                    WHERE id=?")
                    ->execute([$name,$description,$status,$progress,
                               $province_id,$district_id,$strategy_id,$sub_project_id,
                               $imagePath,$id]);

                $pdo->prepare("DELETE FROM project_activities WHERE project_id=?")->execute([$id]);
            } else {
                $pdo->prepare("INSERT INTO projects
                    (name,description,status,progress,province_id,district_id,strategy_id,sub_project_id,image_path)
                    VALUES (?,?,?,?,?,?,?,?,?)")
                    ->execute([$name,$description,$status,$progress,
                               $province_id,$district_id,$strategy_id,$sub_project_id,$imagePath]);
                $id = (int)$pdo->lastInsertId();
            }

            // บันทึก activities (พร้อม KPI, วันที่ และสถานะ)
            if (!empty($activity_ids)) {
                // สร้าง INSERT ที่รองรับ columns ใหม่
                $colsDef = "project_id,activity_id,details,kpi_target,kpi_result,start_date,end_date";
                $valsDef = "?,?,?,?,?,?,?";
                if ($_hasStatusCol) { $colsDef .= ",status";       $valsDef .= ",?"; }
                if ($_hasWeightCol) { $colsDef .= ",weight,weight_result"; $valsDef .= ",?,?"; }
                if ($_hasBudgetCol) { $colsDef .= ",budget_plan,budget_actual"; $valsDef .= ",?,?"; }
                $ins = $pdo->prepare("INSERT INTO project_activities ($colsDef) VALUES ($valsDef)");

                foreach ($activity_ids as $aid) {
                    if ($aid < 1) continue;
                    $detail   = mb_substr(trim($activity_details[$aid]  ?? ''), 0, 2000);
                    // kpi_target/kpi_result เก็บน้ำหนักเป็น string สำหรับ backward compat
                    $wVal     = (float)($activity_weight[(string)$aid] ?? $activity_weight[$aid] ?? 0);
                    $wrVal    = (float)($activity_wres[(string)$aid]   ?? $activity_wres[$aid]   ?? 0);
                    $kpi      = (string)$wVal;   // เก็บน้ำหนักใน kpi_target ด้วย (legacy)
                    $kpiRes   = (string)$wrVal;
                    $bPlan    = (int)($activity_budget[(string)$aid]   ?? $activity_budget[$aid]   ?? 0);
                    $bActual  = (int)($activity_bactual[(string)$aid]  ?? $activity_bactual[$aid]  ?? 0);
                    $rawStat  = $activity_status[(string)$aid] ?? $activity_status[$aid] ?? 'ยังไม่เริ่ม';
                    $actStat  = in_array($rawStat, ['ยังไม่เริ่ม','กำลังดำเนินการ','เสร็จสิ้น','ยกเลิก'])
                                ? $rawStat : 'ยังไม่เริ่ม';
                    $aStart   = !empty($activity_start[$aid]) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $activity_start[$aid]) ? $activity_start[$aid] : null;
                    $aEnd     = !empty($activity_end[$aid])   && preg_match('/^\d{4}-\d{2}-\d{2}$/', $activity_end[$aid])   ? $activity_end[$aid]   : null;

                    $params = [$id, $aid, $detail, $kpi, $kpiRes, $aStart, $aEnd];
                    if ($_hasStatusCol) $params[] = $actStat;
                    if ($_hasWeightCol) { $params[] = $wVal; $params[] = $wrVal; }
                    if ($_hasBudgetCol) { $params[] = $bPlan; $params[] = $bActual; }
                    $ins->execute($params);
                }
            }

            $pdo->commit();
            $_SESSION['message'] = $is_edit ? 'อัปเดตโครงการสำเร็จ' : 'เพิ่มโครงการสำเร็จ';
            header('Location: projects.php');
            exit;
        } catch (Exception $e) {
            $pdo->rollBack();
            $error = 'เกิดข้อผิดพลาด: ' . $e->getMessage();
        }
    }

    // ── ลบ ──
    elseif ($_POST['action'] === 'delete') {
        $id = (int)$_POST['id'];
        deleteOldImage($pdo, $id);
        $pdo->prepare("DELETE FROM projects WHERE id=?")->execute([$id]);
        $_SESSION['message'] = 'ลบโครงการสำเร็จ';
        header('Location: projects.php');
        exit;
    }
}

// ════════════════════════════════════════════════
//  ดึงโครงการทั้งหมด
// ════════════════════════════════════════════════
$projects = $pdo->query("
    SELECT p.*,
           pr.name AS province_name,
           d.name  AS district_name,
           s.name  AS strategy_name,
           sp.name AS sub_project_name
    FROM projects p
    LEFT JOIN provinces    pr ON p.province_id    = pr.id
    LEFT JOIN districts     d ON p.district_id     = d.id
    LEFT JOIN strategies    s ON p.strategy_id     = s.id
    LEFT JOIN sub_projects sp ON p.sub_project_id  = sp.id
    ORDER BY p.created_at DESC
")->fetchAll();

// ดึงกิจกรรมพร้อมรายละเอียด, KPI, สถานะ ของแต่ละโครงการ
$projectActivities = [];

foreach ($projects as $proj) {
    $selWeight = $_hasWeightCol
        ? "COALESCE(pa.weight,0) AS weight, COALESCE(pa.weight_result,0) AS weight_result,"
        : "0 AS weight, 0 AS weight_result,";
    $selBudget = $_hasBudgetCol
        ? "COALESCE(pa.budget_plan,0) AS budget_plan, COALESCE(pa.budget_actual,0) AS budget_actual,"
        : "0 AS budget_plan, 0 AS budget_actual,";
    if ($_hasStatusCol) {
        $s = $pdo->prepare("SELECT a.id, a.name,
                                   pa.details, pa.kpi_target, pa.kpi_result,
                                   $selWeight $selBudget
                                   pa.start_date, pa.end_date,
                                   COALESCE(pa.status,'ยังไม่เริ่ม') AS status
                            FROM project_activities pa
                            JOIN activities a ON pa.activity_id = a.id
                            WHERE pa.project_id = ?
                            ORDER BY pa.id");
    } else {
        $s = $pdo->prepare("SELECT a.id, a.name,
                                   pa.details,
                                   COALESCE(pa.kpi_target,'') AS kpi_target,
                                   COALESCE(pa.kpi_result,'') AS kpi_result,
                                   $selWeight $selBudget
                                   pa.start_date, pa.end_date,
                                   'ยังไม่เริ่ม' AS status
                            FROM project_activities pa
                            JOIN activities a ON pa.activity_id = a.id
                            WHERE pa.project_id = ?
                            ORDER BY pa.id");
    }
    $s->execute([$proj['id']]);
    $projectActivities[$proj['id']] = $s->fetchAll();
}

// JSON สำหรับ JS (ใช้ใน activity selector)
$all_activities_json = json_encode(array_values($all_activities));
?>
<?php include '../includes/header.php'; ?>

<?php /* ══════════════════ ACTIVITY SELECTOR STYLES ══════════════════ */ ?>
<style>
/* ── Scope ── */
.act-selector-wrap*,.act-selector-wrap *::before,.act-selector-wrap *::after{box-sizing:border-box}
/* ── Label ── */
.act-label{display:flex;align-items:center;gap:6px;font-size:.8125rem;font-weight:600;color:#3d2b1f;margin-bottom:6px}
.act-count-badge{display:inline-flex;align-items:center;justify-content:center;min-width:20px;height:20px;padding:0 6px;background:#8B4513;color:#fff;font-size:.7rem;font-weight:700;border-radius:999px;transition:transform .2s}
.act-count-badge.bump{transform:scale(1.4)}
/* ── Trigger ── */
.act-dropdown-wrap{position:relative}
.act-trigger{width:100%;display:flex;align-items:center;gap:8px;padding:0 12px;height:42px;background:#fff;border:1.5px solid #d4b896;border-radius:8px;cursor:text;transition:border-color .15s,box-shadow .15s}
.act-trigger:focus-within{border-color:#8B4513;box-shadow:0 0 0 3px rgba(139,69,19,.13);outline:none}
.act-search-input{flex:1;border:none;outline:none;background:transparent;font-size:.875rem;color:#1a1a1a;min-width:0}
.act-search-input::placeholder{color:#aaa}
.act-caret{color:#8B4513;transition:transform .2s;flex-shrink:0}
.act-trigger[aria-expanded=true] .act-caret{transform:rotate(180deg)}
/* ── Panel ── */
.act-panel{position:absolute;top:calc(100% + 5px);left:0;right:0;z-index:1060;background:#fff;border:1.5px solid #d4b896;border-radius:10px;box-shadow:0 8px 30px rgba(0,0,0,.13);display:none;overflow:hidden;animation:actSlideIn .15s ease}
.act-panel.open{display:block}
@keyframes actSlideIn{from{opacity:0;transform:translateY(-6px)}to{opacity:1;transform:translateY(0)}}
.act-panel-inner{max-height:210px;overflow-y:auto;padding:6px}
.act-panel-inner::-webkit-scrollbar{width:4px}
.act-panel-inner::-webkit-scrollbar-thumb{background:#d4b896;border-radius:99px}
/* ── Options ── */
.act-option{display:flex;align-items:center;gap:10px;padding:8px 10px;border-radius:7px;cursor:pointer;transition:background .1s;user-select:none}
.act-option:hover{background:#fdf6f0}
.act-option.selected{background:#fef3eb}
.act-option-check{width:18px;height:18px;flex-shrink:0;border:1.5px solid #d4b896;border-radius:5px;display:flex;align-items:center;justify-content:center;color:transparent;transition:all .15s}
.act-option.selected .act-option-check{background:#8B4513;border-color:#8B4513;color:#fff}
.act-option-name{font-size:.875rem;color:#2d1a0e}
.act-no-result{padding:14px;text-align:center;font-size:.8125rem;color:#999}
/* ── Panel footer (add new) ── */
.act-panel-footer{border-top:1px solid #f0e4d8;padding:8px}
.act-add-new-btn{width:100%;display:flex;align-items:center;gap:7px;padding:8px 12px;background:#fdf6f0;border:1.5px dashed #d4b896;border-radius:7px;color:#8B4513;font-size:.8125rem;font-weight:600;cursor:pointer;transition:all .15s}
.act-add-new-btn:hover{background:#ffeedd;border-color:#8B4513}
.act-add-new-btn:disabled{opacity:.6;cursor:not-allowed}
/* ── Selected list ── */
.act-selected-list{margin-top:10px;display:flex;flex-direction:column;gap:10px}
/* ── Card ── */
.act-card{background:#fff;border:1.5px solid #e8d5c4;border-radius:10px;overflow:hidden;transition:box-shadow .15s;animation:actCardIn .2s ease}
.act-card:hover{box-shadow:0 3px 12px rgba(139,69,19,.1)}
@keyframes actCardIn{from{opacity:0;transform:translateY(-8px) scale(.98)}to{opacity:1;transform:translateY(0) scale(1)}}
.act-card-header{display:flex;align-items:center;gap:10px;padding:10px 12px;background:#fdf6f0;cursor:pointer;user-select:none}
.act-card-icon{width:28px;height:28px;border-radius:7px;background:#8B4513;color:#fff;display:flex;align-items:center;justify-content:center;font-size:.72rem;font-weight:700;flex-shrink:0;letter-spacing:0}
.act-card-name{flex:1;font-size:.875rem;font-weight:600;color:#2d1a0e;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
.act-card-chevron{width:22px;height:22px;display:flex;align-items:center;justify-content:center;color:#8B4513;transition:transform .2s;flex-shrink:0}
.act-card.collapsed .act-card-chevron{transform:rotate(-90deg)}
.act-card-remove{width:28px;height:28px;display:flex;align-items:center;justify-content:center;background:none;border:none;color:#c0392b;cursor:pointer;border-radius:6px;transition:background .12s;flex-shrink:0;padding:0}
.act-card-remove:hover{background:#fdecea}
.act-card-body{padding:12px;border-top:1px solid #f0e4d8}
.act-card-body label{font-size:.75rem;font-weight:600;color:#8B4513;margin-bottom:5px;display:block}
.act-detail-ta{width:100%;min-height:72px;padding:9px 11px;border:1.5px solid #e8d5c4;border-radius:7px;font-size:.8125rem;font-family:inherit;color:#1a1a1a;resize:vertical;transition:border-color .15s,box-shadow .15s;background:#fafafa}
.act-detail-ta:focus{border-color:#8B4513;box-shadow:0 0 0 3px rgba(139,69,19,.1);outline:none;background:#fff}
.act-detail-ta::placeholder{color:#bbb}
/* ── Empty state ── */
.act-empty-state{display:flex;flex-direction:column;align-items:center;gap:8px;padding:20px;border:1.5px dashed #e8d5c4;border-radius:10px;color:#bbb;font-size:.8125rem;text-align:center}
/* ── Progress box ── */
.prog-box{background:linear-gradient(135deg,#fdf6f0,#fef9f5);border:1.5px solid #e8d5c4;border-radius:10px;padding:14px 16px;margin-top:14px}
.prog-box-head{display:flex;justify-content:space-between;align-items:center;margin-bottom:8px}
.prog-box-label{font-size:.78rem;font-weight:700;color:#8B4513;display:flex;align-items:center;gap:6px}
.prog-pct{font-size:1.1rem;font-weight:800;color:#5c2d0a}
.prog-track{height:10px;background:#f0e4d8;border-radius:99px;overflow:hidden}
.prog-fill{height:100%;border-radius:99px;background:linear-gradient(90deg,#c06020,#8B4513);transition:width .4s cubic-bezier(.34,1.56,.64,1)}
.prog-items{display:flex;gap:6px;flex-wrap:wrap;margin-top:10px}
.prog-item{display:flex;align-items:center;gap:5px;font-size:.71rem;color:#9a7055;background:#fff;border:1px solid #e8d5c4;border-radius:99px;padding:3px 9px;transition:all .2s}
.prog-item.done{color:#8B4513;border-color:#c8956a;background:#fdf6f0;font-weight:600}
/* ── Modal header ── */
.modal-hdr-brown{background:linear-gradient(135deg,#6b3410,#8B4513);color:#fff;border-radius:10px 10px 0 0;padding:16px 20px}
.modal-hdr-brown h5{font-weight:700;font-size:1rem;margin:0}
.modal-hdr-brown .btn-close{filter:invert(1)}
.modal-content{border-radius:10px;border:none;box-shadow:0 20px 60px rgba(0,0,0,.18)}
.modal-body{max-height:78vh;overflow-y:auto}
.modal-body::-webkit-scrollbar{width:5px}
.modal-body::-webkit-scrollbar-thumb{background:#d4b896;border-radius:99px}
.section-div{display:flex;align-items:center;gap:10px;font-size:.72rem;font-weight:700;color:#8B4513;letter-spacing:.07em;text-transform:uppercase;margin:16px 0 12px}
.section-div::after{content:'';flex:1;height:1px;background:linear-gradient(to right,#e8d5c4,transparent)}
.modal-footer{border-top:1px solid #f0e4d8;padding:12px 20px}
.btn-save{background:linear-gradient(135deg,#8B4513,#6b3410);border:none;color:#fff;font-weight:700;border-radius:8px;padding:9px 24px;box-shadow:0 2px 8px rgba(139,69,19,.3);transition:opacity .15s,transform .1s}
.btn-save:hover{opacity:.91;transform:translateY(-1px)}
.form-label{font-size:.8125rem;font-weight:600;color:#3d2b1f}
.btn-calc-prog{display:inline-flex;align-items:center;gap:5px;padding:4px 12px;border-radius:8px;border:1.5px solid #8B4513;background:#fff;color:#8B4513;font-size:.78rem;font-weight:700;cursor:pointer;transition:background .2s,color .2s,border-color .2s}
.btn-calc-prog:hover{background:#8B4513;color:#fff}
.btn-calc-prog.calc-done{background:#16a34a;border-color:#16a34a;color:#fff}
.btn-calc-prog.calc-done:hover{background:#15803d;border-color:#15803d}
.act-status-sel{border:1.5px solid #e8d5c4;border-radius:7px;font-size:.78rem;padding:3px 6px;color:#3d2b1f;cursor:pointer}
.act-status-sel:focus{outline:none;border-color:#8B4513;box-shadow:0 0 0 2px rgba(139,69,19,.15)}
.act-status-sel.done{background:#dcfce7;border-color:#16a34a;color:#15803d;font-weight:700}
.act-status-sel.wip {background:#fef9c3;border-color:#ca8a04;color:#92400e}
.act-status-sel.cancel{background:#fee2e2;border-color:#dc2626;color:#991b1b}
.act-field-lbl{display:block;font-size:.72rem;font-weight:700;color:#8B4513;margin-bottom:3px}
.act-card-body .form-control-sm{border-color:#e8d5c4;font-size:.82rem}
.act-card-body .form-control-sm:focus{border-color:#8B4513;box-shadow:0 0 0 2px rgba(139,69,19,.12)}
/* ── Completed activity card style ── */
.act-card.act-done{border-color:#bbf7d0;background:#f0fdf4;opacity:.9}
.act-card.act-done .act-card-header{background:#dcfce7}
.act-card.act-done .act-card-icon{background:#16a34a}
.act-card.act-done .act-card-name{color:#166534;text-decoration:line-through;text-decoration-color:#16a34a60}
.act-card.act-done .act-card-body{background:#f0fdf4}
/* toggle button for completed */
.btn-toggle-done{display:inline-flex;align-items:center;gap:5px;padding:4px 12px;border:1.5px solid #bbf7d0;background:#dcfce7;color:#166534;border-radius:8px;font-size:.75rem;font-weight:700;cursor:pointer;transition:all .15s;user-select:none}
.btn-toggle-done:hover{background:#bbf7d0}
.btn-toggle-done .done-count{display:inline-flex;align-items:center;justify-content:center;min-width:18px;height:18px;background:#16a34a;color:#fff;border-radius:99px;font-size:.65rem;padding:0 5px}
.act-done-hidden{display:none}
.img-preview-wrap{display:flex;flex-wrap:wrap;gap:8px;margin-top:8px}
.img-preview-item{position:relative;width:76px;height:76px;border-radius:8px;overflow:hidden;border:1.5px solid #e8d5c4}
.img-preview-item img{width:100%;height:100%;object-fit:cover}
.img-preview-sz{position:absolute;bottom:0;left:0;right:0;background:rgba(0,0,0,.55);color:#fff;font-size:.6rem;text-align:center;padding:1px 2px}
.img-preview-err{border-color:#dc3545!important}
</style>

<style>
/* ════════════════════════════════════
   3-LEVEL CASCADE STYLES
════════════════════════════════════ */
/* Step indicator */
.cascade-steps{display:flex;align-items:center;gap:0;background:#fdf6f0;border-radius:12px;padding:14px 20px;border:1.5px solid #e8d5c4}
.cs-step{display:flex;align-items:center;gap:8px;flex:1;opacity:.4;transition:opacity .25s}
.cs-step.active{opacity:1}
.cs-step.done{opacity:.75}
.cs-num{width:28px;height:28px;border-radius:50%;background:#d4b896;color:#6b3410;display:flex;align-items:center;justify-content:center;font-size:.75rem;font-weight:800;transition:background .25s,color .25s;flex-shrink:0}
.cs-step.active .cs-num{background:#8B4513;color:#fff}
.cs-step.done .cs-num{background:#198754;color:#fff}
.cs-label{font-size:.78rem;font-weight:600;color:#3d2b1f}
.cs-arrow{color:#d4b896;font-size:1.3rem;font-weight:300;margin:0 4px;flex-shrink:0}

/* Cascade panel */
.cascade-panel{margin-bottom:16px;transition:opacity .25s}
.cascade-panel.cascade-locked{opacity:.45;pointer-events:none}
.cascade-panel.cascade-locked .form-select,.cascade-panel.cascade-locked .form-control{background:#f8f4f0}

/* Step badge */
.step-badge{display:inline-flex;align-items:center;justify-content:center;width:20px;height:20px;border-radius:50%;background:#8B4513;color:#fff;font-size:.68rem;font-weight:800;margin-right:5px;vertical-align:middle;flex-shrink:0}

/* Activity list (step 3) */
.cascade-act-list{border:1.5px solid #e8d5c4;border-radius:10px;max-height:200px;overflow-y:auto;background:#fff}
.cascade-act-list::-webkit-scrollbar{width:4px}
.cascade-act-list::-webkit-scrollbar-thumb{background:#d4b896;border-radius:99px}
.cascade-act-empty{padding:24px;text-align:center;color:#bbb;font-size:.83rem;display:flex;flex-direction:column;align-items:center;gap:6px}
.cascade-act-item{display:flex;align-items:center;gap:10px;padding:10px 14px;cursor:pointer;transition:background .12s;user-select:none;border-bottom:1px solid #f5f0eb}
.cascade-act-item:last-child{border-bottom:none}
.cascade-act-item:hover{background:#fdf6f0}
.cascade-act-item.selected{background:#fef3eb}
.cai-check{width:20px;height:20px;border-radius:6px;border:1.5px solid #d4b896;display:flex;align-items:center;justify-content:center;flex-shrink:0;transition:all .15s;color:transparent}
.cascade-act-item.selected .cai-check{background:#8B4513;border-color:#8B4513;color:#fff}
.cai-name{flex:1;font-size:.875rem;color:#2d1a0e}
.cai-tag{font-size:.68rem;background:#e8f5e9;color:#2e7d32;border-radius:99px;padding:2px 8px;font-weight:600}

/* Activity detail card */
.adc-card{background:#fff;border:1.5px solid #e8d5c4;border-radius:12px;overflow:hidden;margin-bottom:10px;animation:adcIn .2s ease}
@keyframes adcIn{from{opacity:0;transform:translateY(-6px) scale(.98)}to{opacity:1;transform:translateY(0) scale(1)}}
.adc-header{display:flex;align-items:center;gap:10px;padding:10px 14px;background:#fdf6f0;cursor:pointer}
.adc-icon{width:30px;height:30px;border-radius:8px;background:#8B4513;color:#fff;display:flex;align-items:center;justify-content:center;font-size:.72rem;font-weight:800;flex-shrink:0}
.adc-title{flex:1;font-size:.875rem;font-weight:700;color:#2d1a0e;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
.adc-chevron{color:#8B4513;transition:transform .2s;flex-shrink:0}
.adc-card.collapsed .adc-chevron{transform:rotate(-90deg)}
.adc-remove{background:none;border:none;color:#c0392b;cursor:pointer;border-radius:6px;padding:3px 6px;transition:background .12s}
.adc-remove:hover{background:#fdecea}
.adc-body{padding:14px;border-top:1px solid #f0e4d8}
.adc-field label{font-size:.73rem;font-weight:700;color:#8B4513;margin-bottom:4px;display:block}
.adc-field input,.adc-field textarea{font-size:.82rem;border-color:#e8d5c4;border-radius:7px}
.adc-field input:focus,.adc-field textarea:focus{border-color:#8B4513;box-shadow:0 0 0 3px rgba(139,69,19,.1);outline:none}
.adc-grid{display:grid;grid-template-columns:1fr 1fr;gap:10px}
</style>
<?php /* ══════════════════ TABLE CARD ══════════════════ */ ?>
<div class="card shadow-sm border-0">
    <div class="card-header bg-white py-3">
        <div class="row align-items-center">
            <div class="col">
                <h5 class="mb-0 fw-bold"><i class="fas fa-list me-2"></i>จัดการโครงการ</h5>
            </div>
            <div class="col-auto">
                <button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#addProjectModal">
                    <i class="fas fa-plus me-1"></i>เพิ่มโครงการ
                </button>
            </div>
        </div>
    </div>
    <div class="card-body p-0">
        <?php if (isset($_SESSION['message'])): ?>
            <div class="alert alert-success m-3"><?= htmlspecialchars($_SESSION['message']); unset($_SESSION['message']); ?></div>
        <?php endif; ?>
        <?php if ($error): ?>
            <div class="alert alert-danger m-3"><?= htmlspecialchars($error) ?></div>
        <?php endif; ?>

        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead class="bg-light">
                    <tr>
                        <th>รูป</th>
                        <th>ชื่อโครงการ</th>
                        <th>จังหวัด/อำเภอ</th>
                        <th>กลยุทธ์</th>
                        <th>โครงการย่อย</th>
                        <th>กิจกรรม</th>
                        <th>สถานะ</th>
                        <th>คืบหน้า</th>
                        <th class="text-end">จัดการ</th>
                    </tr>
                </thead>
                <tbody>
                <?php foreach ($projects as $proj):
                    $badge = 'secondary';
                    if ($proj['status'] === 'กำลังดำเนินการ') $badge = 'primary';
                    elseif ($proj['status'] === 'เสร็จสิ้น')  $badge = 'success';
                    elseif ($proj['status'] === 'ระงับ')       $badge = 'danger';
                    $acts = $projectActivities[$proj['id']] ?? [];
                ?>
                    <tr>
                        <td>
                            <?php if (!empty($proj['image_path'])): ?>
                                <img src="/project-tracker/<?= htmlspecialchars($proj['image_path']) ?>"
                                     style="width:50px;height:50px;object-fit:cover;border-radius:8px">
                            <?php else: ?>
                                <i class="fas fa-image fa-2x text-secondary"></i>
                            <?php endif; ?>
                        </td>
                        <td class="fw-semibold"><?= htmlspecialchars($proj['name']) ?></td>
                        <td>
                            <?= htmlspecialchars($proj['province_name'] ?? '-') ?><br>
                            <small class="text-muted"><?= htmlspecialchars($proj['district_name'] ?? '-') ?></small>
                        </td>
                        <td><?= htmlspecialchars($proj['strategy_name'] ?? '-') ?></td>
                        <td><?= htmlspecialchars($proj['sub_project_name'] ?? '-') ?></td>
                        <td>
                            <?php if (empty($acts)): ?>
                                <span class="text-muted">-</span>
                            <?php else: ?>
                                <?php foreach ($acts as $act): ?>
                                    <span class="badge bg-info text-dark mb-1 d-inline-block"
                                          title="<?= htmlspecialchars($act['details'] ?? '') ?>">
                                        <?= htmlspecialchars($act['name']) ?>
                                    </span>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </td>
                        <td><span class="badge bg-<?= $badge ?>"><?= htmlspecialchars($proj['status']) ?></span></td>
                        <td>
                            <?php
                            $pct = (int)$proj['progress'];
                            $bar_color = $pct >= 80 ? '#16a34a' : ($pct >= 50 ? '#d97706' : '#8B4513');
                            ?>
                            <div class="progress mb-1" style="height:8px;width:90px;border-radius:99px;background:#f0e4d8">
                                <div style="width:<?= $pct ?>%;height:100%;border-radius:99px;background:<?= $bar_color ?>;transition:width .4s"></div>
                            </div>
                            <small class="fw-semibold" style="color:<?= $bar_color ?>"><?= $pct ?>%</small>
                        </td>
                        <td class="text-end">
                            <button class="btn btn-sm btn-outline-warning me-1"
                                    data-bs-toggle="modal"
                                    data-bs-target="#editModal<?= $proj['id'] ?>">
                                <i class="fas fa-edit"></i>
                            </button>
                            <form method="post" style="display:inline"
                                  onsubmit="return confirm('ยืนยันการลบโครงการนี้?')">
                                <input type="hidden" name="action"     value="delete">
                                <input type="hidden" name="id"         value="<?= (int)$proj['id'] ?>">
                                <input type="hidden" name="csrf_token" value="<?= generateCSRFToken() ?>">
                                <button type="submit" class="btn btn-sm btn-outline-danger">
                                    <i class="fas fa-trash"></i>
                                </button>
                            </form>
                        </td>
                    </tr>

                    <?php /* ══════ EDIT MODAL ══════ */ ?>
                    <div class="modal fade" id="editModal<?= $proj['id'] ?>" tabindex="-1" aria-hidden="true">
                        <div class="modal-dialog modal-lg modal-dialog-scrollable">
                            <div class="modal-content">
                                <form method="post" enctype="multipart/form-data">
                                    <input type="hidden" name="action"     value="edit">
                                    <input type="hidden" name="id"         value="<?= (int)$proj['id'] ?>">
                                    <input type="hidden" name="csrf_token" value="<?= generateCSRFToken() ?>">

                                    <div class="modal-hdr-brown d-flex justify-content-between align-items-center">
                                        <h5><i class="fas fa-edit me-2"></i>แก้ไขโครงการ</h5>
                                        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                                    </div>

                                    <div class="modal-body px-4 py-3">

                                        <?php /* ── ข้อมูลพื้นฐาน ── */ ?>
                                        <div class="section-div">ข้อมูลโครงการ</div>
                                        <div class="row g-3 mb-3">
                                            <div class="col-md-8">
                                                <label class="form-label">ชื่อโครงการ <span class="text-danger">*</span></label>
                                                <input type="text" name="name" class="form-control"
                                                       value="<?= htmlspecialchars($proj['name']) ?>"
                                                       required maxlength="255">
                                            </div>
                                            <div class="col-md-4">
                                                <label class="form-label">สถานะ</label>
                                                <select name="status" class="form-select">
                                                    <?php foreach (['วางแผน','กำลังดำเนินการ','เสร็จสิ้น','ระงับ'] as $st): ?>
                                                        <option value="<?= $st ?>" <?= $proj['status']===$st?'selected':'' ?>><?= $st ?></option>
                                                    <?php endforeach; ?>
                                                </select>
                                            </div>
                                        </div>
                                        <div class="mb-3">
                                            <label class="form-label">คำอธิบาย</label>
                                            <textarea name="description" class="form-control" rows="3"
                                                      placeholder="อธิบายโครงการโดยย่อ..."><?= htmlspecialchars($proj['description']) ?></textarea>
                                        </div>

                                        <?php /* ── ที่ตั้ง ── */ ?>
                                        <div class="section-div">ที่ตั้ง &amp; กลยุทธ์</div>
                                        <div class="row g-3 mb-3">
                                            <div class="col-md-6">
                                                <label class="form-label">จังหวัด</label>
                                                <select name="province_id"
                                                        class="form-select province-sel"
                                                        data-target="dist-edit-<?= $proj['id'] ?>">
                                                    <option value="">-- เลือกจังหวัด --</option>
                                                    <?php foreach ($provinces as $pv): ?>
                                                        <option value="<?= $pv['id'] ?>"
                                                            <?= $proj['province_id']==$pv['id']?'selected':'' ?>>
                                                            <?= htmlspecialchars($pv['name']) ?>
                                                        </option>
                                                    <?php endforeach; ?>
                                                </select>
                                            </div>
                                            <div class="col-md-6">
                                                <label class="form-label">อำเภอ</label>
                                                <select name="district_id" class="form-select"
                                                        id="dist-edit-<?= $proj['id'] ?>">
                                                    <option value="">-- เลือกอำเภอ --</option>
                                                    <?php
                                                    if ($proj['province_id']) {
                                                        $dstmt = $pdo->prepare("SELECT id,name FROM districts WHERE province_id=? ORDER BY name");
                                                        $dstmt->execute([$proj['province_id']]);
                                                        foreach ($dstmt->fetchAll() as $d) {
                                                            $sel = $proj['district_id']==$d['id']?'selected':'';
                                                            echo "<option value=\"{$d['id']}\" $sel>".htmlspecialchars($d['name'])."</option>";
                                                        }
                                                    }
                                                    ?>
                                                </select>
                                            </div>
                                        </div>
                                        <div class="row g-3 mb-3">
                                            <div class="col-md-6">
                                                <label class="form-label">กลยุทธ์</label>
                                                <select name="strategy_id" class="form-select strategy-sel-<?= $proj['id'] ?>">
                                                    <option value="">-- ไม่ระบุ --</option>
                                                    <?php foreach ($strategies as $s): ?>
                                                        <option value="<?= $s['id'] ?>"
                                                            <?= $proj['strategy_id']==$s['id']?'selected':'' ?>>
                                                            <?= htmlspecialchars($s['name']) ?>
                                                        </option>
                                                    <?php endforeach; ?>
                                                </select>
                                            </div>
                                            <div class="col-md-6">
                                                <label class="form-label">โครงการย่อย</label>
                                                <input type="text"
                                                       id="sp_txt_<?= $proj['id'] ?>"
                                                       class="form-control sp-autocomplete"
                                                       value="<?= htmlspecialchars($proj['sub_project_name'] ?? '') ?>"
                                                       placeholder="พิมพ์ชื่อโครงการย่อย"
                                                       autocomplete="off">
                                                <input type="hidden" name="sub_project_id"
                                                       id="sp_id_<?= $proj['id'] ?>"
                                                       value="<?= (int)($proj['sub_project_id'] ?? 0) ?: '' ?>">
                                            </div>
                                        </div>

                                        <?php /* ── กิจกรรม ── */ ?>
                                        <div class="section-div">กิจกรรม</div>

                                        <?php
                                        // ส่งข้อมูล selected_acts ให้ component
                                        $init_selected = array_map(fn($a) => [
                                            'activity_id'  => $a['id'],
                                            'name'         => $a['name']          ?? '',
                                            'details'      => $a['details']       ?? '',
                                            'kpi'          => $a['kpi_target']    ?? '',
                                            'kpiResult'    => $a['kpi_result']    ?? '',
                                            'weight'       => $a['weight']        ?? 0,
                                            'weightResult' => $a['weight_result'] ?? 0,
                                            'budgetPlan'   => $a['budget_plan']   ?? 0,
                                            'budgetActual' => $a['budget_actual'] ?? 0,
                                            'startDate'    => $a['start_date']    ?? '',
                                            'endDate'      => $a['end_date']      ?? '',
                                            'status'       => $a['status']        ?? 'ยังไม่เริ่ม',
                                        ], $acts);
                                        $modal_id = 'editModal' . $proj['id'];
                                        ?>

                                        <!-- Activity Selector Component (inline) -->
                                        <div class="act-selector-wrap" id="actWrap_<?= $proj['id'] ?>">
                                            <label class="act-label">
                                                <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M9 11l3 3L22 4"/><path d="M21 12v7a2 2 0 01-2 2H5a2 2 0 01-2-2V5a2 2 0 012-2h11"/></svg>
                                                เลือกกิจกรรม
                                                <span class="act-count-badge" id="badge_<?= $proj['id'] ?>">0</span>
                                            </label>
                                            <div class="act-dropdown-wrap">
                                                <button type="button" class="act-trigger" id="trig_<?= $proj['id'] ?>" aria-expanded="false">
                                                    <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="11" cy="11" r="8"/><line x1="21" y1="21" x2="16.65" y2="16.65"/></svg>
                                                    <input type="text" id="search_<?= $proj['id'] ?>" class="act-search-input" placeholder="ค้นหาและเลือกกิจกรรม..." autocomplete="off">
                                                    <svg class="act-caret" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><polyline points="6 9 12 15 18 9"/></svg>
                                                </button>
                                                <div class="act-panel" id="panel_<?= $proj['id'] ?>" role="listbox">
                                                    <div class="act-panel-inner" id="panelInner_<?= $proj['id'] ?>">
                                                        <?php foreach ($all_activities as $act): ?>
                                                        <div class="act-option" role="option" aria-selected="false"
                                                             data-id="<?= (int)$act['id'] ?>"
                                                             data-name="<?= htmlspecialchars($act['name'], ENT_QUOTES) ?>">
                                                            <span class="act-option-check">
                                                                <svg width="11" height="11" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round"><polyline points="20 6 9 17 4 12"/></svg>
                                                            </span>
                                                            <span class="act-option-name"><?= htmlspecialchars($act['name']) ?></span>
                                                        </div>
                                                        <?php endforeach; ?>
                                                        <div class="act-no-result" id="noResult_<?= $proj['id'] ?>" style="display:none">ไม่พบกิจกรรม</div>
                                                    </div>
                                                    <div class="act-panel-footer" id="addNewWrap_<?= $proj['id'] ?>" style="display:none">
                                                        <button type="button" class="act-add-new-btn" id="addNewBtn_<?= $proj['id'] ?>">
                                                            <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><line x1="12" y1="5" x2="12" y2="19"/><line x1="5" y1="12" x2="19" y2="12"/></svg>
                                                            เพิ่ม "<span id="addNewLabel_<?= $proj['id'] ?>"></span>" เป็นกิจกรรมใหม่
                                                        </button>
                                                    </div>
                                                </div>
                                            </div>
                                            <div class="act-selected-list" id="selList_<?= $proj['id'] ?>"></div>
                                            <div id="hiddenInputs_<?= $proj['id'] ?>"></div>
                                        </div>

                                        <!-- Progress Box (Manual — คำนวณตามกิจกรรม) -->
                                        <div class="prog-box">
                                            <input type="hidden" name="progress_manual" id="prog_val_<?= $proj['id'] ?>" value="<?= (int)$proj['progress'] ?>">
                                            <div class="prog-box-head">
                                                <span class="prog-box-label">
                                                    <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><polyline points="22 12 18 12 15 21 9 3 6 12 2 12"/></svg>
                                                    ความคืบหน้า
                                                </span>
                                                <div class="d-flex align-items-center gap-2">
                                                    <span class="prog-pct" id="pct_<?= $proj['id'] ?>"><?= (int)$proj['progress'] ?>%</span>
                                                    <button type="button" class="btn-calc-prog" id="calcBtn_<?= $proj['id'] ?>"
                                                            onclick="calcProgress(<?= $proj['id'] ?>)">
                                                        <svg width="11" height="11" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><polyline points="22 12 18 12 15 21 9 3 6 12 2 12"/></svg>
                                                        <span class="calc-label">คำนวณ</span>
                                                    </button>
                                                </div>
                                            </div>
                                            <div class="prog-track">
                                                <div class="prog-fill" id="bar_<?= $proj['id'] ?>" style="width:<?= (int)$proj['progress'] ?>%"></div>
                                            </div>
                                            <p class="text-muted mb-0 mt-2" style="font-size:.72rem">
                                                <i class="fas fa-info-circle me-1"></i>
                                                กด <strong>คำนวณ</strong> = (Σน้ำหนักที่ทำได้ ÷ Σน้ำหนักทั้งหมด) × 100%
                                            </p>
                                        </div>

                                        <?php /* ── รูปภาพ ── */ ?>
                                        <div class="section-div">รูปภาพ</div>
                                        <div class="mb-2">
                                            <label class="form-label">เลือกรูปใหม่ (ถ้าต้องการเปลี่ยน)</label>
                                            <input type="file" name="images[]" class="form-control"
                                                   accept="image/jpeg,image/png,image/gif" multiple>
                                            <?php if (!empty($proj['image_path'])): ?>
                                                <div class="mt-2">
                                                    <img src="/project-tracker/<?= htmlspecialchars($proj['image_path']) ?>"
                                                         style="max-width:140px;border-radius:8px">
                                                    <small class="text-muted d-block mt-1">รูปปัจจุบัน</small>
                                                </div>
                                            <?php endif; ?>
                                        </div>

                                    </div><!-- /.modal-body -->

                                    <div class="modal-footer">
                                        <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">ยกเลิก</button>
                                        <button type="submit" class="btn btn-save" id="saveBtn_<?= $proj['id'] ?>">
                                            <i class="fas fa-save me-1"></i>บันทึก
                                        </button>
                                    </div>
                                </form>
                            </div>
                        </div>
                    </div>

                    <?php /* ── Script ของ edit modal นี้ ── */ ?>
                    <script>
                    (function(){
                        const PID   = <?= $proj['id'] ?>;
                        const CSRF  = <?= json_encode(generateCSRFToken()) ?>;
                        const INITS = <?= json_encode($init_selected) ?>;
                        let selected = [];

                        /* DOM */
                        const wrap       = document.getElementById('actWrap_'       + PID);
                        const trig       = document.getElementById('trig_'          + PID);
                        const searchInp  = document.getElementById('search_'        + PID);
                        const panel      = document.getElementById('panel_'         + PID);
                        const panelInner = document.getElementById('panelInner_'    + PID);
                        const noResult   = document.getElementById('noResult_'      + PID);
                        const selList    = document.getElementById('selList_'       + PID);
                        const hiddenDiv  = document.getElementById('hiddenInputs_'  + PID);
                        const badge      = document.getElementById('badge_'         + PID);
                        const addNewWrap = document.getElementById('addNewWrap_'    + PID);
                        const addNewBtn  = document.getElementById('addNewBtn_'     + PID);
                        const addNewLbl  = document.getElementById('addNewLabel_'   + PID);
                        const pctEl      = document.getElementById('pct_'           + PID);
                        const barEl      = document.getElementById('bar_'           + PID);
                        const piProv     = document.getElementById('pi_prov_'       + PID);
                        const piDist     = document.getElementById('pi_dist_'       + PID);
                        const piStr      = document.getElementById('pi_str_'        + PID);
                        const piSub      = document.getElementById('pi_sub_'        + PID);
                        const piAct      = document.getElementById('pi_act_'        + PID);

                        /* hydrate INIT — รวม kpi, dates, status */
                        INITS.forEach(it => {
                            const opt  = panelInner.querySelector(`.act-option[data-id="${it.activity_id}"]`);
                            const name = opt ? opt.dataset.name : (it.name || String(it.activity_id));
                            selected.push({
                                id:           parseInt(it.activity_id),
                                name:         name,
                                details:      it.details      || '',
                                weight:       parseFloat(it.weight)       || 0,
                                weightResult: parseFloat(it.weightResult) || 0,
                                budgetPlan:   parseInt(it.budgetPlan)     || 0,
                                budgetActual: parseInt(it.budgetActual)   || 0,
                                startDate:    it.startDate || '',
                                endDate:      it.endDate   || '',
                                status:       it.status    || 'ยังไม่เริ่ม',
                            });
                            if (opt) { opt.classList.add('selected'); opt.setAttribute('aria-selected','true'); }
                        });
                        renderAll();

                        /* ── open / close ── */
                        trig.addEventListener('click', e => { if(e.target!==searchInp) toggle(); });
                        searchInp.addEventListener('focus', open);
                        searchInp.addEventListener('input', filter);
                        document.addEventListener('click', e => { if(!wrap.contains(e.target)) close(); });
                        document.addEventListener('keydown', e => { if(e.key==='Escape') close(); });

                        function open()  { panel.classList.add('open'); trig.setAttribute('aria-expanded','true'); }
                        function close() { panel.classList.remove('open'); trig.setAttribute('aria-expanded','false'); searchInp.value=''; filter(); }
                        function toggle(){ panel.classList.contains('open')?close():open(); if(panel.classList.contains('open'))searchInp.focus(); }

                        /* ── filter ── */
                        function filter(){
                            const t = searchInp.value.trim().toLowerCase();
                            let vis = 0;
                            panelInner.querySelectorAll('.act-option').forEach(o => {
                                const m = o.dataset.name.toLowerCase().includes(t);
                                o.style.display = m?'':'none'; if(m)vis++;
                            });
                            noResult.style.display = vis===0 ? '' : 'none';
                            /* add-new button */
                            if (t.length >= 1) {
                                const exact = Array.from(panelInner.querySelectorAll('.act-option'))
                                                   .some(o => o.dataset.name.toLowerCase() === t);
                                if (!exact) { addNewLbl.textContent = searchInp.value.trim(); addNewWrap.style.display=''; }
                                else addNewWrap.style.display='none';
                            } else addNewWrap.style.display='none';
                        }

                        /* ── click option ── */
                        panelInner.addEventListener('click', e => {
                            const o = e.target.closest('.act-option'); if(!o) return;
                            toggleAct(parseInt(o.dataset.id), o.dataset.name);
                        });

                        function toggleAct(id, name){
                            const idx = selected.findIndex(s=>s.id===id);
                            if(idx===-1){
                                selected.push({id,name,details:'',weight:0,weightResult:0,budgetPlan:0,budgetActual:0,startDate:'',endDate:'',status:'ยังไม่เริ่ม'});
                                renderAll();
                                setTimeout(()=>{ const c=selList.querySelector(`[data-cid="${id}"]`); if(c){c.scrollIntoView({behavior:'smooth',block:'nearest'});expandCard(c);} },50);
                            } else {
                                if(selected[idx].details.trim() && !confirm(`ลบกิจกรรม "${name}" ออก?`)) return;
                                selected.splice(idx,1); renderAll();
                            }
                        }

                        /* ── add new (AJAX) ── */
                        addNewBtn.addEventListener('click', async () => {
                            const newName = searchInp.value.trim(); if(!newName) return;
                            addNewBtn.disabled = true; addNewBtn.textContent = 'กำลังเพิ่ม...';
                            try {
                                const fd = new FormData();
                                fd.append('name', newName); fd.append('csrf_token', CSRF);
                                const res  = await fetch('/project-tracker/add_activity_ajax.php', {method:'POST',body:fd});
                                const data = await res.json();
                                if(data.error) throw new Error(data.error);
                                /* add option to panel */
                                if(!panelInner.querySelector(`.act-option[data-id="${data.id}"]`)){
                                    const d = document.createElement('div');
                                    d.className='act-option'; d.setAttribute('role','option'); d.setAttribute('aria-selected','false');
                                    d.dataset.id=data.id; d.dataset.name=data.name;
                                    d.innerHTML=`<span class="act-option-check"><svg width="11" height="11" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round"><polyline points="20 6 9 17 4 12"/></svg></span><span class="act-option-name">${esc(data.name)}</span>`;
                                    panelInner.insertBefore(d, noResult);
                                }
                                toggleAct(data.id, data.name); close();
                            } catch(err){ alert('เพิ่มกิจกรรมไม่สำเร็จ: '+err.message); }
                            finally {
                                addNewBtn.disabled=false;
                                addNewBtn.innerHTML=`<svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><line x1="12" y1="5" x2="12" y2="19"/><line x1="5" y1="12" x2="19" y2="12"/></svg> เพิ่ม "<span id="addNewLabel_${PID}"></span>" เป็นกิจกรรมใหม่`;
                            }
                        });

                        /* ── render ── */
                        function renderAll(){
                            syncOpts();
                            renderList();
                            renderHidden();
                            updateBadge();
                            updateProgress();
                            // sync progress bar สีตาม % ปัจจุบัน
                            const cur = parseInt(pctEl?.textContent) || 0;
                            if(barEl){
                                barEl.style.background = cur>=80
                                    ? 'linear-gradient(90deg,#16a34a,#15803d)'
                                    : cur>=50
                                        ? 'linear-gradient(90deg,#d97706,#b45309)'
                                        : 'linear-gradient(90deg,#c06020,#8B4513)';
                            }
                        }

                        function syncOpts(){
                            panelInner.querySelectorAll('.act-option').forEach(o=>{
                                const s=selected.some(x=>x.id===parseInt(o.dataset.id));
                                o.classList.toggle('selected',s); o.setAttribute('aria-selected',s);
                            });
                        }

                        // สถานะ toggle แสดง/ซ่อน กิจกรรมเสร็จสิ้น
                        window['_showDone_'+PID] = true; // init toggle state

                        function renderList(){
                            if(selected.length===0){
                                selList.innerHTML=`<div class="act-empty-state"><svg width="30" height="30" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.4" stroke-linecap="round" stroke-linejoin="round"><path d="M9 11l3 3L22 4"/><path d="M21 12v7a2 2 0 01-2 2H5a2 2 0 01-2-2V5a2 2 0 012-2h11"/></svg><span>ยังไม่ได้เลือกกิจกรรม</span></div>`;
                                return;
                            }
                            /* preserve all typed values */
                            const prev={};
                            selList.querySelectorAll('.act-card').forEach(card=>{
                                const cid=parseInt(card.dataset.cid);
                                prev[cid]={
                                    details:      card.querySelector('.act-detail-ta')?.value   || '',
                                    weight:       parseFloat(card.querySelector('.act-weight-inp')?.value)||0,
                                    weightResult: parseFloat(card.querySelector('.act-wres-inp')?.value)||0,
                                    budgetPlan:   parseInt(card.querySelector('.act-budget-inp')?.value)||0,
                                    budgetActual: parseInt(card.querySelector('.act-bactual-inp')?.value)||0,
                                    startDate:    card.querySelector('.act-start-inp')?.value   || '',
                                    endDate:      card.querySelector('.act-end-inp')?.value     || '',
                                    status:       card.querySelector('.act-status-sel')?.value  || 'ยังไม่เริ่ม',
                                };
                            });
                            const doneCount    = selected.filter(s=>(prev[s.id]?.status||s.status)==='เสร็จสิ้น').length;
                            const pendingCount = selected.length - doneCount;
                            // สร้าง toggle header ถ้ามีกิจกรรมเสร็จ
                            let toggleBar = '';
                            if(doneCount > 0){
                                toggleBar = `<div class="d-flex justify-content-between align-items-center mb-2 px-1">
                                    <span style="font-size:.75rem;color:#555">กิจกรรมทั้งหมด ${selected.length} รายการ</span>
                                    <button type="button" class="btn-toggle-done" id="toggleDone_${PID}">
                                        <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><polyline points="20 6 9 17 4 12"/></svg>
                                        <span class="done-count">${doneCount}</span>
                                        <span id="toggleDoneLabel_${PID}">${window['_showDone_'+PID] ? 'ซ่อนกิจกรรมเสร็จสิ้น' : 'แสดงกิจกรรมเสร็จสิ้น'}</span>
                                    </button>
                                </div>`;
                            }
                            selList.innerHTML = toggleBar + selected.map(it=>{
                                const ini = it.name.slice(0,2).toUpperCase();
                                const p   = prev[it.id] || {};
                                const det = p.details      !== undefined ? p.details      : (it.details   || '');
                                const wt  = p.weight       !== undefined ? p.weight       : (it.weight     || 0);
                                const wr  = p.weightResult !== undefined ? p.weightResult : (it.weightResult|| 0);
                                const bp  = p.budgetPlan   !== undefined ? p.budgetPlan   : (it.budgetPlan  || 0);
                                const ba  = p.budgetActual !== undefined ? p.budgetActual : (it.budgetActual|| 0);
                                const sd  = p.startDate    !== undefined ? p.startDate    : (it.startDate  || '');
                                const ed  = p.endDate      !== undefined ? p.endDate      : (it.endDate    || '');
                                const st  = p.status       !== undefined ? p.status       : (it.status     || 'ยังไม่เริ่ม');
                                const isDone   = st === 'เสร็จสิ้น';
                                const doneHide = isDone && !window['_showDone_'+PID] ? 'act-done-hidden' : '';
                                const doneClass= isDone ? 'act-done collapsed' : '';
                                const stClass  = isDone?'done':st==='กำลังดำเนินการ'?'wip':st==='ยกเลิก'?'cancel':'';
                                const STATUSES = ['ยังไม่เริ่ม','กำลังดำเนินการ','เสร็จสิ้น','ยกเลิก'];
                                return `<div class="act-card ${doneClass} ${doneHide}" data-cid="${it.id}" data-done="${isDone}">
                                    <div class="act-card-header">
                                        <div class="act-card-icon">${isDone ? '✓' : esc(ini)}</div>
                                        <span class="act-card-name" title="${esc(it.name)}">${esc(it.name)}</span>
                                        ${isDone ? `<span style="font-size:.68rem;background:#dcfce7;color:#166534;border:1px solid #bbf7d0;border-radius:99px;padding:1px 8px;margin-left:4px;font-weight:700;flex-shrink:0">✓ เสร็จสิ้น</span>` : ''}
                                        <select class="act-status-sel ms-auto ${stClass}" data-aid="${it.id}">
                                            ${STATUSES.map(s=>`<option value="${s}" ${st===s?'selected':''}>${s}</option>`).join('')}
                                        </select>
                                        <svg class="act-card-chevron" width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><polyline points="6 9 12 15 18 9"/></svg>
                                        <button type="button" class="act-card-remove" data-rid="${it.id}" title="ลบกิจกรรม">
                                            <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg>
                                        </button>
                                    </div>
                                    <div class="act-card-body" ${isDone ? 'style="display:none"' : ''}>
                                        <div class="mb-2">
                                            <label class="act-field-lbl">รายละเอียดกิจกรรม</label>
                                            <textarea class="form-control form-control-sm act-detail-ta" data-aid="${it.id}"
                                                rows="2" placeholder="อธิบายสิ่งที่ดำเนินการ...">${esc(det)}</textarea>
                                        </div>
                                        <div class="row g-2 mb-2">
                                            <div class="col-4">
                                                <label class="act-field-lbl"><i class="fas fa-weight-hanging me-1"></i>น้ำหนัก (แผน)</label>
                                                <input type="number" step="0.01" min="0" max="100" class="form-control form-control-sm act-weight-inp" data-aid="${it.id}"
                                                       placeholder="0" value="${wt}">
                                            </div>
                                            <div class="col-4">
                                                <label class="act-field-lbl"><i class="fas fa-check-circle me-1"></i>น้ำหนักที่ทำได้</label>
                                                <input type="number" step="0.01" min="0" max="100" class="form-control form-control-sm act-wres-inp" data-aid="${it.id}"
                                                       placeholder="0" value="${wr}">
                                            </div>
                                            <div class="col-4">
                                                <label class="act-field-lbl"><i class="fas fa-percentage me-1"></i>% กิจกรรมนี้</label>
                                                <div class="form-control form-control-sm d-flex align-items-center" style="background:#f8f7f4;cursor:default">
                                                    <span style="font-weight:700;color:#8B4513">${wt>0?Math.round((wr/wt)*100):0}%</span>
                                                </div>
                                            </div>
                                        </div>
                                        <div class="row g-2 mb-2">
                                            <div class="col-6">
                                                <label class="act-field-lbl"><i class="fas fa-money-bill-wave me-1"></i>งบประมาณ (บาท)</label>
                                                <input type="number" step="1" min="0" class="form-control form-control-sm act-budget-inp" data-aid="${it.id}"
                                                       placeholder="0" value="${bp}">
                                            </div>
                                            <div class="col-6">
                                                <label class="act-field-lbl"><i class="fas fa-receipt me-1"></i>งบที่ใช้จริง (บาท)</label>
                                                <input type="number" step="1" min="0" class="form-control form-control-sm act-bactual-inp" data-aid="${it.id}"
                                                       placeholder="0" value="${ba}">
                                            </div>
                                        </div>
                                        <div class="row g-2">
                                            <div class="col-6">
                                                <label class="act-field-lbl"><i class="fas fa-calendar-plus me-1"></i>วันเริ่ม</label>
                                                <input type="date" class="form-control form-control-sm act-start-inp" data-aid="${it.id}" value="${esc(sd)}">
                                            </div>
                                            <div class="col-6">
                                                <label class="act-field-lbl"><i class="fas fa-calendar-check me-1"></i>วันจบ</label>
                                                <input type="date" class="form-control form-control-sm act-end-inp" data-aid="${it.id}" value="${esc(ed)}">
                                            </div>
                                        </div>
                                    </div>
                                </div>`;
                            }).join('');

                            selList.querySelectorAll('.act-card-header').forEach(h=>{
                                h.addEventListener('click',e=>{ if(e.target.closest('.act-card-remove')) return; toggleCard(h.closest('.act-card')); });
                            });
                            selList.querySelectorAll('.act-card-remove').forEach(b=>{
                                b.addEventListener('click',()=>{
                                    const id=parseInt(b.dataset.rid);
                                    const it=selected.find(s=>s.id===id);
                                    if(it?.details?.trim()&&!confirm(`ลบกิจกรรม "${it.name}" ออก?`)) return;
                                    selected=selected.filter(s=>s.id!==id); renderAll();
                                });
                            });
                            selList.querySelectorAll('.act-detail-ta').forEach(ta=>{
                                ta.addEventListener('input',()=>{
                                    const s=selected.find(x=>x.id===parseInt(ta.dataset.aid));
                                    if(s)s.details=ta.value; renderHidden();
                                });
                            });
                            selList.querySelectorAll('.act-weight-inp').forEach(inp=>{
                                inp.addEventListener('input',()=>{ const s=selected.find(x=>x.id===parseInt(inp.dataset.aid)); if(s){s.weight=parseFloat(inp.value)||0;} renderHidden(); });
                            });
                            selList.querySelectorAll('.act-wres-inp').forEach(inp=>{
                                inp.addEventListener('input',()=>{ const s=selected.find(x=>x.id===parseInt(inp.dataset.aid)); if(s){s.weightResult=parseFloat(inp.value)||0;} renderHidden(); });
                            });
                            selList.querySelectorAll('.act-budget-inp').forEach(inp=>{
                                inp.addEventListener('input',()=>{ const s=selected.find(x=>x.id===parseInt(inp.dataset.aid)); if(s){s.budgetPlan=parseInt(inp.value)||0;} renderHidden(); });
                            });
                            selList.querySelectorAll('.act-bactual-inp').forEach(inp=>{
                                inp.addEventListener('input',()=>{ const s=selected.find(x=>x.id===parseInt(inp.dataset.aid)); if(s){s.budgetActual=parseInt(inp.value)||0;} renderHidden(); });
                            });
                            selList.querySelectorAll('.act-start-inp').forEach(inp=>{
                                inp.addEventListener('change',()=>{ const s=selected.find(x=>x.id===parseInt(inp.dataset.aid)); if(s)s.startDate=inp.value; renderHidden(); });
                            });
                            selList.querySelectorAll('.act-end-inp').forEach(inp=>{
                                inp.addEventListener('change',()=>{ const s=selected.find(x=>x.id===parseInt(inp.dataset.aid)); if(s)s.endDate=inp.value; renderHidden(); });
                            });
                            selList.querySelectorAll('.act-status-sel').forEach(sel=>{
                                sel.addEventListener('change',()=>{
                                    const s=selected.find(x=>x.id===parseInt(sel.dataset.aid));
                                    if(s) s.status=sel.value;
                                    // rebuild card ใหม่เพื่ออัปเดต style เสร็จสิ้น
                                    renderAll();
                                });
                            });
                            // toggle button
                            const toggleBtn = document.getElementById('toggleDone_'+PID);
                            if(toggleBtn){
                                toggleBtn.addEventListener('click',()=>{
                                    window['_showDone_'+PID] = !window['_showDone_'+PID];
                                    renderList();
                                    // re-bind events
                                    bindCardEvents();
                                });
                            }
                        }
                        function bindCardEvents(){ renderAll(); }

                        function expandCard(c){
                            c.classList.remove('collapsed');
                            const b=c.querySelector('.act-card-body'); if(b)b.style.display='';
                            const ta=c.querySelector('textarea'); if(ta)setTimeout(()=>ta.focus(),80);
                        }
                        function toggleCard(c){
                            const col=c.classList.contains('collapsed');
                            const b=c.querySelector('.act-card-body');
                            c.classList.toggle('collapsed',!col);
                            if(b)b.style.display=col?'':'none';
                        }

                        function renderHidden(){
                            hiddenDiv.innerHTML = selected.map(s=>`
                                <input type="hidden" name="activities[]"                        value="${s.id}">
                                <input type="hidden" name="activity_details[${s.id}]"          value="${escA(s.details||'')}">
                                <input type="hidden" name="activity_weight[${s.id}]"           value="${s.weight||0}">
                                <input type="hidden" name="activity_weight_result[${s.id}]"    value="${s.weightResult||0}">
                                <input type="hidden" name="activity_budget_plan[${s.id}]"      value="${s.budgetPlan||0}">
                                <input type="hidden" name="activity_budget_actual[${s.id}]"    value="${s.budgetActual||0}">
                                <input type="hidden" name="activity_kpi[${s.id}]"              value="${s.weight||0}">
                                <input type="hidden" name="activity_kpi_result[${s.id}]"       value="${s.weightResult||0}">
                                <input type="hidden" name="activity_start[${s.id}]"            value="${escA(s.startDate||'')}">
                                <input type="hidden" name="activity_end[${s.id}]"              value="${escA(s.endDate||'')}">
                                <input type="hidden" name="activity_status[${s.id}]"           value="${escA(s.status||'ยังไม่เริ่ม')}">`).join('');
                        }

                        function updateProgress(){ /* อัปเดต dots เท่านั้น ไม่แตะ % */ }

                        /* ── calcProgress: (กิจกรรมเสร็จสิ้น / ทั้งหมด) × 100 ── */
                        window['_calcProg_'+PID] = function() {
                            // sync weight/status จาก DOM ก่อนคำนวณ
                            selList.querySelectorAll('.act-weight-inp').forEach(inp=>{
                                const s=selected.find(x=>x.id===parseInt(inp.dataset.aid));
                                if(s) s.weight=parseFloat(inp.value)||0;
                            });
                            selList.querySelectorAll('.act-wres-inp').forEach(inp=>{
                                const s=selected.find(x=>x.id===parseInt(inp.dataset.aid));
                                if(s) s.weightResult=parseFloat(inp.value)||0;
                            });
                            selList.querySelectorAll('.act-status-sel').forEach(sel=>{
                                const s=selected.find(x=>x.id===parseInt(sel.dataset.aid));
                                if(s) s.status=sel.value;
                            });
                            // คำนวณแบบน้ำหนัก: Σ(weightResult) / Σ(weight) × 100
                            const totalW = selected.reduce((sum,s)=>sum+(s.weight||0),0);
                            let   doneW  = selected.reduce((sum,s)=>sum+(s.weightResult||0),0);
                            // fallback: ถ้าไม่ได้กรอก weightResult แต่สถานะ=เสร็จสิ้น → ใช้ weight
                            if(doneW===0) {
                                doneW = selected.filter(s=>s.status==='เสร็จสิ้น').reduce((sum,s)=>sum+(s.weight||0),0);
                            }
                            const score = totalW > 0 ? Math.round((doneW/totalW)*100) : 0;
                            const total = selected.length;
                            const done  = selected.filter(s=>s.status==='เสร็จสิ้น').length;

                            if(pctEl){ pctEl.textContent = score+'%'; }
                            if(barEl){
                                barEl.style.width = score+'%';
                                barEl.style.background = score>=80
                                    ? 'linear-gradient(90deg,#16a34a,#15803d)'
                                    : score>=50
                                        ? 'linear-gradient(90deg,#d97706,#b45309)'
                                        : 'linear-gradient(90deg,#c06020,#8B4513)';
                            }
                            // บันทึก % ลง hidden input เพื่อส่งไป PHP
                            const hid = document.getElementById('prog_val_'+PID);
                            if(hid) hid.value = score;

                            const btn = document.getElementById('calcBtn_'+PID);
                            if(btn){
                                btn.classList.add('calc-done');
                                btn.querySelector('.calc-label').textContent = '✓ '+score+'% ('+done+'/'+total+')';
                                clearTimeout(btn._resetTimer);
                                btn._resetTimer = setTimeout(()=>{
                                    btn.classList.remove('calc-done');
                                    btn.querySelector('.calc-label').textContent = 'คำนวณ';
                                }, 3000);
                            }
                            // force renderHidden ใหม่ให้ progress_manual ได้ค่าล่าสุด
                            renderHidden();
                        };

                        function updateBadge(){
                            badge.textContent=selected.length;
                            badge.classList.add('bump'); setTimeout(()=>badge.classList.remove('bump'),220);
                        }

                        /* watch other fields */
                        const modal = document.getElementById('editModal'+PID);
                        if(modal){
                            modal.querySelectorAll('[name="province_id"],[name="district_id"],[name="strategy_id"]').forEach(el=>{
                                el.addEventListener('change', updateProgress);
                            });
                            const spTxt = document.getElementById('sp_txt_'+PID);
                            if(spTxt) spTxt.addEventListener('input', ()=>{ document.getElementById('sp_id_'+PID).value=spTxt.value?'-1':''; updateProgress(); });

                            // ── force sync hidden inputs ก่อน submit เสมอ ──
                            modal.querySelector('form').addEventListener('submit', function() {
                                // sync ค่าจาก DOM → state → hidden inputs
                                selList.querySelectorAll('.act-card').forEach(card => {
                                    const cid = parseInt(card.dataset.cid);
                                    const s   = selected.find(x => x.id === cid);
                                    if (!s) return;
                                    s.details      = card.querySelector('.act-detail-ta')?.value    || s.details;
                                    s.weight       = parseFloat(card.querySelector('.act-weight-inp')?.value) || s.weight || 0;
                                    s.weightResult = parseFloat(card.querySelector('.act-wres-inp')?.value)   || s.weightResult || 0;
                                    s.budgetPlan   = parseInt(card.querySelector('.act-budget-inp')?.value)   || s.budgetPlan || 0;
                                    s.budgetActual = parseInt(card.querySelector('.act-bactual-inp')?.value)  || s.budgetActual || 0;
                                    s.startDate    = card.querySelector('.act-start-inp')?.value    || s.startDate;
                                    s.endDate      = card.querySelector('.act-end-inp')?.value      || s.endDate;
                                    s.status       = card.querySelector('.act-status-sel')?.value   || s.status;
                                });
                                renderHidden();
                            });
                        }

                        /* sub-project autocomplete */
                        const spEl = document.getElementById('sp_txt_'+PID);
                        if(spEl && typeof $.fn.autocomplete !== 'undefined') {
                            $(spEl).autocomplete({
                                source: '/project-tracker/search_subprojects.php',
                                minLength: 2,
                                select: function(event, ui) {
                                    document.getElementById('sp_id_'+PID).value = ui.item.id;
                                    updateProgress();
                                }
                            });
                        }

                        function esc(s){ return String(s).replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;').replace(/"/g,'&quot;'); }
                        function escA(s){ return String(s).replace(/"/g,'&quot;').replace(/'/g,'&#39;'); }
                    })();
                    </script>

                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<?php /* ══════════════════ ADD PROJECT MODAL ══════════════════ */ ?>
<div class="modal fade" id="addProjectModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-scrollable">
        <div class="modal-content">
            <form method="post" enctype="multipart/form-data">
                <input type="hidden" name="action"     value="add">
                <input type="hidden" name="csrf_token" value="<?= generateCSRFToken() ?>">

                <div class="modal-hdr-brown d-flex justify-content-between align-items-center">
                    <h5><i class="fas fa-plus-circle me-2"></i>เพิ่มโครงการใหม่</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>

                <div class="modal-body px-4 py-3">

                    <div class="section-div">ข้อมูลโครงการ</div>
                    <div class="row g-3 mb-3">
                        <div class="col-md-6">
                            <label class="form-label">สถานะเริ่มต้น</label>
                            <select name="status" class="form-select">
                                <?php foreach (['วางแผน','กำลังดำเนินการ','เสร็จสิ้น','ระงับ'] as $st): ?>
                                    <option value="<?= $st ?>"><?= $st ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">คำอธิบาย</label>
                            <textarea name="description" class="form-control" rows="3"
                                      placeholder="อธิบายโครงการโดยย่อ..." style="height:42px;resize:none"></textarea>
                        </div>
                    </div>

                    <div class="section-div">ที่ตั้ง</div>
                    <div class="row g-3 mb-3">
                        <div class="col-md-6">
                            <label class="form-label">จังหวัด</label>
                            <select name="province_id" class="form-select province-sel"
                                    data-target="add-district">
                                <option value="">-- เลือกจังหวัด --</option>
                                <?php foreach ($provinces as $pv): ?>
                                    <option value="<?= $pv['id'] ?>"><?= htmlspecialchars($pv['name']) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">อำเภอ</label>
                            <select name="district_id" class="form-select" id="add-district">
                                <option value="">-- เลือกจังหวัดก่อน --</option>
                            </select>
                        </div>
                    </div>

                    <!-- ════ 3-LEVEL CASCADE ════ -->
                    <div class="section-div">
                        กลยุทธ์ &rarr; โครงการ &rarr; กิจกรรม
                    </div>

                    <!-- Step indicators -->
                    <div class="cascade-steps mb-4">
                        <div class="cs-step active" id="cs1">
                            <div class="cs-num">1</div>
                            <div class="cs-label">เลือกกลยุทธ์</div>
                        </div>
                        <div class="cs-arrow">›</div>
                        <div class="cs-step" id="cs2">
                            <div class="cs-num">2</div>
                            <div class="cs-label">เลือกโครงการ</div>
                        </div>
                        <div class="cs-arrow">›</div>
                        <div class="cs-step" id="cs3">
                            <div class="cs-num">3</div>
                            <div class="cs-label">ระบุกิจกรรม</div>
                        </div>
                    </div>

                    <!-- ─── ขั้นที่ 1: กลยุทธ์ ─── -->
                    <div class="cascade-panel" id="panel-step1">
                        <label class="form-label">
                            <span class="step-badge">1</span>
                            กลยุทธ์ <span class="text-danger">*</span>
                        </label>
                        <select name="strategy_id" class="form-select cascade-strategy" id="add-strategy-cascade">
                            <option value="">-- เลือกกลยุทธ์ --</option>
                            <?php foreach ($strategies as $s): ?>
                                <option value="<?= $s['id'] ?>"><?= htmlspecialchars($s['name']) ?></option>
                            <?php endforeach; ?>
                        </select>
                        <small class="text-muted mt-1 d-block">เลือกกลยุทธ์เพื่อดูโครงการที่เกี่ยวข้อง</small>
                    </div>

                    <!-- ─── ขั้นที่ 2: โครงการย่อย ─── -->
                    <div class="cascade-panel cascade-locked" id="panel-step2">
                        <label class="form-label">
                            <span class="step-badge">2</span>
                            โครงการ <span class="text-danger">*</span>
                        </label>
                        <div id="subproject-loading" style="display:none" class="text-muted small mb-1">
                            <i class="fas fa-spinner fa-spin me-1"></i>กำลังโหลด...
                        </div>
                        <select name="sub_project_id" class="form-select cascade-subproject" id="add-subproject-cascade" disabled>
                            <option value="">-- เลือกกลยุทธ์ก่อน --</option>
                        </select>
                        <small class="text-muted mt-1 d-block">โครงการภายใต้กลยุทธ์ที่เลือก</small>
                    </div>

                    <!-- ─── ขั้นที่ 3: กิจกรรม ─── -->
                    <div class="cascade-panel cascade-locked" id="panel-step3">
                        <label class="form-label">
                            <span class="step-badge">3</span>
                            กิจกรรม
                        </label>
                        <div id="activity-loading" style="display:none" class="text-muted small mb-1">
                            <i class="fas fa-spinner fa-spin me-1"></i>กำลังโหลดกิจกรรม...
                        </div>

                        <!-- Activity list (dynamic) -->
                        <div id="cascade-act-list" class="cascade-act-list">
                            <div class="cascade-act-empty">
                                <i class="fas fa-arrow-up opacity-50"></i>
                                เลือกโครงการก่อนเพื่อแสดงกิจกรรม
                            </div>
                        </div>

                        <!-- Selected activities with KPI detail cards -->
                        <div id="cascade-selected-acts" class="mt-3"></div>
                        <div id="cascadeHiddenInputs"></div>
                    </div>

                    <!-- Progress Box (Manual — คำนวณตามกิจกรรมเสร็จสิ้น) -->
                    <div class="prog-box">
                        <input type="hidden" name="progress_manual" id="prog_val_add" value="0">
                        <div class="prog-box-head">
                            <span class="prog-box-label">
                                <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><polyline points="22 12 18 12 15 21 9 3 6 12 2 12"/></svg>
                                ความคืบหน้า
                            </span>
                            <div class="d-flex align-items-center gap-2">
                                <span class="prog-pct" id="pct_add">0%</span>
                                <button type="button" class="btn-calc-prog" id="calcBtn_add" onclick="calcProgress('add')">
                                    <svg width="11" height="11" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><polyline points="22 12 18 12 15 21 9 3 6 12 2 12"/></svg>
                                    <span class="calc-label">คำนวณ</span>
                                </button>
                            </div>
                        </div>
                        <div class="prog-track">
                            <div class="prog-fill" id="bar_add" style="width:0%"></div>
                        </div>
                        <p class="text-muted mb-0 mt-2" style="font-size:.72rem">
                            <i class="fas fa-info-circle me-1"></i>
                            กด <strong>คำนวณ</strong> = (กิจกรรม <strong>เสร็จสิ้น</strong> ÷ ทั้งหมด) × 100%
                        </p>
                    </div>

                    <div class="section-div">รูปภาพ</div>
                    <div class="mb-2">
                        <label class="form-label">รูปภาพ (เลือกได้หลายรูป)</label>
                        <input type="file" name="images[]" id="imgInput_add" class="form-control"
                               accept="image/jpeg,image/png,image/gif,image/webp" multiple>
                        <small class="text-muted">ต่อไฟล์ไม่เกิน 5MB รวมไม่เกิน 20MB (JPG/PNG/GIF/WebP)</small>
                        <div id="imgPreview_add" class="img-preview-wrap mt-2"></div>
                    </div>

                </div><!-- /.modal-body -->

                <div class="modal-footer">
                    <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">ยกเลิก</button>
                    <button type="submit" class="btn btn-save">
                        <i class="fas fa-plus me-1"></i>เพิ่มโครงการ
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<?php /* ══════════════════ ADD MODAL SCRIPT ══════════════════ */ ?>
<script>
(function(){
    const CSRF = <?= json_encode(generateCSRFToken()) ?>;
    let selected = [];

    const wrap       = document.getElementById('actWrap_add');
    const trig       = document.getElementById('trig_add');
    const searchInp  = document.getElementById('search_add');
    const panel      = document.getElementById('panel_add');
    const panelInner = document.getElementById('panelInner_add');
    const noResult   = document.getElementById('noResult_add');
    const selList    = document.getElementById('selList_add');
    const hiddenDiv  = document.getElementById('hiddenInputs_add');
    const badge      = document.getElementById('badge_add');
    const addNewWrap = document.getElementById('addNewWrap_add');
    const addNewBtn  = document.getElementById('addNewBtn_add');
    const addNewLbl  = document.getElementById('addNewLabel_add');
    const pctEl      = document.getElementById('pct_add');
    const barEl      = document.getElementById('bar_add');

    /* reset when modal opens */
    document.getElementById('addProjectModal').addEventListener('show.bs.modal', () => {
        selected = []; renderAll();
    });

    /* open / close */
    trig.addEventListener('click', e => { if(e.target!==searchInp) toggle(); });
    searchInp.addEventListener('focus', open);
    searchInp.addEventListener('input', filter);
    document.addEventListener('click', e => { if(!wrap.contains(e.target)) close(); });
    document.addEventListener('keydown', e => { if(e.key==='Escape') close(); });

    function open()  { panel.classList.add('open'); trig.setAttribute('aria-expanded','true'); }
    function close() { panel.classList.remove('open'); trig.setAttribute('aria-expanded','false'); searchInp.value=''; filter(); }
    function toggle(){ panel.classList.contains('open')?close():open(); if(panel.classList.contains('open'))searchInp.focus(); }

    function filter(){
        const t = searchInp.value.trim().toLowerCase();
        let vis = 0;
        panelInner.querySelectorAll('.act-option').forEach(o => {
            const m = o.dataset.name.toLowerCase().includes(t);
            o.style.display=m?'':'none'; if(m)vis++;
        });
        noResult.style.display = vis===0 ? '' : 'none';
        if(t.length>=1){
            const exact = Array.from(panelInner.querySelectorAll('.act-option')).some(o=>o.dataset.name.toLowerCase()===t);
            if(!exact){ addNewLbl.textContent=searchInp.value.trim(); addNewWrap.style.display=''; }
            else addNewWrap.style.display='none';
        } else addNewWrap.style.display='none';
    }

    panelInner.addEventListener('click', e => {
        const o = e.target.closest('.act-option'); if(!o) return;
        toggleAct(parseInt(o.dataset.id), o.dataset.name);
    });

    function toggleAct(id, name){
        const idx = selected.findIndex(s=>s.id===id);
        if(idx===-1){
            selected.push({id,name,details:'',weight:0,weightResult:0,budgetPlan:0,budgetActual:0,startDate:'',endDate:'',status:'ยังไม่เริ่ม'});
            renderAll();
            setTimeout(()=>{ const c=selList.querySelector(`[data-cid="${id}"]`); if(c){c.scrollIntoView({behavior:'smooth',block:'nearest'});expandCard(c);} },50);
        } else {
            if(selected[idx].details.trim()&&!confirm(`ลบกิจกรรม "${name}" ออก?`)) return;
            selected.splice(idx,1); renderAll();
        }
    }

    /* add new AJAX */
    addNewBtn.addEventListener('click', async () => {
        const newName = searchInp.value.trim(); if(!newName) return;
        addNewBtn.disabled=true; addNewBtn.textContent='กำลังเพิ่ม...';
        try {
            const fd = new FormData(); fd.append('name',newName); fd.append('csrf_token',CSRF);
            const res  = await fetch('/project-tracker/add_activity_ajax.php',{method:'POST',body:fd});
            const data = await res.json();
            if(data.error) throw new Error(data.error);
            if(!panelInner.querySelector(`.act-option[data-id="${data.id}"]`)){
                const d=document.createElement('div');
                d.className='act-option'; d.setAttribute('role','option'); d.setAttribute('aria-selected','false');
                d.dataset.id=data.id; d.dataset.name=data.name;
                d.innerHTML=`<span class="act-option-check"><svg width="11" height="11" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round"><polyline points="20 6 9 17 4 12"/></svg></span><span class="act-option-name">${esc(data.name)}</span>`;
                panelInner.insertBefore(d,noResult);
            }
            toggleAct(data.id,data.name); close();
        } catch(err){ alert('เพิ่มกิจกรรมไม่สำเร็จ: '+err.message); }
        finally {
            addNewBtn.disabled=false;
            addNewBtn.innerHTML=`<svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><line x1="12" y1="5" x2="12" y2="19"/><line x1="5" y1="12" x2="19" y2="12"/></svg> เพิ่ม "<span id="addNewLabel_add"></span>" เป็นกิจกรรมใหม่`;
        }
    });

    function renderAll(){ syncOpts(); renderList(); renderHidden(); updateBadge(); updateProgress(); }

    function syncOpts(){
        panelInner.querySelectorAll('.act-option').forEach(o=>{
            const s=selected.some(x=>x.id===parseInt(o.dataset.id));
            o.classList.toggle('selected',s); o.setAttribute('aria-selected',s);
        });
    }

    let _showDone_add = true;
    function renderList(){
        if(selected.length===0){
            selList.innerHTML=`<div class="act-empty-state"><svg width="30" height="30" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.4" stroke-linecap="round" stroke-linejoin="round"><path d="M9 11l3 3L22 4"/><path d="M21 12v7a2 2 0 01-2 2H5a2 2 0 01-2-2V5a2 2 0 012-2h11"/></svg><span>ยังไม่ได้เลือกกิจกรรม</span></div>`;
            return;
        }
        const prev={};
        selList.querySelectorAll('.act-card').forEach(card=>{
            const cid=parseInt(card.dataset.cid);
            prev[cid]={
                details:      card.querySelector('.act-detail-ta')?.value    || '',
                weight:       parseFloat(card.querySelector('.act-weight-inp')?.value)||0,
                weightResult: parseFloat(card.querySelector('.act-wres-inp')?.value)||0,
                budgetPlan:   parseInt(card.querySelector('.act-budget-inp')?.value)||0,
                budgetActual: parseInt(card.querySelector('.act-bactual-inp')?.value)||0,
                startDate:    card.querySelector('.act-start-inp')?.value    || '',
                endDate:      card.querySelector('.act-end-inp')?.value      || '',
                status:       card.querySelector('.act-status-sel')?.value   || 'ยังไม่เริ่ม',
            };
        });
        const doneCount    = selected.filter(s=>(prev[s.id]?.status||s.status)==='เสร็จสิ้น').length;
        let toggleBar = '';
        if(doneCount > 0){
            toggleBar = `<div class="d-flex justify-content-between align-items-center mb-2 px-1">
                <span style="font-size:.75rem;color:#555">กิจกรรมทั้งหมด ${selected.length} รายการ</span>
                <button type="button" class="btn-toggle-done" id="toggleDone_add">
                    <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><polyline points="20 6 9 17 4 12"/></svg>
                    <span class="done-count">${doneCount}</span>
                    <span id="toggleDoneLabel_add">${_showDone_add ? 'ซ่อนกิจกรรมเสร็จสิ้น' : 'แสดงกิจกรรมเสร็จสิ้น'}</span>
                </button>
            </div>`;
        }
        selList.innerHTML= toggleBar + selected.map(it=>{
            const ini=it.name.slice(0,2).toUpperCase();
            const p  =prev[it.id]||{};
            const det=p.details!==undefined?p.details:(it.details||'');
            const wt = p.weight!==undefined?p.weight:(it.weight||0);
            const wr = p.weightResult!==undefined?p.weightResult:(it.weightResult||0);
            const bp = p.budgetPlan!==undefined?p.budgetPlan:(it.budgetPlan||0);
            const ba = p.budgetActual!==undefined?p.budgetActual:(it.budgetActual||0);
            const sd =p.startDate!==undefined?p.startDate:(it.startDate||'');
            const ed =p.endDate!==undefined?p.endDate:(it.endDate||'');
            const st =p.status!==undefined?p.status:(it.status||'ยังไม่เริ่ม');
            const isDone   = st==='เสร็จสิ้น';
            const doneHide = isDone && !_showDone_add ? 'act-done-hidden' : '';
            const doneClass= isDone ? 'act-done collapsed' : '';
            const stClass  = isDone?'done':st==='กำลังดำเนินการ'?'wip':st==='ยกเลิก'?'cancel':'';
            const STATUSES=['ยังไม่เริ่ม','กำลังดำเนินการ','เสร็จสิ้น','ยกเลิก'];
            return `<div class="act-card ${doneClass} ${doneHide}" data-cid="${it.id}" data-done="${isDone}">
                <div class="act-card-header">
                    <div class="act-card-icon">${isDone ? '✓' : esc(ini)}</div>
                    <span class="act-card-name" title="${esc(it.name)}">${esc(it.name)}</span>
                    ${isDone ? `<span style="font-size:.68rem;background:#dcfce7;color:#166534;border:1px solid #bbf7d0;border-radius:99px;padding:1px 8px;margin-left:4px;font-weight:700;flex-shrink:0">✓ เสร็จสิ้น</span>` : ''}
                    <select class="act-status-sel ms-auto ${stClass}" data-aid="${it.id}">
                        ${STATUSES.map(s=>`<option value="${s}" ${st===s?'selected':''}>${s}</option>`).join('')}
                    </select>
                    <svg class="act-card-chevron" width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><polyline points="6 9 12 15 18 9"/></svg>
                    <button type="button" class="act-card-remove" data-rid="${it.id}" title="ลบกิจกรรม">
                        <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg>
                    </button>
                </div>
                <div class="act-card-body" ${isDone ? 'style="display:none"' : ''}>
                    <div class="mb-2">
                        <label class="act-field-lbl">รายละเอียดกิจกรรม</label>
                        <textarea class="form-control form-control-sm act-detail-ta" data-aid="${it.id}"
                            rows="2" placeholder="อธิบายสิ่งที่ดำเนินการ...">${esc(det)}</textarea>
                    </div>
                    <div class="row g-2 mb-2">
                        <div class="col-4">
                            <label class="act-field-lbl"><i class="fas fa-weight-hanging me-1"></i>น้ำหนัก (แผน)</label>
                            <input type="number" step="0.01" min="0" max="100" class="form-control form-control-sm act-weight-inp" data-aid="${it.id}"
                                   placeholder="0" value="${wt}">
                        </div>
                        <div class="col-4">
                            <label class="act-field-lbl"><i class="fas fa-check-circle me-1"></i>น้ำหนักที่ทำได้</label>
                            <input type="number" step="0.01" min="0" max="100" class="form-control form-control-sm act-wres-inp" data-aid="${it.id}"
                                   placeholder="0" value="${wr}">
                        </div>
                        <div class="col-4">
                            <label class="act-field-lbl"><i class="fas fa-percentage me-1"></i>% กิจกรรมนี้</label>
                            <div class="form-control form-control-sm d-flex align-items-center" style="background:#f8f7f4;cursor:default">
                                <span style="font-weight:700;color:#8B4513">${wt>0?Math.round((wr/wt)*100):0}%</span>
                            </div>
                        </div>
                    </div>
                    <div class="row g-2 mb-2">
                        <div class="col-6">
                            <label class="act-field-lbl"><i class="fas fa-money-bill-wave me-1"></i>งบประมาณ (บาท)</label>
                            <input type="number" step="1" min="0" class="form-control form-control-sm act-budget-inp" data-aid="${it.id}"
                                   placeholder="0" value="${bp}">
                        </div>
                        <div class="col-6">
                            <label class="act-field-lbl"><i class="fas fa-receipt me-1"></i>งบที่ใช้จริง (บาท)</label>
                            <input type="number" step="1" min="0" class="form-control form-control-sm act-bactual-inp" data-aid="${it.id}"
                                   placeholder="0" value="${ba}">
                        </div>
                    </div>
                    <div class="row g-2">
                        <div class="col-6">
                            <label class="act-field-lbl"><i class="fas fa-calendar-plus me-1"></i>วันเริ่ม</label>
                            <input type="date" class="form-control form-control-sm act-start-inp" data-aid="${it.id}" value="${esc(sd)}">
                        </div>
                        <div class="col-6">
                            <label class="act-field-lbl"><i class="fas fa-calendar-check me-1"></i>วันจบ</label>
                            <input type="date" class="form-control form-control-sm act-end-inp" data-aid="${it.id}" value="${esc(ed)}">
                        </div>
                    </div>
                </div>
            </div>`;
        }).join('');

        selList.querySelectorAll('.act-card-header').forEach(h=>{
            h.addEventListener('click',e=>{if(!e.target.closest('.act-card-remove'))toggleCard(h.closest('.act-card'));});
        });
        selList.querySelectorAll('.act-card-remove').forEach(b=>{
            b.addEventListener('click',()=>{
                const id=parseInt(b.dataset.rid);
                const it=selected.find(s=>s.id===id);
                if(it?.details?.trim()&&!confirm(`ลบกิจกรรม "${it.name}" ออก?`)) return;
                selected=selected.filter(s=>s.id!==id); renderAll();
            });
        });
        selList.querySelectorAll('.act-detail-ta').forEach(ta=>{
            ta.addEventListener('input',()=>{ const s=selected.find(x=>x.id===parseInt(ta.dataset.aid)); if(s)s.details=ta.value; renderHidden(); });
        });
        selList.querySelectorAll('.act-weight-inp').forEach(inp=>{
            inp.addEventListener('input',()=>{ const s=selected.find(x=>x.id===parseInt(inp.dataset.aid)); if(s){s.weight=parseFloat(inp.value)||0;} renderHidden(); });
        });
        selList.querySelectorAll('.act-wres-inp').forEach(inp=>{
            inp.addEventListener('input',()=>{ const s=selected.find(x=>x.id===parseInt(inp.dataset.aid)); if(s){s.weightResult=parseFloat(inp.value)||0;} renderHidden(); });
        });
        selList.querySelectorAll('.act-budget-inp').forEach(inp=>{
            inp.addEventListener('input',()=>{ const s=selected.find(x=>x.id===parseInt(inp.dataset.aid)); if(s){s.budgetPlan=parseInt(inp.value)||0;} renderHidden(); });
        });
        selList.querySelectorAll('.act-bactual-inp').forEach(inp=>{
            inp.addEventListener('input',()=>{ const s=selected.find(x=>x.id===parseInt(inp.dataset.aid)); if(s){s.budgetActual=parseInt(inp.value)||0;} renderHidden(); });
        });
        selList.querySelectorAll('.act-start-inp').forEach(inp=>{
            inp.addEventListener('change',()=>{ const s=selected.find(x=>x.id===parseInt(inp.dataset.aid)); if(s)s.startDate=inp.value; renderHidden(); });
        });
        selList.querySelectorAll('.act-end-inp').forEach(inp=>{
            inp.addEventListener('change',()=>{ const s=selected.find(x=>x.id===parseInt(inp.dataset.aid)); if(s)s.endDate=inp.value; renderHidden(); });
        });
        selList.querySelectorAll('.act-status-sel').forEach(sel=>{
            sel.addEventListener('change',()=>{
                const s=selected.find(x=>x.id===parseInt(sel.dataset.aid));
                if(s) s.status=sel.value;
                // rebuild card เมื่อสถานะเปลี่ยน
                renderAll();
            });
        });
        // toggle button add modal
        const tBtn = document.getElementById('toggleDone_add');
        if(tBtn){
            tBtn.addEventListener('click',()=>{
                _showDone_add = !_showDone_add;
                renderAll();
            });
        }
    }

    function expandCard(c){
        c.classList.remove('collapsed');
        const ta=c.querySelector('textarea'); if(ta)setTimeout(()=>ta.focus(),80);
    }
    function toggleCard(c){
        const col=c.classList.contains('collapsed');
        const b=c.querySelector('.act-card-body');
        c.classList.toggle('collapsed',!col);
        if(b)b.style.display=col?'':'none';
    }

    function renderHidden(){
        hiddenDiv.innerHTML=selected.map(s=>`
            <input type="hidden" name="activities[]"                        value="${s.id}">
            <input type="hidden" name="activity_details[${s.id}]"          value="${escA(s.details||'')}">
            <input type="hidden" name="activity_weight[${s.id}]"           value="${s.weight||0}">
            <input type="hidden" name="activity_weight_result[${s.id}]"    value="${s.weightResult||0}">
            <input type="hidden" name="activity_budget_plan[${s.id}]"      value="${s.budgetPlan||0}">
            <input type="hidden" name="activity_budget_actual[${s.id}]"    value="${s.budgetActual||0}">
            <input type="hidden" name="activity_kpi[${s.id}]"              value="${s.weight||0}">
            <input type="hidden" name="activity_kpi_result[${s.id}]"       value="${s.weightResult||0}">
            <input type="hidden" name="activity_start[${s.id}]"            value="${escA(s.startDate||'')}">
            <input type="hidden" name="activity_end[${s.id}]"              value="${escA(s.endDate||'')}">
            <input type="hidden" name="activity_status[${s.id}]"           value="${escA(s.status||'ยังไม่เริ่ม')}">`).join('');
    }

    function updateProgress(){ /* dots only — ไม่แตะ % อัตโนมัติ */ }

    function updateBadge(){
        badge.textContent=selected.length;
        badge.classList.add('bump'); setTimeout(()=>badge.classList.remove('bump'),220);
    }

    /* watch add-modal fields */
    const addModal = document.getElementById('addProjectModal');
    addModal.querySelectorAll('[name="province_id"],[name="district_id"],[name="strategy_id"]').forEach(el=>{
        el.addEventListener('change',updateProgress);
    });

    // ── force sync hidden inputs ก่อน submit ──
    addModal.querySelector('form').addEventListener('submit', function() {
        selList.querySelectorAll('.act-card').forEach(card => {
            const cid = parseInt(card.dataset.cid);
            const s   = selected.find(x => x.id === cid);
            if (!s) return;
            s.details      = card.querySelector('.act-detail-ta')?.value      || s.details;
            s.weight       = parseFloat(card.querySelector('.act-weight-inp')?.value)  || s.weight || 0;
            s.weightResult = parseFloat(card.querySelector('.act-wres-inp')?.value)    || s.weightResult || 0;
            s.budgetPlan   = parseInt(card.querySelector('.act-budget-inp')?.value)    || s.budgetPlan || 0;
            s.budgetActual = parseInt(card.querySelector('.act-bactual-inp')?.value)   || s.budgetActual || 0;
            s.startDate    = card.querySelector('.act-start-inp')?.value   || s.startDate;
            s.endDate      = card.querySelector('.act-end-inp')?.value     || s.endDate;
            s.status       = card.querySelector('.act-status-sel')?.value  || s.status;
        });
        renderHidden();
    });
    const addSpTxt = document.getElementById('add_sp_txt');
    if(addSpTxt){
        addSpTxt.addEventListener('input',()=>{
            document.getElementById('add_sp_id').value = addSpTxt.value ? '-1' : '';
            updateProgress();
        });
    }

    /* sub-project autocomplete for add modal */
    if(typeof $.fn.autocomplete !== 'undefined') {
        $('#add_sp_txt').autocomplete({
            source: '/project-tracker/search_subprojects.php',
            minLength: 2,
            select: function(event, ui) {
                document.getElementById('add_sp_id').value = ui.item.id;
                updateProgress();
            }
        });
    }

    function esc(s){ return String(s).replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;').replace(/"/g,'&quot;'); }
    function escA(s){ return String(s).replace(/"/g,'&quot;').replace(/'/g,'&#39;'); }
})();

/* ══ Province → District AJAX — Event Delegation ══ */
        })
        .catch(()=>{ dst.innerHTML='<option value="">-- โหลดไม่สำเร็จ --</option>'; })
        .finally(()=>{ dst.disabled=false; });
}

</script>

<script>

/* ════════════════════════════════════════════════
   3-LEVEL CASCADE SCRIPT (Add Modal)
════════════════════════════════════════════════ */
(function () {
    const CSRF        = <?= json_encode(generateCSRFToken()) ?>;
    let selectedActs  = [];   // [{id, name, details, kpi, kpiResult, startDate, endDate}]
    let allActsCache  = [];   // กิจกรรมทั้งหมดที่ดึงมาได้

    // DOM refs
    const stratSel   = document.getElementById('add-strategy-cascade');
    const spSel      = document.getElementById('add-subproject-cascade');
    const spLoading  = document.getElementById('subproject-loading');
    const actLoading = document.getElementById('activity-loading');
    const actList    = document.getElementById('cascade-act-list');
    const selDiv     = document.getElementById('cascade-selected-acts');
    const hidDiv     = document.getElementById('cascadeHiddenInputs');

    const step1Panel = document.getElementById('panel-step1');
    const step2Panel = document.getElementById('panel-step2');
    const step3Panel = document.getElementById('panel-step3');
    const cs1 = document.getElementById('cs1');
    const cs2 = document.getElementById('cs2');
    const cs3 = document.getElementById('cs3');

    // reset เมื่อ modal เปิด
    document.getElementById('addProjectModal')?.addEventListener('show.bs.modal', () => {
        stratSel.value = '';
        resetStep2(); resetStep3();
        setStep(1);
    });

    // ── Step 1: เลือกกลยุทธ์ → load sub_projects ──
    stratSel?.addEventListener('change', async function () {
        const sid = this.value;
        resetStep2(); resetStep3(); setStep(1);
        if (!sid) return;

        setStep(2);
        step2Panel.classList.remove('cascade-locked');
        spLoading.style.display = '';
        spSel.disabled = true;
        spSel.innerHTML = '<option value="">-- กำลังโหลด... --</option>';

        try {
            const res  = await fetch(`/project-tracker/get_subprojects_by_strategy.php?strategy_id=${sid}`);
            const data = await res.json();
            spSel.innerHTML = '<option value="">-- เลือกโครงการ --</option>';
            if (data.length === 0) {
                spSel.innerHTML = '<option value="">ไม่มีโครงการในกลยุทธ์นี้</option>';
            } else {
                data.forEach(sp => {
                    const o = document.createElement('option');
                    o.value = sp.id; o.textContent = sp.name;
                    spSel.appendChild(o);
                });
                spSel.disabled = false;
            }
        } catch (e) {
            spSel.innerHTML = '<option value="">-- โหลดไม่สำเร็จ --</option>';
        } finally {
            spLoading.style.display = 'none';
        }
    });

    // ── Step 2: เลือกโครงการย่อย → load activities ──
    spSel?.addEventListener('change', async function () {
        const spId = this.value;
        resetStep3();
        if (!spId) return;

        setStep(3);
        step3Panel.classList.remove('cascade-locked');
        actLoading.style.display = '';
        actList.innerHTML = '';

        try {
            const res  = await fetch(`/project-tracker/get_activities_by_subproject.php?sub_project_id=${spId}`);
            allActsCache = await res.json();
            renderActList();
        } catch (e) {
            actList.innerHTML = '<div class="cascade-act-empty">โหลดกิจกรรมไม่สำเร็จ</div>';
        } finally {
            actLoading.style.display = 'none';
        }
    });

    // ── Render activity list ──
    function renderActList() {
        if (!allActsCache.length) {
            actList.innerHTML = '<div class="cascade-act-empty">ไม่มีกิจกรรมในโครงการนี้</div>';
            return;
        }
        actList.innerHTML = allActsCache.map(a => {
            const isSelected = selectedActs.some(s => s.id === a.id);
            return `<div class="cascade-act-item ${isSelected ? 'selected' : ''}" data-id="${a.id}" data-name="${esc(a.name)}">
                <span class="cai-check">
                    <svg width="11" height="11" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round"><polyline points="20 6 9 17 4 12"/></svg>
                </span>
                <span class="cai-name">${esc(a.name)}</span>
                ${a.used_before ? '<span class="cai-tag">เคยใช้</span>' : ''}
            </div>`;
        }).join('');

        actList.querySelectorAll('.cascade-act-item').forEach(item => {
            item.addEventListener('click', () => toggleAct(parseInt(item.dataset.id), item.dataset.name));
        });
    }

    // ── Toggle activity ──
    function toggleAct(id, name) {
        const idx = selectedActs.findIndex(s => s.id === id);
        if (idx === -1) {
            selectedActs.push({ id, name, details: '', weight: 0, weightResult: 0, budgetPlan: 0, budgetActual: 0, startDate: '', endDate: '' });
        } else {
            const it = selectedActs[idx];
            const hasData = it.details || it.weight || it.budgetPlan || it.startDate || it.endDate;
            if (hasData && !confirm(`ลบกิจกรรม "${name}" และข้อมูลที่กรอกไว้?`)) return;
            selectedActs.splice(idx, 1);
        }
        renderActList();
        renderSelectedCards();
        renderHidden();
    }

    // ── Render selected activity detail cards ──
    function renderSelectedCards() {
        if (!selectedActs.length) { selDiv.innerHTML = ''; return; }

        // preserve typed values
        const prev = {};
        selDiv.querySelectorAll('.adc-card').forEach(card => {
            const id = parseInt(card.dataset.id);
            prev[id] = {
                details:   card.querySelector('.adc-details')?.value   || '',
                kpi:       card.querySelector('.adc-kpi')?.value       || '',
                kpiResult: card.querySelector('.adc-kpi-res')?.value   || '',
                startDate: card.querySelector('.adc-start')?.value     || '',
                endDate:   card.querySelector('.adc-end')?.value       || '',
            };
        });

        selDiv.innerHTML = selectedActs.map(it => {
            const p   = prev[it.id] || it;
            const ini = it.name.slice(0, 2).toUpperCase();
            return `<div class="adc-card" data-id="${it.id}">
                <div class="adc-header">
                    <div class="adc-icon">${esc(ini)}</div>
                    <span class="adc-title" title="${esc(it.name)}">${esc(it.name)}</span>
                    <svg class="adc-chevron" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><polyline points="6 9 12 15 18 9"/></svg>
                    <button type="button" class="adc-remove" data-rid="${it.id}" aria-label="ลบ">
                        <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg>
                    </button>
                </div>
                <div class="adc-body">
                    <div class="adc-field mb-3">
                        <label>รายละเอียดกิจกรรม</label>
                        <textarea class="form-control adc-details" rows="2" placeholder="อธิบายสิ่งที่ดำเนินการ...">${esc(p.details)}</textarea>
                    </div>
                    <div class="adc-grid mb-3">
                        <div class="adc-field">
                            <label><i class="fas fa-bullseye me-1"></i>เป้าหมาย KPI</label>
                            <input type="text" class="form-control adc-kpi" placeholder="เช่น ร้อยละ 80" value="${esc(p.kpi)}">
                        </div>
                        <div class="adc-field">
                            <label><i class="fas fa-chart-bar me-1"></i>ผลลัพธ์ KPI จริง</label>
                            <input type="text" class="form-control adc-kpi-res" placeholder="เช่น ร้อยละ 85" value="${esc(p.kpiResult)}">
                        </div>
                    </div>
                    <div class="adc-grid">
                        <div class="adc-field">
                            <label><i class="fas fa-calendar-plus me-1"></i>วันเริ่มกิจกรรม</label>
                            <input type="date" class="form-control adc-start" value="${esc(p.startDate)}">
                        </div>
                        <div class="adc-field">
                            <label><i class="fas fa-calendar-check me-1"></i>วันจบกิจกรรม</label>
                            <input type="date" class="form-control adc-end" value="${esc(p.endDate)}">
                        </div>
                    </div>
                </div>
            </div>`;
        }).join('');

        // Events
        selDiv.querySelectorAll('.adc-header').forEach(h => {
            h.addEventListener('click', e => {
                if (e.target.closest('.adc-remove')) return;
                const card = h.closest('.adc-card');
                const body = card.querySelector('.adc-body');
                card.classList.toggle('collapsed');
                body.style.display = card.classList.contains('collapsed') ? 'none' : '';
            });
        });
        selDiv.querySelectorAll('.adc-remove').forEach(btn => {
            btn.addEventListener('click', () => {
                const id = parseInt(btn.dataset.rid);
                const it = selectedActs.find(s => s.id === id);
                const hasData = it?.details || it?.kpi || it?.kpiResult || it?.startDate || it?.endDate;
                if (hasData && !confirm(`ลบกิจกรรม "${it?.name}" ออก?`)) return;
                selectedActs = selectedActs.filter(s => s.id !== id);
                renderActList(); renderSelectedCards(); renderHidden();
            });
        });
        selDiv.querySelectorAll('.adc-card').forEach(card => {
            const id = parseInt(card.dataset.id);
            const sync = () => {
                const s = selectedActs.find(x => x.id === id);
                if (!s) return;
                s.details   = card.querySelector('.adc-details')?.value   || '';
                s.weight       = parseFloat(card.querySelector('.adc-weight')?.value)   || 0;
                s.weightResult = parseFloat(card.querySelector('.adc-wres')?.value)     || 0;
                s.budgetPlan   = parseInt(card.querySelector('.adc-budget')?.value)     || 0;
                s.budgetActual = parseInt(card.querySelector('.adc-bactual')?.value)    || 0;
                s.startDate = card.querySelector('.adc-start')?.value     || '';
                s.endDate   = card.querySelector('.adc-end')?.value       || '';
                renderHidden();
            };
            card.querySelectorAll('input,textarea').forEach(el => el.addEventListener('input', sync));
        });
    }

    // ── Render hidden inputs ──
    function renderHidden() {
        hidDiv.innerHTML = selectedActs.map(s => `
            <input type="hidden" name="activities[]"                        value="${s.id}">
            <input type="hidden" name="activity_details[${s.id}]"          value="${escA(s.details||'')}">
            <input type="hidden" name="activity_weight[${s.id}]"           value="${s.weight||0}">
            <input type="hidden" name="activity_weight_result[${s.id}]"    value="${s.weightResult||0}">
            <input type="hidden" name="activity_budget_plan[${s.id}]"      value="${s.budgetPlan||0}">
            <input type="hidden" name="activity_budget_actual[${s.id}]"    value="${s.budgetActual||0}">
            <input type="hidden" name="activity_kpi[${s.id}]"              value="${s.weight||0}">
            <input type="hidden" name="activity_kpi_result[${s.id}]"       value="${s.weightResult||0}">
            <input type="hidden" name="activity_start[${s.id}]"            value="${escA(s.startDate||'')}">
            <input type="hidden" name="activity_end[${s.id}]"              value="${escA(s.endDate||'')}">`
        ).join('');
    }

    // ── Step helpers ──
    function setStep(n) {
        [cs1,cs2,cs3].forEach((el,i) => {
            el.classList.toggle('active', i+1 === n);
            el.classList.toggle('done',   i+1 < n);
        });
    }
    function resetStep2() {
        spSel.innerHTML = '<option value="">-- เลือกกลยุทธ์ก่อน --</option>';
        spSel.disabled = true;
        step2Panel.classList.add('cascade-locked');
    }
    function resetStep3() {
        allActsCache = []; selectedActs = [];
        actList.innerHTML = '<div class="cascade-act-empty"><i class="fas fa-arrow-up opacity-50"></i> เลือกโครงการก่อนเพื่อแสดงกิจกรรม</div>';
        selDiv.innerHTML  = '';
        hidDiv.innerHTML  = '';
        step3Panel.classList.add('cascade-locked');
    }

    function esc(s)  { return String(s).replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;').replace(/"/g,'&quot;'); }
    function escA(s) { return String(s).replace(/"/g,'&quot;').replace(/'/g,'&#39;'); }
})();

</script>
<script>
/* ══════════════════════════════════════════════════════════
   calcProgress — (กิจกรรมเสร็จสิ้น / ทั้งหมด) × 100
   กดได้เรื่อยๆ ไม่ lock ปุ่ม
══════════════════════════════════════════════════════════ */
function calcProgress(pid) {
    let score = 0, pctEl, barEl, hidEl, btn;

    if (pid === 'add') {
        const modal  = document.getElementById('addProjectModal');
        const total  = modal.querySelectorAll('[name="activities[]"]').length;
        let done = 0;
        modal.querySelectorAll('.act-status-sel').forEach(sel => {
            if (sel.value === 'เสร็จสิ้น') done++;
        });
        score = total > 0 ? Math.round(done / total * 100) : 0;
        pctEl = document.getElementById('pct_add');
        barEl = document.getElementById('bar_add');
        hidEl = document.getElementById('prog_val_add');
        btn   = document.getElementById('calcBtn_add');
        // label
        if (btn) {
            const lbl = done + '/' + total + ' เสร็จสิ้น';
            btn.querySelector('.calc-label').textContent = '✓ ' + score + '% (' + lbl + ')';
        }
    } else {
        const fn = window['_calcProg_' + pid];
        if (fn) fn();
        return;
    }

    if (pctEl) pctEl.textContent = score + '%';
    if (barEl) {
        barEl.style.width = score + '%';
        barEl.style.background = score >= 80
            ? 'linear-gradient(90deg,#16a34a,#15803d)'
            : score >= 50
                ? 'linear-gradient(90deg,#d97706,#b45309)'
                : 'linear-gradient(90deg,#c06020,#8B4513)';
    }
    if (hidEl) hidEl.value = score;
    if (btn) {
        btn.classList.add('calc-done');
        clearTimeout(btn._rt);
        btn._rt = setTimeout(() => {
            btn.classList.remove('calc-done');
            btn.querySelector('.calc-label').textContent = 'คำนวณ';
        }, 3000);
    }
}

/* ══ Province → District AJAX — Event Delegation ══ */
function loadDistricts(provinceId, targetId, selectedId) {
    const dst = document.getElementById(targetId);
    if (!dst) return;
    if (!provinceId) { dst.innerHTML = '<option value="">-- เลือกจังหวัดก่อน --</option>'; return; }
    dst.innerHTML = '<option value="">-- กำลังโหลด... --</option>';
    dst.disabled  = true;
    fetch('/project-tracker/get_districts.php?province_id=' + encodeURIComponent(provinceId))
        .then(r => r.json())
        .then(data => {
            dst.innerHTML = '<option value="">-- เลือกอำเภอ --</option>';
            data.forEach(d => {
                const o = document.createElement('option');
                o.value = d.id; o.textContent = d.name;
                if (selectedId && parseInt(d.id) === parseInt(selectedId)) o.selected = true;
                dst.appendChild(o);
            });
        })
        .catch(() => { dst.innerHTML = '<option value="">-- โหลดไม่สำเร็จ --</option>'; })
        .finally(() => { dst.disabled = false; });
}
document.addEventListener('change', function(e) {
    if (!e.target.matches('.province-sel')) return;
    loadDistricts(e.target.value, e.target.getAttribute('data-target'), null);
});

/* ══ File size validation — ตรวจก่อน submit ══ */
document.addEventListener('submit', function(e) {
    const form = e.target;
    if (!form.closest('#addProjectModal, [id^="editModal"]')) return;
    const MAX_FILE = 5 * 1024 * 1024;
    const MAX_TOTAL = 20 * 1024 * 1024;
    const ALLOWED = ['image/jpeg','image/png','image/gif','image/webp'];
    let total = 0, errors = [];
    form.querySelectorAll('input[type="file"]').forEach(input => {
        Array.from(input.files).forEach(file => {
            if (!ALLOWED.includes(file.type))
                errors.push('"' + file.name + '" ไม่ใช่รูปภาพที่รองรับ (JPG/PNG/GIF/WebP)');
            else if (file.size > MAX_FILE)
                errors.push('"' + file.name + '" ขนาด ' + (file.size/1048576).toFixed(1) + 'MB เกิน 5MB');
            total += file.size;
        });
    });
    if (total > MAX_TOTAL)
        errors.push('รวมทุกไฟล์ ' + (total/1048576).toFixed(1) + 'MB เกินขีดจำกัด 20MB');
    if (errors.length) {
        e.preventDefault();
        const old = document.querySelector('.upload-err-toast');
        if (old) old.remove();
        const div = document.createElement('div');
        div.className = 'alert alert-danger alert-dismissible fade show upload-err-toast';
        div.style.cssText = 'position:fixed;top:76px;right:16px;z-index:9999;max-width:380px;font-size:.83rem;box-shadow:0 4px 20px rgba(0,0,0,.2)';
        div.innerHTML = '<strong><i class="fas fa-exclamation-triangle me-1"></i>ไฟล์ใหญ่เกินไป</strong><ul class="mb-1 mt-1 ps-3">'
            + errors.map(e => '<li>' + e + '</li>').join('') + '</ul>'
            + '<button type="button" class="btn-close" data-bs-dismiss="alert"></button>';
        document.body.appendChild(div);
        setTimeout(() => div.remove(), 8000);
    }
});

/* ══ Image preview real-time ══ */
(function () {
    const MAX_FILE = 5 * 1024 * 1024;
    function setupPreview(input, wrap) {
        if (!input || !wrap) return;
        input.addEventListener('change', function () {
            wrap.innerHTML = '';
            let total = 0;
            Array.from(this.files).forEach(file => {
                total += file.size;
                const item = document.createElement('div');
                item.className = 'img-preview-item' + (file.size > MAX_FILE ? ' img-preview-err' : '');
                const sz = file.size > 1048576
                    ? (file.size/1048576).toFixed(1) + 'MB'
                    : Math.round(file.size/1024) + 'KB';
                if (file.type.startsWith('image/')) {
                    const r = new FileReader();
                    r.onload = ev => {
                        item.innerHTML = '<img src="' + ev.target.result + '" alt="">'
                            + '<span class="img-preview-sz">' + sz + (file.size > MAX_FILE ? ' ⚠' : '') + '</span>';
                    };
                    r.readAsDataURL(file);
                } else {
                    item.innerHTML = '<div style="padding:6px;font-size:.65rem;word-break:break-all">' + file.name.slice(-12) + '</div>'
                        + '<span class="img-preview-sz">' + sz + '</span>';
                }
                wrap.appendChild(item);
            });
            const existing = wrap.querySelector('.total-warn');
            if (existing) existing.remove();
            if (total > 20 * 1024 * 1024) {
                const w = document.createElement('div');
                w.className = 'total-warn w-100 small text-danger fw-semibold mt-1';
                w.innerHTML = '<i class="fas fa-exclamation-triangle me-1"></i>รวม ' + (total/1048576).toFixed(1) + 'MB เกิน 20MB';
                wrap.appendChild(w);
            }
        });
    }

    document.addEventListener('DOMContentLoaded', () => {
        const inp = document.getElementById('imgInput_add');
        const wrap = document.getElementById('imgPreview_add');
        setupPreview(inp, wrap);
    });

    document.addEventListener('show.bs.modal', function (e) {
        const modal = e.target;
        if (!modal.id.startsWith('editModal')) return;
        setTimeout(() => {
            const inp = modal.querySelector('input[type="file"]');
            if (!inp) return;
            let wrap = modal.querySelector('.img-preview-wrap');
            if (!wrap) {
                wrap = document.createElement('div');
                wrap.className = 'img-preview-wrap mt-2';
                inp.parentNode.insertBefore(wrap, inp.nextSibling);
            }
            setupPreview(inp, wrap);
        }, 150);
    });
})();
</script>

<?php /* jQuery UI (สำหรับ autocomplete โครงการย่อย) */ ?>
<link rel="stylesheet" href="//code.jquery.com/ui/1.13.2/themes/base/jquery-ui.css">
<script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
<script src="https://code.jquery.com/ui/1.13.2/jquery-ui.min.js"></script>

<?php include '../includes/footer.php'; ?>