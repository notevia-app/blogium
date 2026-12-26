<?php
// api/reset_password.php

header("Content-Type: application/json; charset=UTF-8");
require_once __DIR__ . '/security_headers.php';
header("Access-Control-Allow-Methods: POST");

require_once __DIR__ . '/db.php';

$data = json_decode(file_get_contents("php://input"));

if (!isset($data->email) || !isset($data->token) || !isset($data->new_password)) {
    http_response_code(400);
    echo json_encode(["status" => "error", "message" => "Eksik parametreler."]);
    exit();
}

if (!is_string($data->email) || !filter_var($data->email, FILTER_VALIDATE_EMAIL)
    || !is_scalar($data->token)
    || !preg_match('/^[0-9]{6}$/', (string)$data->token)
    || !is_string($data->new_password)
    || strlen($data->new_password) < 8 || strlen($data->new_password) > 72) {
    http_response_code(422);
    echo json_encode(['status'=>'error','message'=>'Geçersiz sıfırlama kodu veya parola (8–72 karakter).']);
    exit;
}

$email = $data->email;
$token = $data->token;
$newPassword = $data->new_password;
require_once __DIR__ . '/request_throttle.php';
blogium_rate_or_429('mobile-reset-verify|' . hash('sha256', (string)($data->email ?? $data->token ?? '')), 8, 900);

try {
    $currentTime = date("Y-m-d H:i:s");
    $stmt = $db->prepare("SELECT id FROM blog_users WHERE email = :email AND reset_token = :token AND reset_token_expiry > :current_time");
    $stmt->execute([':email' => $email, ':token' => $token, ':current_time' => $currentTime]);
    $user = $stmt->fetch(PDO::FETCH_ASSOC);

    if ($user) {
        $newHashedPassword = password_hash($newPassword, PASSWORD_BCRYPT);
        $updateStmt = $db->prepare("UPDATE blog_users SET password = :password, reset_token = NULL, reset_token_expiry = NULL WHERE id = :user_id");
        $updateStmt->execute([':password' => $newHashedPassword, ':user_id' => $user['id']]);

        http_response_code(200);
        echo json_encode(["status" => "success", "message" => "Şifreniz başarıyla güncellendi. Şimdi giriş yapabilirsiniz."]);
    } else {
        http_response_code(400);
        echo json_encode(["status" => "error", "message" => "Doğrulama kodu yanlış veya süresi dolmuş."]);
    }

} catch (PDOException $e) {
    error_log("Reset Password Error: " . $e->getMessage());
    http_response_code(500);
    echo json_encode(["status" => "error", "message" => "Sunucuda bir hata oluştu."]);
}
?>