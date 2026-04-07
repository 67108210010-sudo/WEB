<?php
require_once 'includes/config.php';

// ── ดึง lookup สำหรับ filter ──
$provinces  = $pdo->query("SELECT id,name FROM provinces ORDER BY name")->fetchAll();
$strategies = $pdo->query("SELECT id,name FROM strategies ORDER BY name")->fetchAll();
$activities = $pdo->query("SELECT id,name FROM activities ORDER BY name")->fetchAll();

// ── รับค่า filter ──
$f_search      = trim($_GET['search'] ?? '');
$f_status      = $_GET['status']      ?? '';
$f_province    = (int)($_GET['province'] ?? 0);
$f_strategy    = (int)($_GET['strategy'] ?? 0);
$f_activity    = (int)($_GET['activity'] ?? 0);
$f_prog_min    = isset($_GET['prog_min']) && $_GET['prog_min'] !== '' ? (int)$_GET['prog_min'] : 0;
$f_prog_max    = isset($_GET['prog_max']) && $_GET['prog_max'] !== '' ? (int)$_GET['prog_max'] : 100;
$f_date_from   = trim($_GET['date_from'] ?? '');
$f_date_to     = trim($_GET['date_to']   ?? '');
$f_sort        = in_array($_GET['sort'] ?? '', ['newest','oldest','progress_asc','progress_desc','name_asc']) ? ($_GET['sort'] ?? 'newest') : 'newest';

// ── Pagination ──
$per_page     = 12;
$current_page = max(1,(int)($_GET['page'] ?? 1));

// ── Build query ──
$where  = ["1"];
$params = [];

if (!empty($f_search)) {
    $where[]  = "(p.name LIKE ? OR p.description LIKE ? OR p.responsible_person LIKE ?)";
    $params[] = "%$f_search%";
    $params[] = "%$f_search%";
    $params[] = "%$f_search%";
}
if (!empty($f_status))   { $where[] = "p.status = ?";      $params[] = $f_status; }
if ($f_province > 0)     { $where[] = "p.province_id = ?"; $params[] = $f_province; }
if ($f_strategy > 0)     { $where[] = "p.strategy_id = ?"; $params[] = $f_strategy; }
if ($f_prog_min > 0)     { $where[] = "p.progress >= ?";   $params[] = $f_prog_min; }
if ($f_prog_max < 100)   { $where[] = "p.progress <= ?";   $params[] = $f_prog_max; }
if (!empty($f_date_from)) { $where[] = "DATE(p.created_at) >= ?"; $params[] = $f_date_from; }
if (!empty($f_date_to))   { $where[] = "DATE(p.created_at) <= ?"; $params[] = $f_date_to; }
if ($f_activity > 0) {
    $where[]  = "EXISTS (SELECT 1 FROM project_activities pa WHERE pa.project_id=p.id AND pa.activity_id=?)";
    $params[] = $f_activity;
}

$whereStr = implode(' AND ', $where);

// sort
$orderMap = [
    'newest'        => 'p.created_at DESC',
    'oldest'        => 'p.created_at ASC',
    'progress_desc' => 'p.progress DESC',
    'progress_asc'  => 'p.progress ASC',
    'name_asc'      => 'p.name ASC',
];
$orderBy = $orderMap[$f_sort];

// count
$countStmt = $pdo->prepare("SELECT COUNT(DISTINCT p.id) FROM projects p WHERE $whereStr");
$countStmt->execute($params);
$total = (int)$countStmt->fetchColumn();
$total_pages = max(1,(int)ceil($total/$per_page));
$current_page = min($current_page,$total_pages);
$offset = ($current_page-1)*$per_page;

// main query
$sql = "SELECT p.*,
               pr.name  AS province_name,
               d.name   AS district_name,
               s.name   AS strategy_name,
               sp.name  AS sub_project_name,
               (SELECT COUNT(*) FROM comments WHERE project_id=p.id) AS comment_count,
               (SELECT COUNT(*) FROM project_likes  WHERE project_id=p.id) AS like_count,
               (SELECT image_path FROM project_images WHERE project_id=p.id ORDER BY sort_order,id LIMIT 1) AS first_image,
               GROUP_CONCAT(DISTINCT a.name ORDER BY a.name SEPARATOR ', ') AS activity_names
        FROM projects p
        LEFT JOIN provinces    pr ON p.province_id   = pr.id
        LEFT JOIN districts     d ON p.district_id   = d.id
        LEFT JOIN strategies    s ON p.strategy_id   = s.id
        LEFT JOIN sub_projects sp ON p.sub_project_id= sp.id
        LEFT JOIN project_activities pa2 ON pa2.project_id = p.id
        LEFT JOIN activities         a   ON pa2.activity_id= a.id
        WHERE $whereStr
        GROUP BY p.id
        ORDER BY $orderBy";

$stmt = $pdo->prepare($sql." LIMIT ? OFFSET ?");
// bind string params
foreach ($params as $i => $v) {
    $stmt->bindValue($i+1, $v, PDO::PARAM_STR);
}
$stmt->bindValue(count($params)+1, $per_page, PDO::PARAM_INT);
$stmt->bindValue(count($params)+2, $offset,   PDO::PARAM_INT);
$stmt->execute();
$projects = $stmt->fetchAll();

// tag counts
$projectImages = [];
foreach ($projects as $p) {
    $img = $p['first_image'] ?? $p['image_path'] ?? null;
    $projectImages[$p['id']] = $img;
}

// ── Build query string สำหรับ pagination ──
$qArr = array_filter([
    'search'    => $f_search,
    'status'    => $f_status,
    'province'  => $f_province ?: '',
    'strategy'  => $f_strategy ?: '',
    'activity'  => $f_activity ?: '',
    'prog_min'  => $f_prog_min > 0   ? $f_prog_min : '',
    'prog_max'  => $f_prog_max < 100 ? $f_prog_max : '',
    'date_from' => $f_date_from,
    'date_to'   => $f_date_to,
    'sort'      => $f_sort !== 'newest' ? $f_sort : '',
]);
$qs = $qArr ? '&'.http_build_query($qArr) : '';
?>
<?php include 'includes/header.php'; ?>

<style>
.search-sidebar{background:#fff;border:1.5px solid #e8d5c4;border-radius:12px;padding:20px}
.filter-section{margin-bottom:16px}
.filter-section label{font-size:.8rem;font-weight:600;color:#3d2b1f;margin-bottom:5px;display:block}
.filter-section .form-control,.filter-section .form-select{font-size:.85rem;border-color:#d4b896}
.filter-section .form-control:focus,.filter-section .form-select:focus{border-color:#8B4513;box-shadow:0 0 0 3px rgba(139,69,19,.1)}
.active-filter-bar{display:flex;flex-wrap:wrap;gap:6px;margin-bottom:14px}
.af-pill{display:flex;align-items:center;gap:5px;background:#fdf6f0;border:1px solid #d4b896;border-radius:99px;padding:3px 10px;font-size:.75rem;color:#6b3410}
.af-pill a{color:#c0392b;text-decoration:none;font-weight:700;line-height:1}
.result-count{font-size:.85rem;color:#6c757d}
.sort-bar{display:flex;align-items:center;gap:10px}
.sort-bar select{font-size:.82rem;border-color:#d4b896;border-radius:8px;padding:5px 10px}
</style>

<div class="row g-4">
<!-- ── Sidebar filter ── -->
<div class="col-lg-3">
    <div class="search-sidebar">
        <form method="get" action="search.php" id="filterForm">
            <div class="d-flex justify-content-between align-items-center mb-3">
                <h6 class="fw-bold mb-0"><i class="fas fa-filter me-2"></i>กรองผล</h6>
                <a href="search.php" class="text-muted small">รีเซ็ต</a>
            </div>

            <div class="filter-section">
                <label>ค้นหาชื่อ / คำอธิบาย</label>
                <div class="input-group">
                    <span class="input-group-text bg-white border-end-0" style="border-color:#d4b896"><i class="fas fa-search text-muted" style="font-size:.8rem"></i></span>
                    <input type="text" name="search" class="form-control border-start-0" value="<?=htmlspecialchars($f_search)?>" placeholder="พิมพ์คำค้น..." maxlength="100" style="border-color:#d4b896">
                </div>
            </div>

            <div class="filter-section">
                <label>สถานะ</label>
                <select name="status" class="form-select form-select-sm">
                    <option value="">ทุกสถานะ</option>
                    <?php foreach (['วางแผน','กำลังดำเนินการ','เสร็จสิ้น','ระงับ'] as $st): ?>
                        <option value="<?=$st?>" <?=$f_status===$st?'selected':''?>><?=$st?></option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="filter-section">
                <label>จังหวัด</label>
                <select name="province" class="form-select form-select-sm">
                    <option value="">ทุกจังหวัด</option>
                    <?php foreach ($provinces as $pv): ?>
                        <option value="<?=$pv['id']?>" <?=$f_province==$pv['id']?'selected':''?>><?=htmlspecialchars($pv['name'])?></option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="filter-section">
                <label>กลยุทธ์</label>
                <select name="strategy" class="form-select form-select-sm">
                    <option value="">ทุกกลยุทธ์</option>
                    <?php foreach ($strategies as $s): ?>
                        <option value="<?=$s['id']?>" <?=$f_strategy==$s['id']?'selected':''?>><?=htmlspecialchars($s['name'])?></option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="filter-section">
                <label>กิจกรรม</label>
                <select name="activity" class="form-select form-select-sm">
                    <option value="">ทุกกิจกรรม</option>
                    <?php foreach ($activities as $a): ?>
                        <option value="<?=$a['id']?>" <?=$f_activity==$a['id']?'selected':''?>><?=htmlspecialchars($a['name'])?></option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="filter-section">
                <label>ความคืบหน้า (%)</label>
                <div class="row g-1">
                    <div class="col-6"><input type="number" name="prog_min" class="form-control form-control-sm text-center" value="<?=$f_prog_min?>" min="0" max="100" placeholder="0"></div>
                    <div class="col-6"><input type="number" name="prog_max" class="form-control form-control-sm text-center" value="<?=$f_prog_max?>" min="0" max="100" placeholder="100"></div>
                </div>
                <div class="d-flex justify-content-between mt-1">
                    <small class="text-muted">ขั้นต่ำ</small>
                    <small class="text-muted">สูงสุด</small>
                </div>
            </div>

            <div class="filter-section">
                <label>วันที่สร้าง</label>
                <input type="date" name="date_from" class="form-control form-control-sm mb-1" value="<?=htmlspecialchars($f_date_from)?>">
                <input type="date" name="date_to"   class="form-control form-control-sm" value="<?=htmlspecialchars($f_date_to)?>">
            </div>

            <button type="submit" class="btn btn-primary w-100 btn-sm">
                <i class="fas fa-search me-1"></i>ค้นหา
            </button>
        </form>
    </div>
</div>

<!-- ── Results ── -->
<div class="col-lg-9">
    <!-- Active filters -->
    <?php if (!empty($qArr)): ?>
    <div class="active-filter-bar">
        <?php if ($f_search):  ?><span class="af-pill">ค้นหา: <?=htmlspecialchars($f_search)?> <a href="?<?=http_build_query(array_merge($qArr,['search'=>'']))?>">×</a></span><?php endif;?>
        <?php if ($f_status):  ?><span class="af-pill">สถานะ: <?=htmlspecialchars($f_status)?> <a href="?<?=http_build_query(array_merge($qArr,['status'=>'']))?>">×</a></span><?php endif;?>
        <?php if ($f_province): $pvName = array_column($provinces,'name','id')[$f_province]??'';
            ?><span class="af-pill">จังหวัด: <?=htmlspecialchars($pvName)?> <a href="?<?=http_build_query(array_merge($qArr,['province'=>'']))?>">×</a></span><?php endif;?>
    </div>
    <?php endif;?>

    <!-- Sort bar -->
    <div class="d-flex justify-content-between align-items-center mb-3">
        <span class="result-count">พบ <strong><?=$total?></strong> โครงการ</span>
        <div class="sort-bar">
            <label class="small text-muted mb-0">เรียงตาม:</label>
            <select name="sort" form="filterForm" onchange="document.getElementById('filterForm').submit()" class="form-select form-select-sm" style="width:auto">
                <option value="newest"        <?=$f_sort==='newest'?'selected':''?>>ใหม่ล่าสุด</option>
                <option value="oldest"        <?=$f_sort==='oldest'?'selected':''?>>เก่าสุด</option>
                <option value="progress_desc" <?=$f_sort==='progress_desc'?'selected':''?>>คืบหน้ามากสุด</option>
                <option value="progress_asc"  <?=$f_sort==='progress_asc'?'selected':''?>>คืบหน้าน้อยสุด</option>
                <option value="name_asc"      <?=$f_sort==='name_asc'?'selected':''?>>ชื่อ A-Z</option>
            </select>
        </div>
    </div>

    <?php if (empty($projects)): ?>
        <div class="alert alert-info text-center py-5">
            <i class="fas fa-search fa-3x mb-3 d-block"></i>
            <h5>ไม่พบโครงการที่ตรงกับเงื่อนไข</h5>
            <a href="search.php" class="btn btn-outline-primary btn-sm mt-2">ล้างตัวกรอง</a>
        </div>
    <?php else: ?>
    <div class="row g-3">
        <?php foreach ($projects as $proj):
            $badge = 'secondary';
            if ($proj['status']==='กำลังดำเนินการ') $badge='primary';
            elseif ($proj['status']==='เสร็จสิ้น') $badge='success';
            elseif ($proj['status']==='ระงับ') $badge='danger';
            $img = $projectImages[$proj['id']] ?? null;
            $imgUrl = $img ? '/project-tracker/'.htmlspecialchars($img) : null;
        ?>
        <div class="col-md-6 col-xl-4">
            <div class="card h-100 border-0 shadow-sm hover-card">
                <?php if ($imgUrl): ?>
                    <img src="<?=$imgUrl?>" class="card-img-top" style="height:180px;object-fit:cover" loading="lazy">
                <?php else: ?>
                    <div class="bg-light d-flex align-items-center justify-content-center" style="height:180px">
                        <i class="fas fa-image fa-3x text-secondary"></i>
                    </div>
                <?php endif; ?>
                <div class="card-body">
                    <div class="d-flex justify-content-between align-items-start mb-1">
                        <h6 class="fw-bold mb-0"><?=htmlspecialchars($proj['name'])?></h6>
                        <span class="badge bg-<?=$badge?> ms-2 flex-shrink-0"><?=htmlspecialchars($proj['status'])?></span>
                    </div>
                    <?php if (!empty($proj['province_name'])): ?>
                        <small class="text-muted d-block mb-1">
                            <i class="fas fa-map-marker-alt me-1"></i><?=htmlspecialchars($proj['province_name'])?>
                            <?php if (!empty($proj['district_name'])): ?>, <?=htmlspecialchars($proj['district_name'])?><?php endif;?>
                        </small>
                    <?php endif;?>
                    <?php if (!empty($proj['activity_names'])): ?>
                        <small class="text-muted d-block mb-2">
                            <i class="fas fa-tasks me-1"></i><?=htmlspecialchars(mb_substr($proj['activity_names'],0,50))?>
                        </small>
                    <?php endif;?>
                    <div class="progress mb-1" style="height:6px">
                        <div class="progress-bar bg-<?=$badge?>" style="width:<?=(int)$proj['progress']?>%"></div>
                    </div>
                    <div class="d-flex justify-content-between align-items-center mt-2">
                        <small class="text-muted">
                            <i class="far fa-comments me-1"></i><?=(int)$proj['comment_count']?>
                            <i class="fas fa-heart ms-2 me-1" style="color:#dc3545;font-size:.75rem"></i><?=(int)($proj['like_count']??0)?>
                        </small>
                        <a href="project.php?id=<?=(int)$proj['id']?>" class="btn btn-outline-primary btn-sm">ดูรายละเอียด</a>
                    </div>
                </div>
            </div>
        </div>
        <?php endforeach; ?>
    </div>

    <!-- Pagination -->
    <?php if ($total_pages > 1): ?>
    <nav class="mt-4">
        <ul class="pagination justify-content-center flex-wrap">
            <li class="page-item <?=$current_page<=1?'disabled':''?>">
                <a class="page-link" href="?page=<?=$current_page-1?><?=$qs?>">«</a></li>
            <?php for ($p=max(1,$current_page-2);$p<=min($total_pages,$current_page+2);$p++): ?>
                <li class="page-item <?=$p==$current_page?'active':''?>">
                    <a class="page-link" href="?page=<?=$p?><?=$qs?>"><?=$p?></a></li>
            <?php endfor;?>
            <li class="page-item <?=$current_page>=$total_pages?'disabled':''?>">
                <a class="page-link" href="?page=<?=$current_page+1?><?=$qs?>">»</a></li>
        </ul>
    </nav>
    <?php endif;?>
    <?php endif;?>
</div>
</div>

<?php include 'includes/footer.php'; ?>