<?php
// api/request_email_change.php

// Hataları görmek için bu satırları aktif bırakın
ini_set('display_errors', 0);
error_reporting(E_ALL);

header("Content-Type: application/json; charset=UTF-8");
require_once __DIR__ . '/security_headers.php';
header("Access-Control-Allow-Methods: POST");
header("Access-Control-Allow-Headers: Content-Type, Access-Control-Allow-Headers, Authorization, X-Requested-With");

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') { http_response_code(405); exit; }
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/auth_header.php'; 

require_once dirname(__DIR__) . '/includes/mail.php';
require_once __DIR__ . '/request_throttle.php';
blogium_rate_or_429('mobile_email_change', 6, 3600);

// Token doğrulama fonksiyonu ARTIK BU DOSYANIN İÇİNDE
function getUserDataFromToken($db, $token) {
    if (empty($token)) return null;
    $query = "SELECT t.user_id, u.username, u.email, u.password FROM auth_tokens t JOIN blog_users u ON t.user_id = u.id WHERE t.token = :token AND t.expires > NOW() LIMIT 1";
    $stmt = $db->prepare($query);
    $fingerprint = blogiumTokenHash($token);
    $stmt->bindValue(':token', $fingerprint);
    $stmt->execute();
    return $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
}

$data = json_decode(file_get_contents("php://input"));

if (!isset($data->token) || !isset($data->new_email) || !isset($data->password)) {
    http_response_code(400);
    echo json_encode(["status" => "error", "message" => "Eksik parametreler."]);
    exit();
}

$userData = getUserDataFromToken($db, $data->token);
if (!$userData) {
    http_response_code(401);
    echo json_encode(["status" => "error", "message" => "Kimlik doğrulanamadı."]);
    exit();
}

// ... (Buradan sonraki tüm mantık, şifre kontrolü, veritabanı güncellemesi ve mail gönderme kısmı öncekiyle aynı kalacak)
// ...
// ...
$userId = $userData['user_id'];
$currentHashedPassword = $userData['password'];
$newEmail = trim($data->new_email);
$password = $data->password;

if (!password_verify($password, $currentHashedPassword)) {
    http_response_code(403);
    echo json_encode(["status" => "error", "message" => "Mevcut şifreniz yanlış."]);
    exit();
}

// ... (Diğer kontroller: e-posta formatı, e-posta zaten kullanımda mı, vs.)

try {
    if (!filter_var($newEmail, FILTER_VALIDATE_EMAIL)) {
        http_response_code(400);
        echo json_encode(['status' => 'error', 'message' => 'Geçersiz e-posta adresi.']);
        exit;
    }
    $check = $db->prepare('SELECT id FROM blog_users WHERE email = ? AND id <> ? LIMIT 1');
    $check->execute([$newEmail, $userId]);
    if ($check->fetchColumn()) {
        http_response_code(409);
        echo json_encode(['status' => 'error', 'message' => 'Bu e-posta zaten kullanılıyor.']);
        exit;
    }
    $code = random_int(100000, 999999);
    $expiry = date('Y-m-d H:i:s', time() + 60 * 15);
    $stmt = $db->prepare('UPDATE blog_users SET new_email = ?, email_change_token = ?, email_change_expiry = ? WHERE id = ?');
    $stmt->execute([$newEmail, $code, $expiry, $userId]);
    if (!send_email($newEmail, 'Blogium E-posta Değişikliği Doğrulama Kodu', 'Doğrulama kodunuz: <h2><b>' . $code . '</b></h2>')) {
        http_response_code(503);
        echo json_encode(['status' => 'error', 'message' => 'Doğrulama e-postası gönderilemedi.']);
        exit;
    }
    echo json_encode(['status' => 'success', 'message' => 'Doğrulama kodu gönderildi.']);
} catch (Throwable $e) {
    error_log('Email change request failed: ' . $e->getMessage());
    http_response_code(500);
    echo json_encode(['status' => 'error', 'message' => 'İşlem gerçekleştirilemedi.']);
}
?>
