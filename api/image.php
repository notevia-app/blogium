<?php
// api/image.php

// Hata ayıklamayı kapatalım ki resim verisi bozulmasın
error_reporting(0);
ini_set('display_errors', 0);

// Gerekli parametreleri al
$source_path = $_GET['src'] ?? '';
if (!is_string($source_path) || strlen($source_path) > 300) {
    http_response_code(400); exit('Geçersiz görsel yolu.');
}
$width = isset($_GET['w']) ? (int)$_GET['w'] : null;
$height = isset($_GET['h']) ? (int)$_GET['h'] : null;
$quality = isset($_GET['q']) ? (int)$_GET['q'] : 80;
$width = $width === null ? null : max(1, min(2048, $width));
$height = $height === null ? null : max(1, min(2048, $height));
$quality = max(75, min(98, $quality)); // Varsayılan kalite %80

if (empty($source_path) || (!$width && !$height)) {
    http_response_code(400);
    die('Kaynak dosya veya boyut belirtilmedi.');
}

// Güvenlik: Sadece belirli bir klasörden dosya okunmasına izin ver
$base_path = dirname(__DIR__) . '/';
$full_path = realpath($base_path . $source_path);

$allowed_dir = realpath($base_path . 'assets/post_images/');
if ($full_path === false || $allowed_dir === false || !str_starts_with($full_path, $allowed_dir . DIRECTORY_SEPARATOR)) {
    http_response_code(403);
    die('Geçersiz dosya yolu.');
}

if (!file_exists($full_path)) {
    http_response_code(404);
    die('Dosya bulunamadı.');
}
// If GD/WebP support is not available on this PHP installation, serve the original.
if (!function_exists('imagecreatetruecolor') || !function_exists('imagewebp')) {
    header('Location: /' . ltrim($source_path, '/'), true, 302);
    exit;
}

// Önbellek (cache) klasörü oluşturalım
$cache_dir = __DIR__ . '/cache/images/';
if (!is_dir($cache_dir)) {
    mkdir($cache_dir, 0755, true);
}

// Önbelleklenmiş dosyanın adını ve yolunu oluştur
// Dosya güncellenirse eski dönüştürülmüş WebP önbelleğini tekrar kullanma.
$cache_version = (string)@filemtime($full_path) . ':' . (string)@filesize($full_path);
$requestedFormat = (string)($_GET['fmt'] ?? 'webp');
$format = $requestedFormat === 'jpg' ? 'jpg' :
    (($requestedFormat === 'avif' && function_exists('imageavif')) ? 'avif' : 'webp');
$cache_filename = md5($source_path . '|' . $width . '|' . $height . '|' . $quality . '|' . $format . '|' . $cache_version) . '.' . $format;
$cache_filepath = $cache_dir . $cache_filename;

// Eğer önbelleklenmiş dosya zaten varsa, onu gönder ve işlemi bitir
if (is_file($cache_filepath) && filesize($cache_filepath) > 0) {
    header('Content-Type: image/' . ($format === 'jpg' ? 'jpeg' : $format));
    header('Cache-Control: public, max-age=2592000, immutable');
    header('X-Content-Type-Options: nosniff');
    readfile($cache_filepath);
    exit;
}

// Orijinal resmi yükle
$dimensions = @getimagesize($full_path);
if (!$dimensions || $dimensions[0] < 1 || $dimensions[1] < 1 || $dimensions[0] * $dimensions[1] > 12000000) {
    http_response_code(415); exit('Geçersiz veya çok büyük görsel.');
}
list($original_width, $original_height, $type) = $dimensions;
switch ($type) {
    case IMAGETYPE_JPEG:
        $image = imagecreatefromjpeg($full_path);
        break;
    case IMAGETYPE_PNG:
        $image = imagecreatefrompng($full_path);
        break;
    case IMAGETYPE_WEBP:
        $image = imagecreatefromwebp($full_path);
        break;
    default:
        http_response_code(415);
        die('Desteklenmeyen resim formatı.');
}

// Bozuk veya okunamayan resimler PHP fatal hatasına yol açmasın.
if ($image === false) {
    http_response_code(415); exit('Görsel çözümlenemedi.');
}

// Yeni boyutları hesapla (oranları koruyarak)
if ($width && !$height) {
    $new_width = min($width, $original_width);
    $new_height = floor($original_height * ($width / $original_width));
} elseif (!$width && $height) {
    $new_height = min($height, $original_height);
    $new_width = floor($original_width * ($height / $original_height));
} else {
    $new_width = $width;
    $new_height = $height;
}

if ($new_width < 1 || $new_height < 1 || $new_width * $new_height > 4000000) {
    http_response_code(400); exit('Geçersiz görsel boyutu.');
}
// Yeniden boyutlandırılmış boş bir tuval oluştur
$new_image = imagecreatetruecolor($new_width, $new_height);
// PNG şeffaflığını korumak için
imagealphablending($new_image, false);
imagesavealpha($new_image, true);
$transparent = imagecolorallocatealpha($new_image, 255, 255, 255, 127);
imagefilledrectangle($new_image, 0, 0, $new_width, $new_height, $transparent);

// Orijinal resmi yeni tuvale kopyala ve yeniden boyutlandır
imagecopyresampled($new_image, $image, 0, 0, 0, 0, $new_width, $new_height, $original_width, $original_height);

// Encode once. A temporary file prevents half-written cache entries on concurrent requests.
$temp_path = tempnam($cache_dir, 'img_');
$ok = $temp_path !== false && ($format === 'jpg' ? imagejpeg($new_image, $temp_path, $quality) :
    ($format === 'avif' ? imageavif($new_image, $temp_path, $quality) : imagewebp($new_image, $temp_path, $quality)));
imagedestroy($image);
imagedestroy($new_image);
if (!$ok) {
    if ($temp_path !== false) @unlink($temp_path);
    http_response_code(500); exit('Görsel işlenemedi.');
}
if (!@rename($temp_path, $cache_filepath)) {
    if (!is_file($cache_filepath)) {
        @unlink($temp_path);
        http_response_code(500); exit('Görsel kaydedilemedi.');
    }
    @unlink($temp_path);
}
header('Content-Type: image/' . ($format === 'jpg' ? 'jpeg' : $format));
header('Cache-Control: public, max-age=2592000, immutable');
header('X-Content-Type-Options: nosniff');
readfile($cache_filepath);
?>