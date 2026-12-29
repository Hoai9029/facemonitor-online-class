<?php
require_once __DIR__ . '/../config.php';
$pdo = get_pdo();
$method = $_SERVER['REQUEST_METHOD'];

if ($method === 'GET') {
    $classId = isset($_GET['class_id']) && $_GET['class_id'] !== '' ? (int)$_GET['class_id'] : null;
    $sql = "
        SELECT s.student_id, s.full_name, s.class_id, s.created_at,
               c.class_code, c.class_name
        FROM students s
        LEFT JOIN classes c ON c.id = s.class_id
    ";
    $params = [];
    if ($classId !== null) {
        $sql .= " WHERE s.class_id = ?";
        $params[] = $classId;
    }
    $sql .= " ORDER BY s.student_id ASC";
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    json_response(['ok' => true, 'students' => $stmt->fetchAll()]);
}

$input = json_decode(file_get_contents('php://input'), true) ?: $_POST;

if ($method === 'PUT' || ($method === 'POST' && ($input['_method'] ?? '') === 'PUT')) {
    $oldSid = trim($input['old_student_id'] ?? $input['student_id'] ?? '');
    $newSid = trim($input['student_id'] ?? '');
    $name = trim($input['full_name'] ?? '');
    $classId = ($input['class_id'] ?? '') !== '' ? (int)$input['class_id'] : null;
    if ($oldSid === '' || $newSid === '' || $name === '') {
        json_response(['ok' => false, 'error' => 'Mã sinh viên và họ tên không được để trống'], 400);
    }
    try {
        if ($oldSid !== $newSid) {
            $chk = $pdo->prepare("SELECT COUNT(*) AS c FROM students WHERE student_id = ?");
            $chk->execute([$newSid]);
            if ((int)$chk->fetch()['c'] > 0) {
                json_response(['ok' => false, 'error' => 'Mã sinh viên mới đã tồn tại'], 400);
            }
        }
        $stmt = $pdo->prepare("UPDATE students SET student_id = ?, full_name = ?, class_id = ? WHERE student_id = ?");
        $stmt->execute([$newSid, $name, $classId, $oldSid]);
        json_response(['ok' => true, 'student_id' => $newSid, 'full_name' => $name, 'class_id' => $classId]);
    } catch (PDOException $e) {
        json_response(['ok' => false, 'error' => 'Không cập nhật được sinh viên: ' . $e->getMessage()], 400);
    }
}

if ($method === 'DELETE') {
    $sid = trim($_GET['student_id'] ?? $input['student_id'] ?? '');
    if ($sid === '') {
        json_response(['ok' => false, 'error' => 'Thiếu mã sinh viên'], 400);
    }
    $stmt = $pdo->prepare("DELETE FROM students WHERE student_id = ?");
    $stmt->execute([$sid]);
    json_response(['ok' => true]);
}

json_response(['ok' => false, 'error' => 'Method not allowed'], 405);
