<?php
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/includes/layout.php';

$pdo = get_pdo();
$classes = $pdo->query("SELECT * FROM classes ORDER BY id ASC")->fetchAll();
$students = $pdo->query("SELECT student_id, full_name FROM students ORDER BY student_id ASC")->fetchAll();

$classId = isset($_GET['class_id']) && $_GET['class_id'] !== '' ? (int)$_GET['class_id'] : null;
$studentId = trim($_GET['student_id'] ?? '');
$date = trim($_GET['date'] ?? '');
$vtype = trim($_GET['type'] ?? '');

$where = [];
$params = [];
if ($classId !== null) {
    $where[] = "(se.class_id = ? OR st.class_id = ?)";
    $params[] = $classId;
    $params[] = $classId;
}
if ($studentId !== '') {
    $where[] = "v.student_id = ?";
    $params[] = $studentId;
}
if ($date !== '') {
    $where[] = "DATE(v.start_time) = ?";
    $params[] = $date;
}
if (in_array($vtype, ['pitch', 'yaw', 'both'], true)) {
    $where[] = "v.violation_type = ?";
    $params[] = $vtype;
}
$whereSql = $where ? ('WHERE ' . implode(' AND ', $where)) : '';

$stmt = $pdo->prepare("
    SELECT v.*, st.full_name, COALESCE(c.class_code, 'Chưa phân lớp') AS class_code, se.subject_name
    FROM violations v
    INNER JOIN students st ON st.student_id = v.student_id
    INNER JOIN sessions se ON se.id = v.session_id
    LEFT JOIN classes c ON c.id = st.class_id
    $whereSql
    ORDER BY v.start_time DESC
    LIMIT 100
");
$stmt->execute($params);
$violations = $stmt->fetchAll();

render_header('evidence', 'Ảnh bằng chứng vi phạm');
?>

<div class="page-header">
  <div>
    <h1 class="page-title">Ảnh bằng chứng vi phạm</h1>
    <p class="page-desc">Lưu tự động khoảnh khắc sinh viên cúi đầu hoặc quay đi liên tục vượt ngưỡng thời gian quy định.</p>
  </div>
</div>

<form method="GET" class="card" style="margin-bottom: 18px;">
  <div class="form-row">
    <select name="class_id" class="select">
      <option value="">Tất cả lớp</option>
      <?php foreach ($classes as $c): ?>
        <option value="<?= (int)$c['id'] ?>" <?= $classId === (int)$c['id'] ? 'selected' : '' ?>>
          <?= h($c['class_code'] . ' — ' . $c['class_name']) ?>
        </option>
      <?php endforeach; ?>
    </select>

    <select name="student_id" class="select">
      <option value="">Tất cả sinh viên</option>
      <?php foreach ($students as $s): ?>
        <option value="<?= h($s['student_id']) ?>" <?= $studentId === $s['student_id'] ? 'selected' : '' ?>>
          <?= h($s['student_id'] . ' — ' . $s['full_name']) ?>
        </option>
      <?php endforeach; ?>
    </select>

    <input type="date" name="date" class="input" value="<?= h($date) ?>">

    <select name="type" class="select">
      <option value="">Tất cả loại lỗi</option>
      <option value="pitch" <?= $vtype === 'pitch' ? 'selected' : '' ?>>Cúi / Ngẩng đầu (Pitch)</option>
      <option value="yaw" <?= $vtype === 'yaw' ? 'selected' : '' ?>>Quay trái / phải (Yaw)</option>
      <option value="both" <?= $vtype === 'both' ? 'selected' : '' ?>>Cả hai</option>
    </select>

    <button type="submit" class="btn btn-primary">Lọc</button>
    <a href="evidence.php" class="btn">Xóa lọc</a>
  </div>
</form>

<?php if (!$violations): ?>
  <div class="card" style="color:#64748b;">Chưa có ảnh bằng chứng vi phạm nào phù hợp bộ lọc.</div>
<?php else: ?>
  <div class="evidence-grid">
    <?php foreach ($violations as $v):
      $labelType = $v['violation_type'] === 'pitch' ? 'Cúi/Ngẩng đầu' : ($v['violation_type'] === 'yaw' ? 'Quay trái/phải' : 'Cúi & Quay đầu');
    ?>
      <div class="evidence-card" id="ev-card-<?= (int)$v['id'] ?>">
        <?php if (!empty($v['evidence_image'])): ?>
          <img src="<?= h($v['evidence_image']) ?>" alt="Bằng chứng"
               onclick="openImg('<?= h($v['evidence_image']) ?>', '<?= h($v['student_id'] . ' - ' . $v['full_name'] . ' (' . $v['start_time'] . ')') ?>')">
        <?php else: ?>
          <div style="height:165px; background:#f1f5f9; display:flex; align-items:center; justify-content:center; color:#64748b; font-size:12px;">Không có ảnh</div>
        <?php endif; ?>
        <div class="evidence-body">
          <div class="list-item-top">
            <strong style="font-size:13px;"><?= h($v['student_id']) ?></strong>
            <span class="badge badge-red"><?= h($labelType) ?></span>
          </div>
          <div style="font-weight:500; margin-bottom:4px;"><?= h($v['full_name']) ?></div>
          <div class="list-item-meta">
            Lớp: <?= h($v['class_code']) ?> • <?= h($v['subject_name']) ?><br>
            Lúc: <?= h($v['start_time']) ?><br>
            Kéo dài: <strong><?= h($v['duration_sec']) ?>s</strong> • Góc max: P <?= h($v['max_pitch']) ?>° / Y <?= h($v['max_yaw']) ?>°
          </div>
          <div style="margin-top:8px; padding-top:8px; border-top:1px solid #f1f5f9; display:flex; justify-content:space-between; align-items:center;">
            <?php if (!empty($v['evidence_image'])): ?>
              <a href="javascript:void(0)" style="font-size:12px; color:#1d4ed8;"
                 onclick="openImg('<?= h($v['evidence_image']) ?>', '<?= h($v['student_id'] . ' - ' . $v['full_name'] . ' (' . $v['start_time'] . ')') ?>')">Phóng to</a>
            <?php else: ?>
              <span></span>
            <?php endif; ?>
            <button type="button" class="btn btn-sm" style="color:#dc2626;" onclick="deleteEvidence(<?= (int)$v['id'] ?>)">Xóa</button>
          </div>
        </div>
      </div>
    <?php endforeach; ?>
  </div>
<?php endif; ?>

<div class="modal" id="evModal" onclick="this.classList.remove('open')">
  <div class="modal-box" onclick="event.stopPropagation()">
    <div class="modal-head">
      <span id="evModalTitle">Ảnh bằng chứng</span>
      <button class="btn btn-sm" onclick="document.getElementById('evModal').classList.remove('open')">Đóng</button>
    </div>
    <div class="modal-body">
      <img id="evModalImg" src="" alt="Bằng chứng">
    </div>
  </div>
</div>

<script>
function openImg(src, title) {
  document.getElementById('evModalImg').src = src;
  document.getElementById('evModalTitle').textContent = title;
  document.getElementById('evModal').classList.add('open');
}

async function deleteEvidence(id) {
  if (!confirm('Xóa ảnh bằng chứng và bản ghi vi phạm này?')) return;
  try {
    await fetchJson('api/violations.php?id=' + id, { method: 'DELETE' });
    const card = document.getElementById('ev-card-' + id);
    if (card) card.remove();
  } catch (e) {
    alert('Không xóa được: ' + e.message);
  }
}
</script>

<?php render_footer(); ?>
