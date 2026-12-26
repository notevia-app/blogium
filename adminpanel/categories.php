<?php
/**
 * Blogium - Kategori Yönetimi v3.0
 * Modern Split-View Tasarım (Liste + Hızlı Ekle)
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

$message = '';
$message_type = '';

// --- YENİ KATEGORİ EKLEME İŞLEMİ (Aynı Sayfada) ---
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'add') {
    $name = trim($_POST['name']);
    $slug = trim($_POST['slug']);

    if ($name && $slug) {
        // Slug Kontrolü
        $check = $pdo->prepare("SELECT id FROM categories WHERE slug = ?");
        $check->execute([$slug]);
        if ($check->rowCount() > 0) {
            $message = "Bu URL (slug) zaten kullanılıyor.";
            $message_type = "alert-error";
        } else {
            $stmt = $pdo->prepare("INSERT INTO categories (name, slug) VALUES (?, ?)");
            if ($stmt->execute([$name, $slug])) {
                $message = "Kategori başarıyla eklendi.";
                $message_type = "alert-success";
            } else {
                $message = "Bir hata oluştu.";
                $message_type = "alert-error";
            }
        }
    } else {
        $message = "Lütfen isim ve URL alanlarını doldurun.";
        $message_type = "alert-warning";
    }
}

// --- KATEGORİLERİ VE YAZI SAYILARINI ÇEK ---
try {
    $stmt = $pdo->query("
        SELECT c.id, c.name, c.slug, COUNT(p.id) as post_count
        FROM categories c
        LEFT JOIN posts p ON c.id = p.category_id
        GROUP BY c.id, c.name, c.slug
        ORDER BY c.name ASC
    ");
    $categories = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    $error = "Veriler alınamadı.";
}
?>
<!DOCTYPE html><html lang="tr"><head><?php include 'includes/head.php'; ?></head><body><?php include 'includes/menu.php'; ?><main class="main-content"><section class="studio-hero"><div><div class="hero-eyebrow">İÇERİK ORGANİZASYONU</div><h1>Her konu yerini bulsun.</h1><p>Kategorilerin başlıklarını ve URL yapılarını düzenle. Yeni içerik alanları aç.</p></div><a href="/" target="_blank" rel="noopener" class="btn btn-primary"><i class="fa-solid fa-arrow-up-right-from-square"></i> Siteyi gör</a></section>
<div class="page-header"><div><div class="section-eyebrow">KATEGORİLER</div><h1 class="page-title">Kategori Yönetimi</h1><p class="text-muted">Sitenin içerik taksonomisini buradan yönet.</p></div></div>
<?php if ($message): ?><div class="alert <?= htmlspecialchars($message_type,ENT_QUOTES,'UTF-8') ?>"><?= htmlspecialchars($message,ENT_QUOTES,'UTF-8') ?></div><?php endif; ?>
<div class="studio-side-by-side">
<section class="studio-card"><div class="card-header"><div><h3>Mevcut kategoriler</h3><p class="section-subtitle"><?= count($categories ?? []) ?> kategori kayıtlı</p></div><span class="badge badge-blue">YAYINDA</span></div>
<div class="table-responsive"><table class="studio-table"><thead><tr><th>Kategori</th><th>Yazılar</th><th style="text-align:right">İşlemler</th></tr></thead><tbody>
<?php if (empty($categories)): ?><tr><td colspan="3"><div class="empty-state"><div class="studio-empty-title">Henüz kategori yok</div></div></td></tr><?php endif; ?>
<?php foreach (($categories??[]) as $cat): ?>
<tr id="cat-view-<?= (int)$cat['id'] ?>"><td><div class="table-title"><?= htmlspecialchars($cat['name'],ENT_QUOTES,'UTF-8') ?></div><span class="table-subtitle">/kategori/<?= htmlspecialchars($cat['slug'],ENT_QUOTES,'UTF-8') ?></span></td><td><span class="badge badge-blue"><?= (int)$cat['post_count'] ?> yazı</span></td><td><div class="studio-inline-actions" style="justify-content:flex-end"><button type="button" class="btn btn-secondary btn-sm" onclick="categoryEdit(<?= (int)$cat['id'] ?>,true)"><i class="fa-solid fa-pen"></i> Düzenle</button><form method="post" action="delete_category.php" onsubmit="return confirm('Kategori silinsin mi? İçindeki yazılar kategorisiz kalabilir.');"><input type="hidden" name="csrf_token" value="<?= htmlspecialchars(admin_csrf_token(),ENT_QUOTES,'UTF-8') ?>"><input type="hidden" name="id" value="<?= (int)$cat['id'] ?>"><button class="btn btn-danger btn-sm" type="submit" title="Sil"><i class="fa-solid fa-trash"></i></button></form></div></td></tr>
<tr id="cat-edit-<?= (int)$cat['id'] ?>" style="display:none"><td colspan="3"><form method="post" action="update_category.php" class="studio-search-form"><input type="hidden" name="csrf_token" value="<?= htmlspecialchars(admin_csrf_token(),ENT_QUOTES,'UTF-8') ?>"><input type="hidden" name="id" value="<?= (int)$cat['id'] ?>"><input type="text" name="name" class="form-control" value="<?= htmlspecialchars($cat['name'],ENT_QUOTES,'UTF-8') ?>" required placeholder="Kategori adı" style="max-width:230px"><input type="text" name="slug" class="form-control" value="<?= htmlspecialchars($cat['slug'],ENT_QUOTES,'UTF-8') ?>" required placeholder="URL" style="max-width:230px"><button type="submit" class="btn btn-primary btn-sm">Kaydet</button><button type="button" class="btn btn-secondary btn-sm" onclick="categoryEdit(<?= (int)$cat['id'] ?>,false)">İptal</button></form></td></tr>
<?php endforeach; ?>
</tbody></table></div></section>
<aside class="studio-card"><div class="card-header"><div><h3>Yeni kategori oluştur</h3><p class="section-subtitle">İçerik alanı ekle</p></div><span class="studio-list-icon"><i class="fa-solid fa-plus"></i></span></div><div class="card-body"><form method="post"><input type="hidden" name="csrf_token" value="<?= htmlspecialchars(admin_csrf_token(),ENT_QUOTES,'UTF-8') ?>"><input type="hidden" name="action" value="add"><div class="form-group"><label class="form-label" for="catName">Kategori adı</label><input id="catName" type="text" name="name" placeholder="Örn. Psikoloji" required></div><div class="form-group"><label class="form-label" for="catSlug">Kategori adresi (slug)</label><input id="catSlug" type="text" name="slug" placeholder="psikoloji" required><p class="form-helper">Adı yazdıkça otomatik doldurulur.</p></div><button type="submit" class="btn btn-primary" style="width:100%"><i class="fa-solid fa-plus"></i> Kategori oluştur</button></form></div></aside>
</div>
<script>function categoryEdit(id,show){const a=document.getElementById('cat-view-'+id),b=document.getElementById('cat-edit-'+id);if(a&&b){a.style.display=show?'none':'table-row';b.style.display=show?'table-row':'none';}}
const n=document.getElementById('catName'), s=document.getElementById('catSlug');if(n&&s){n.addEventListener('input',function(){s.value=this.value.replace(/İ/g,'I').replace(/ı/g,'i').replace(/ş/g,'s').replace(/Ş/g,'S').replace(/ğ/g,'g').replace(/Ğ/g,'G').replace(/ü/g,'u').replace(/Ü/g,'U').replace(/ö/g,'o').replace(/Ö/g,'O').replace(/ç/g,'c').replace(/Ç/g,'C').toLowerCase().trim().replace(/[^a-z0-9\s-]/g,'').replace(/\s+/g,'-').replace(/-+/g,'-')});}</script></main></body></html>