<?php
require_once __DIR__ . '/../config.php';
$pdo = get_pdo();
$method = $_SERVER['REQUEST_METHOD'];

if ($method === 'GET') {
    $rows = $pdo->query("
        SELECT c.*, COUNT(s.student_id) AS student_count
        FROM classes c
        LEFT JOIN students s ON s.class_id = c.id
        GROUP BY c.id
        ORDER BY c.id ASC
    ")->fetchAll();
    json_response(['ok' => true, 'classes' => $rows]);
}

$input = json_decode(file_get_contents('php://input'), true) ?: $_POST;

if ($method === 'POST') {
    $code = trim($input['class_code'] ?? '');
    $name = trim($input['class_name'] ?? '');
    if ($code === '' || $name === '') {
        json_response(['ok' => false, 'error' => 'Mã lớp và tên lớp không được để trống'], 400);
    }
    try {
        $stmt = $pdo->prepare("INSERT INTO classes (class_code, class_name) VALUES (?, ?)");
        $stmt->execute([$code, $name]);
        json_response(['ok' => true, 'id' => (int)$pdo->lastInsertId()]);
    } catch (PDOException $e) {
        json_response(['ok' => false, 'error' => 'Mã lớp đã tồn tại hoặc lỗi dữ liệu'], 400);
    }
}

if ($method === 'DELETE') {
    $id = (int)($_GET['id'] ?? $input['id'] ?? 0);
    if ($id <= 0) {
        json_response(['ok' => false, 'error' => 'Thiếu ID lớp'], 400);
    }
    $stmt = $pdo->prepare("DELETE FROM classes WHERE id = ?");
    $stmt->execute([$id]);
    json_response(['ok' => true]);
}

json_response(['ok' => false, 'error' => 'Method not allowed'], 405);
