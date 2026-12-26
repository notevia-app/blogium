<?php
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') { http_response_code(405); exit; }
header("Content-Type: application/json; charset=UTF-8");
require_once __DIR__ . '/security_headers.php';
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/request_throttle.php';
blogiumThrottle('mobile-fcm', 20, 60);

if ((int)($_SERVER['CONTENT_LENGTH'] ?? 0) > 4096) { http_response_code(413); exit; }
$data = json_decode(file_get_contents("php://input"));
if (!isset($data->token) || !is_string($data->token) || strlen($data->token) < 20 || strlen($data->token) > 2048) {
    http_response_code(400);
    echo json_encode(['status' => 'error', 'message' => 'Token eksik.']);
    exit();
}
$token = $data->token;

// Aynı token'ın tekrar tekrar eklenmesini önlemek için IGNORE kullanıyoruz
$stmt = $db->prepare("INSERT IGNORE INTO fcm_tokens (token) VALUES (:token)");
$stmt->bindParam(':token', $token);
if ($stmt->execute()) {
    echo json_encode(['status' => 'success', 'message' => 'Token kaydedildi.']);
} else {
    http_response_code(500);
    echo json_encode(['status' => 'error', 'message' => 'Token kaydedilemedi.']);
}
?>