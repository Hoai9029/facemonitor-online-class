<?php
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/includes/layout.php';

$pdo = get_pdo();
$classes = $pdo->query("SELECT * FROM classes ORDER BY id ASC")->fetchAll();
$settings = $pdo->query("SELECT * FROM settings WHERE id = 1")->fetch();

render_header('live', 'Giám sát trực tiếp');
?>

<div class="page-header">
  <div>
    <h1 class="page-title">Giám sát tập trung &amp; Điểm danh trực tiếp</h1>
    <p class="page-desc">Nhận diện sinh viên qua webcam, tự động điểm danh, đo góc tư thế đầu và chụp ảnh bằng chứng khi mất tập trung.</p>
  </div>
  <div class="form-row">
    <button class="btn" id="btnPreview" onclick="toggleCamera()">Bật xem trước Camera</button>
    <button class="btn" id="btnCalibrate" onclick="calibratePose()">Lấy mốc nhìn thẳng (C)</button>
  </div>
</div>

<div id="liveNotice" class="notice" style="display:none;"></div>

<div class="card" style="margin-bottom: 18px;">
  <div class="form-row" style="justify-content: space-between;">
    <div class="form-row">
      <label style="font-size:13px; color:#475569;">Lớp:</label>
      <select id="sessionClass" class="select">
        <option value="">Tất cả lớp</option>
        <?php foreach ($classes as $c): ?>
          <option value="<?= (int)$c['id'] ?>"><?= h($c['class_code'] . ' — ' . $c['class_name']) ?></option>
        <?php endforeach; ?>
      </select>
      <input type="text" id="sessionSubject" class="input" style="width:240px;" placeholder="Tên môn học / buổi học..." value="Buổi học giám sát">
    </div>
    <div class="form-row">
      <span id="sessionBadge" class="badge badge-gray">Chưa bắt đầu buổi học</span>
      <button class="btn btn-primary" id="btnStartSession" onclick="startSession()">Bắt đầu buổi học</button>
      <button class="btn btn-danger" id="btnStopSession" onclick="stopSession()" style="display:none;">Kết thúc buổi học</button>
    </div>
  </div>
</div>

<div class="grid-2">
  <div>
    <div class="card" style="padding: 12px;">
      <div class="video-wrap" id="videoWrap">
        <div class="video-placeholder" id="videoPlaceholder">
          Camera đang tắt.<br>
          Bấm <strong>Bắt đầu buổi học</strong> hoặc <strong>Bật xem trước Camera</strong> để kết nối luồng AI.
        </div>
        <img id="videoStream" src="" alt="Webcam AI" style="display:none;">
      </div>
      <div class="form-row" style="justify-content: space-between; margin-top: 10px; font-size: 12px; color: #64748b;">
        <span>Ngưỡng hiện tại: Yaw &gt; <?= h($settings['yaw_threshold']) ?>° | Pitch &gt; <?= h($settings['pitch_threshold']) ?>° | Liên tục ≥ <?= h($settings['distract_seconds']) ?>s</span>
        <span id="liveFps">FPS: --</span>
      </div>
    </div>

    <div class="card" style="margin-top: 16px;">
      <h2 class="card-title">
        <span>Khuôn mặt đang trong khung hình</span>
        <span id="faceCount" class="badge badge-blue">0</span>
      </h2>
      <div id="liveFacesBox" class="list-item-meta">Chưa phát hiện khuôn mặt nào.</div>
    </div>
  </div>

  <div>
    <div class="card" style="margin-bottom: 16px;">
      <h2 class="card-title">
        <span>Điểm danh tự động trong buổi</span>
        <span id="attCount" class="badge badge-green">0 có mặt</span>
      </h2>
      <div id="attList">
        <div class="list-item-meta">Bắt đầu buổi học để tự động điểm danh khi sinh viên vào khung hình.</div>
      </div>
    </div>

    <div class="card">
      <h2 class="card-title">
        <span>Vi phạm vừa ghi nhận</span>
        <a href="evidence.php" style="font-size:12px; color:#1d4ed8; font-weight:500;">Xem tất cả</a>
      </h2>
      <div id="vioList">
        <div class="list-item-meta">Chưa có vi phạm nào trong buổi này.</div>
      </div>
    </div>
  </div>
</div>

<div class="modal" id="imgModal" onclick="this.classList.remove('open')">
  <div class="modal-box" onclick="event.stopPropagation()">
    <div class="modal-head">
      <span id="modalTitle">Ảnh bằng chứng</span>
      <button class="btn btn-sm" onclick="document.getElementById('imgModal').classList.remove('open')">Đóng</button>
    </div>
    <div class="modal-body">
      <img id="modalImg" src="" alt="Bằng chứng">
    </div>
  </div>
</div>

<script>
let cameraOn = false;
let sessionActive = false;

function setVideoVisible(on) {
  cameraOn = on;
  const img = document.getElementById('videoStream');
  const ph = document.getElementById('videoPlaceholder');
  const btn = document.getElementById('btnPreview');
  if (on) {
    img.src = `${AI_API}/video_feed?t=${Date.now()}`;
    img.style.display = 'block';
    ph.style.display = 'none';
    btn.textContent = 'Tắt Camera';
  } else {
    img.src = '';
    img.style.display = 'none';
    ph.style.display = 'block';
    btn.textContent = 'Bật xem trước Camera';
  }
}

async function toggleCamera() {
  try {
    if (!cameraOn) {
      await fetchJson(`${AI_API}/api/camera/start`, { method: 'POST' });
      setVideoVisible(true);
      showNotice('liveNotice', 'Đã bật camera xem trước.', 'info');
    } else {
      await fetchJson(`${AI_API}/api/camera/stop`, { method: 'POST' });
      setVideoVisible(false);
      showNotice('liveNotice', 'Đã tắt camera.', 'info');
    }
  } catch (e) {
    showNotice('liveNotice', 'Không kết nối được AI Server (chạy start_ai.bat trước): ' + e.message, 'error');
  }
}

async function startSession() {
  try {
    const classVal = document.getElementById('sessionClass').value;
    const subject = document.getElementById('sessionSubject').value.trim() || 'Buổi học';
    const res = await fetchJson(`${AI_API}/api/session/start`, {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ class_id: classVal ? Number(classVal) : null, subject_name: subject })
    });
    setVideoVisible(true);
    sessionActive = true;
    showNotice('liveNotice', `Đã bắt đầu buổi học #${res.session_id} lúc ${res.start_time}. Hệ thống đang tự động điểm danh và theo dõi tập trung.`, 'success');
    pollLiveState();
  } catch (e) {
    showNotice('liveNotice', 'Không bắt đầu được buổi học: ' + e.message, 'error');
  }
}

async function stopSession() {
  try {
    const res = await fetchJson(`${AI_API}/api/session/stop`, { method: 'POST' });
    sessionActive = false;
    showNotice('liveNotice', `Đã kết thúc và lưu dữ liệu buổi học #${res.ended_session_id}. Bạn có thể xem báo cáo ở mục Thống kê.`, 'success');
    pollLiveState();
  } catch (e) {
    showNotice('liveNotice', 'Lỗi khi kết thúc buổi học: ' + e.message, 'error');
  }
}

async function calibratePose() {
  try {
    const res = await fetchJson(`${AI_API}/api/calibrate`, { method: 'POST' });
    if (res.ok) {
      const names = Object.entries(res.calibrated).map(([id, v]) => `${id} (${v.pitch0}°, ${v.yaw0}°)`).join(', ');
      showNotice('liveNotice', 'Đã lấy mốc nhìn thẳng cho: ' + names, 'success');
    } else {
      showNotice('liveNotice', res.message || 'Chưa nhận diện được sinh viên nào.', 'error');
    }
  } catch (e) {
    showNotice('liveNotice', 'Lỗi lấy mốc: ' + e.message, 'error');
  }
}

function openEvidence(src, title) {
  document.getElementById('modalImg').src = src;
  document.getElementById('modalTitle').textContent = title;
  document.getElementById('imgModal').classList.add('open');
}

async function pollLiveState() {
  try {
    const st = await fetchJson(`${AI_API}/api/live_state`);
    document.getElementById('liveFps').textContent = `FPS: ${st.fps} (${st.device})`;

    if (st.camera_active && !cameraOn) {
      setVideoVisible(true);
    }

    const badge = document.getElementById('sessionBadge');
    const btnStart = document.getElementById('btnStartSession');
    const btnStop = document.getElementById('btnStopSession');
    if (st.session) {
      sessionActive = true;
      badge.className = 'badge badge-green';
      badge.textContent = `Đang giám sát • Phiên #${st.session.id}`;
      btnStart.style.display = 'none';
      btnStop.style.display = 'inline-flex';
    } else {
      sessionActive = false;
      badge.className = 'badge badge-gray';
      badge.textContent = 'Chưa bắt đầu buổi học';
      btnStart.style.display = 'inline-flex';
      btnStop.style.display = 'none';
    }

    // Khuôn mặt trong khung hình
    document.getElementById('faceCount').textContent = st.faces.length;
    const fBox = document.getElementById('liveFacesBox');
    if (!st.faces.length) {
      fBox.innerHTML = '<div class="list-item-meta">Chưa phát hiện khuôn mặt nào.</div>';
    } else {
      fBox.innerHTML = st.faces.map(f => `
        <div class="list-item">
          <div class="list-item-top">
            <strong>${f.student_id ? f.student_id + ' — ' : ''}${f.full_name}</strong>
            <span class="badge ${f.is_distracted ? 'badge-red' : 'badge-green'}">
              ${f.is_distracted ? 'Mất tập trung' : 'Tập trung'}
            </span>
          </div>
          <div class="list-item-meta">
            Cosine: ${f.cosine} | P:${f.pitch}° Y:${f.yaw}° R:${f.roll}° | Lệch dP:${f.dp}° dY:${f.dy}° ${f.calibrated ? '(Đã lấy mốc)' : ''}
          </div>
        </div>
      `).join('');
    }

    // Danh sách điểm danh
    document.getElementById('attCount').textContent = `${st.attendance.length} có mặt`;
    const aBox = document.getElementById('attList');
    if (!st.attendance.length) {
      aBox.innerHTML = '<div class="list-item-meta">Chưa có sinh viên nào được điểm danh trong phiên này.</div>';
    } else {
      aBox.innerHTML = st.attendance.map(a => `
        <div class="list-item">
          <div class="list-item-top">
            <strong>${a.student_id} — ${a.full_name}</strong>
            <span class="badge ${a.focus_percent >= 80 ? 'badge-green' : (a.focus_percent >= 60 ? 'badge-amber' : 'badge-red')}">
              ${a.focus_percent}% tập trung
            </span>
          </div>
          <div class="list-item-meta">
            Vào lúc: ${a.check_in_time.slice(11)} | Tập trung: ${formatSec(a.total_focus_sec)} | Vi phạm: <strong>${a.violation_count} lần</strong>
          </div>
        </div>
      `).join('');
    }

    // Vi phạm gần nhất
    const vBox = document.getElementById('vioList');
    if (!st.recent_violations.length) {
      vBox.innerHTML = '<div class="list-item-meta">Chưa có vi phạm nào trong buổi này.</div>';
    } else {
      vBox.innerHTML = st.recent_violations.slice(0, 6).map(v => `
        <div class="list-item">
          <div class="list-item-top">
            <strong>${v.student_id} — ${v.full_name}</strong>
            <span class="badge badge-red">${vtypeLabel(v.violation_type)}</span>
          </div>
          <div class="list-item-meta" style="display:flex; justify-content:space-between; align-items:center;">
            <span>${v.start_time.slice(11)} • Kéo dài ${v.duration_sec}s</span>
            ${v.evidence_image ? `<a href="javascript:void(0)" style="color:#1d4ed8;" onclick="openEvidence('${v.evidence_image}', '${v.student_id} - ${v.full_name} (${v.start_time})')">Xem ảnh</a>` : ''}
          </div>
        </div>
      `).join('');
    }
  } catch (e) {
    // AI chưa chạy
  }
}

document.addEventListener('keydown', (e) => {
  if ((e.key === 'c' || e.key === 'C') && document.activeElement.tagName !== 'INPUT') {
    calibratePose();
  }
});

pollLiveState();
setInterval(pollLiveState, 1200);
</script>

<?php render_footer(); ?>
