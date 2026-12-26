<?php
/**
 * Blogium: Çerez tercihine bağlı, tek noktadan ziyaret kaydı.
 * Mevcut visitor_analytics (ip_address, page_url, visit_date) tablosunu kullanır.
 */

if (!function_exists('blogiumAnalyticsConsentAllowed')) {
    function blogiumAnalyticsConsentAllowed(): bool
    {
        $raw = $_COOKIE['blogium_consent_v1'] ?? null;
        if (!is_string($raw) || !preg_match('/^1:([01]):([01]):([0-9]{13})$/D', $raw, $match)) {
            return false;
        }
        $nowMs = (int) (microtime(true) * 1000);
        $consentMs = (int) $match[3];
        return $match[1] === '1'
            && $consentMs <= $nowMs + 60000
            && $consentMs >= $nowMs - 180 * 86400000;
    }
}

if (!function_exists('blogiumIpInCidr')) {
    function blogiumIpInCidr(string $ip, string $cidr): bool
    {
        [$subnet, $prefix] = explode('/', $cidr, 2);
        $ipBinary = @inet_pton($ip);
        $subnetBinary = @inet_pton($subnet);
        if ($ipBinary === false || $subnetBinary === false || strlen($ipBinary) !== strlen($subnetBinary)) {
            return false;
        }
        $prefix = (int) $prefix;
        $maxBits = strlen($ipBinary) * 8;
        if ($prefix < 0 || $prefix > $maxBits) return false;
        $wholeBytes = intdiv($prefix, 8);
        $remaining = $prefix % 8;
        if (substr($ipBinary, 0, $wholeBytes) !== substr($subnetBinary, 0, $wholeBytes)) return false;
        if ($remaining === 0) return true;
        $mask = (0xff << (8 - $remaining)) & 0xff;
        return (ord($ipBinary[$wholeBytes]) & $mask) === (ord($subnetBinary[$wholeBytes]) & $mask);
    }
}

if (!function_exists('blogiumVisitorIp')) {
    function blogiumVisitorIp(): string
    {
        $remote = $_SERVER['REMOTE_ADDR'] ?? '';
        if (!is_string($remote) || !filter_var($remote, FILTER_VALIDATE_IP)) return '0.0.0.0';

        // CF-Connecting-IP başlığı yalnızca bağlantı gerçekten Cloudflare ağından
        // gelmişse güvenilirdir; doğrudan gelen isteğin sahte başlığı yok sayılır.
        // Ağ listesi: https://www.cloudflare.com/ips/ (1 Kasım 2026).
        static $cloudflareRanges = [
            '173.245.48.0/20', '103.21.244.0/22', '103.22.200.0/22',
            '103.31.4.0/22', '141.101.64.0/18', '108.162.192.0/18',
            '190.93.240.0/20', '188.114.96.0/20', '197.234.240.0/22',
            '198.41.128.0/17', '162.158.0.0/15', '104.16.0.0/13',
            '104.24.0.0/14', '172.64.0.0/13', '131.0.72.0/22',
            '2400:cb00::/32', '2606:4700::/32', '2803:f800::/32',
            '2405:b500::/32', '2405:8100::/32', '2a06:98c0::/29',
            '2c0f:f248::/32'
        ];
        $candidate = $_SERVER['HTTP_CF_CONNECTING_IP'] ?? '';
        if (is_string($candidate) && filter_var($candidate, FILTER_VALIDATE_IP)) {
            foreach ($cloudflareRanges as $range) {
                if (blogiumIpInCidr($remote, $range)) return $candidate;
            }
        }
        return $remote;
    }
}

if (!function_exists('blogiumTrackVisit')) {
    function blogiumTrackVisit(PDO $pdo, string $url): void
    {
        if (!blogiumAnalyticsConsentAllowed()) return;
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'GET'
            && ($_SERVER['REQUEST_METHOD'] ?? '') !== 'HEAD'
            && ($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') return;

        $agent = trim((string) ($_SERVER['HTTP_USER_AGENT'] ?? ''));
        if ($agent === '' || preg_match('/bot|crawler|spider|slurp|headless|lighthouse|facebookexternalhit|preview|scrapy|curl|wget|python-requests/i', $agent)) return;
        if ($url === '' || strlen($url) > 2048 || $url[0] !== '/' || str_starts_with($url, '//')
            || preg_match('/[\x00-\x1f\x7f]/', $url)) return;

        $path = parse_url($url, PHP_URL_PATH);
        if (!is_string($path) || preg_match('~^/(?:adminpanel|api|assets|errors)(?:/|$)~i', $path)
            || preg_match('~^/(?:sifre-sifirla|reset_password|verify_email)(?:/|\.|$)~i', $path)
            || preg_match('~(?:^|[?&])(?:token|key|code)=~i', $url)) return;

        $ip = blogiumVisitorIp();
        try {
            // Var olan tanımı koru: aynı IP'nin aynı sayfaya 30 dakika içindeki
            // tekrar girişleri ayrı bir ziyaret olarak sayılmaz.
            $stmt = $pdo->prepare('SELECT id FROM visitor_analytics WHERE ip_address = ? AND page_url = ? AND visit_date > (NOW() - INTERVAL 30 MINUTE) LIMIT 1');
            $stmt->execute([$ip, $url]);
            if ($stmt->fetchColumn() === false) {
                $stmt = $pdo->prepare('INSERT INTO visitor_analytics (ip_address, page_url) VALUES (?, ?)');
                $stmt->execute([$ip, $url]);
            }
        } catch (PDOException $e) {
            error_log('Blogium ziyaretçi takip hatası: ' . $e->getMessage());
        }
    }
}
