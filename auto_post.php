<?php
/**
 * Blogium - Otomatik Yazı Tetikleyici
 * Dosya konumu: public_html/auto_post.php
 */

define('AUTO_POST_RUN', true);
date_default_timezone_set('Europe/Istanbul');

// SADECE SUNUCU (CRON/CLI) ÜZERİNDEN ÇALIŞMASINA İZİN VER, TARAYICIYI ENGELLE
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('Forbidden: Bu dosya tarayıcı üzerinden çalıştırılamaz. Sadece Cron Job ile tetiklenebilir.');
}

@set_time_limit(900); // Çok adımlı Gemma 4 metin + Cloudflare görsel üretimi için CLI üst sınırı
ignore_user_abort(true);

$configFile = dirname(__DIR__) . '/nvidia_config.php';
if (!is_file($configFile)) {
    exit("HATA: Yapılandırma dosyası bulunamadı.\nBeklenen konum: " . $configFile . PHP_EOL);
}

require_once $configFile;

// Metin istekleri Cloudflare Worker'a özel Bearer anahtarıyla iletilir.
// Cloudflare Account ID / API Token artık PHP sunucusunda gerekli değildir.
$textWorkerUrl = trim((string)(getenv('CF_TEXT_WORKER_URL') ?: ''));
$textWorkerKey = trim((string)(getenv('CF_TEXT_WORKER_KEY') ?: ''));
if (!$textWorkerKey || !filter_var($textWorkerUrl, FILTER_VALIDATE_URL)
    || strtolower((string)parse_url($textWorkerUrl, PHP_URL_SCHEME)) !== 'https') {
    exit("HATA: CF_TEXT_WORKER_URL ve CF_TEXT_WORKER_KEY yapılandırmasını kontrol edin." . PHP_EOL);
}

$lockFile = sys_get_temp_dir() . '/blogium_auto_post.lock';
$lockHandle = fopen($lockFile, 'c');
if ($lockHandle === false) {
    exit("HATA: Kilit dosyası oluşturulamadı." . PHP_EOL);
}
if (!flock($lockHandle, LOCK_EX | LOCK_NB)) {
    fclose($lockHandle);
    exit("Başka bir otomatik yazı işlemi zaten çalışıyor." . PHP_EOL);
}

try {
    $dbFile = __DIR__ . '/adminpanel/includes/db.php';
    $generatorFile = __DIR__ . '/generate_ai_post.php';

    if (!is_file($dbFile)) throw new RuntimeException('Veritabanı dosyası bulunamadı: ' . $dbFile);
    if (!is_file($generatorFile)) throw new RuntimeException('Yazı üretim dosyası bulunamadı: ' . $generatorFile);

    require_once $dbFile;
    require_once $generatorFile;

    if (!isset($pdo) || !($pdo instanceof PDO)) {
        throw new RuntimeException('Veritabanı bağlantısı ($pdo) oluşturulamadı.');
    }

    if (!function_exists('generateAiPost')) throw new RuntimeException('generateAiPost() fonksiyonu bulunamadı.');

    $success = generateAiPost($pdo);
    if ($success) {
        echo "TAMAM: Otomatik yazı işlemi tamamlandı." . PHP_EOL;
    } else {
        echo "BAŞARISIZ: İşlem tamamlanamadı. Logları kontrol edin." . PHP_EOL;
    }

} catch (Throwable $e) {
    $errorMessage = 'KRİTİK HATA: ' . $e->getMessage();
    if (function_exists('aiLog')) aiLog($errorMessage);
    else error_log('[Blogium Auto Post] ' . $errorMessage);
    echo $errorMessage . PHP_EOL;
} finally {
    flock($lockHandle, LOCK_UN);
    fclose($lockHandle);
}