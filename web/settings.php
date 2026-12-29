<?php
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/includes/layout.php';

$pdo = get_pdo();
$st = $pdo->query("SELECT * FROM settings WHERE id = 1")->fetch();

render_header('settings', 'Cài đặt ngưỡng giám sát');
?>

<div class="page-header">
  <div>
    <h1 class="page-title">Cài đặt ngưỡng nhận diện &amp; phát hiện mất tập trung</h1>
    <p class="page-desc">Tùy chỉnh thời gian quay đi liên tục, ngưỡng góc Pitch/Yaw và ngưỡng nhận diện. Thay đổi có hiệu lực ngay lập tức.</p>
  </div>
</div>

<div id="setNotice" class="notice" style="display:none;"></div>

<div class="card" style="max-width: 680px;">
  <div class="form-group">
    <label>Thời gian quay đi liên tục tính là 1 lần vi phạm (giây)</label>
    <input type="number" step="0.5" min="0.5" max="60" id="sDistractSec" class="input" value="<?= h($st['distract_seconds']) ?>">
    <div class="help-text">Ví dụ: đặt 2.0 giây nghĩa là sinh viên quay đi/cúi đầu liên tục từ 2 giây trở lên mới ghi nhận 1 lần vi phạm và chụp ảnh bằng chứng.</div>
  </div>

  <div class="form-group">
    <label>Thời gian xác nhận điểm danh tự động (giây)</label>
    <input type="number" step="0.5" min="0.2" max="10" id="sAttSec" class="input" value="<?= h($st['attendance_confirm_seconds']) ?>">
    <div class="help-text">Sinh viên xuất hiện liên tục trong khung hình đủ số giây này sẽ tự động được điểm danh "Có mặt".</div>
  </div>

  <div class="grid-equal">
    <div class="form-group">
      <label>Ngưỡng góc quay ngang Yaw (°)</label>
      <input type="number" step="1" min="5" max="80" id="sYaw" class="input" value="<?= h($st['yaw_threshold']) ?>">
      <div class="help-text">Mặc định: 30° (|dY| &gt; ngưỡng → mất tập trung).</div>
    </div>
    <div class="form-group">
      <label>Ngưỡng góc cúi / ngẩng Pitch (°)</label>
      <input type="number" step="1" min="5" max="80" id="sPitch" class="input" value="<?= h($st['pitch_threshold']) ?>">
      <div class="help-text">Mặc định: 20° (|dP| &gt; ngưỡng → mất tập trung).</div>
    </div>
  </div>

  <div class="form-group">
    <label>Ngưỡng độ tương đồng khuôn mặt Cosine (0.1 – 0.95)</label>
    <input type="number" step="0.01" min="0.1" max="0.95" id="sCosine" class="input" value="<?= h($st['cosine_threshold']) ?>">
    <div class="help-text">Mặc định: 0.45. Giá trị càng cao thì nhận diện càng chặt.</div>
  </div>

  <div class="form-row" style="margin-top: 18px;">
    <button class="btn btn-primary" onclick="saveSettings()">Lưu &amp; Áp dụng ngay</button>
    <button class="btn" onclick="resetDefaults()">Khôi phục mặc định</button>
  </div>
</div>

<script>
async function saveSettings() {
  try {
    const payload = {
      distract_seconds: Number(document.getElementById('sDistractSec').value),
      attendance_confirm_seconds: Number(document.getElementById('sAttSec').value),
      yaw_threshold: Number(document.getElementById('sYaw').value),
      pitch_threshold: Number(document.getElementById('sPitch').value),
      cosine_threshold: Number(document.getElementById('sCosine').value),
    };
    await fetchJson('api/settings.php', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify(payload)
    });
    let aiMsg = ' (AI Server sẽ tự áp dụng khi bật)';
    try {
      await fetchJson(`${AI_API}/api/reload`, { method: 'POST' });
      aiMsg = ' và đã đồng bộ trực tiếp sang AI Server!';
    } catch (e) {}
    showNotice('setNotice', 'Đã lưu cài đặt vào MySQL' + aiMsg, 'success');
  } catch (e) {
    showNotice('setNotice', 'Lỗi lưu cài đặt: ' + e.message, 'error');
  }
}

function resetDefaults() {
  document.getElementById('sDistractSec').value = 2.0;
  document.getElementById('sAttSec').value = 1.0;
  document.getElementById('sYaw').value = 30;
  document.getElementById('sPitch').value = 20;
  document.getElementById('sCosine').value = 0.45;
  saveSettings();
}
</script>

<?php render_footer(); ?>
