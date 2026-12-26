<?php
session_start();
require_once __DIR__ . '/includes/security.php';
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    header('Allow: POST'); http_response_code(405); exit;
}
if (empty($_SESSION['admin_logged_in'])) { header('Location: index.php'); exit; }
$_SESSION = [];
if (ini_get('session.use_cookies')) {
    $p = session_get_cookie_params();
    setcookie(session_name(), '', ['expires' => time() - 3600, 'path' => $p['path'], 'domain' => $p['domain'], 'secure' => $p['secure'], 'httponly' => true, 'samesite' => 'Strict']);
}
session_destroy();
header('Location: index.php', true, 303);
exit;
