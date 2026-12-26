<?php
/**
 * Blogium - Menü Yönetimi v3.0
 * Sürükle-Bırak Destekli Modern Tasarım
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
require 'includes/db.php';

// MESAJLARI AL
$message = $_SESSION['message'] ?? '';
$message_type = $_SESSION['message_type'] ?? '';
unset($_SESSION['message'], $_SESSION['message_type']);

// MENÜLERİ ÇEK
try {
    // order_index sütunu varsa ona göre, yoksa id'ye göre sırala
    $menus = $pdo->query("SELECT * FROM header_menu ORDER BY id ASC")->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) { $menus = []; }

// KATEGORİLERİ ÇEK (Link eklerken kolaylık olsun diye)
try {
    $categories = $pdo->query("SELECT name, slug FROM categories ORDER BY name ASC")->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) { $categories = []; }

?>
<!DOCTYPE html><html lang="tr"><head><?php include 'includes/head.php'; ?></head><body><?php include 'includes/menu.php'; ?><main class="main-content"><section class="studio-hero"><div><div class="hero-eyebrow">NAVİGASYON DÜZENİ</div><h1>Ziyaretçileri doğru yerlere yönlendir.</h1><p>Üst menüde görünen bağlantıları düzenle, kategorileri ekle ve navigasyonu sade tut.</p></div></section><div class="page-header"><div><div class="section-eyebrow">SİTE MENÜSÜ</div><h2 class="page-title">Menü Yönetimi</h2><p class="text-muted">Mevcut menü öğeleri ve yeni bağlantılar.</p></div></div>
<?php if ($message): ?><div class="alert <?= $message_type==='success'?'alert-success':'alert-error' ?>"><?= htmlspecialchars($message,ENT_QUOTES,'UTF-8') ?></div><?php endif; ?>
<div class="studio-side-by-side"><section class="studio-card"><div class="card-header"><div><h3>Aktif menü bağlantıları</h3><p class="section-subtitle"><?= count($menus) ?> bağlantı</p></div></div><div id="menuContainer">
<?php if (!$menus): ?><div class="empty-state"><span class="studio-empty-icon"><i class="fa-solid fa-bars-staggered"></i></span><div class="studio-empty-title">Menü boş</div><p>Sağ taraftan yeni bir menü öğesi ekleyebilirsin.</p></div><?php endif; ?>
<?php foreach ($menus as $menu): ?><div class="menu-wrapper" data-id="<?= (int)$menu['id'] ?>"><div class="menu-list-item" id="view-<?= (int)$menu['id'] ?>"><span class="studio-list-icon"><i class="fa-solid fa-link"></i></span><div class="menu-info"><div class="table-title"><?= htmlspecialchars($menu['title'],ENT_QUOTES,'UTF-8') ?></div><span class="table-subtitle"><?= htmlspecialchars($menu['url'],ENT_QUOTES,'UTF-8') ?></span></div><div class="studio-inline-actions"><button type="button" class="btn btn-secondary btn-sm edit-btn" data-id="<?= (int)$menu['id'] ?>"><i class="fa-solid fa-pen"></i></button><form method="post" action="delete_menu.php" onsubmit="return confirm('Menü bağlantısı kaldırılsın mı?')"><input type="hidden" name="csrf_token" value="<?= htmlspecialchars(admin_csrf_token(),ENT_QUOTES,'UTF-8') ?>"><input type="hidden" name="id" value="<?= (int)$menu['id'] ?>"><button type="submit" class="btn btn-danger btn-sm"><i class="fa-solid fa-trash"></i></button></form></div></div>
<div class="edit-form-wrapper" id="edit-<?= (int)$menu['id'] ?>"><form method="post" action="update_menu.php" class="edit-grid"><input type="hidden" name="csrf_token" value="<?= htmlspecialchars(admin_csrf_token(),ENT_QUOTES,'UTF-8') ?>"><input type="hidden" name="id" value="<?= (int)$menu['id'] ?>"><input class="form-control" name="title" value="<?= htmlspecialchars($menu['title'],ENT_QUOTES,'UTF-8') ?>" required style="flex:1;min-width:130px"><input class="form-control" name="url" value="<?= htmlspecialchars($menu['url'],ENT_QUOTES,'UTF-8') ?>" required style="flex:1;min-width:180px"><button class="btn btn-primary btn-sm" type="submit">Kaydet</button><button type="button" class="btn btn-secondary btn-sm cancel-btn" data-id="<?= (int)$menu['id'] ?>">İptal</button></form></div></div><?php endforeach; ?></div></section>
<aside class="studio-card"><div class="card-header"><div><h3>Yeni bağlantı</h3><p class="section-subtitle">Navigasyona ekle</p></div><span class="studio-list-icon"><i class="fa-solid fa-plus"></i></span></div><div class="card-body"><form method="post" action="insert_menu.php"><input type="hidden" name="csrf_token" value="<?= htmlspecialchars(admin_csrf_token(),ENT_QUOTES,'UTF-8') ?>"><div class="form-group"><label class="form-label">Menü başlığı</label><input type="text" name="title" required placeholder="Örn. Hakkımızda"></div><div class="form-group"><label class="form-label">Bağlantı türü</label><div class="studio-inline-actions"><button type="button" class="btn btn-secondary btn-sm" id="typeManual">Manuel</button><button type="button" class="btn btn-secondary btn-sm" id="typeCat">Kategori</button></div></div><div class="form-group" id="groupManual"><label class="form-label">Bağlantı adresi</label><input type="text" name="url" id="manualUrl" placeholder="/hakkimizda" required></div><div class="form-group" id="groupCat" style="display:none"><label class="form-label">Kategori seç</label><select id="catSelect"><option value="">Kategori seçiniz</option><?php foreach ($categories as $cat): ?><option value="/kategori/<?= htmlspecialchars($cat['slug'],ENT_QUOTES,'UTF-8') ?>"><?= htmlspecialchars($cat['name'],ENT_QUOTES,'UTF-8') ?></option><?php endforeach; ?></select></div><button class="btn btn-primary" type="submit" style="width:100%"><i class="fa-solid fa-plus"></i> Menüye ekle</button></form></div></aside></div></main><script>
(function(){const manual=document.getElementById('typeManual'),cat=document.getElementById('typeCat'),gManual=document.getElementById('groupManual'),gCat=document.getElementById('groupCat'),input=document.getElementById('manualUrl'),select=document.getElementById('catSelect');manual.addEventListener('click',()=>{gManual.style.display='block';gCat.style.display='none'});cat.addEventListener('click',()=>{gCat.style.display='block';gManual.style.display='block'});select.addEventListener('change',()=>{if(select.value)input.value=select.value});document.querySelectorAll('.edit-btn').forEach(b=>b.addEventListener('click',()=>{const id=b.dataset.id;document.getElementById('view-'+id).style.display='none';document.getElementById('edit-'+id).style.display='block'}));document.querySelectorAll('.cancel-btn').forEach(b=>b.addEventListener('click',()=>{const id=b.dataset.id;document.getElementById('view-'+id).style.display='flex';document.getElementById('edit-'+id).style.display='none'}));})();
</script></body></html>