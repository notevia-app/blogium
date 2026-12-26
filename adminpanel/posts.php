<?php
/**
 * Blogium - Gelişmiş Yazı Listesi
 * Modern ve Görsel Odaklı Tasarım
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

// Arama Mantığı (Basit)
$search = $_GET['q'] ?? '';
$params = [];
$sql = "SELECT p.*, c.name as category_name 
        FROM posts p 
        LEFT JOIN categories c ON p.category_id = c.id";

if ($search) {
    $sql .= " WHERE p.title LIKE ?";
    $params[] = "%$search%";
}

$sql .= " ORDER BY p.created_at DESC";

try {
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $posts = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    $error = "Veriler alınamadı.";
}
?>
<!DOCTYPE html><html lang="tr"><head><?php include 'includes/head.php'; ?></head><body><?php include 'includes/menu.php'; ?><main class="main-content"><section class="studio-hero"><div><div class="hero-eyebrow">İÇERİK KÜTÜPHANESİ</div><h1>Yazılarını tek yerden yönet.</h1><p>Yayımlanmış içerikleri bul, düzenle, performanslarını takip et ve yeni içerikler oluştur.</p></div><a href="add_post.php" class="btn btn-primary"><i class="fa-solid fa-plus"></i> Yeni yazı</a></section>
<div class="page-header"><div><div class="section-eyebrow">İÇERİK YÖNETİMİ</div><h1 class="page-title">Tüm Yazılar</h1><p class="text-muted">Başlık araması yapabilir veya yazılarını doğrudan düzenleyebilirsin.</p></div></div>
<div class="studio-card"><div class="card-header"><div><h3>Yazı arşivi</h3><p class="section-subtitle"><?= count($posts ?? []) ?> içerik listeleniyor</p></div><form method="get" class="studio-search-form"><input class="form-control" name="q" type="search" value="<?= htmlspecialchars($search,ENT_QUOTES,'UTF-8') ?>" placeholder="Başlığa göre ara..." style="width:240px"><button type="submit" class="btn btn-primary btn-sm"><i class="fa-solid fa-magnifying-glass"></i> Ara</button></form></div>
<div class="table-responsive"><table class="studio-table"><thead><tr><th>Yazı</th><th>Kategori</th><th>Görüntülenme</th><th>Yayımlanma</th><th style="text-align:right">İşlemler</th></tr></thead><tbody>
<?php if (empty($posts)): ?><tr><td colspan="5"><div class="empty-state"><span class="studio-empty-icon"><i class="fa-regular fa-file-lines"></i></span><div class="studio-empty-title">Yazı bulunamadı</div><p>Aramayı temizle veya yeni bir yazı oluştur.</p><br><a class="btn btn-secondary" href="posts.php">Aramayı temizle</a></div></td></tr><?php endif; ?>
<?php foreach (($posts ?? []) as $post): ?><tr>
<td style="min-width:290px"><div style="display:flex;align-items:center;gap:13px"><?php if (!empty($post['image_url'])): ?><img class="post-thumb" loading="lazy" src="<?= htmlspecialchars(preg_match('~^https?://~i',$post['image_url']) ? $post['image_url'] : '../'.ltrim($post['image_url'],'/'),ENT_QUOTES,'UTF-8') ?>" alt=""><?php else: ?><span class="studio-list-icon" style="width:78px;height:52px"><i class="fa-regular fa-image"></i></span><?php endif; ?><div><div class="table-title"><?= htmlspecialchars($post['title'],ENT_QUOTES,'UTF-8') ?></div><span class="table-subtitle">/<?= htmlspecialchars($post['slug'],ENT_QUOTES,'UTF-8') ?></span></div></div></td>
<td><span class="badge badge-blue"><?= htmlspecialchars($post['category_name'] ?: '—',ENT_QUOTES,'UTF-8') ?></span></td><td><strong><?= number_format((int)$post['views'],0,',','.') ?></strong></td><td><div style="font-weight:700"><?= date('d.m.Y',strtotime($post['created_at'])) ?></div><span class="table-subtitle"><?= date('H:i',strtotime($post['created_at'])) ?></span></td>
<td><div class="studio-inline-actions" style="justify-content:flex-end"><a class="btn btn-secondary btn-sm" title="Yazıyı görüntüle" target="_blank" rel="noopener" href="/yazi/<?= rawurlencode($post['slug']) ?>"><i class="fa-solid fa-arrow-up-right-from-square"></i></a><a class="btn btn-secondary btn-sm" title="Düzenle" href="edit_post.php?id=<?= (int)$post['id'] ?>"><i class="fa-solid fa-pen"></i></a>
<form method="post" action="delete_post.php" onsubmit="return confirm('Bu yazıyı silmek istiyor musunuz? Bu işlem geri alınamaz.');"><input type="hidden" name="csrf_token" value="<?= htmlspecialchars(admin_csrf_token(),ENT_QUOTES,'UTF-8') ?>"><input type="hidden" name="id" value="<?= (int)$post['id'] ?>"><button type="submit" class="btn btn-danger btn-sm" title="Sil"><i class="fa-solid fa-trash"></i></button></form>
</div></td></tr><?php endforeach; ?>
</tbody></table></div></div></main></body></html>