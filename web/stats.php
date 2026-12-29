<?php
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/includes/layout.php';

$pdo = get_pdo();
$classes = $pdo->query("SELECT * FROM classes ORDER BY id ASC")->fetchAll();
$students = $pdo->query("SELECT student_id, full_name FROM students ORDER BY student_id ASC")->fetchAll();

render_header('stats', 'Thống kê & Báo cáo');
?>

<div class="page-header">
  <div>
    <h1 class="page-title">Thống kê tập trung &amp; Vi phạm</h1>
    <p class="page-desc">Thống kê số lần mất tập trung, tỷ lệ phần trăm tập trung theo từng sinh viên và toàn lớp theo ngày, tháng, năm.</p>
  </div>
  <div>
    <button class="btn btn-primary" onclick="exportCsv()">Xuất báo cáo Excel (.xlsx)</button>
  </div>
</div>

<div class="card" style="margin-bottom: 18px;">
  <div class="form-row">
    <select id="fPeriod" class="select" onchange="togglePeriodInputs(); loadStats();">
      <option value="day">Theo ngày</option>
      <option value="month" selected>Theo tháng</option>
      <option value="year">Theo năm</option>
      <option value="all">Tất cả thời gian</option>
    </select>

    <input type="date" id="fDate" class="input" value="<?= date('Y-m-d') ?>" style="display:none;" onchange="loadStats()">
    <input type="month" id="fMonth" class="input" value="<?= date('Y-m') ?>" onchange="loadStats()">
    <input type="number" id="fYear" class="input" value="<?= date('Y') ?>" min="2020" max="2035" style="width:100px; display:none;" onchange="loadStats()">

    <select id="fClass" class="select" onchange="loadStats()">
      <option value="">Tất cả lớp</option>
      <?php foreach ($classes as $c): ?>
        <option value="<?= (int)$c['id'] ?>"><?= h($c['class_code'] . ' — ' . $c['class_name']) ?></option>
      <?php endforeach; ?>
    </select>

    <select id="fStudent" class="select" onchange="loadStats()">
      <option value="">Tất cả sinh viên</option>
      <?php foreach ($students as $s): ?>
        <option value="<?= h($s['student_id']) ?>"><?= h($s['student_id'] . ' — ' . $s['full_name']) ?></option>
      <?php endforeach; ?>
    </select>

    <button class="btn" onclick="loadStats()">Làm mới</button>
  </div>
</div>

<div class="kpi-grid">
  <div class="kpi-card">
    <div class="kpi-label">Tỷ lệ tập trung trung bình</div>
    <div class="kpi-value" id="kFocusPct" style="color:#1d4ed8;">0%</div>
    <div class="kpi-sub" id="kFocusTime">Tập trung: 0s / Mất tập trung: 0s</div>
  </div>
  <div class="kpi-card">
    <div class="kpi-label">Tổng số lần mất tập trung</div>
    <div class="kpi-value" id="kViolations">0</div>
    <div class="kpi-sub" id="kBreakdown">Cúi đầu: 0 • Quay ngang: 0 • Cả hai: 0</div>
  </div>
  <div class="kpi-card">
    <div class="kpi-label">Số buổi học đã giám sát</div>
    <div class="kpi-value" id="kSessions">0</div>
    <div class="kpi-sub">Theo bộ lọc hiện tại</div>
  </div>
  <div class="kpi-card">
    <div class="kpi-label">Sinh viên có dữ liệu</div>
    <div class="kpi-value" id="kStudents">0</div>
    <div class="kpi-sub">Đã điểm danh tự động</div>
  </div>
</div>

<div class="grid-equal" style="margin-bottom: 18px;">
  <div class="card">
    <h2 class="card-title">Xu hướng tỷ lệ tập trung (%) theo thời gian</h2>
    <canvas id="trendChart" height="145"></canvas>
  </div>
  <div class="card">
    <h2 class="card-title">Số lần vi phạm theo sinh viên</h2>
    <canvas id="studentChart" height="145"></canvas>
  </div>
</div>

<div class="card" style="margin-bottom: 18px;">
  <h2 class="card-title">Tổng hợp theo lớp</h2>
  <div class="table-wrap">
    <table>
      <thead>
        <tr>
          <th>Mã lớp</th>
          <th>Tên lớp</th>
          <th>Số SV tham gia</th>
          <th>Số buổi</th>
          <th>Tổng số lần vi phạm</th>
          <th>Thời gian tập trung</th>
          <th>Tỷ lệ tập trung lớp</th>
        </tr>
      </thead>
      <tbody id="classTableBody">
        <tr><td colspan="7" style="color:#64748b;">Đang tải dữ liệu...</td></tr>
      </tbody>
    </table>
  </div>
</div>

<div class="card" style="margin-bottom: 18px;">
  <h2 class="card-title">Chi tiết từng sinh viên</h2>
  <div class="table-wrap">
    <table>
      <thead>
        <tr>
          <th>MSSV</th>
          <th>Họ tên</th>
          <th>Lớp</th>
          <th>Số buổi</th>
          <th>Tập trung</th>
          <th>Mất tập trung</th>
          <th>Số lần vi phạm (Cúi / Quay / Cả hai)</th>
          <th>% Tập trung</th>
          <th>Bằng chứng</th>
        </tr>
      </thead>
      <tbody id="studentTableBody">
        <tr><td colspan="9" style="color:#64748b;">Đang tải dữ liệu...</td></tr>
      </tbody>
    </table>
  </div>
</div>

<div class="card">
  <h2 class="card-title">
    <span>Lịch sử các buổi học (Phiên)</span>
    <button class="btn btn-sm" onclick="cleanEmptySessions()">Dọn các buổi trống (0 SV)</button>
  </h2>
  <div class="table-wrap">
    <table>
      <thead>
        <tr>
          <th>Phiên</th>
          <th>Tên buổi học</th>
          <th>Lớp</th>
          <th>Thời gian</th>
          <th>SV có mặt</th>
          <th>Vi phạm</th>
          <th>% Tập trung</th>
          <th>Thao tác</th>
        </tr>
      </thead>
      <tbody id="sessionTableBody">
        <tr><td colspan="8" style="color:#64748b;">Đang tải dữ liệu...</td></tr>
      </tbody>
    </table>
  </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.1/dist/chart.umd.min.js"></script>
<script>
let trendChart = null;
let studentChart = null;

function togglePeriodInputs() {
  const p = document.getElementById('fPeriod').value;
  document.getElementById('fDate').style.display = p === 'day' ? 'inline-block' : 'none';
  document.getElementById('fMonth').style.display = p === 'month' ? 'inline-block' : 'none';
  document.getElementById('fYear').style.display = p === 'year' ? 'inline-block' : 'none';
}

function buildQuery() {
  const params = new URLSearchParams({
    period: document.getElementById('fPeriod').value,
    date: document.getElementById('fDate').value,
    month: document.getElementById('fMonth').value,
    year: document.getElementById('fYear').value,
    class_id: document.getElementById('fClass').value,
    student_id: document.getElementById('fStudent').value,
  });
  return params.toString();
}

function exportCsv() {
  window.location.href = 'api/export_csv.php?' + buildQuery();
}

async function loadStats() {
  try {
    const data = await fetchJson('api/stats.php?' + buildQuery());
    const s = data.summary;

    document.getElementById('kFocusPct').textContent = s.class_focus_percent + '%';
    document.getElementById('kFocusTime').textContent = `Tập trung: ${formatSec(s.total_focus_sec)} / Mất tập trung: ${formatSec(s.total_distract_sec)}`;
    document.getElementById('kViolations').textContent = s.total_violations;
    document.getElementById('kBreakdown').textContent = `Cúi đầu: ${s.breakdown.pitch} • Quay ngang: ${s.breakdown.yaw} • Cả hai: ${s.breakdown.both}`;
    document.getElementById('kSessions').textContent = s.total_sessions;
    document.getElementById('kStudents').textContent = s.total_students;

    // Bảng lớp
    const cBody = document.getElementById('classTableBody');
    if (!data.classes.length) {
      cBody.innerHTML = '<tr><td colspan="7" style="color:#64748b;">Chưa có dữ liệu trong khoảng thời gian này.</td></tr>';
    } else {
      cBody.innerHTML = data.classes.map(c => `
        <tr>
          <td><strong>${c.class_code}</strong></td>
          <td>${c.class_name}</td>
          <td>${c.student_count}</td>
          <td>${c.session_count}</td>
          <td>${c.violation_count}</td>
          <td>${formatSec(c.focus_sec)}</td>
          <td><span class="badge ${c.focus_percent >= 80 ? 'badge-green' : (c.focus_percent >= 60 ? 'badge-amber' : 'badge-red')}">${c.focus_percent}%</span></td>
        </tr>
      `).join('');
    }

    // Bảng sinh viên
    const sBody = document.getElementById('studentTableBody');
    if (!data.students.length) {
      sBody.innerHTML = '<tr><td colspan="9" style="color:#64748b;">Chưa có dữ liệu sinh viên trong khoảng thời gian này.</td></tr>';
    } else {
      sBody.innerHTML = data.students.map(r => `
        <tr>
          <td><strong>${r.student_id}</strong></td>
          <td>${r.full_name}</td>
          <td>${r.class_code}</td>
          <td>${r.sessions_attended}</td>
          <td>${formatSec(r.focus_sec)}</td>
          <td>${formatSec(r.distract_sec)}</td>
          <td><strong>${r.violation_count}</strong> <span style="color:#64748b;">(${r.pitch_count} / ${r.yaw_count} / ${r.both_count})</span></td>
          <td><span class="badge ${r.focus_percent >= 80 ? 'badge-green' : (r.focus_percent >= 60 ? 'badge-amber' : 'badge-red')}">${r.focus_percent}%</span></td>
          <td><a href="evidence.php?student_id=${encodeURIComponent(r.student_id)}" style="color:#1d4ed8;">Xem ảnh</a></td>
        </tr>
      `).join('');
    }

    // Bảng lịch sử buổi học (Phiên)
    const seBody = document.getElementById('sessionTableBody');
    if (!data.sessions || !data.sessions.length) {
      seBody.innerHTML = '<tr><td colspan="8" style="color:#64748b;">Chưa có buổi học nào trong khoảng thời gian này.</td></tr>';
    } else {
      seBody.innerHTML = data.sessions.map(se => {
        const pctBadge = se.focus_percent === null
          ? '<span class="badge badge-gray">Không có SV</span>'
          : `<span class="badge ${se.focus_percent >= 80 ? 'badge-green' : (se.focus_percent >= 60 ? 'badge-amber' : 'badge-red')}">${se.focus_percent}%</span>`;
        const timeStr = `${se.start_time.slice(0, 16)} → ${se.end_time ? se.end_time.slice(11, 16) : 'Đang chạy'}`;
        return `
          <tr>
            <td><strong>#${se.id}</strong></td>
            <td>${se.subject_name}</td>
            <td>${se.class_code}</td>
            <td style="white-space:nowrap;">${timeStr}</td>
            <td>${se.student_count}</td>
            <td>${se.violation_count}</td>
            <td>${pctBadge}</td>
            <td>
              <button class="btn btn-sm" style="color:#dc2626;" onclick="deleteSession(${se.id})">Xóa</button>
            </td>
          </tr>
        `;
      }).join('');
    }

    // Vẽ biểu đồ nếu Chart.js sẵn sàng
    if (typeof Chart !== 'undefined') {
      if (trendChart) trendChart.destroy();
      trendChart = new Chart(document.getElementById('trendChart'), {
        type: 'line',
        data: {
          labels: data.trend.map(t => t.label),
          datasets: [{
            label: '% Tập trung',
            data: data.trend.map(t => t.focus_percent),
            borderColor: '#1d4ed8',
            backgroundColor: 'rgba(29, 78, 216, 0.08)',
            fill: true,
            tension: 0.25,
          }]
        },
        options: {
          plugins: { legend: { display: false } },
          scales: { y: { min: 0, max: 100 } }
        }
      });

      if (studentChart) studentChart.destroy();
      const topS = data.students.slice(0, 10);
      studentChart = new Chart(document.getElementById('studentChart'), {
        type: 'bar',
        data: {
          labels: topS.map(r => r.full_name),
          datasets: [{
            label: 'Số lần vi phạm',
            data: topS.map(r => r.violation_count),
            backgroundColor: '#2563eb',
            borderRadius: 5,
          }]
        },
        options: {
          plugins: { legend: { display: false } },
          scales: { y: { beginAtZero: true, ticks: { precision: 0 } } }
        }
      });
    }
  } catch (e) {
    console.error(e);
  }
}

async function deleteSession(id) {
  if (!confirm(`Xóa buổi học #${id} cùng toàn bộ điểm danh và ảnh bằng chứng của buổi này?`)) return;
  try {
    await fetchJson('api/sessions.php?id=' + id, { method: 'DELETE' });
    loadStats();
  } catch (e) {
    alert('Không xóa được buổi học: ' + e.message);
  }
}

async function cleanEmptySessions() {
  if (!confirm('Xóa tất cả các buổi học đã kết thúc nhưng không có sinh viên nào điểm danh?')) return;
  try {
    const res = await fetchJson('api/sessions.php?empty=1', { method: 'DELETE' });
    alert(`Đã dọn ${res.deleted_count} buổi trống.`);
    loadStats();
  } catch (e) {
    alert('Lỗi dọn buổi trống: ' + e.message);
  }
}

togglePeriodInputs();
loadStats();
</script>

<?php render_footer(); ?>
