// assets/app.js - Hàm tiện ích dùng chung cho toàn bộ trang
const AI_API = 'http://127.0.0.1:8000';

async function fetchJson(url, options = {}) {
  const res = await fetch(url, options);
  const text = await res.text();
  let data = null;
  try {
    data = JSON.parse(text);
  } catch (e) {
    throw new Error('Phản hồi không hợp lệ từ máy chủ');
  }
  if (!res.ok) {
    throw new Error(data.detail || data.error || 'Yêu cầu thất bại');
  }
  return data;
}

function showNotice(elId, msg, type = 'info') {
  const el = document.getElementById(elId);
  if (!el) return;
  el.className = 'notice ' + type;
  el.textContent = msg;
  el.style.display = 'block';
}

function formatSec(sec) {
  sec = Math.round(Number(sec) || 0);
  const m = Math.floor(sec / 60);
  const s = sec % 60;
  return m > 0 ? `${m}p ${s}s` : `${s}s`;
}

function vtypeLabel(t) {
  if (t === 'pitch') return 'Cúi/Ngẩng đầu';
  if (t === 'yaw') return 'Quay trái/phải';
  return 'Cúi & Quay đầu';
}

async function checkAiHealth() {
  const dot = document.getElementById('aiDot');
  const txt = document.getElementById('aiStatusText');
  if (!dot || !txt) return;
  try {
    const h = await fetchJson(`${AI_API}/api/health`);
    dot.className = 'ai-dot online';
    txt.textContent = `AI trực tuyến (${h.device})`;
  } catch (e) {
    dot.className = 'ai-dot offline';
    txt.textContent = 'AI chưa chạy (port 8000)';
  }
}

document.addEventListener('DOMContentLoaded', () => {
  checkAiHealth();
  setInterval(checkAiHealth, 5000);
});
