<?php
/**
 * Blogium - kişisel tanımlayıcı tutmayan toplu sayfa görüntüleme sayacı.
 *
 * Kaydedilen alanlar: İstanbul saatine göre saat, kamuya açık sayfa türü,
 * güvenli/standartlaştırılmış kamuya açık yol, bu saatteki toplam istek sayısı.
 * IP, User-Agent, çerez, oturum, referer, arama sorgusu veya kişi kimliği yazılmaz.
 * Her GET bir görüntüleme olabilir; tekil kişi/oturum ölçülmez.
 */

declare(strict_types=1);

if (!function_exists('blogiumAggregatePageRoute')) {
    /** @return array{0:string,1:string}|null */
    function blogiumAggregatePageRoute(string $requestUri): ?array
    {
        if ($requestUri === '' || strlen($requestUri) > 4096 || $requestUri[0] !== '/'
            || str_starts_with($requestUri, '//') || preg_match('/[\x00-\x1f\x7f]/', $requestUri)) return null;
        $path = parse_url($requestUri, PHP_URL_PATH);
        if (!is_string($path) || $path === '' || str_contains($path, '\\') || strlen($path) > 256) return null;

        if ($path === '/' || $path === '/index' || $path === '/index.php') {
            $filter = $_GET['filtre'] ?? null;
            if (is_string($filter) && preg_match('/^[a-z0-9-]{1,100}$/D', $filter)) {
                return ['filter', '/filtre/' . $filter];
            }
            return ['home', '/'];
        }
        if (preg_match('~^/filtre/([a-z0-9-]{1,100})/?$~D', $path, $m)) return ['filter', '/filtre/' . $m[1]];
        if (preg_match('~^/yazi/([a-z0-9-]{1,180})/?$~D', $path, $m)) return ['post', '/yazi/' . $m[1]];
        if ($path === '/post' || $path === '/post.php') {
            $slug = $_GET['slug'] ?? null;
            return is_string($slug) && preg_match('/^[a-z0-9-]{1,180}$/D', $slug)
                ? ['post', '/yazi/' . $slug] : null;
        }
        if (preg_match('~^/kategori/([a-z0-9-]{1,100})/?$~D', $path, $m)) return ['category', '/kategori/' . $m[1]];
        if ($path === '/category' || $path === '/category.php') {
            $slug = $_GET['slug'] ?? null;
            return is_string($slug) && preg_match('/^[a-z0-9-]{1,100}$/D', $slug)
                ? ['category', '/kategori/' . $slug] : null;
        }
        if ($path === '/search' || $path === '/search.php' || $path === '/arama'
            || str_starts_with($path, '/arama/')) {
            return ['search', '/arama'];
        }
        // Auth sayfalarını içerik istatistiklerine dahil etme (bot gürültüsünü önler).
        if (preg_match('~^/(?:signin|signup)(?:\.php)?/?$~i', $path)) {
            return null;
        }
        if ($path === '/random' || $path === '/random.php') return ['other', '/random'];
        if ($path === '/page' || $path === '/page.php') {
            $slug = $_GET['slug'] ?? null;
            return is_string($slug) && preg_match('/^[a-z0-9-]{1,100}$/D', $slug)
                ? ['page', '/' . $slug] : null;
        }
        if (preg_match('~^/[a-z0-9-]{1,100}/?$~D', $path)
            && !in_array(trim($path, '/'), [
                'adminpanel', 'api', 'assets', 'errors', 'cache', 'account_settings',
                'saved_post', 'liked_post', 'logout', 'verify_email', 'verify_email_change',
                'forgot_password', 'reset_password', 'sifre-sifirla', 'handle_like',
                'handle_save', 'handle_comment', 'comment_add', 'auto_post',
                'visitor_track', 'save_token', 'sitemap', 'robots', 'firebase-messaging-sw',
            ], true)) {
            $script = basename((string) ($_SERVER['SCRIPT_NAME'] ?? ''));
            if ($script === 'page.php' || in_array($script, [
                'gizlilik-politikasi.php', 'cerez-politikasi.php',
                'kvkk-aydinlatma.php', 'kullanim-kosullari.php',
                'hesap-silme.php', 'iletisim.php',
            ], true)) {
                return ['page', rtrim($path, '/')];
            }
        }
        return null;
    }
}

if (!function_exists('blogiumAggregatePageview')) {
    function blogiumAggregatePageview(PDO $pdo, string $requestUri): void
    {
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'GET') return;
        $code = http_response_code();
        if (is_int($code) && $code >= 300) return;

        if (strcasecmp((string) ($_SERVER['HTTP_X_REQUESTED_WITH'] ?? ''), 'XMLHttpRequest') === 0) return;
        foreach (['HTTP_SEC_PURPOSE', 'HTTP_PURPOSE', 'HTTP_X_PURPOSE'] as $key) {
            if (stripos((string) ($_SERVER[$key] ?? ''), 'prefetch') !== false) return;
        }
        $fetchMode = (string) ($_SERVER['HTTP_SEC_FETCH_MODE'] ?? '');
        if ($fetchMode !== '' && strcasecmp($fetchMode, 'navigate') !== 0) return;

        $agent = trim((string) ($_SERVER['HTTP_USER_AGENT'] ?? ''));
        if ($agent === '' || strlen($agent) < 12) return;
        // meta-externalagent ve compatible; dahil genişletilmiş bot filtresi.
        if (preg_match('~bot|crawler|spider|slurp|headless|lighthouse|meta-externalagent|meta-externalfetcher|facebookexternalhit|twitterbot|linkedinbot|whatsapp|telegrambot|discordbot|slackbot|bytespider|gptbot|oai-searchbot|claudebot|anthropic|amazonbot|applebot|petalbot|semrush|ahrefs|mj12|dotbot|yandex|baiduspider|duckduckbot|compatible;|preview|scrapy|curl|wget|python|go-http-client|axios|httpx|node-fetch|okhttp|libwww|java/|php/|postman|insomnia|monitor|uptime|pingdom~i', $agent)) {
            return;
        }

        $accept = (string) ($_SERVER['HTTP_ACCEPT'] ?? '');
        if ($accept !== '' && stripos($accept, 'text/html') === false && stripos($accept, '*/*') === false) return;

        $route = blogiumAggregatePageRoute($requestUri);
        if ($route === null) return;

        $hour = (new DateTimeImmutable('now', new DateTimeZone('Europe/Istanbul')))->format('Y-m-d H:00:00');
        try {
            $statement = $pdo->prepare('INSERT INTO blogium_pageviews_hourly (hour_start, page_type, page_path, views)
                VALUES (?, ?, ?, 1)
                ON DUPLICATE KEY UPDATE views = views + 1');
            $statement->execute([$hour, $route[0], $route[1]]);
        } catch (PDOException $e) {
            error_log('Blogium toplu sayfa görüntüleme: ' . $e->getMessage());
        }
    }
}
