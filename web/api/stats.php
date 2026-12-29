<?php
require_once __DIR__ . '/../config.php';
$pdo = get_pdo();

$period = $_GET['period'] ?? 'month'; // day | month | year | all
$date = $_GET['date'] ?? date('Y-m-d');
$month = $_GET['month'] ?? date('Y-m');
$year = $_GET['year'] ?? date('Y');
$classId = isset($_GET['class_id']) && $_GET['class_id'] !== '' ? (int)$_GET['class_id'] : null;
$studentId = trim($_GET['student_id'] ?? '');

$where = [];
$params = [];

if ($period === 'day') {
    $where[] = "DATE(se.start_time) = ?";
    $params[] = $date;
} elseif ($period === 'month') {
    $where[] = "DATE_FORMAT(se.start_time, '%Y-%m') = ?";
    $params[] = $month;
} elseif ($period === 'year') {
    $where[] = "YEAR(se.start_time) = ?";
    $params[] = (int)$year;
}

if ($classId !== null) {
    $where[] = "(se.class_id = ? OR st.class_id = ?)";
    $params[] = $classId;
    $params[] = $classId;
}

if ($studentId !== '') {
    $where[] = "a.student_id = ?";
    $params[] = $studentId;
}

$whereSql = $where ? ('WHERE ' . implode(' AND ', $where)) : '';

// 1. Thống kê theo từng sinh viên
$sqlStudents = "
    SELECT
        st.student_id,
        st.full_name,
        COALESCE(c.class_code, 'Chưa phân lớp') AS class_code,
        COUNT(DISTINCT a.session_id) AS sessions_attended,
        ROUND(SUM(a.total_focus_sec), 1) AS focus_sec,
        ROUND(SUM(a.total_distract_sec), 1) AS distract_sec,
        SUM(a.violation_count) AS violation_count
    FROM attendance a
    INNER JOIN sessions se ON se.id = a.session_id
    INNER JOIN students st ON st.student_id = a.student_id
    LEFT JOIN classes c ON c.id = st.class_id
    $whereSql
    GROUP BY st.student_id, st.full_name, c.class_code
    ORDER BY violation_count DESC, st.student_id ASC
";
$stmt = $pdo->prepare($sqlStudents);
$stmt->execute($params);
$studentRows = $stmt->fetchAll();

// Bổ sung số lần lỗi Pitch / Yaw / Both từ bảng violations
$vioWhere = [];
$vioParams = [];
if ($period === 'day') {
    $vioWhere[] = "DATE(se.start_time) = ?";
    $vioParams[] = $date;
} elseif ($period === 'month') {
    $vioWhere[] = "DATE_FORMAT(se.start_time, '%Y-%m') = ?";
    $vioParams[] = $month;
} elseif ($period === 'year') {
    $vioWhere[] = "YEAR(se.start_time) = ?";
    $vioParams[] = (int)$year;
}
if ($classId !== null) {
    $vioWhere[] = "(se.class_id = ? OR st.class_id = ?)";
    $vioParams[] = $classId;
    $vioParams[] = $classId;
}
if ($studentId !== '') {
    $vioWhere[] = "v.student_id = ?";
    $vioParams[] = $studentId;
}
$vioWhereSql = $vioWhere ? ('WHERE ' . implode(' AND ', $vioWhere)) : '';

$stmtV = $pdo->prepare("
    SELECT v.student_id,
           SUM(v.violation_type = 'pitch') AS pitch_count,
           SUM(v.violation_type = 'yaw') AS yaw_count,
           SUM(v.violation_type = 'both') AS both_count
    FROM violations v
    INNER JOIN sessions se ON se.id = v.session_id
    INNER JOIN students st ON st.student_id = v.student_id
    $vioWhereSql
    GROUP BY v.student_id
");
$stmtV->execute($vioParams);
$vioMap = [];
$totalPitch = 0;
$totalYaw = 0;
$totalBoth = 0;
foreach ($stmtV->fetchAll() as $vr) {
    $vioMap[$vr['student_id']] = $vr;
    $totalPitch += (int)$vr['pitch_count'];
    $totalYaw += (int)$vr['yaw_count'];
    $totalBoth += (int)$vr['both_count'];
}

$sumFocus = 0.0;
$sumDistract = 0.0;
$sumViolations = 0;

foreach ($studentRows as &$r) {
    $f = (float)$r['focus_sec'];
    $d = (float)$r['distract_sec'];
    $tot = $f + $d;
    $r['focus_percent'] = $tot > 0 ? round(($f / $tot) * 100, 1) : 100.0;
    $r['distract_percent'] = round(100.0 - $r['focus_percent'], 1);
    $r['violation_count'] = (int)$r['violation_count'];
    $r['sessions_attended'] = (int)$r['sessions_attended'];
    $vm = $vioMap[$r['student_id']] ?? ['pitch_count' => 0, 'yaw_count' => 0, 'both_count' => 0];
    $r['pitch_count'] = (int)$vm['pitch_count'];
    $r['yaw_count'] = (int)$vm['yaw_count'];
    $r['both_count'] = (int)$vm['both_count'];

    $sumFocus += $f;
    $sumDistract += $d;
    $sumViolations += $r['violation_count'];
}
unset($r);

$totalTime = $sumFocus + $sumDistract;
$classFocusPct = $totalTime > 0 ? round(($sumFocus / $totalTime) * 100, 1) : 0.0;

// 2. Thống kê theo lớp
$sqlClasses = "
    SELECT
        COALESCE(c.class_code, 'Chưa phân lớp') AS class_code,
        COALESCE(c.class_name, 'Chưa phân lớp') AS class_name,
        COUNT(DISTINCT a.student_id) AS student_count,
        COUNT(DISTINCT a.session_id) AS session_count,
        ROUND(SUM(a.total_focus_sec), 1) AS focus_sec,
        ROUND(SUM(a.total_distract_sec), 1) AS distract_sec,
        SUM(a.violation_count) AS violation_count
    FROM attendance a
    INNER JOIN sessions se ON se.id = a.session_id
    INNER JOIN students st ON st.student_id = a.student_id
    LEFT JOIN classes c ON c.id = st.class_id
    $whereSql
    GROUP BY c.class_code, c.class_name
    ORDER BY class_code ASC
";
$stmtC = $pdo->prepare($sqlClasses);
$stmtC->execute($params);
$classRows = $stmtC->fetchAll();
foreach ($classRows as &$cr) {
    $t = (float)$cr['focus_sec'] + (float)$cr['distract_sec'];
    $cr['focus_percent'] = $t > 0 ? round(((float)$cr['focus_sec'] / $t) * 100, 1) : 100.0;
    $cr['violation_count'] = (int)$cr['violation_count'];
}
unset($cr);

// 3. Xu hướng theo thời gian (ngày / tháng / giờ) cho biểu đồ đường
$groupExpr = "DATE_FORMAT(se.start_time, '%Y-%m-%d')";
if ($period === 'day') {
    $groupExpr = "DATE_FORMAT(se.start_time, '%H:00')";
} elseif ($period === 'year' || $period === 'all') {
    $groupExpr = "DATE_FORMAT(se.start_time, '%Y-%m')";
}

$sqlTrend = "
    SELECT
        $groupExpr AS label,
        ROUND(SUM(a.total_focus_sec), 1) AS focus_sec,
        ROUND(SUM(a.total_distract_sec), 1) AS distract_sec,
        SUM(a.violation_count) AS violation_count
    FROM attendance a
    INNER JOIN sessions se ON se.id = a.session_id
    INNER JOIN students st ON st.student_id = a.student_id
    $whereSql
    GROUP BY label
    ORDER BY label ASC
";
$stmtT = $pdo->prepare($sqlTrend);
$stmtT->execute($params);
$trend = [];
foreach ($stmtT->fetchAll() as $tr) {
    $t = (float)$tr['focus_sec'] + (float)$tr['distract_sec'];
    $trend[] = [
        'label' => $tr['label'],
        'focus_percent' => $t > 0 ? round(((float)$tr['focus_sec'] / $t) * 100, 1) : 100.0,
        'violation_count' => (int)$tr['violation_count'],
    ];
}

// 4. Đếm tổng số buổi học khớp bộ lọc
$stmtS = $pdo->prepare("
    SELECT COUNT(DISTINCT se.id) AS total_sessions
    FROM attendance a
    INNER JOIN sessions se ON se.id = a.session_id
    INNER JOIN students st ON st.student_id = a.student_id
    $whereSql
");
$stmtS->execute($params);
$totalSessions = (int)$stmtS->fetch()['total_sessions'];

// 5. Danh sách lịch sử từng buổi học (phiên) theo bộ lọc ngày/tháng/năm & lớp
$seWhere = [];
$seParams = [];
if ($period === 'day') {
    $seWhere[] = "DATE(se.start_time) = ?";
    $seParams[] = $date;
} elseif ($period === 'month') {
    $seWhere[] = "DATE_FORMAT(se.start_time, '%Y-%m') = ?";
    $seParams[] = $month;
} elseif ($period === 'year') {
    $seWhere[] = "YEAR(se.start_time) = ?";
    $seParams[] = (int)$year;
}
if ($classId !== null) {
    $seWhere[] = "se.class_id = ?";
    $seParams[] = $classId;
}
$seWhereSql = $seWhere ? ('WHERE ' . implode(' AND ', $seWhere)) : '';

$stmtSe = $pdo->prepare("
    SELECT
        se.id,
        se.subject_name,
        se.start_time,
        se.end_time,
        se.status,
        COALESCE(c.class_code, 'Tất cả lớp') AS class_code,
        COUNT(DISTINCT a.student_id) AS student_count,
        COALESCE(SUM(a.violation_count), 0) AS violation_count,
        COALESCE(ROUND(SUM(a.total_focus_sec), 1), 0) AS focus_sec,
        COALESCE(ROUND(SUM(a.total_distract_sec), 1), 0) AS distract_sec
    FROM sessions se
    LEFT JOIN classes c ON c.id = se.class_id
    LEFT JOIN attendance a ON a.session_id = se.id
    $seWhereSql
    GROUP BY se.id, se.subject_name, se.start_time, se.end_time, se.status, c.class_code
    ORDER BY se.id DESC
    LIMIT 50
");
$stmtSe->execute($seParams);
$sessionRows = $stmtSe->fetchAll();
foreach ($sessionRows as &$sr) {
    $t = (float)$sr['focus_sec'] + (float)$sr['distract_sec'];
    $sr['focus_percent'] = $t > 0 ? round(((float)$sr['focus_sec'] / $t) * 100, 1) : null;
    $sr['student_count'] = (int)$sr['student_count'];
    $sr['violation_count'] = (int)$sr['violation_count'];
}
unset($sr);

json_response([
    'ok' => true,
    'summary' => [
        'total_sessions' => $totalSessions,
        'total_students' => count($studentRows),
        'total_violations' => $sumViolations,
        'class_focus_percent' => $classFocusPct,
        'total_focus_sec' => round($sumFocus, 1),
        'total_distract_sec' => round($sumDistract, 1),
        'breakdown' => [
            'pitch' => $totalPitch,
            'yaw' => $totalYaw,
            'both' => $totalBoth,
        ],
    ],
    'students' => $studentRows,
    'classes' => $classRows,
    'trend' => $trend,
    'sessions' => $sessionRows,
]);
