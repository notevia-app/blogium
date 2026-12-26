<?php
/**
 * Blogium - Sabit Sayfa Yönetimi v3.1
 * Ekleme ve Silme Özellikleri Eklendi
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

// Kurumsal ve veri hakki sayfalari silinmemeli: URL'lere yonlenen linkler bozulur.
$protected_page_slugs = ['hakkimizda', 'kullanici-sozlesmesi', 'gizlilik-politikasi', 'cerez-politikasi', 'kvkk-aydinlatma', 'kullanim-kosullari', 'hesap-silme'];

// SİLME İŞLEMİ
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' && isset($_POST['delete'])) {
    $delete_id = (int)$_POST['delete'];
    
    // Korumali sayfalari silme, yalnizca iceriklerini duzenlet.
    $guard = $pdo->prepare("SELECT slug FROM pages WHERE id = ? LIMIT 1");
    $guard->execute([$delete_id]);
    $slug_to_delete = $guard->fetchColumn();
    if ($slug_to_delete !== false && in_array($slug_to_delete, $protected_page_slugs, true)) {
        header("Location: pages.php?msg=protected");
        exit;
    }
    // Silmeden önce kontrol et
    $stmt = $pdo->prepare("DELETE FROM pages WHERE id = ?");
    if ($stmt->execute([$delete_id])) {
        header("Location: pages.php?msg=deleted");
        exit;
    }
}

// MESAJLARI GÖSTER
$msg = "";
if (isset($_GET['success'])) $msg = '<div class="alert badge-success" style="padding:15px; margin-bottom:20px; border-radius:8px; background:#dcfce7; color:#166534;">Sayfa başarıyla oluşturuldu.</div>';
if (isset($_GET['msg']) && $_GET['msg']=='protected') $msg = '<div class="alert" style="padding:15px; margin-bottom:20px; border-radius:8px; background:#fef3c7; color:#92400e;">Bu kurumsal sayfa bağlantıları korumak için silinemez. İçeriğini düzenleyebilirsiniz.</div>';
if (isset($_GET['msg']) && $_GET['msg']=='deleted') $msg = '<div class="alert badge-success" style="padding:15px; margin-bottom:20px; border-radius:8px; background:#dcfce7; color:#166534;">Sayfa başarıyla silindi.</div>';

// SAYFALARI ÇEK
try {
    $stmt = $pdo->query("SELECT * FROM pages ORDER BY title ASC");
    $pages = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    $error = "Veriler alınamadı.";
}
?>
<!DOCTYPE html><html lang="tr"><head><?php include 'includes/head.php'; ?></head><body><?php include 'includes/menu.php'; ?><main class="main-content"><section class="studio-hero"><div><div class="hero-eyebrow">KURUMSAL İÇERİK</div><h1>Sayfalarını kolayca düzenle.</h1><p>Hakkımızda, gizlilik ve diğer sabit sayfalar sitenin kurumsal kimliğini oluşturur.</p></div><a class="btn btn-primary" href="add_page.php"><i class="fa-solid fa-plus"></i> Yeni sayfa</a></section>
<div class="page-header"><div><div class="section-eyebrow">SİTE YAPISI</div><h1 class="page-title">Sabit Sayfalar</h1><p class="text-muted">Tüm sabit sayfalar burada listelenir. Yeni oluşturulan sayfalar aynı kurumsal tasarım şablonunu kullanır.</p></div></div>
<?= $msg ?>
<section class="studio-card"><div class="card-header"><div><h3>Sayfa listesi</h3><p class="section-subtitle"><?= count($pages??[]) ?> sayfa mevcut</p></div></div><div class="table-responsive"><table class="studio-table"><thead><tr><th>Sayfa</th><th>URL adresi</th><th>Oluşturulma</th><th style="text-align:right">İşlemler</th></tr></thead><tbody>
<?php if (empty($pages)): ?><tr><td colspan="4"><div class="empty-state"><span class="studio-empty-icon"><i class="fa-regular fa-file-lines"></i></span><div class="studio-empty-title">Henüz sayfa yok</div></div></td></tr><?php endif; ?>
<?php foreach (($pages??[]) as $page): ?><tr><td><div style="display:flex;align-items:center;gap:13px"><span class="studio-list-icon"><i class="fa-regular fa-file-lines"></i></span><span class="table-title"><?= htmlspecialchars($page['title'],ENT_QUOTES,'UTF-8') ?></span></div></td><td><span class="mono">/<?= htmlspecialchars($page['slug'],ENT_QUOTES,'UTF-8') ?></span></td><td><?= isset($page['created_at'])?date('d.m.Y',strtotime($page['created_at'])):'—' ?></td><td><div class="studio-inline-actions" style="justify-content:flex-end"><a href="/<?= rawurlencode($page['slug']) ?>" target="_blank" rel="noopener" title="Sayfayı aç" class="btn btn-secondary btn-sm"><i class="fa-solid fa-arrow-up-right-from-square"></i></a><a href="edit_page.php?id=<?= (int)$page['id'] ?>" class="btn btn-secondary btn-sm"><i class="fa-solid fa-pen"></i> Düzenle</a><?php if (!in_array($page['slug'], $protected_page_slugs, true)): ?><form method="post" action="pages.php" onsubmit="return confirm('Bu sayfa silinsin mi?')"><input type="hidden" name="csrf_token" value="<?= htmlspecialchars(admin_csrf_token(),ENT_QUOTES,'UTF-8') ?>"><input type="hidden" name="delete" value="<?= (int)$page['id'] ?>"><button type="submit" class="btn btn-danger btn-sm"><i class="fa-solid fa-trash"></i></button></form><?php else: ?><span class="btn btn-secondary btn-sm" title="Kurumsal sayfa silinemez, yalnızca düzenlenebilir" style="cursor:default;opacity:.68"><i class="fa-solid fa-lock"></i></span><?php endif; ?></div></td></tr><?php endforeach; ?>
</tbody></table></div></section></main></body></html>