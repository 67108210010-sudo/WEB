<?php
require_once '../includes/config.php';
require_once '../includes/auth.php';

if (!isAdmin()) { header('Location: ../index.php'); exit; }

$format = $_GET['format'] ?? 'pdf'; // pdf | excel
$status = $_GET['status'] ?? '';
$province = (int)($_GET['province'] ?? 0);

// ── ดึงข้อมูล ──
$where  = ['1'];
$params = [];
if (!empty($status))   { $where[] = 'p.status = ?';      $params[] = $status; }
if ($province > 0)     { $where[] = 'p.province_id = ?'; $params[] = $province; }
$whereStr = implode(' AND ', $where);

$stmt = $pdo->prepare("
    SELECT p.*,
           pr.name AS province_name,
           d.name  AS district_name,
           s.name  AS strategy_name,
           sp.name AS sub_project_name,
           GROUP_CONCAT(DISTINCT a.name ORDER BY a.name SEPARATOR ', ') AS activity_names
    FROM projects p
    LEFT JOIN provinces    pr ON p.province_id    = pr.id
    LEFT JOIN districts     d ON p.district_id     = d.id
    LEFT JOIN strategies    s ON p.strategy_id     = s.id
    LEFT JOIN sub_projects sp ON p.sub_project_id  = sp.id
    LEFT JOIN project_activities pa ON pa.project_id = p.id
    LEFT JOIN activities         a  ON pa.activity_id= a.id
    WHERE $whereStr
    GROUP BY p.id
    ORDER BY p.created_at DESC
");
$stmt->execute($params);
$projects = $stmt->fetchAll();

// ════════════════════════════════════════
//  Excel (CSV) export
// ════════════════════════════════════════
if ($format === 'excel') {
    $filename = 'projects_' . date('Ymd_His') . '.csv';
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . $filename . '"');
    header('Cache-Control: no-cache');

    $out = fopen('php://output', 'w');
    // BOM สำหรับ Excel ภาษาไทย
    fputs($out, "\xEF\xBB\xBF");

    // Header row
    fputcsv($out, [
        'ลำดับ','ชื่อโครงการ','คำอธิบาย','สถานะ','ความคืบหน้า (%)',
        'จังหวัด','อำเภอ','กลยุทธ์','โครงการย่อย','กิจกรรม',
        'ผู้รับผิดชอบ','งบประมาณ (บาท)','วันเริ่ม','วันสิ้นสุด','วันที่สร้าง'
    ]);

    foreach ($projects as $i => $p) {
        fputcsv($out, [
            $i + 1,
            $p['name'],
            $p['description'] ?? '',
            $p['status'],
            $p['progress'],
            $p['province_name']    ?? '',
            $p['district_name']    ?? '',
            $p['strategy_name']    ?? '',
            $p['sub_project_name'] ?? '',
            $p['activity_names']   ?? '',
            $p['responsible_person'] ?? '',
            $p['budget'] ?? '',
            $p['start_date'] ?? '',
            $p['end_date']   ?? '',
            date('d/m/Y', strtotime($p['created_at'])),
        ]);
    }
    fclose($out);
    exit;
}

// ════════════════════════════════════════
//  PDF export (HTML → print)
// ════════════════════════════════════════
$genDate = date('d/m/Y H:i');
$statusLabel = $status ?: 'ทั้งหมด';
?>
<!DOCTYPE html>
<html lang="th">
<head>
<meta charset="UTF-8">
<title>รายงานโครงการ</title>
<style>
  @page { size: A4 landscape; margin: 15mm; }
  @media print { body { -webkit-print-color-adjust: exact; print-color-adjust: exact; } .no-print { display: none; } }
  * { box-sizing: border-box; }
  body { font-family: 'Prompt', 'Sarabun', sans-serif; font-size: 10pt; color: #1a1a1a; margin: 0; }
  h1 { font-size: 16pt; color: #8B4513; margin-bottom: 4px; }
  .meta { font-size: 9pt; color: #888; margin-bottom: 16px; }
  table { width: 100%; border-collapse: collapse; font-size: 9pt; }
  thead th { background: #8B4513; color: #fff; padding: 7px 8px; text-align: left; font-weight: 600; }
  tbody tr:nth-child(even) { background: #fdf6f0; }
  tbody td { padding: 6px 8px; border-bottom: 1px solid #f0e4d8; vertical-align: top; }
  .badge { display: inline-block; padding: 2px 8px; border-radius: 99px; font-size: 8pt; font-weight: 600; }
  .badge-primary { background: #0d6efd; color: #fff; }
  .badge-success { background: #198754; color: #fff; }
  .badge-danger  { background: #dc3545; color: #fff; }
  .badge-secondary { background: #6c757d; color: #fff; }
  .prog-bar { height: 6px; background: #f0e4d8; border-radius: 99px; overflow: hidden; margin-top: 3px; }
  .prog-fill { height: 100%; background: #8B4513; border-radius: 99px; }
  .print-btn { margin-bottom: 16px; }
  button { padding: 8px 20px; background: #8B4513; color: #fff; border: none; border-radius: 8px; cursor: pointer; font-size: 10pt; }
  button:hover { background: #6b3410; }
</style>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link href="https://fonts.googleapis.com/css2?family=Sarabun:wght@400;600&display=swap" rel="stylesheet">
</head>
<body>

<div class="no-print print-btn">
    <button onclick="window.print()">🖨 พิมพ์ / บันทึก PDF</button>
    <a href="export.php?format=excel&status=<?=urlencode($status)?>&province=<?=$province?>"
       style="margin-left:10px; padding:8px 20px; background:#198754; color:#fff; border-radius:8px; text-decoration:none; font-size:10pt;">
        ⬇ ดาวน์โหลด Excel
    </a>
    <a href="projects.php" style="margin-left:10px; color:#8B4513; font-size:10pt;">← กลับ</a>
</div>

<h1>รายงานสรุปโครงการ</h1>
<div class="meta">
    สร้างเมื่อ: <?=$genDate?> &nbsp;|&nbsp;
    สถานะ: <?=htmlspecialchars($statusLabel)?> &nbsp;|&nbsp;
    จำนวน: <?=count($projects)?> โครงการ
</div>

<table>
<thead>
    <tr>
        <th style="width:3%">#</th>
        <th style="width:18%">ชื่อโครงการ</th>
        <th style="width:10%">จังหวัด/อำเภอ</th>
        <th style="width:10%">กลยุทธ์</th>
        <th style="width:12%">โครงการย่อย</th>
        <th style="width:14%">กิจกรรม</th>
        <th style="width:8%">สถานะ</th>
        <th style="width:9%">คืบหน้า</th>
        <th style="width:10%">ผู้รับผิดชอบ</th>
        <th style="width:6%">วันที่สร้าง</th>
    </tr>
</thead>
<tbody>
<?php foreach ($projects as $i => $p):
    $badgeClass = 'secondary';
    if ($p['status']==='กำลังดำเนินการ') $badgeClass='primary';
    elseif ($p['status']==='เสร็จสิ้น') $badgeClass='success';
    elseif ($p['status']==='ระงับ') $badgeClass='danger';
?>
<tr>
    <td><?=$i+1?></td>
    <td><strong><?=htmlspecialchars($p['name'])?></strong>
        <?php if (!empty($p['description'])): ?>
            <br><span style="color:#888;font-size:8pt"><?=htmlspecialchars(mb_substr($p['description'],0,60))?><?=mb_strlen($p['description'])>60?'...':''?></span>
        <?php endif;?>
    </td>
    <td><?=htmlspecialchars($p['province_name']??'-')?>
        <?php if (!empty($p['district_name'])): ?><br><span style="color:#888"><?=htmlspecialchars($p['district_name'])?></span><?php endif;?></td>
    <td><?=htmlspecialchars($p['strategy_name']??'-')?></td>
    <td><?=htmlspecialchars($p['sub_project_name']??'-')?></td>
    <td style="font-size:8pt"><?=htmlspecialchars($p['activity_names']??'-')?></td>
    <td><span class="badge badge-<?=$badgeClass?>"><?=htmlspecialchars($p['status'])?></span></td>
    <td>
        <?=(int)$p['progress']?>%
        <div class="prog-bar"><div class="prog-fill" style="width:<?=(int)$p['progress']?>%"></div></div>
    </td>
    <td><?=htmlspecialchars($p['responsible_person']??'-')?></td>
    <td style="font-size:8pt"><?=date('d/m/Y',strtotime($p['created_at']))?></td>
</tr>
<?php endforeach; ?>
</tbody>
</table>

</body>
</html>