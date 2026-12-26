<?php
// logout.php

// Oturumu başlatmak, veritabanına bağlanmak ve diğer temel işlemleri
// halletmesi için merkezi başlangıç dosyamızı çağırıyoruz.
require_once __DIR__ . '/init.php';

// 1. "Beni Hatırla" Jetonunu Veritabanından Sil
if (isset($_COOKIE['remember_me_token'])) {
    try { blogium_web_revoke_token($pdo, (string)$_COOKIE['remember_me_token']); }
    catch (Throwable $e) { error_log('Logout token revoke error: ' . $e->getMessage()); }
}
blogium_web_forget_cookie();

// 3. PHP Oturumunu Tamamen Sonlandır
$_SESSION = [];
session_destroy();

// AJAX çıkışlarında yönlendirme yapma; mevcut sayfa yerinde kalabilsin.
if (($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') === 'XMLHttpRequest') {
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store, private');
    echo json_encode(['success' => true]);
    exit;
}

// Yalnızca aynı alan adına yönlendir; HTTP Referer saldırgan tarafından taklit edilebilir.
$target = '/';
$referer = $_SERVER['HTTP_REFERER'] ?? '';
if (is_string($referer) && $referer !== '') {
    $parts = parse_url($referer);
    $serverHost = strtolower(explode(':', $_SERVER['HTTP_HOST'] ?? 'blogium.net')[0]);
    if (is_array($parts) && isset($parts['host']) && strtolower($parts['host']) === $serverHost && in_array(strtolower($parts['scheme'] ?? ''), ['http', 'https'], true)) {
        $target = ($parts['path'] ?? '/') . (isset($parts['query']) ? '?' . $parts['query'] : '');
    }
}
header('Location: ' . $target);
exit;
