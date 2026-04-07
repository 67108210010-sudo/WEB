<?php
/**
 * includes/project_log.php
 * ─────────────────────────────────────────────
 * Helper บันทึก project_logs อัตโนมัติ
 * require_once ไฟล์นี้ใน admin/projects.php
 * ─────────────────────────────────────────────
 */

/**
 * บันทึก 1 event เข้า project_logs
 */
function logProjectChange(
    PDO     $pdo,
    int     $projectId,
    int     $userId,
    string  $action,
    ?string $fieldName = null,
    ?string $oldValue  = null,
    ?string $newValue  = null
): void {
    if (!tableExists($pdo, 'project_logs')) return;
    try {
        $pdo->prepare("
            INSERT INTO project_logs (project_id, user_id, action, field_name, old_value, new_value)
            VALUES (?, ?, ?, ?, ?, ?)
        ")->execute([$projectId, $userId, $action, $fieldName, $oldValue, $newValue]);
    } catch (Exception $e) {
        error_log('project_log error: ' . $e->getMessage());
    }
}

/**
 * เปรียบเทียบ old vs new แล้ว log ทุก field ที่เปลี่ยน
 *
 * @param array $old  ข้อมูลเดิมจาก DB (ก่อน UPDATE)
 * @param array $new  ข้อมูลใหม่จาก POST
 */
function logProjectEdit(PDO $pdo, int $projectId, int $userId, array $old, array $new): void {
    $watchFields = [
        'name'                => 'ชื่อโครงการ',
        'description'         => 'คำอธิบาย',
        'status'              => 'สถานะ',
        'progress'            => 'ความคืบหน้า',
        'province_id'         => 'จังหวัด',
        'district_id'         => 'อำเภอ',
        'strategy_id'         => 'กลยุทธ์',
        'sub_project_id'      => 'โครงการย่อย',
        'responsible_person'  => 'ผู้รับผิดชอบ',
        'budget'              => 'งบประมาณ',
        'start_date'          => 'วันเริ่ม',
        'end_date'            => 'วันสิ้นสุด',
    ];

    foreach ($watchFields as $field => $label) {
        $oldVal = (string)($old[$field] ?? '');
        $newVal = (string)($new[$field] ?? '');

        // ตัดทศนิยมที่ไม่จำเป็นสำหรับ budget
        if ($field === 'budget') {
            $oldVal = $oldVal !== '' ? number_format((float)$oldVal, 2) : '';
            $newVal = $newVal !== '' ? number_format((float)$newVal, 2) : '';
        }

        if ($oldVal === $newVal) continue;

        if ($field === 'status') {
            logProjectChange($pdo, $projectId, $userId, 'status_changed', $label, $oldVal, $newVal);
        } elseif ($field === 'progress') {
            logProjectChange($pdo, $projectId, $userId, 'progress_updated', $label, $oldVal, $newVal);
        } else {
            $logOld = mb_strlen($oldVal) > 80 ? mb_substr($oldVal, 0, 80) . '...' : $oldVal;
            $logNew = mb_strlen($newVal) > 80 ? mb_substr($newVal, 0, 80) . '...' : $newVal;
            logProjectChange($pdo, $projectId, $userId, 'edited', $label, $logOld ?: null, $logNew ?: null);
        }
    }
}