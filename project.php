<?php
require_once 'includes/config.php';
require_once 'includes/auth.php';

$project_id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);
if (!$project_id || $project_id < 1) {
    header('HTTP/1.0 404 Not Found');
    include 'includes/header.php';
    echo '<div class="alert alert-danger mt-4">ไม่พบโครงการ</div>';
    include 'includes/footer.php';
    exit;
}

// ── ดึงข้อมูลโครงการ ──
$stmt = $pdo->prepare("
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
    WHERE p.id = ?");
$stmt->execute([$project_id]);
$project = $stmt->fetch();
if (!$project) { header('HTTP/1.0 404 Not Found'); echo '<h1>ไม่พบโครงการ</h1>'; exit; }

// ── รูปภาพ ──
$images = [];
if (tableExists($pdo,'project_images')) {
    $s = $pdo->prepare("SELECT * FROM project_images WHERE project_id=? ORDER BY sort_order,id");
    $s->execute([$project_id]); $images = $s->fetchAll();
}
if (empty($images) && !empty($project['image_path'])) {
    $images = [['id'=>0,'image_path'=>$project['image_path']]];
}

// ── กิจกรรม ──
$activities = [];
if (tableExists($pdo,'project_activities')) {
    // ดึง status ด้วย — ใช้ COALESCE เผื่อยังไม่มี column status
    try {
        $s = $pdo->prepare("SELECT a.name, pa.details,
                                   COALESCE(pa.kpi_target,'') AS kpi_target,
                                   COALESCE(pa.kpi_result,'') AS kpi_result,
                                   COALESCE(pa.start_date,'') AS start_date,
                                   COALESCE(pa.end_date,'') AS end_date,
                                   COALESCE(pa.status,'ยังไม่เริ่ม') AS status
                            FROM project_activities pa
                            JOIN activities a ON pa.activity_id = a.id
                            WHERE pa.project_id = ?
                            ORDER BY pa.id");
        $s->execute([$project_id]);
        $activities = $s->fetchAll();
    } catch (PDOException $e) {
        // fallback ถ้า column ใหม่ยังไม่มี
        $s = $pdo->prepare("SELECT a.name, pa.details, 'ยังไม่เริ่ม' AS status
                            FROM project_activities pa
                            JOIN activities a ON pa.activity_id = a.id
                            WHERE pa.project_id = ?
                            ORDER BY pa.id");
        $s->execute([$project_id]);
        $activities = $s->fetchAll();
    }
}

// ── ความคิดเห็น ──
$stmt = $pdo->prepare("SELECT c.*,u.username,u.avatar FROM comments c JOIN users u ON c.user_id=u.id WHERE c.project_id=? ORDER BY c.created_at DESC");
$stmt->execute([$project_id]); $comments = $stmt->fetchAll();

// ── Timeline ──
$logs = [];
if (tableExists($pdo,'project_logs')) {
    $s = $pdo->prepare("SELECT l.*,u.username FROM project_logs l JOIN users u ON l.user_id=u.id WHERE l.project_id=? ORDER BY l.created_at DESC LIMIT 20");
    $s->execute([$project_id]); $logs = $s->fetchAll();
}

// ── Like ──
$likeCount = 0;
$userLiked = false;
if (tableExists($pdo,'project_likes')) {
    // แก้: ใช้ prepared statement แทน string interpolation
$likeStmt = $pdo->prepare("SELECT COUNT(*) FROM project_likes WHERE project_id=?");
$likeStmt->execute([$project_id]);
$likeCount = (int)$likeStmt->fetchColumn();
    if (isset($_SESSION['user_id'])) {
        $s = $pdo->prepare("SELECT 1 FROM project_likes WHERE project_id=? AND user_id=?");
        $s->execute([$project_id,$_SESSION['user_id']]);
        $userLiked = (bool)$s->fetchColumn();
    }
}

// ── Like POST ──
if ($_SERVER['REQUEST_METHOD']==='POST' && isset($_POST['toggle_like'])) {
    if (!isset($_SESSION['user_id'])) { header("Location: login.php"); exit; }
    if (!verifyCSRFToken($_POST['csrf_token']??'')) die('Invalid CSRF token');
    if ($userLiked) {
        $pdo->prepare("DELETE FROM project_likes WHERE project_id=? AND user_id=?")->execute([$project_id,$_SESSION['user_id']]);
    } else {
        $pdo->prepare("INSERT IGNORE INTO project_likes (project_id,user_id) VALUES (?,?)")->execute([$project_id,$_SESSION['user_id']]);
    }
    header("Location: project.php?id=$project_id#likes"); exit;
}

// ── ไฟล์แนบ ──
$files = [];
if (tableExists($pdo,'project_files')) {
    $s = $pdo->prepare("SELECT f.*,u.username FROM project_files f JOIN users u ON f.user_id=u.id WHERE f.project_id=? ORDER BY f.created_at DESC");
    $s->execute([$project_id]); $files = $s->fetchAll();
}

$status = $project['status'];
$badge = 'secondary';
if ($status==='กำลังดำเนินการ') $badge='primary';
elseif ($status==='เสร็จสิ้น') $badge='success';
elseif ($status==='ระงับ') $badge='danger';

// แปลง action log เป็นข้อความไทย
function logActionLabel(string $action, ?string $field, ?string $oldVal, ?string $newVal): string {
    return match($action) {
        'status_changed'    => "เปลี่ยนสถานะ ".htmlspecialchars($oldVal??'')." → <strong>".htmlspecialchars($newVal??'')."</strong>",
        'progress_updated'  => "อัปเดตความคืบหน้า ".htmlspecialchars($oldVal??'')."% → <strong>".htmlspecialchars($newVal??'')."</strong>%",
        'activity_added'    => "เพิ่มกิจกรรม <strong>".htmlspecialchars($newVal??'')."</strong>",
        'edited'            => "แก้ไข ".htmlspecialchars($field??'').(($newVal!==null)?" เป็น <em>".htmlspecialchars(mb_substr($newVal,0,40))."</em>":''),
        'comment_added'     => "เพิ่มความคิดเห็น",
        'file_uploaded'     => "อัปโหลดไฟล์ <strong>".htmlspecialchars($newVal??'')."</strong>",
        default             => htmlspecialchars($action)
    };
}
?>
<?php include 'includes/header.php'; ?>

<!-- ══════════ LIGHTBOX CSS ══════════ -->
<style>
/* Lightbox */
#lightbox{display:none;position:fixed;inset:0;z-index:2000;background:rgba(0,0,0,.88);align-items:center;justify-content:center}
#lightbox.active{display:flex}
#lightbox img{max-width:90vw;max-height:88vh;object-fit:contain;border-radius:8px;box-shadow:0 8px 40px rgba(0,0,0,.4)}
#lightbox .lb-close{position:absolute;top:18px;right:22px;color:#fff;font-size:2rem;cursor:pointer;background:none;border:none;line-height:1;opacity:.8}
#lightbox .lb-close:hover{opacity:1}
#lightbox .lb-prev,#lightbox .lb-next{position:absolute;top:50%;transform:translateY(-50%);color:#fff;font-size:2rem;cursor:pointer;background:rgba(255,255,255,.1);border:none;border-radius:8px;padding:8px 14px;transition:background .15s}
#lightbox .lb-prev:hover,#lightbox .lb-next:hover{background:rgba(255,255,255,.25)}
#lightbox .lb-prev{left:16px}
#lightbox .lb-next{right:16px}
#lightbox .lb-counter{position:absolute;bottom:18px;left:50%;transform:translateX(-50%);color:#ccc;font-size:.85rem}
/* Gallery grid */
.gallery-grid{display:grid;grid-template-columns:repeat(auto-fill,minmax(90px,1fr));gap:6px;margin-top:8px}
.gallery-thumb{aspect-ratio:1;border-radius:8px;overflow:hidden;cursor:pointer;position:relative}
.gallery-thumb img{width:100%;height:100%;object-fit:cover;transition:transform .2s}
.gallery-thumb:hover img{transform:scale(1.08)}
/* Timeline */
.timeline{list-style:none;padding:0;margin:0;position:relative}
.timeline::before{content:'';position:absolute;left:15px;top:0;bottom:0;width:2px;background:#f0e4d8}
.timeline-item{display:flex;gap:14px;margin-bottom:16px;position:relative}
.timeline-dot{width:30px;height:30px;border-radius:50%;background:#8B4513;color:#fff;display:flex;align-items:center;justify-content:center;font-size:.7rem;flex-shrink:0;z-index:1;position:relative}
.timeline-content{flex:1;background:#fdf6f0;border-radius:8px;padding:10px 14px;border:1px solid #f0e4d8}
.timeline-content .tc-header{font-size:.82rem;font-weight:600;color:#3d2b1f}
.timeline-content .tc-meta{font-size:.75rem;color:#aaa;margin-top:2px}
/* Like btn */
.like-btn{border:1.5px solid #e8d5c4;background:#fff;border-radius:99px;padding:6px 16px;cursor:pointer;display:inline-flex;align-items:center;gap:6px;font-size:.85rem;transition:all .15s;color:#555}
.like-btn.liked{border-color:#dc3545;background:#fff0f0;color:#dc3545}
.like-btn:hover:not(.liked){border-color:#dc3545;color:#dc3545}
/* File list */
.file-item{display:flex;align-items:center;gap:10px;padding:9px 12px;border-radius:8px;border:1px solid #e8d5c4;margin-bottom:6px;background:#fff}
.file-icon{width:32px;height:32px;border-radius:7px;background:#fdf6f0;display:flex;align-items:center;justify-content:center;color:#8B4513;font-size:.85rem;flex-shrink:0}
/* Info card sidebar */
.info-card{background:#fff;border:1.5px solid #e8d5c4;border-radius:12px;padding:18px}
.info-row{display:flex;gap:8px;align-items:flex-start;padding:8px 0;border-bottom:1px solid #f5f0eb}
.info-row:last-child{border-bottom:none}
.info-label{font-size:.78rem;font-weight:600;color:#8B4513;min-width:90px;flex-shrink:0}
.info-value{font-size:.85rem;color:#2d1a0e}
</style>

<!-- ══════════ LIGHTBOX HTML ══════════ -->
<div id="lightbox">
    <button class="lb-close" onclick="closeLightbox()">×</button>
    <button class="lb-prev" onclick="lbMove(-1)">&#8249;</button>
    <img id="lbImg" src="" alt="">
    <button class="lb-next" onclick="lbMove(1)">&#8250;</button>
    <div class="lb-counter" id="lbCounter"></div>
</div>

<div class="row g-4">
<!-- ══════════ LEFT: Main content ══════════ -->
<div class="col-lg-8">

    <!-- ── Gallery ── -->
    <?php if (!empty($images)): ?>
    <div class="card border-0 shadow-sm mb-4">
        <!-- Main image (carousel) -->
        <div id="mainCarousel" class="carousel slide" data-bs-ride="carousel">
            <div class="carousel-inner">
                <?php foreach ($images as $i=>$img): ?>
                <div class="carousel-item <?=$i===0?'active':''?>">
                    <img src="/project-tracker/<?=htmlspecialchars($img['image_path'])?>"
                         class="d-block w-100"
                         style="max-height:420px;object-fit:cover;cursor:zoom-in"
                         onclick="openLightbox(<?=$i?>)"
                         loading="<?=$i===0?'eager':'lazy'?>"
                         alt="<?=htmlspecialchars($project['name'])?>">
                </div>
                <?php endforeach;?>
            </div>
            <?php if (count($images)>1): ?>
            <button class="carousel-control-prev" type="button" data-bs-target="#mainCarousel" data-bs-slide="prev">
                <span class="carousel-control-prev-icon"></span></button>
            <button class="carousel-control-next" type="button" data-bs-target="#mainCarousel" data-bs-slide="next">
                <span class="carousel-control-next-icon"></span></button>
            <?php endif;?>
        </div>
        <!-- Thumbnail strip (แสดงเมื่อมีมากกว่า 1 รูป) -->
        <?php if (count($images)>1): ?>
        <div class="gallery-grid px-3 pb-3">
            <?php foreach ($images as $i=>$img): ?>
            <div class="gallery-thumb" onclick="openLightbox(<?=$i?>)">
                <img src="/project-tracker/<?=htmlspecialchars($img['image_path'])?>" alt="" loading="lazy">
            </div>
            <?php endforeach;?>
        </div>
        <?php endif;?>
    </div>
    <?php endif;?>

    <!-- ── รายละเอียด ── -->
    <div class="card border-0 shadow-sm mb-4">
        <div class="card-body p-4">
            <div class="d-flex justify-content-between align-items-start mb-3">
                <div>
                    <h2 class="fw-bold mb-1"><?=htmlspecialchars($project['name'])?></h2>
                    <small class="text-muted"><i class="far fa-calendar-alt me-1"></i>สร้างเมื่อ <?=date('d/m/Y',strtotime($project['created_at']))?></small>
                </div>
                <span class="badge bg-<?=$badge?> px-3 py-2 fs-6"><?=htmlspecialchars($status)?></span>
            </div>

            <!-- Like button -->
            <div id="likes" class="mb-3">
                <?php if (tableExists($pdo,'project_likes')): ?>
                <form method="post" style="display:inline">
                    <input type="hidden" name="csrf_token" value="<?=generateCSRFToken()?>">
                    <input type="hidden" name="toggle_like" value="1">
                    <button type="<?=isset($_SESSION['user_id'])?'submit':'button'?>"
                            class="like-btn <?=$userLiked?'liked':''?>"
                            <?=!isset($_SESSION['user_id'])?'onclick="location.href=\'login.php\'"':''?>>
                        <i class="fas fa-heart"></i>
                        <span><?=$likeCount?> ถูกใจ</span>
                    </button>
                </form>
                <?php endif;?>
            </div>

            <p class="text-body lh-lg"><?=nl2br(htmlspecialchars($project['description']??''))?></p>

            <!-- Progress -->
            <div class="mb-4">
                <div class="d-flex justify-content-between mb-1">
                    <strong>ความคืบหน้า</strong>
                    <span class="fw-bold text-primary"><?=(int)$project['progress']?>%</span>
                </div>
                <?php $__pct=(int)$project['progress']; $__pc=($__pct>=80?'#16a34a':($__pct>=50?'#d97706':'#8B4513')); ?>
                <div class="progress" style="height:12px;border-radius:99px;background:#f0e4d8">
                    <div style="width:<?=$__pct?>%;height:100%;border-radius:99px;background:<?=$__pc?>;transition:width .4s"></div>
                </div>
            </div>

            <!-- Activities -->
            <?php if (!empty($activities)):
                $totalActs = count($activities);
                $doneActs  = count(array_filter($activities, fn($a) => ($a['status']??'') === 'เสร็จสิ้น'));
                $actPct    = $totalActs > 0 ? round($doneActs / $totalActs * 100) : 0;
                $actPcColor= $actPct >= 80 ? '#16a34a' : ($actPct >= 50 ? '#d97706' : '#8B4513');
            ?>
            <!-- header + mini progress -->
            <div class="d-flex justify-content-between align-items-center mb-2">
                <h6 class="fw-bold mb-0">
                    <i class="fas fa-tasks me-2" style="color:#8B4513"></i>กิจกรรมที่ดำเนินการ
                </h6>
                <div class="d-flex align-items-center gap-2">
                    <span style="font-size:.75rem;color:#888"><?= $doneActs ?>/<?= $totalActs ?> เสร็จสิ้น</span>
                    <span class="badge" style="background:<?= $actPcColor ?>;font-size:.72rem;padding:3px 8px;border-radius:99px">
                        <?= $actPct ?>%
                    </span>
                </div>
            </div>
            <!-- mini progress bar -->
            <div style="height:5px;border-radius:99px;background:#f0e4d8;margin-bottom:12px">
                <div style="width:<?= $actPct ?>%;height:100%;border-radius:99px;background:<?= $actPcColor ?>;transition:width .4s"></div>
            </div>

            <div class="row g-2 mb-3">
                <?php foreach ($activities as $actIdx => $act):
                    $actSt   = $act['status'] ?? 'ยังไม่เริ่ม';
                    $isDone  = $actSt === 'เสร็จสิ้น';
                    $stColor = match($actSt) {
                        'เสร็จสิ้น'        => ['bg'=>'#dcfce7','text'=>'#15803d','icon'=>'fa-check-circle','border'=>'#bbf7d0'],
                        'กำลังดำเนินการ'   => ['bg'=>'#fef9c3','text'=>'#92400e','icon'=>'fa-spinner',      'border'=>'#fde68a'],
                        'ยกเลิก'           => ['bg'=>'#fee2e2','text'=>'#991b1b','icon'=>'fa-times-circle', 'border'=>'#fecaca'],
                        default            => ['bg'=>'#f1f5f9','text'=>'#64748b','icon'=>'fa-circle',        'border'=>'#e2e8f0'],
                    };
                ?>
                <div class="col-12">
                    <div class="rounded-3 overflow-hidden" style="border:1.5px solid <?= $stColor['border'] ?>;background:<?= $isDone ? '#f0fdf4' : '#fdf6f0' ?>">
                        <!-- card header -->
                        <div class="d-flex justify-content-between align-items-center px-3 py-2"
                             style="background:<?= $stColor['bg'] ?>;border-bottom:1px solid <?= $stColor['border'] ?>">
                            <div class="d-flex gap-2 align-items-center">
                                <div style="width:26px;height:26px;border-radius:7px;background:<?= $stColor['text'] ?>;color:#fff;display:flex;align-items:center;justify-content:center;font-size:.72rem;font-weight:700;flex-shrink:0">
                                    <?= $isDone ? '✓' : ($actIdx+1) ?>
                                </div>
                                <span class="fw-semibold" style="font-size:.9rem;color:<?= $isDone ? '#166534' : '#2d1a0e' ?>;<?= $isDone ? 'text-decoration:line-through;text-decoration-color:#16a34a60' : '' ?>">
                                    <?= htmlspecialchars($act['name']) ?>
                                </span>
                            </div>
                            <span class="badge flex-shrink-0" style="background:#fff;color:<?= $stColor['text'] ?>;font-size:.7rem;border:1px solid <?= $stColor['border'] ?>;padding:3px 8px">
                                <i class="fas <?= $stColor['icon'] ?> me-1"></i><?= htmlspecialchars($actSt) ?>
                            </span>
                        </div>
                        <!-- card body -->
                        <?php if (!empty($act['details']) || !empty($act['kpi_target']) || !empty($act['kpi_result']) || !empty($act['start_date']) || !empty($act['end_date'])): ?>
                        <div class="px-3 py-2">
                            <?php if (!empty($act['details'])): ?>
                                <div class="text-muted" style="font-size:.83rem;margin-bottom:6px"><?= nl2br(htmlspecialchars($act['details'])) ?></div>
                            <?php endif; ?>
                            <?php if (!empty($act['kpi_target']) || !empty($act['kpi_result'])): ?>
                            <div class="d-flex flex-wrap gap-3 mb-1" style="font-size:.78rem">
                                <?php if (!empty($act['kpi_target'])): ?>
                                <span><i class="fas fa-bullseye me-1" style="color:#8B4513"></i>เป้าหมาย: <strong><?= htmlspecialchars($act['kpi_target']) ?></strong></span>
                                <?php endif; ?>
                                <?php if (!empty($act['kpi_result'])): ?>
                                <span><i class="fas fa-chart-bar me-1" style="color:#16a34a"></i>ผลลัพธ์จริง: <strong><?= htmlspecialchars($act['kpi_result']) ?></strong></span>
                                <?php endif; ?>
                            </div>
                            <?php endif; ?>
                            <?php if (!empty($act['start_date']) || !empty($act['end_date'])): ?>
                            <div style="font-size:.75rem;color:#999">
                                <?php if (!empty($act['start_date'])): ?>
                                <i class="fas fa-calendar-plus me-1" style="color:#8B4513"></i><?= date('d/m/Y', strtotime($act['start_date'])) ?>
                                <?php endif; ?>
                                <?php if (!empty($act['end_date'])): ?>
                                &nbsp;→&nbsp;<i class="fas fa-calendar-check me-1" style="color:#16a34a"></i><?= date('d/m/Y', strtotime($act['end_date'])) ?>
                                <?php endif; ?>
                            </div><!-- /date div -->
                            <?php endif; ?><!-- /start_date|end_date if -->
                        </div><!-- /px-3 py-2 -->
                        <?php endif; ?><!-- /card body outer if -->
                    </div><!-- /card wrapper -->
                </div><!-- /col-12 -->
                <?php endforeach; ?>
            </div><!-- /row -->
            <?php endif; ?><!-- /activities if -->

        </div>
    </div>

    <!-- ── ไฟล์แนบ ── -->
    <?php if (!empty($files)): ?>
    <div class="card border-0 shadow-sm mb-4">
        <div class="card-header bg-white py-3">
            <h5 class="mb-0 fw-bold"><i class="fas fa-paperclip me-2"></i>เอกสารแนบ</h5>
        </div>
        <div class="card-body">
            <?php foreach ($files as $f):
                $ext = strtolower(pathinfo($f['file_name'],PATHINFO_EXTENSION));
                $iconMap = ['pdf'=>'fa-file-pdf text-danger','doc'=>'fa-file-word text-primary','docx'=>'fa-file-word text-primary',
                            'xls'=>'fa-file-excel text-success','xlsx'=>'fa-file-excel text-success','ppt'=>'fa-file-powerpoint text-warning',
                            'pptx'=>'fa-file-powerpoint text-warning','zip'=>'fa-file-zipper text-secondary'];
                $icon = $iconMap[$ext] ?? 'fa-file text-muted';
                $size = $f['file_size'] > 1048576 ? round($f['file_size']/1048576,1).' MB' : round($f['file_size']/1024,0).' KB';
            ?>
            <div class="file-item">
                <div class="file-icon"><i class="fas <?=$icon?>"></i></div>
                <div class="flex-grow-1">
                    <div style="font-size:.88rem;font-weight:600"><?=htmlspecialchars($f['file_name'])?></div>
                    <div style="font-size:.75rem;color:#aaa"><?=$size?> · โดย <?=htmlspecialchars($f['username'])?> · <?=date('d/m/Y',strtotime($f['created_at']))?></div>
                </div>
                <a href="/project-tracker/<?=htmlspecialchars($f['file_path'])?>" class="btn btn-sm btn-outline-secondary" download>
                    <i class="fas fa-download"></i>
                </a>
            </div>
            <?php endforeach;?>
        </div>
    </div>
    <?php endif;?>

    <!-- ── Comments ── -->
    <div class="card border-0 shadow-sm mb-4">
        <div class="card-header bg-white py-3 d-flex justify-content-between align-items-center">
            <h5 class="mb-0 fw-bold"><i class="far fa-comments me-2"></i>ความคิดเห็น</h5>
            <span class="badge bg-secondary"><?=count($comments)?></span>
        </div>
        <div class="card-body">
            <?php if (isset($_SESSION['user_id'])): ?>
            <form action="add_comment.php" method="post" class="mb-4">
                <input type="hidden" name="csrf_token"  value="<?=generateCSRFToken()?>">
                <input type="hidden" name="project_id" value="<?=(int)$project_id?>">
                <div class="mb-2">
                    <textarea name="content" class="form-control" rows="3"
                              placeholder="แสดงความคิดเห็น..." required maxlength="2000"
                              style="border-color:#d4b896;resize:none"></textarea>
                    <small class="text-muted">ไม่เกิน 2,000 ตัวอักษร</small>
                </div>
                <button type="submit" class="btn btn-primary btn-sm">
                    <i class="fas fa-paper-plane me-1"></i>ส่ง
                </button>
            </form>
            <?php else: ?>
            <p class="text-muted"><a href="login.php">เข้าสู่ระบบ</a> เพื่อแสดงความคิดเห็น</p>
            <?php endif;?>

            <?php if (empty($comments)): ?>
                <p class="text-muted text-center py-3">ยังไม่มีความคิดเห็น</p>
            <?php else: foreach ($comments as $c): ?>
            <div class="d-flex gap-3 border-bottom pb-3 mb-3">
                <div class="flex-shrink-0">
                    <?php if (!empty($c['avatar'])): ?>
                        <img src="/project-tracker/<?=htmlspecialchars($c['avatar'])?>" class="rounded-circle" style="width:38px;height:38px;object-fit:cover">
                    <?php else: ?>
                        <div style="width:38px;height:38px;border-radius:50%;background:#e8d5c4;display:flex;align-items:center;justify-content:center;font-weight:700;color:#8B4513;font-size:.9rem">
                            <?=mb_substr($c['username'],0,1)?>
                        </div>
                    <?php endif;?>
                </div>
                <div class="flex-grow-1">
                    <div class="d-flex justify-content-between">
                        <span class="fw-semibold" style="font-size:.9rem"><?=htmlspecialchars($c['username'])?></span>
                        <small class="text-muted"><?=date('d/m/Y H:i',strtotime($c['created_at']))?></small>
                    </div>
                    <p class="mb-0 mt-1" style="font-size:.9rem"><?=nl2br(htmlspecialchars($c['content']))?></p>
                </div>
            </div>
            <?php endforeach; endif;?>
        </div>
    </div>

    <!-- ── Timeline ── -->
    <?php if (!empty($logs)): ?>
    <div class="card border-0 shadow-sm">
        <div class="card-header bg-white py-3">
            <h5 class="mb-0 fw-bold"><i class="fas fa-history me-2"></i>ประวัติการเปลี่ยนแปลง</h5>
        </div>
        <div class="card-body">
            <ul class="timeline">
                <?php foreach ($logs as $log):
                    $iconMap = ['status_changed'=>'fa-exchange-alt','progress_updated'=>'fa-chart-line','activity_added'=>'fa-tasks','edited'=>'fa-edit','comment_added'=>'fa-comment','file_uploaded'=>'fa-upload'];
                    $icon = $iconMap[$log['action']] ?? 'fa-info';
                ?>
                <li class="timeline-item">
                    <div class="timeline-dot"><i class="fas <?=$icon?>" style="font-size:.6rem"></i></div>
                    <div class="timeline-content">
                        <div class="tc-header"><?=logActionLabel($log['action'],$log['field_name'],$log['old_value'],$log['new_value'])?></div>
                        <div class="tc-meta">โดย <?=htmlspecialchars($log['username'])?> · <?=date('d/m/Y H:i',strtotime($log['created_at']))?></div>
                    </div>
                </li>
                <?php endforeach;?>
            </ul>
        </div>
    </div>
    <?php endif;?>

</div><!-- /col-lg-8 -->

<!-- ══════════ RIGHT: Sidebar ══════════ -->
<div class="col-lg-4">

    <!-- Info card -->
    <div class="info-card mb-4">
        <h6 class="fw-bold mb-3"><i class="fas fa-info-circle me-2 text-primary"></i>ข้อมูลโครงการ</h6>

        <?php if (!empty($project['province_name'])): ?>
        <div class="info-row">
            <span class="info-label"><i class="fas fa-map-marker-alt me-1"></i>จังหวัด</span>
            <span class="info-value"><?=htmlspecialchars($project['province_name'])?>
                <?php if (!empty($project['district_name'])): ?>, <?=htmlspecialchars($project['district_name'])?><?php endif;?>
            </span>
        </div>
        <?php endif;?>

        <?php if (!empty($project['strategy_name'])): ?>
        <div class="info-row">
            <span class="info-label"><i class="fas fa-chess-knight me-1"></i>กลยุทธ์</span>
            <span class="info-value"><?=htmlspecialchars($project['strategy_name'])?></span>
        </div>
        <?php endif;?>

        <?php if (!empty($project['sub_project_name'])): ?>
        <div class="info-row">
            <span class="info-label"><i class="fas fa-project-diagram me-1"></i>โครงการย่อย</span>
            <span class="info-value"><?=htmlspecialchars($project['sub_project_name'])?></span>
        </div>
        <?php endif;?>

        <?php if (!empty($project['responsible_person'])): ?>
        <div class="info-row">
            <span class="info-label"><i class="fas fa-user me-1"></i>ผู้รับผิดชอบ</span>
            <span class="info-value"><?=htmlspecialchars($project['responsible_person'])?></span>
        </div>
        <?php endif;?>

        <?php if (!empty($project['budget'])): ?>
        <div class="info-row">
            <span class="info-label"><i class="fas fa-coins me-1"></i>งบประมาณ</span>
            <span class="info-value"><?=number_format($project['budget'],0,'.',',')?> บาท</span>
        </div>
        <?php endif;?>

        <?php if (!empty($project['start_date'])): ?>
        <div class="info-row">
            <span class="info-label"><i class="fas fa-calendar-check me-1"></i>วันเริ่ม</span>
            <span class="info-value"><?=date('d/m/Y',strtotime($project['start_date']))?></span>
        </div>
        <?php endif;?>

        <?php if (!empty($project['end_date'])): ?>
        <div class="info-row">
            <span class="info-label"><i class="fas fa-calendar-times me-1"></i>วันสิ้นสุด</span>
            <span class="info-value"><?=date('d/m/Y',strtotime($project['end_date']))?>
                <?php
                $today = new DateTime(); $end = new DateTime($project['end_date']);
                if ($status !== 'เสร็จสิ้น' && $end < $today):
                ?><span class="badge bg-danger ms-1" style="font-size:.7rem">เกินกำหนด</span>
                <?php elseif ($status !== 'เสร็จสิ้น'): $diff = $today->diff($end); ?>
                <span class="badge bg-warning text-dark ms-1" style="font-size:.7rem">เหลือ <?=$diff->days?> วัน</span>
                <?php endif;?>
            </span>
        </div>
        <?php endif;?>

        <div class="info-row">
            <span class="info-label"><i class="far fa-clock me-1"></i>อัปเดต</span>
            <span class="info-value"><?=date('d/m/Y H:i',strtotime($project['updated_at']))?></span>
        </div>

        <!-- Tags -->
        <?php if (tableExists($pdo,'project_tags')): ?>
        <?php
        $tagStmt = $pdo->prepare("SELECT t.name,t.color FROM project_tags pt JOIN tags t ON pt.tag_id=t.id WHERE pt.project_id=?");
        $tagStmt->execute([$project_id]); $projTags = $tagStmt->fetchAll();
        if (!empty($projTags)):
        ?>
        <div class="info-row">
            <span class="info-label"><i class="fas fa-tags me-1"></i>แท็ก</span>
            <span class="info-value">
                <?php foreach ($projTags as $tag): ?>
                <span class="badge me-1" style="background:<?=htmlspecialchars($tag['color'])?>;font-size:.75rem">
                    <?=htmlspecialchars($tag['name'])?>
                </span>
                <?php endforeach;?>
            </span>
        </div>
        <?php endif; endif;?>
    </div>

    <!-- Admin actions -->
    <?php if (isAdmin()): ?>
    <div class="info-card mb-4">
        <h6 class="fw-bold mb-3"><i class="fas fa-cog me-2"></i>จัดการ</h6>
        <a href="admin/projects.php" class="btn btn-outline-primary w-100 mb-2">
            <i class="fas fa-edit me-1"></i>แก้ไขโครงการ
        </a>
        <a href="admin/export.php?format=pdf&status=<?=urlencode($status)?>" target="_blank"
           class="btn btn-outline-danger w-100">
            <i class="fas fa-file-pdf me-1"></i>Export PDF
        </a>
    </div>
    <?php endif;?>

</div><!-- /col-lg-4 -->
</div><!-- /row -->

<!-- ══════════ LIGHTBOX SCRIPT ══════════ -->
<script>
const IMAGES = <?=json_encode(array_values(array_map(fn($img)=>'/project-tracker/'.htmlspecialchars($img['image_path']),$images)))?>;
let lbCur = 0;

function openLightbox(i) {
    lbCur = i;
    document.getElementById('lbImg').src = IMAGES[i];
    document.getElementById('lbCounter').textContent = (i+1)+' / '+IMAGES.length;
    document.getElementById('lightbox').classList.add('active');
    document.body.style.overflow = 'hidden';
}
function closeLightbox() {
    document.getElementById('lightbox').classList.remove('active');
    document.body.style.overflow = '';
}
function lbMove(dir) {
    lbCur = (lbCur + dir + IMAGES.length) % IMAGES.length;
    document.getElementById('lbImg').src = IMAGES[lbCur];
    document.getElementById('lbCounter').textContent = (lbCur+1)+' / '+IMAGES.length;
}
document.getElementById('lightbox').addEventListener('click', function(e) {
    if (e.target === this) closeLightbox();
});
document.addEventListener('keydown', e => {
    if (!document.getElementById('lightbox').classList.contains('active')) return;
    if (e.key==='Escape') closeLightbox();
    if (e.key==='ArrowLeft') lbMove(-1);
    if (e.key==='ArrowRight') lbMove(1);
});
</script>

<?php include 'includes/footer.php'; ?>