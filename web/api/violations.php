<?php
require_once __DIR__ . '/../config.php';
$pdo = get_pdo();
$method = $_SERVER['REQUEST_METHOD'];

if ($method === 'DELETE' || ($method === 'POST' && (($_POST['_method'] ?? '') === 'DELETE'))) {
    $input = json_decode(file_get_contents('php://input'), true) ?: $_POST;
    $id = (int)($_GET['id'] ?? $input['id'] ?? 0);
    if ($id <= 0) {
        json_response(['ok' => false, 'error' => 'Thiếu ID vi phạm cần xóa'], 400);
    }

    $stmt = $pdo->prepare("SELECT id, session_id, student_id, evidence_image FROM violations WHERE id = ?");
    $stmt->execute([$id]);
    $vio = $stmt->fetch();
    if (!$vio) {
        json_response(['ok' => false, 'error' => 'Không tìm thấy bản ghi vi phạm'], 404);
    }

    // Xóa file ảnh trên ổ đĩa nếu nằm trong uploads/evidence/
    if (!empty($vio['evidence_image'])) {
        $rel = str_replace('\\', '/', $vio['evidence_image']);
        if (strpos($rel, 'uploads/evidence/') === 0 && strpos($rel, '..') === false) {
            $fullPath = __DIR__ . '/../' . $rel;
            if (is_file($fullPath)) {
                @unlink($fullPath);
            }
        }
    }

    $pdo->prepare("DELETE FROM violations WHERE id = ?")->execute([$id]);
    $pdo->prepare("
        UPDATE attendance
        SET violation_count = GREATEST(violation_count - 1, 0)
        WHERE session_id = ? AND student_id = ?
    ")->execute([$vio['session_id'], $vio['student_id']]);

    json_response(['ok' => true, 'deleted_id' => $id]);
}

json_response(['ok' => false, 'error' => 'Method not allowed'], 405);
