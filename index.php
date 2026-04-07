<?php
require_once '../includes/config.php';
require_once '../includes/auth.php';

if (!isAdmin()) { header('Location: ../index.php'); exit; }

$projectCount = (int)$pdo->query("SELECT COUNT(*) FROM projects")->fetchColumn();
$userCount    = (int)$pdo->query("SELECT COUNT(*) FROM users")->fetchColumn();
$commentCount = (int)$pdo->query("SELECT COUNT(*) FROM comments")->fetchColumn();

// Progress stats
$progressStats = $pdo->query("
    SELECT
        SUM(progress=100) AS done,
        SUM(progress>0 AND progress<100) AS ongoing,
        SUM(progress=0) AS not_started
    FROM projects
")->fetch();

// Status chart
$statusStats  = $pdo->query("SELECT status, COUNT(*) AS count FROM projects GROUP BY status")->fetchAll();
$statusColors = ['วางแผน'=>'#ffc107','กำลังดำเนินการ'=>'#0d6efd','เสร็จสิ้น'=>'#198754','ระงับ'=>'#dc3545'];
$statusLabels = $statusData = $chartColors = [];
foreach ($statusStats as $row) {
    $statusLabels[] = $row['status'];
    $statusData[]   = (int)$row['count'];
    $chartColors[]  = $statusColors[$row['status']] ?? '#aaaaaa';
}

// Monthly trend
$monthLabels = $monthCounts = [];
for ($i=5;$i>=0;$i--) {
    $month = date('Y-m',strtotime("-$i months"));
    $start = $month.'-01'; $end = date('Y-m-t',strtotime($start));
    $stmt  = $pdo->prepare("SELECT COUNT(*) FROM projects WHERE created_at BETWEEN ? AND ?");
    $stmt->execute([$start,$end.' 23:59:59']);
    $monthLabels[] = date('M Y',strtotime($start));
    $monthCounts[] = (int)$stmt->fetchColumn();
}

// Top provinces
$topProvinces = $pdo->query("
    SELECT pr.name, COUNT(*) AS c
    FROM projects p JOIN provinces pr ON p.province_id=pr.id
    GROUP BY pr.id ORDER BY c DESC LIMIT 5
")->fetchAll();
?>
<?php include '../includes/header.php'; ?>

<div class="row mb-4 align-items-center">
    <div class="col"><h2 class="fw-bold mb-0"><i class="fas fa-chart-pie me-2"></i>แดชบอร์ด</h2></div>
</div>

<!-- ── Stats cards ── -->
<div class="row g-3 mb-4">
    <?php
    $stats = [
        ['label'=>'โครงการทั้งหมด','value'=>$projectCount,'icon'=>'fa-project-diagram','color'=>'primary'],
        ['label'=>'ผู้ใช้','value'=>$userCount,'icon'=>'fa-users','color'=>'success'],
        ['label'=>'ความคิดเห็น','value'=>$commentCount,'icon'=>'fa-comments','color'=>'info'],
        ['label'=>'เสร็จสมบูรณ์','value'=>(int)($progressStats['done']??0),'icon'=>'fa-check-circle','color'=>'warning'],
    ];
    foreach ($stats as $s): ?>
    <div class="col-6 col-xl-3">
        <div class="card border-0 shadow-sm h-100">
            <div class="card-body d-flex align-items-center gap-3 py-3">
                <div class="rounded-circle bg-<?=$s['color']?> bg-opacity-10 d-flex align-items-center justify-content-center"
                     style="width:48px;height:48px;flex-shrink:0">
                    <i class="fas <?=$s['icon']?> text-<?=$s['color']?>"></i>
                </div>
                <div>
                    <div class="text-muted small fw-semibold text-uppercase" style="font-size:.72rem"><?=$s['label']?></div>
                    <div class="h4 fw-bold mb-0"><?=$s['value']?></div>
                </div>
            </div>
        </div>
    </div>
    <?php endforeach;?>
</div>

<!-- ── Charts ── -->
<div class="row g-4 mb-4">
    <div class="col-xl-5">
        <div class="card border-0 shadow-sm h-100">
            <div class="card-header bg-white py-3 d-flex justify-content-between align-items-center">
                <h6 class="mb-0 fw-bold">สถานะโครงการ</h6>
                <span class="badge bg-primary"><?=$projectCount?></span>
            </div>
            <div class="card-body"><canvas id="statusChart" style="max-height:260px"></canvas></div>
        </div>
    </div>
    <div class="col-xl-7">
        <div class="card border-0 shadow-sm h-100">
            <div class="card-header bg-white py-3">
                <h6 class="mb-0 fw-bold">โครงการที่สร้าง (ย้อนหลัง 6 เดือน)</h6>
            </div>
            <div class="card-body"><canvas id="trendChart" style="max-height:260px"></canvas></div>
        </div>
    </div>
</div>

<div class="row g-4 mb-4">
    <!-- Top provinces -->
    <div class="col-xl-5">
        <div class="card border-0 shadow-sm h-100">
            <div class="card-header bg-white py-3">
                <h6 class="mb-0 fw-bold"><i class="fas fa-map-marker-alt me-2"></i>จังหวัดที่มีโครงการมากสุด</h6>
            </div>
            <div class="card-body">
                <?php if (empty($topProvinces)): ?>
                    <p class="text-muted text-center py-3">ยังไม่มีข้อมูล</p>
                <?php else: foreach ($topProvinces as $pv): ?>
                <div class="d-flex align-items-center gap-2 mb-2">
                    <span style="font-size:.9rem;min-width:120px"><?=htmlspecialchars($pv['name'])?></span>
                    <div class="progress flex-grow-1" style="height:8px">
                        <div class="progress-bar" style="width:<?=min(100,round($pv['c']/$projectCount*100))?>%;background:#8B4513"></div>
                    </div>
                    <span style="font-size:.82rem;color:#888;min-width:24px;text-align:right"><?=$pv['c']?></span>
                </div>
                <?php endforeach; endif;?>
            </div>
        </div>
    </div>

    <!-- Quick actions -->
    <div class="col-xl-7">
        <div class="card border-0 shadow-sm h-100">
            <div class="card-header bg-white py-3">
                <h6 class="mb-0 fw-bold"><i class="fas fa-bolt me-2"></i>การจัดการด่วน</h6>
            </div>
            <div class="card-body">
                <div class="row g-2">
                    <div class="col-6 col-md-4">
                        <a href="projects.php" class="btn btn-primary w-100 h-100 d-flex flex-column align-items-center justify-content-center gap-1 py-3">
                            <i class="fas fa-list fa-lg"></i><span style="font-size:.8rem">จัดการโครงการ</span>
                        </a>
                    </div>
                    <div class="col-6 col-md-4">
                        <a href="users.php" class="btn btn-success w-100 h-100 d-flex flex-column align-items-center justify-content-center gap-1 py-3">
                            <i class="fas fa-users fa-lg"></i><span style="font-size:.8rem">จัดการผู้ใช้</span>
                        </a>
                    </div>
                    <div class="col-6 col-md-4">
                        <a href="master_data.php" class="btn btn-warning w-100 h-100 d-flex flex-column align-items-center justify-content-center gap-1 py-3" style="color:#000">
                            <i class="fas fa-database fa-lg"></i><span style="font-size:.8rem">ข้อมูลหลัก</span>
                        </a>
                    </div>
                    <div class="col-6 col-md-4">
                        <a href="export.php?format=pdf" target="_blank" class="btn btn-danger w-100 h-100 d-flex flex-column align-items-center justify-content-center gap-1 py-3">
                            <i class="fas fa-file-pdf fa-lg"></i><span style="font-size:.8rem">Export PDF</span>
                        </a>
                    </div>
                    <div class="col-6 col-md-4">
                        <a href="export.php?format=excel" class="btn btn-outline-success w-100 h-100 d-flex flex-column align-items-center justify-content-center gap-1 py-3">
                            <i class="fas fa-file-excel fa-lg"></i><span style="font-size:.8rem">Export Excel</span>
                        </a>
                    </div>
                    <div class="col-6 col-md-4">
                        <a href="../index.php" class="btn btn-outline-secondary w-100 h-100 d-flex flex-column align-items-center justify-content-center gap-1 py-3">
                            <i class="fas fa-home fa-lg"></i><span style="font-size:.8rem">หน้าหลัก</span>
                        </a>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
<script>
new Chart(document.getElementById('statusChart'),{
    type:'doughnut',
    data:{labels:<?=json_encode($statusLabels)?>,datasets:[{data:<?=json_encode($statusData)?>,backgroundColor:<?=json_encode($chartColors)?>,borderWidth:2,borderRadius:4}]},
    options:{responsive:true,maintainAspectRatio:false,plugins:{legend:{position:'bottom',labels:{font:{size:12}}}}}
});
new Chart(document.getElementById('trendChart'),{
    type:'bar',
    data:{labels:<?=json_encode($monthLabels)?>,datasets:[{label:'จำนวนโครงการ',data:<?=json_encode($monthCounts)?>,backgroundColor:'rgba(139,69,19,0.7)',borderRadius:6}]},
    options:{responsive:true,maintainAspectRatio:false,scales:{y:{beginAtZero:true,ticks:{stepSize:1}}},plugins:{legend:{display:false}}}
});
</script>
<?php include '../includes/footer.php'; ?>