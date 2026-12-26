<?php
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') { http_response_code(405); exit; }
// save_token.php
require_once 'adminpanel/includes/db.php'; // DB yolunu kontrol et
require_once __DIR__ . '/includes/rate_limit.php';
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
blogium_rate_or_429('web-fcm-token', 60, 3600);

// JSON verisini al
$data = json_decode(file_get_contents('php://input'), true);

if (isset($data['token']) && is_string($data['token']) && strlen($data['token']) >= 20 && strlen($data['token']) <= 2048 && preg_match('#^[A-Za-z0-9_.:/+=~\-]+$#D', $data['token'])) {
    $token = $data['token'];
    
    try {
        // Token daha önce var mı kontrol et
        $check = $pdo->prepare("SELECT id FROM fcm_tokens WHERE token = ?");
        $check->execute([$token]);
        
        if ($check->fetchColumn() === false) {
            // Yoksa ekle
            $stmt = $pdo->prepare("INSERT INTO fcm_tokens (token) VALUES (?)");
            $stmt->execute([$token]);
            echo json_encode(['status' => 'success', 'message' => 'Token kaydedildi.']);
        } else {
            echo json_encode(['status' => 'exists', 'message' => 'Token zaten kayıtlı.']);
        }
    } catch (PDOException $e) {
        error_log('Token kayıt hatası: ' . $e->getMessage());
        echo json_encode(['status' => 'error', 'message' => 'Veritabanı hatası']);
    }
}
?>