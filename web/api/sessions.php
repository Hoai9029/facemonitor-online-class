<?php
require_once __DIR__ . '/../config.php';
$pdo = get_pdo();
$method = $_SERVER['REQUEST_METHOD'];

if ($method === 'DELETE' || ($method === 'POST' && (($_POST['_method'] ?? '') === 'DELETE'))) {
    // Tùy chọn dọn nhanh tất cả buổi trống (0 sinh viên điểm danh và đã kết thúc)
    if (isset($_GET['empty']) && $_GET['empty'] === '1') {
        $stmt = $pdo->query("
            DELETE FROM sessions
            WHERE status = 'ended'
              AND id NOT IN (SELECT DISTINCT session_id FROM attendance)
        ");
        json_response(['ok' => true, 'deleted_count' => $stmt->rowCount()]);
    }

    $input = json_decode(file_get_contents('php://input'), true) ?: $_POST;
    $id = (int)($_GET['id'] ?? $input['id'] ?? 0);
    if ($id <= 0) {
        json_response(['ok' => false, 'error' => 'Thiếu ID buổi học'], 400);
    }

    // Xóa ảnh bằng chứng của buổi này trên ổ đĩa trước khi xóa cascade
    $stmtEv = $pdo->prepare("SELECT evidence_image FROM violations WHERE session_id = ?");
    $stmtEv->execute([$id]);
    foreach ($stmtEv->fetchAll() as $row) {
        if (!empty($row['evidence_image'])) {
            $rel = str_replace('\\', '/', $row['evidence_image']);
            if (strpos($rel, 'uploads/evidence/') === 0 && strpos($rel, '..') === false) {
                $full = __DIR__ . '/../' . $rel;
                if (is_file($full)) {
                    @unlink($full);
                }
            }
        }
    }

    $pdo->prepare("DELETE FROM sessions WHERE id = ?")->execute([$id]);
    json_response(['ok' => true, 'deleted_id' => $id]);
}

json_response(['ok' => false, 'error' => 'Method not allowed'], 405);
