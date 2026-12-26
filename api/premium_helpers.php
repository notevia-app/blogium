<?php
declare(strict_types=1);
require_once __DIR__ . '/auth_header.php';
require_once __DIR__ . '/db.php';

function premium_user_id(PDO $db): int {
    $token = blogiumRequestToken();
    if (!is_string($token) || $token === '') { http_response_code(401); return 0; }
    $stmt = $db->prepare('SELECT user_id FROM auth_tokens WHERE token = :t AND expires > NOW() LIMIT 1');
    $stmt->execute([':t' => blogiumTokenHash($token)]);
    $userId = (int)$stmt->fetchColumn();
    if ($userId < 1) http_response_code(401);
    return $userId;
}
function premium_reply(int $code, array $data): never {
    http_response_code($code);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}
