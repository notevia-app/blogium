<?php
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
if (!isset($_SESSION['admin_logged_in'])) {
    header("Location: /adminpanel");
    exit;
}

require 'includes/db.php';

$id = $_GET['id'] ?? null;
if (!$id) {
    header("Location: categories.php");
    exit;
}

$stmt = $pdo->prepare("SELECT * FROM categories WHERE id = ?");
$stmt->execute([$id]);
$category = $stmt->fetch();

if (!$category) {
    echo "Kategori bulunamadı.";
    exit;
}

$message = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $name = trim($_POST['name']);
    $slug = trim($_POST['slug']);

    $stmt = $pdo->prepare("UPDATE categories SET name = ?, slug = ? WHERE id = ?");
    if ($stmt->execute([$name, $slug, $id])) {
        header("Location: categories.php");
        exit;
    } else {
        $message = "❌ Güncelleme başarısız.";
    }
}
?>
<!DOCTYPE html><html lang="tr"><head><?php include 'includes/head.php'; ?></head><body><?php include 'includes/menu.php'; ?><main class="main-content"><section class="studio-hero"><div><div class="hero-eyebrow">KATEGORİ EDİTÖRÜ</div><h1>Kategorilerini düzenle.</h1><p>Okurların içerikleri daha kolay bulmasını sağlayacak temiz başlık ve URL yapılarını kullan.</p></div></section><div class="page-header"><div><div class="section-eyebrow">KATEGORİLER</div><h2 class="page-title">Kategori Düzenle</h2><p class="text-muted">Adı ve kısa bağlantı adresini gir.</p></div><a href="categories.php" class="btn btn-secondary"><i class="fa-solid fa-arrow-left"></i> Kategorilere dön</a></div><?php if ($message): ?><div class="alert alert-error"><?= htmlspecialchars($message,ENT_QUOTES,'UTF-8') ?></div><?php endif; ?>
<section class="studio-card" style="max-width:700px"><div class="card-header"><h3>Kategori bilgileri</h3></div><div class="card-body"><form method="post"><input type="hidden" name="csrf_token" value="<?= htmlspecialchars(admin_csrf_token(),ENT_QUOTES,'UTF-8') ?>"><div class="form-group"><label class="form-label">Kategori adı</label><input type="text" name="name" required value="<?= htmlspecialchars($category['name'],ENT_QUOTES,'UTF-8') ?>" placeholder="Örn: Yaşam"></div><div class="form-group"><label class="form-label">URL (slug)</label><input type="text" name="slug" required value="<?= htmlspecialchars($category['slug'],ENT_QUOTES,'UTF-8') ?>" placeholder="yasam"><p class="form-helper">Küçük harf ve tire kullanılması önerilir.</p></div><button type="submit" class="btn btn-primary"><i class="fa-solid fa-check"></i> Değişiklikleri kaydet</button></form></div></section></main></body></html>