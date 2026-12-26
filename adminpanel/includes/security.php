<?php
/** Ortak yönetici CSRF kontrolü ve HTTP güvenlik başlıkları. */
if (!headers_sent()) {
    header('Cache-Control: no-store, private, max-age=0');
    header('Pragma: no-cache');
    header('X-Content-Type-Options: nosniff');
    header('X-Frame-Options: DENY');
    header('Referrer-Policy: same-origin');
    header('X-Robots-Tag: noindex, nofollow');
}

if (session_status() !== PHP_SESSION_ACTIVE) {
    http_response_code(500);
    exit('Session not initialized');
}
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}
function admin_csrf_token(): string {
    return $_SESSION['csrf_token'];
}
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    $given = $_POST['csrf_token'] ?? '';
    if (!is_string($given) || !hash_equals($_SESSION['csrf_token'], $given)) {
        http_response_code(403);
        exit('Geçersiz güvenlik anahtarı. Sayfayı yenileyip tekrar deneyin.');
    }
}
