<?php
require_once __DIR__ . '/../config.php';
$pdo = get_pdo();
$method = $_SERVER['REQUEST_METHOD'];

if ($method === 'GET') {
    $row = $pdo->query("SELECT * FROM settings WHERE id = 1")->fetch();
    json_response(['ok' => true, 'settings' => $row]);
}

if ($method === 'POST') {
    $input = json_decode(file_get_contents('php://input'), true) ?: $_POST;
    $cos = max(0.1, min(0.95, (float)($input['cosine_threshold'] ?? 0.45)));
    $yaw = max(5.0, min(80.0, (float)($input['yaw_threshold'] ?? 30.0)));
    $pitch = max(5.0, min(80.0, (float)($input['pitch_threshold'] ?? 20.0)));
    $distSec = max(0.5, min(60.0, (float)($input['distract_seconds'] ?? 2.0)));
    $attSec = max(0.2, min(10.0, (float)($input['attendance_confirm_seconds'] ?? 1.0)));

    $stmt = $pdo->prepare("
        UPDATE settings
        SET cosine_threshold = ?, yaw_threshold = ?, pitch_threshold = ?,
            distract_seconds = ?, attendance_confirm_seconds = ?
        WHERE id = 1
    ");
    $stmt->execute([$cos, $yaw, $pitch, $distSec, $attSec]);

    $row = $pdo->query("SELECT * FROM settings WHERE id = 1")->fetch();
    json_response(['ok' => true, 'settings' => $row]);
}

json_response(['ok' => false, 'error' => 'Method not allowed'], 405);
