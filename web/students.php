<?php
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/includes/layout.php';

render_header('students', 'Quản lý Lớp & Sinh viên');
?>

<div class="page-header">
  <div>
    <h1 class="page-title">Quản lý Lớp &amp; Đăng ký khuôn mặt Sinh viên</h1>
    <p class="page-desc">Thêm lớp học, chụp và đăng ký khuôn mặt sinh viên trực tiếp từ webcam (tự động đồng bộ vào MySQL và AI).</p>
  </div>
</div>

<div id="stuNotice" class="notice" style="display:none;"></div>

<div class="grid-2">
  <div>
    <div class="card" style="margin-bottom: 18px;">
      <h2 class="card-title">
        <span>Đăng ký khuôn mặt sinh viên mới</span>
        <button class="btn btn-sm" id="btnRegCam" onclick="toggleRegCam()">Bật Camera</button>
      </h2>
      <div class="grid-equal" style="align-items: start;">
        <div>
          <div class="form-group">
            <label>Mã sinh viên (MSSV)</label>
            <input type="text" id="regSid" class="input" placeholder="Ví dụ: 4651050133">
          </div>
          <div class="form-group">
            <label>Họ và tên (nên nhập không dấu)</label>
            <input type="text" id="regName" class="input" placeholder="Ví dụ: Truong Nguyen Tuan Kiet">
          </div>
          <div class="form-group">
            <label>Thuộc lớp</label>
            <select id="regClass" class="select"></select>
          </div>
          <button class="btn btn-primary" style="width:100%;" onclick="registerFace()">Chụp &amp; Đăng ký khuôn mặt</button>
          <div class="help-text">Đảm bảo chỉ có đúng 1 khuôn mặt nhìn thẳng vào webcam khi bấm đăng ký.</div>
        </div>
        <div class="video-wrap" style="aspect-ratio:4/3;">
          <div id="regPh" class="video-placeholder">Bấm "Bật Camera" để xem trước khung hình đăng ký.</div>
          <img id="regStream" src="" alt="Camera đăng ký" style="display:none;">
        </div>
      </div>
    </div>

    <div class="card">
      <h2 class="card-title">
        <span>Danh sách sinh viên đã đăng ký</span>
        <span id="stuTotal" class="badge badge-blue">0 sinh viên</span>
      </h2>
      <div class="table-wrap">
        <table>
          <thead>
            <tr>
              <th>MSSV</th>
              <th>Họ tên</th>
              <th>Lớp</th>
              <th>Ngày đăng ký</th>
              <th>Thao tác</th>
            </tr>
          </thead>
          <tbody id="stuTableBody">
            <tr><td colspan="5" style="color:#64748b;">Đang tải...</td></tr>
          </tbody>
        </table>
      </div>
    </div>
  </div>

  <div>
    <div class="card" style="margin-bottom: 18px;">
      <h2 class="card-title">Thêm lớp học mới</h2>
      <div class="form-group">
        <label>Mã lớp</label>
        <input type="text" id="clsCode" class="input" placeholder="Ví dụ: CNTT-K46B">
      </div>
      <div class="form-group">
        <label>Tên lớp</label>
        <input type="text" id="clsName" class="input" placeholder="Ví dụ: Công nghệ Thông tin K46B">
      </div>
      <button class="btn btn-primary" style="width:100%;" onclick="addClass()">Thêm lớp</button>
    </div>

    <div class="card">
      <h2 class="card-title">Danh sách lớp</h2>
      <div id="classListBox" class="list-item-meta">Đang tải...</div>
    </div>
  </div>
</div>

<div class="modal" id="editStuModal" onclick="this.classList.remove('open')">
  <div class="modal-box" style="max-width:460px;" onclick="event.stopPropagation()">
    <div class="modal-head">
      <span>Chỉnh sửa thông tin sinh viên</span>
      <button class="btn btn-sm" onclick="document.getElementById('editStuModal').classList.remove('open')">Đóng</button>
    </div>
    <div class="modal-body" style="text-align:left;">
      <input type="hidden" id="editOldSid">
      <div class="form-group">
        <label>Mã sinh viên (MSSV)</label>
        <input type="text" id="editSid" class="input">
      </div>
      <div class="form-group">
        <label>Họ và tên</label>
        <input type="text" id="editName" class="input">
      </div>
      <div class="form-group">
        <label>Thuộc lớp</label>
        <select id="editClass" class="select"></select>
      </div>
      <div class="form-row" style="justify-content:flex-end; margin-top:16px;">
        <button class="btn" onclick="document.getElementById('editStuModal').classList.remove('open')">Hủy</button>
        <button class="btn btn-primary" onclick="saveStudentEdit()">Lưu thay đổi</button>
      </div>
    </div>
  </div>
</div>

<script>
let regCamOn = false;
let allClasses = [];
let allStudents = [];

async function toggleRegCam() {
  try {
    const img = document.getElementById('regStream');
    const ph = document.getElementById('regPh');
    const btn = document.getElementById('btnRegCam');
    if (!regCamOn) {
      await fetchJson(`${AI_API}/api/camera/start`, { method: 'POST' });
      img.src = `${AI_API}/video_feed?t=${Date.now()}`;
      img.style.display = 'block';
      ph.style.display = 'none';
      btn.textContent = 'Tắt Camera';
      regCamOn = true;
    } else {
      await fetchJson(`${AI_API}/api/camera/stop`, { method: 'POST' });
      img.src = '';
      img.style.display = 'none';
      ph.style.display = 'block';
      btn.textContent = 'Bật Camera';
      regCamOn = false;
    }
  } catch (e) {
    showNotice('stuNotice', 'Chưa bật AI Server (chạy start_ai.bat): ' + e.message, 'error');
  }
}

async function loadClasses() {
  const data = await fetchJson('api/classes.php');
  allClasses = data.classes;

  const sel = document.getElementById('regClass');
  sel.innerHTML = '<option value="">-- Chưa phân lớp --</option>' +
    allClasses.map(c => `<option value="${c.id}">${c.class_code} — ${c.class_name}</option>`).join('');

  const box = document.getElementById('classListBox');
  if (!allClasses.length) {
    box.innerHTML = '<div class="list-item-meta">Chưa có lớp nào.</div>';
  } else {
    box.innerHTML = allClasses.map(c => `
      <div class="list-item">
        <div class="list-item-top">
          <strong>${c.class_code}</strong>
          <span class="badge badge-gray">${c.student_count} SV</span>
        </div>
        <div class="list-item-meta" style="display:flex; justify-content:space-between; align-items:center;">
          <span>${c.class_name}</span>
          <a href="javascript:void(0)" style="color:#dc2626;" onclick="deleteClass(${c.id})">Xóa</a>
        </div>
      </div>
    `).join('');
  }
}

async function loadStudents() {
  const data = await fetchJson('api/students.php');
  allStudents = data.students;
  document.getElementById('stuTotal').textContent = `${allStudents.length} sinh viên`;
  const body = document.getElementById('stuTableBody');
  if (!allStudents.length) {
    body.innerHTML = '<tr><td colspan="5" style="color:#64748b;">Chưa có sinh viên nào.</td></tr>';
    return;
  }
  body.innerHTML = allStudents.map(s => `
    <tr>
      <td><strong>${s.student_id}</strong></td>
      <td>${s.full_name}</td>
      <td>${s.class_code || '<span style="color:#94a3b8;">Chưa phân lớp</span>'}</td>
      <td>${(s.created_at || '').slice(0, 10)}</td>
      <td style="white-space:nowrap;">
        <button class="btn btn-sm" style="margin-right:4px;" onclick="openEditStudent('${s.student_id}')">Sửa</button>
        <button class="btn btn-sm" style="color:#dc2626;" onclick="deleteStudent('${s.student_id}')">Xóa</button>
      </td>
    </tr>
  `).join('');
}

function openEditStudent(sid) {
  const s = allStudents.find(x => x.student_id === sid);
  if (!s) return;
  document.getElementById('editOldSid').value = s.student_id;
  document.getElementById('editSid').value = s.student_id;
  document.getElementById('editName').value = s.full_name;
  const sel = document.getElementById('editClass');
  sel.innerHTML = '<option value="">-- Chưa phân lớp --</option>' +
    allClasses.map(c => `<option value="${c.id}" ${Number(s.class_id) === Number(c.id) ? 'selected' : ''}>${c.class_code} — ${c.class_name}</option>`).join('');
  document.getElementById('editStuModal').classList.add('open');
}

async function saveStudentEdit() {
  try {
    const oldSid = document.getElementById('editOldSid').value;
    const newSid = document.getElementById('editSid').value.trim();
    const newName = document.getElementById('editName').value.trim();
    const cls = document.getElementById('editClass').value;
    if (!newSid || !newName) {
      showNotice('stuNotice', 'Mã sinh viên và họ tên không được để trống.', 'error');
      return;
    }
    await fetchJson('api/students.php', {
      method: 'PUT',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({
        old_student_id: oldSid,
        student_id: newSid,
        full_name: newName,
        class_id: cls === '' ? '' : Number(cls)
      })
    });
    try { await fetchJson(`${AI_API}/api/reload`, { method: 'POST' }); } catch (e) {}
    document.getElementById('editStuModal').classList.remove('open');
    showNotice('stuNotice', `Đã cập nhật thông tin sinh viên ${newSid} — ${newName}.`, 'success');
    await loadClasses();
    await loadStudents();
  } catch (e) {
    showNotice('stuNotice', 'Cập nhật thất bại: ' + e.message, 'error');
  }
}

async function addClass() {
  try {
    await fetchJson('api/classes.php', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({
        class_code: document.getElementById('clsCode').value,
        class_name: document.getElementById('clsName').value
      })
    });
    document.getElementById('clsCode').value = '';
    document.getElementById('clsName').value = '';
    showNotice('stuNotice', 'Đã thêm lớp học thành công.', 'success');
    await loadClasses();
  } catch (e) {
    showNotice('stuNotice', e.message, 'error');
  }
}

async function deleteClass(id) {
  if (!confirm('Xóa lớp này? (Sinh viên trong lớp sẽ chuyển về chưa phân lớp)')) return;
  await fetchJson('api/classes.php?id=' + id, { method: 'DELETE' });
  await loadClasses();
  await loadStudents();
}

async function registerFace() {
  try {
    const sid = document.getElementById('regSid').value.trim();
    const name = document.getElementById('regName').value.trim();
    const cls = document.getElementById('regClass').value;
    if (!sid || !name) {
      showNotice('stuNotice', 'Vui lòng nhập đầy đủ MSSV và Họ tên.', 'error');
      return;
    }
    const res = await fetchJson(`${AI_API}/api/register_face`, {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ student_id: sid, full_name: name, class_id: cls ? Number(cls) : null })
    });
    showNotice('stuNotice', `Đã đăng ký khuôn mặt thành công cho ${res.student_id} — ${res.full_name}.`, 'success');
    document.getElementById('regSid').value = '';
    document.getElementById('regName').value = '';
    await loadClasses();
    await loadStudents();
  } catch (e) {
    showNotice('stuNotice', 'Đăng ký thất bại: ' + e.message, 'error');
  }
}

async function deleteStudent(sid) {
  if (!confirm(`Xóa sinh viên ${sid}?`)) return;
  await fetchJson('api/students.php?student_id=' + encodeURIComponent(sid), { method: 'DELETE' });
  try { await fetchJson(`${AI_API}/api/reload`, { method: 'POST' }); } catch (e) {}
  showNotice('stuNotice', `Đã xóa sinh viên ${sid}.`, 'info');
  await loadClasses();
  await loadStudents();
}

(async () => {
  await loadClasses();
  await loadStudents();
})();
</script>

<?php render_footer(); ?>
