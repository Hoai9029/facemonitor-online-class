<?php
require_once __DIR__ . '/../config.php';
$pdo = get_pdo();

$period = $_GET['period'] ?? 'month';
$date = $_GET['date'] ?? date('Y-m-d');
$month = $_GET['month'] ?? date('Y-m');
$year = $_GET['year'] ?? date('Y');
$classId = isset($_GET['class_id']) && $_GET['class_id'] !== '' ? (int)$_GET['class_id'] : null;
$studentId = trim($_GET['student_id'] ?? '');

$where = [];
$params = [];
$periodLabel = 'Tất cả thời gian';

if ($period === 'day') {
    $where[] = "DATE(se.start_time) = ?";
    $params[] = $date;
    $periodLabel = 'Ngày ' . $date;
} elseif ($period === 'month') {
    $where[] = "DATE_FORMAT(se.start_time, '%Y-%m') = ?";
    $params[] = $month;
    $periodLabel = 'Tháng ' . $month;
} elseif ($period === 'year') {
    $where[] = "YEAR(se.start_time) = ?";
    $params[] = (int)$year;
    $periodLabel = 'Năm ' . $year;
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

$stmt = $pdo->prepare("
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
    ORDER BY st.student_id ASC
");
$stmt->execute($params);
$rows = $stmt->fetchAll();

// Đếm chi tiết Pitch / Yaw / Both
$vWhere = [];
$vParams = [];
if ($period === 'day') { $vWhere[] = "DATE(se.start_time) = ?"; $vParams[] = $date; }
elseif ($period === 'month') { $vWhere[] = "DATE_FORMAT(se.start_time, '%Y-%m') = ?"; $vParams[] = $month; }
elseif ($period === 'year') { $vWhere[] = "YEAR(se.start_time) = ?"; $vParams[] = (int)$year; }
if ($classId !== null) { $vWhere[] = "(se.class_id = ? OR st.class_id = ?)"; $vParams[] = $classId; $vParams[] = $classId; }
if ($studentId !== '') { $vWhere[] = "v.student_id = ?"; $vParams[] = $studentId; }
$vWhereSql = $vWhere ? ('WHERE ' . implode(' AND ', $vWhere)) : '';

$stmtV = $pdo->prepare("
    SELECT v.student_id,
           SUM(v.violation_type = 'pitch') AS pitch_count,
           SUM(v.violation_type = 'yaw') AS yaw_count,
           SUM(v.violation_type = 'both') AS both_count
    FROM violations v
    INNER JOIN sessions se ON se.id = v.session_id
    INNER JOIN students st ON st.student_id = v.student_id
    $vWhereSql
    GROUP BY v.student_id
");
$stmtV->execute($vParams);
$vioMap = [];
foreach ($stmtV->fetchAll() as $vr) {
    $vioMap[$vr['student_id']] = $vr;
}

// ---------- Helper tạo file .xlsx chuẩn OOXML không cần extension zip ----------
function xlsx_escape(string $s): string {
    return htmlspecialchars($s, ENT_XML1 | ENT_QUOTES, 'UTF-8');
}

function xlsx_col_letter(int $idx): string {
    $s = '';
    while ($idx > 0) {
        $m = ($idx - 1) % 26;
        $s = chr(65 + $m) . $s;
        $idx = intdiv($idx - 1, 26);
    }
    return $s;
}

function build_zip(array $files): string {
    $data = '';
    $central = '';
    $offset = 0;
    foreach ($files as $name => $content) {
        $crc = crc32($content);
        $len = strlen($content);
        $nlen = strlen($name);
        $local = pack('VvvvvvVVVvv', 0x04034b50, 20, 0, 0, 0, 0, $crc, $len, $len, $nlen, 0) . $name . $content;
        $data .= $local;
        $central .= pack('VvvvvvvVVVvvvvvVV', 0x02014b50, 20, 20, 0, 0, 0, 0, $crc, $len, $len, $nlen, 0, 0, 0, 0, 0, $offset) . $name;
        $offset += strlen($local);
    }
    $end = pack('VvvvvVVv', 0x06054b50, 0, 0, count($files), count($files), strlen($central), $offset, 0);
    return $data . $central . $end;
}

function make_cell(int $r, int $c, $val, int $style, bool $isNum = false): string {
    $ref = xlsx_col_letter($c) . $r;
    if ($isNum) {
        return '<c r="' . $ref . '" s="' . $style . '"><v>' . (float)$val . '</v></c>';
    }
    return '<c r="' . $ref . '" s="' . $style . '" t="inlineStr"><is><t>' . xlsx_escape((string)$val) . '</t></is></c>';
}

// Xây dựng nội dung sheet
$sheetRows = [];
// Row 1: Tiêu đề
$sheetRows[] = '<row r="1" ht="26" customHeight="1">' . make_cell(1, 1, 'BÁO CÁO THỐNG KÊ TẬP TRUNG & ĐIỂM DANH SINH VIÊN', 1) . '</row>';
// Row 2: Thông tin kỳ lọc
$sheetRows[] = '<row r="2" ht="18" customHeight="1">' . make_cell(2, 1, 'Kỳ thống kê: ' . $periodLabel . '   |   Thời điểm xuất: ' . date('d/m/Y H:i:s'), 2) . '</row>';
// Row 3: Trống
$sheetRows[] = '<row r="3" ht="10" customHeight="1"/>';

// Row 4: Header bảng
$headers = [
    'STT', 'MSSV', 'Họ và tên', 'Lớp', 'Số buổi',
    'Tập trung (s)', 'Mất tập trung (s)', 'Cúi/Ngẩng', 'Quay ngang', 'Cả hai',
    'Tổng vi phạm', 'Tỷ lệ tập trung (%)', 'Đánh giá'
];
$hCells = '';
foreach ($headers as $i => $text) {
    $hCells .= make_cell(4, $i + 1, $text, 3);
}
$sheetRows[] = '<row r="4" ht="24" customHeight="1">' . $hCells . '</row>';

$rIdx = 5;
$totFocus = 0.0;
$totDistract = 0.0;
$totPitch = 0;
$totYaw = 0;
$totBoth = 0;
$totVio = 0;

foreach ($rows as $i => $r) {
    $f = (float)$r['focus_sec'];
    $d = (float)$r['distract_sec'];
    $pct = ($f + $d) > 0 ? round(($f / ($f + $d)) * 100, 1) : 100.0;
    $vm = $vioMap[$r['student_id']] ?? ['pitch_count' => 0, 'yaw_count' => 0, 'both_count' => 0];
    $pc = (int)$vm['pitch_count'];
    $yc = (int)$vm['yaw_count'];
    $bc = (int)$vm['both_count'];
    $vc = (int)$r['violation_count'];

    $eval = $pct >= 80 ? 'Tốt' : ($pct >= 60 ? 'Trung bình' : 'Cần nhắc nhở');
    $evalStyle = $pct >= 80 ? 7 : ($pct >= 60 ? 8 : 9);

    $totFocus += $f;
    $totDistract += $d;
    $totPitch += $pc;
    $totYaw += $yc;
    $totBoth += $bc;
    $totVio += $vc;

    $cells =
        make_cell($rIdx, 1, $i + 1, 5, true) .
        make_cell($rIdx, 2, $r['student_id'], 5, false) .
        make_cell($rIdx, 3, $r['full_name'], 4, false) .
        make_cell($rIdx, 4, $r['class_code'], 5, false) .
        make_cell($rIdx, 5, (int)$r['sessions_attended'], 5, true) .
        make_cell($rIdx, 6, $f, 5, true) .
        make_cell($rIdx, 7, $d, 5, true) .
        make_cell($rIdx, 8, $pc, 5, true) .
        make_cell($rIdx, 9, $yc, 5, true) .
        make_cell($rIdx, 10, $bc, 5, true) .
        make_cell($rIdx, 11, $vc, 5, true) .
        make_cell($rIdx, 12, $pct . '%', 5, false) .
        make_cell($rIdx, 13, $eval, $evalStyle, false);

    $sheetRows[] = '<row r="' . $rIdx . '" ht="21" customHeight="1">' . $cells . '</row>';
    $rIdx++;
}

// Dòng tổng kết
$avgPct = ($totFocus + $totDistract) > 0 ? round(($totFocus / ($totFocus + $totDistract)) * 100, 1) : 0.0;
$sumCells =
    make_cell($rIdx, 1, '', 6) .
    make_cell($rIdx, 2, 'TỔNG / TB', 6) .
    make_cell($rIdx, 3, count($rows) . ' sinh viên', 6) .
    make_cell($rIdx, 4, '', 6) .
    make_cell($rIdx, 5, '', 6) .
    make_cell($rIdx, 6, round($totFocus, 1), 6, true) .
    make_cell($rIdx, 7, round($totDistract, 1), 6, true) .
    make_cell($rIdx, 8, $totPitch, 6, true) .
    make_cell($rIdx, 9, $totYaw, 6, true) .
    make_cell($rIdx, 10, $totBoth, 6, true) .
    make_cell($rIdx, 11, $totVio, 6, true) .
    make_cell($rIdx, 12, $avgPct . '%', 6) .
    make_cell($rIdx, 13, '', 6);
$sheetRows[] = '<row r="' . $rIdx . '" ht="23" customHeight="1">' . $sumCells . '</row>';

$colWidths = [6, 15, 26, 15, 10, 15, 18, 12, 13, 10, 14, 19, 16];
$colsXml = '<cols>';
foreach ($colWidths as $i => $w) {
    $c = $i + 1;
    $colsXml .= '<col min="' . $c . '" max="' . $c . '" width="' . $w . '" customWidth="1"/>';
}
$colsXml .= '</cols>';

$sheetXml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>' .
    '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">' .
    $colsXml .
    '<sheetData>' . implode('', $sheetRows) . '</sheetData>' .
    '<mergeCells count="2"><mergeCell ref="A1:M1"/><mergeCell ref="A2:M2"/></mergeCells>' .
    '</worksheet>';

$stylesXml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>
<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">
  <fonts count="7">
    <font><sz val="11"/><name val="Calibri"/></font>
    <font><b/><sz val="14"/><color rgb="FF1E3A8A"/><name val="Calibri"/></font>
    <font><i/><sz val="10"/><color rgb="FF475569"/><name val="Calibri"/></font>
    <font><b/><sz val="11"/><color rgb="FFFFFFFF"/><name val="Calibri"/></font>
    <font><b/><sz val="11"/><color rgb="FF0F172A"/><name val="Calibri"/></font>
    <font><b/><sz val="11"/><color rgb="FF166534"/><name val="Calibri"/></font>
    <font><b/><sz val="11"/><color rgb="FF991B1B"/><name val="Calibri"/></font>
  </fonts>
  <fills count="7">
    <fill><patternFill patternType="none"/></fill>
    <fill><patternFill patternType="gray125"/></fill>
    <fill><patternFill patternType="solid"><fgColor rgb="FF1D4ED8"/></patternFill></fill>
    <fill><patternFill patternType="solid"><fgColor rgb="FFEFF6FF"/></patternFill></fill>
    <fill><patternFill patternType="solid"><fgColor rgb="FFDCFCE7"/></patternFill></fill>
    <fill><patternFill patternType="solid"><fgColor rgb="FFFEF3C7"/></patternFill></fill>
    <fill><patternFill patternType="solid"><fgColor rgb="FFFEE2E2"/></patternFill></fill>
  </fills>
  <borders count="2">
    <border><left/><right/><top/><bottom/><diagonal/></border>
    <border>
      <left style="thin"><color rgb="FFD1D5DB"/></left>
      <right style="thin"><color rgb="FFD1D5DB"/></right>
      <top style="thin"><color rgb="FFD1D5DB"/></top>
      <bottom style="thin"><color rgb="FFD1D5DB"/></bottom>
      <diagonal/>
    </border>
  </borders>
  <cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>
  <cellXfs count="10">
    <xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/>
    <xf numFmtId="0" fontId="1" fillId="0" borderId="0" xfId="0" applyFont="1" applyAlignment="1"><alignment vertical="center"/></xf>
    <xf numFmtId="0" fontId="2" fillId="0" borderId="0" xfId="0" applyFont="1" applyAlignment="1"><alignment vertical="center"/></xf>
    <xf numFmtId="0" fontId="3" fillId="2" borderId="1" xfId="0" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment horizontal="center" vertical="center" wrapText="1"/></xf>
    <xf numFmtId="0" fontId="0" fillId="0" borderId="1" xfId="0" applyBorder="1" applyAlignment="1"><alignment horizontal="left" vertical="center"/></xf>
    <xf numFmtId="0" fontId="0" fillId="0" borderId="1" xfId="0" applyBorder="1" applyAlignment="1"><alignment horizontal="center" vertical="center"/></xf>
    <xf numFmtId="0" fontId="4" fillId="3" borderId="1" xfId="0" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment horizontal="center" vertical="center"/></xf>
    <xf numFmtId="0" fontId="5" fillId="4" borderId="1" xfId="0" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment horizontal="center" vertical="center"/></xf>
    <xf numFmtId="0" fontId="4" fillId="5" borderId="1" xfId="0" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment horizontal="center" vertical="center"/></xf>
    <xf numFmtId="0" fontId="6" fillId="6" borderId="1" xfId="0" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment horizontal="center" vertical="center"/></xf>
  </cellXfs>
</styleSheet>';

$contentTypes = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>
<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">
  <Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>
  <Default Extension="xml" ContentType="application/xml"/>
  <Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>
  <Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>
  <Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>
</Types>';

$rels = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>
<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">
  <Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>
</Relationships>';

$wbRels = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>
<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">
  <Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/>
  <Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/>
</Relationships>';

$workbook = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>
<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">
  <sheets><sheet name="ThongKeTapTrung" sheetId="1" r:id="rId1"/></sheets>
</workbook>';

$xlsx = build_zip([
    '[Content_Types].xml' => $contentTypes,
    '_rels/.rels' => $rels,
    'xl/workbook.xml' => $workbook,
    'xl/_rels/workbook.xml.rels' => $wbRels,
    'xl/styles.xml' => $stylesXml,
    'xl/worksheets/sheet1.xml' => $sheetXml,
]);

$fname = 'bao_cao_tap_trung_' . date('Ymd_His') . '.xlsx';
header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
header('Content-Disposition: attachment; filename="' . $fname . '"');
header('Content-Length: ' . strlen($xlsx));
echo $xlsx;
exit;
