<?php
/** İlk ziyaret sırasında verilen analitik onayını sayaca ekler. */
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, private');
header('X-Content-Type-Options: nosniff');

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    header('Allow: POST');
    http_response_code(405);
    exit('{"ok":false}');
}

$source = $_SERVER['HTTP_ORIGIN'] ?? ($_SERVER['HTTP_REFERER'] ?? '');
$sourceHost = is_string($source) ? strtolower((string) parse_url($source, PHP_URL_HOST)) : '';
$sourceScheme = is_string($source) ? strtolower((string) parse_url($source, PHP_URL_SCHEME)) : '';
if (!in_array($sourceHost, ['www.blogium.net', 'blogium.net'], true) || $sourceScheme !== 'https'
    || (isset($_SERVER['HTTP_SEC_FETCH_SITE']) && $_SERVER['HTTP_SEC_FETCH_SITE'] !== 'same-origin')) {
    http_response_code(403);
    exit('{"ok":false}');
}

require_once __DIR__ . '/includes/visitor_tracking.php';
if (!blogiumAnalyticsConsentAllowed()) {
    http_response_code(403);
    exit('{"ok":false}');
}

$url = $_POST['page'] ?? null;
if (!is_string($url) || $url === '' || strlen($url) > 1024
    || $url[0] !== '/' || str_starts_with($url, '//') || str_contains($url, '\\')
    || preg_match('/[\x00-\x1F\x7F]/', $url)) {
    http_response_code(400);
    exit('{"ok":false}');
}

$path = (string) parse_url($url, PHP_URL_PATH);
if (preg_match('~^/(?:signin|signup|logout|verify_email|forgot_password|reset_password|sifre-sifirla|adminpanel)(?:\.php)?(?:/|$)~i', $path)) {
    http_response_code(204);
    exit;
}

require_once __DIR__ . '/adminpanel/includes/db.php';
blogiumTrackVisit($pdo, $url);
http_response_code(204);
