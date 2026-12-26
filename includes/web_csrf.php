<?php
/** CSRF for browser session requests, separate from Flutter bearer-token API. */
function blogium_csrf_token(): string {
    if (session_status() !== PHP_SESSION_ACTIVE) { session_start(); }
    if (empty($_SESSION['web_csrf_token'])) $_SESSION['web_csrf_token'] = bin2hex(random_bytes(32));
    return $_SESSION['web_csrf_token'];
}
function blogium_check_csrf(): bool {
    $supplied = $_POST['csrf_token'] ?? '';
    return is_string($supplied) && hash_equals(blogium_csrf_token(), $supplied);
}
function blogium_require_csrf(): void {
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') { http_response_code(405); exit; }
    if (!blogium_check_csrf()) {
        header('Content-Type: application/json; charset=utf-8');
        http_response_code(403);
        echo json_encode(['status' => 'error', 'message' => 'Güvenlik doğrulaması başarısız. Sayfayı yenileyin.']);
        exit;
    }
}
