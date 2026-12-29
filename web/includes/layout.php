<?php
// web/includes/layout.php - Khung giao diện chung (Sidebar + Topbar tối giản)
function render_header(string $active, string $pageTitle, string $topRightHtml = ''): void {
?>
<!DOCTYPE html>
<html lang="vi">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title><?= h($pageTitle) ?> — FaceMonitor</title>
  <link rel="stylesheet" href="assets/style.css">
  <script src="assets/app.js"></script>
</head>
<body>
<div class="app-shell">
  <aside class="sidebar">
    <div class="brand">
      <div class="brand-mark">FM</div>
      <div>
        <div class="brand-title">FaceMonitor</div>
        <div class="brand-sub">Giám sát &amp; Điểm danh</div>
      </div>
    </div>

    <div class="nav-section">
      <div class="nav-label">Giám sát</div>
      <a class="nav-item <?= $active === 'live' ? 'active' : '' ?>" href="index.php">
        <svg viewBox="0 0 24 24"><rect x="2" y="4" width="20" height="14" rx="2"/><path d="M8 21h8M12 18v3"/></svg>
        <span>Giám sát trực tiếp</span>
      </a>
      <a class="nav-item <?= $active === 'stats' ? 'active' : '' ?>" href="stats.php">
        <svg viewBox="0 0 24 24"><path d="M4 19h16M7 16V9M12 16V5M17 16v-4"/></svg>
        <span>Thống kê &amp; Báo cáo</span>
      </a>
      <a class="nav-item <?= $active === 'evidence' ? 'active' : '' ?>" href="evidence.php">
        <svg viewBox="0 0 24 24"><rect x="3" y="5" width="18" height="14" rx="2"/><circle cx="9" cy="10" r="1.5"/><path d="M21 16l-5-5-4 4-2-2-5 5"/></svg>
        <span>Ảnh bằng chứng</span>
      </a>
    </div>

    <div class="nav-section">
      <div class="nav-label">Quản lý</div>
      <a class="nav-item <?= $active === 'students' ? 'active' : '' ?>" href="students.php">
        <svg viewBox="0 0 24 24"><circle cx="9" cy="8" r="3.5"/><path d="M2.5 19c.8-3.2 3.3-5 6.5-5s5.7 1.8 6.5 5"/><path d="M16 11h5M18.5 8.5v5"/></svg>
        <span>Lớp &amp; Sinh viên</span>
      </a>
      <a class="nav-item <?= $active === 'settings' ? 'active' : '' ?>" href="settings.php">
        <svg viewBox="0 0 24 24"><circle cx="12" cy="12" r="3"/><path d="M19.4 15a1.7 1.7 0 0 0 .3 1.8l.1.1a2 2 0 1 1-2.8 2.8l-.1-.1a1.7 1.7 0 0 0-1.8-.3 1.7 1.7 0 0 0-1 1.5V21a2 2 0 1 1-4 0v-.1a1.7 1.7 0 0 0-1-1.5 1.7 1.7 0 0 0-1.8.3l-.1.1a2 2 0 1 1-2.8-2.8l.1-.1a1.7 1.7 0 0 0 .3-1.8 1.7 1.7 0 0 0-1.5-1H3a2 2 0 1 1 0-4h.1a1.7 1.7 0 0 0 1.5-1 1.7 1.7 0 0 0-.3-1.8l-.1-.1a2 2 0 1 1 2.8-2.8l.1.1a1.7 1.7 0 0 0 1.8.3h.1a1.7 1.7 0 0 0 1-1.5V3a2 2 0 1 1 4 0v.1a1.7 1.7 0 0 0 1 1.5 1.7 1.7 0 0 0 1.8-.3l.1-.1a2 2 0 1 1 2.8 2.8l-.1.1a1.7 1.7 0 0 0-.3 1.8v.1a1.7 1.7 0 0 0 1.5 1H21a2 2 0 1 1 0 4h-.1a1.7 1.7 0 0 0-1.5 1z"/></svg>
        <span>Cài đặt ngưỡng</span>
      </a>
    </div>

    <div class="sidebar-footer">
      <span id="aiDot" class="ai-dot"></span>
      <span id="aiStatusText">Đang kiểm tra AI...</span>
    </div>
  </aside>

  <div class="main-area">
    <header class="topbar">
      <div class="topbar-left">
        <span>Hệ thống nhận diện &amp; theo dõi tập trung sinh viên</span>
      </div>
      <div class="topbar-right">
        <?= $topRightHtml ?>
      </div>
    </header>
    <main class="content">
<?php
}

function render_footer(): void {
?>
    </main>
  </div>
</div>
</body>
</html>
<?php
}
