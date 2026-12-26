<?php
/**
 * Blogium - Yüksek Kaliteli Görsel Optimizasyonu
 */

function blogium_local_post_image(string $path): bool {
    $path = ltrim($path, '/');

    return (bool) preg_match(
        '~^assets/post_images/[a-zA-Z0-9_./-]+\.(?:jpe?g|png|webp)$~i',
        $path
    ) && !str_contains($path, '..');
}

/**
 * Yerel görselleri doğrudan sunar.
 * Bu sayede /api/image servisi ya da WebP dönüştürme hatası kartları bozmaz.
 * Dosya mevcut değilse kırık görsel yerine varsayılan kapak gösterilir.
 */
function blogium_image_url(
    ?string $path,
    int $width = 1200,
    int $quality = 90
): string {
    $path = trim((string)$path);
    $fallback = '/assets/img/no-image.png';
    if ($path === '') return $fallback;

    if (blogium_local_post_image($path)) {
        $relative = ltrim($path, '/');
        $base = realpath(__DIR__ . '/../assets/post_images');
        $resolved = realpath(__DIR__ . '/../' . $relative);
        if ($base === false || $resolved === false
            || !str_starts_with($resolved, $base . DIRECTORY_SEPARATOR)
            || !is_file($resolved) || !is_readable($resolved)) {
            return $fallback;
        }
        $mtime = @filemtime($resolved);
        return '/' . $relative . ($mtime !== false ? '?v=' . (int)$mtime : '');
    }

    if (preg_match('~^https://[^\\s]+$~i', $path)) return $path;
    if (str_starts_with($path, '//')) return 'https:' . $path;

    // Başka bir yerel yol için de yalnızca güvenli, var olan dosyaları kullan.
    $relative = ltrim($path, '/');
    if (str_contains($relative, '..') ||
        !preg_match('~^[a-zA-Z0-9_./-]+\\.(?:jpe?g|png|webp)$~i', $relative)) {
        return $fallback;
    }
    $base = realpath(__DIR__ . '/..');
    $resolved = realpath(__DIR__ . '/../' . $relative);
    if ($base === false || $resolved === false
        || !str_starts_with($resolved, $base . DIRECTORY_SEPARATOR)
        || !is_file($resolved) || !is_readable($resolved)) return $fallback;
    return '/' . $relative;
}

/**
 * Farklı boyutlar üretilmediği için srcset gönderilmez.
 * Tarayıcı doğrudan geçerli orijinal dosyayı yükler.
 */
function blogium_image_srcset(
    ?string $path,
    int $quality = 90
): string {
    return '';
}
