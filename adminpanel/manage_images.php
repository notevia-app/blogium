<?php
/**
 * Blogium - Modern Medya Galerisi v3.0
 * Görsel Yönetimi, Hızlı Kopyalama ve Önizleme
 */

// --- OTURUM SÜRESİ AYARI (1 SAAT) ---
ini_set('session.gc_maxlifetime', 3600); // Sunucu tarafında oturumu 1 saat (3600 sn) tut
session_set_cookie_params(3600); // Tarayıcı çerezini 1 saat tut

session_start();
require_once __DIR__ . '/includes/security.php';

// Eğer son işlemden bu yana 1 saat (3600 saniye) geçtiyse oturumu kapat
if (isset($_SESSION['LAST_ACTIVITY']) && (time() - $_SESSION['LAST_ACTIVITY'] > 3600)) {
    session_unset();     // Değişkenleri temizle
    session_destroy();   // Oturumu yok et
    header("Location: index.php?timeout=1"); // Giriş sayfasına yönlendir
    exit;
}

// Son işlem zamanını şu an olarak güncelle
$_SESSION['LAST_ACTIVITY'] = time();
// ------------------------------------
if (!isset($_SESSION['admin_logged_in'])) { header("Location: index.php"); exit; }

$message = '';
$message_type = '';

// Resim Yolu
$imageDir = realpath(__DIR__ . '/../assets/post_images') . '/';
$webPath = '../assets/post_images/'; // Frontend'de görünecek yol

// Güvenlik Fonksiyonu
function sanitize_filename($filename) {
    return basename($filename);
}

// Dosya Boyutu Formatlama
function formatSizeUnits($bytes) {
    if ($bytes >= 1048576) { return number_format($bytes / 1048576, 2) . ' MB'; }
    elseif ($bytes >= 1024) { return number_format($bytes / 1024, 2) . ' KB'; }
    else { return $bytes . ' bytes'; }
}

// SİLME İŞLEMİ
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['delete_image'])) {
    $image_to_delete = sanitize_filename($_POST['delete_image']);
    $file_path = $imageDir . $image_to_delete;

    $extension = strtolower(pathinfo($image_to_delete, PATHINFO_EXTENSION));
    if (in_array($extension, ['jpg', 'jpeg', 'png', 'gif', 'webp', 'svg'], true)
        && is_file($file_path) && !is_link($file_path) && is_writable($file_path)) {
        if (unlink($file_path)) {
            $message = "Resim başarıyla silindi.";
            $message_type = 'badge-success';
        } else {
            $message = "Silme işlemi başarısız.";
            $message_type = 'alert-error';
        }
    } else {
        $message = "Dosya bulunamadı veya yetki yok.";
        $message_type = 'alert-error';
    }
}

// RESİMLERİ LİSTELEME
$images = [];
if (is_dir($imageDir)) {
    $files = glob($imageDir . '*.{jpg,jpeg,png,gif,webp,svg}', GLOB_BRACE);
    usort($files, function($a, $b) { return filemtime($b) - filemtime($a); }); // En yeni en üstte

    foreach ($files as $file) {
        $filename = basename($file);
        // Yazı içinde kullanılacak tam URL (Domain dinamik alınırsa daha iyi olur ama şimdilik path yeterli)
        // Kullanıcı kopyalarken "assets/post_images/resim.jpg" formatında kopyalayacak.
        $full_web_url = 'assets/post_images/' . $filename;
        
        $images[] = [
            'name' => $filename,
            'view_url' => $webPath . $filename, // Admin panelde görüntüleme
            'copy_url' => $full_web_url,        // Kopyalanacak metin
            'size' => formatSizeUnits(filesize($file)),
            'date' => date("d.m.Y", filemtime($file))
        ];
    }
}
?>
<!DOCTYPE html><html lang="tr"><head><?php include 'includes/head.php'; ?></head><body><?php include 'includes/menu.php'; ?><main class="main-content"><section class="studio-hero"><div><div class="hero-eyebrow">GÖRSEL ARŞİVİ</div><h1>Görsellerin için düzenli bir alan.</h1><p>Kapak görsellerini görüntüle, yollarını kopyala ve kullanılmayanları yönet.</p></div></section><div class="page-header"><div><div class="section-eyebrow">MEDYA</div><h2 class="page-title">Medya Galerisi</h2><p class="text-muted">Orijinal görsellerin burada saklanıyor.</p></div></div>
<?php if ($message): ?><div class="alert <?= strpos($message_type,'success')!==false?'alert-success':'alert-error' ?>"><?= htmlspecialchars($message,ENT_QUOTES,'UTF-8') ?></div><?php endif; ?>
<div class="studio-card"><div class="card-header"><div><h3>Görsel koleksiyonu</h3><p class="section-subtitle"><?= count($images) ?> görsel</p></div><span class="badge badge-blue">KAPAK GÖRSELLERİ</span></div><div class="card-body">
<?php if (!$images): ?><div class="empty-state"><span class="studio-empty-icon"><i class="fa-regular fa-images"></i></span><div class="studio-empty-title">Görsel bulunamadı</div><p>Yazılarına görsel eklediğinde burada görünecek.</p></div><?php endif; ?>
<div class="gallery-grid"><?php foreach ($images as $img): ?><article class="media-card"><button type="button" class="media-img-wrapper" style="padding:0;border:0;width:100%;cursor:pointer" onclick="openLightbox(<?= htmlspecialchars(json_encode($img['view_url'], JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT), ENT_QUOTES, 'UTF-8') ?>)"><img class="media-img" loading="lazy" src="<?= htmlspecialchars($img['view_url'],ENT_QUOTES,'UTF-8') ?>" alt="<?= htmlspecialchars($img['name'],ENT_QUOTES,'UTF-8') ?>"></button><div class="media-info"><div class="table-title" style="white-space:nowrap;overflow:hidden;text-overflow:ellipsis" title="<?= htmlspecialchars($img['name'],ENT_QUOTES,'UTF-8') ?>"><?= htmlspecialchars($img['name'],ENT_QUOTES,'UTF-8') ?></div><span class="table-subtitle"><?= htmlspecialchars($img['size'],ENT_QUOTES,'UTF-8') ?> · <?= htmlspecialchars($img['date'],ENT_QUOTES,'UTF-8') ?></span><div class="studio-inline-actions" style="margin-top:14px"><button type="button" class="btn btn-secondary btn-sm" onclick="copyUrl(<?= htmlspecialchars(json_encode($img['copy_url'], JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT), ENT_QUOTES, 'UTF-8') ?>,this)"><i class="fa-regular fa-copy"></i> URL kopyala</button><form method="post" onsubmit="return confirm('Bu görsel silinsin mi? Kullanıldığı yazılarda bağlantı bozulabilir.');"><input type="hidden" name="csrf_token" value="<?= htmlspecialchars(admin_csrf_token(),ENT_QUOTES,'UTF-8') ?>"><input type="hidden" name="delete_image" value="<?= htmlspecialchars($img['name'],ENT_QUOTES,'UTF-8') ?>"><button type="submit" class="btn btn-danger btn-sm" aria-label="Görseli sil"><i class="fa-solid fa-trash"></i></button></form></div></div></article><?php endforeach; ?></div>
</div></div></main><div id="imageLightbox" style="display:none;position:fixed;inset:0;background:rgba(10,15,33,.93);z-index:2000;align-items:center;justify-content:center;padding:35px" onclick="this.style.display='none'"><button type="button" style="position:absolute;top:20px;right:20px;background:white;border:0;padding:12px 16px;border-radius:12px;cursor:pointer" aria-label="Kapat"><i class="fa-solid fa-xmark"></i></button><img id="imageLightboxImg" alt="Büyük görsel" style="object-fit:contain;max-width:100%;max-height:90vh;border-radius:10px" onclick="event.stopPropagation()"></div>
<script>
function openLightbox(url){const box=document.getElementById('imageLightbox');document.getElementById('imageLightboxImg').src=url;box.style.display='flex'}
function copyUrl(url,btn){if(navigator.clipboard&&window.isSecureContext){navigator.clipboard.writeText(url).then(()=>{const original=btn.innerHTML;btn.innerHTML='<i class="fa-solid fa-check"></i> Kopyalandı';setTimeout(()=>btn.innerHTML=original,1700)}).catch(()=>window.prompt('Görsel adresi:',url))}else{window.prompt('Görsel adresi:',url)}}
document.addEventListener('keydown',e=>{if(e.key==='Escape')document.getElementById('imageLightbox').style.display='none'});
</script></body></html>