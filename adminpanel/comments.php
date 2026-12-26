<?php
/**
 * Blogium - Yorum Yönetimi v3.0
 * Modern Feed Tasarımı ve Hızlı Filtreleme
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

// MESAJ İŞLEMLERİ
$message = $_SESSION['message'] ?? '';
$message_type = $_SESSION['message_type'] ?? '';
unset($_SESSION['message'], $_SESSION['message_type']);

// İŞLEMLER (Onayla / Sil)
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' && isset($_POST['action'], $_POST['id']) && is_numeric($_POST['id'])) {
    $id = (int)$_POST['id'];
    $action = $_POST['action'];
    $from_status = $_POST['status'] ?? 'all';

    if ($id > 0 && in_array($action, ['approve', 'delete'], true)) {
        try {
            $pdo->beginTransaction();
            $stmt = $pdo->prepare('SELECT post_id, status FROM comments WHERE id = ? FOR UPDATE');
            $stmt->execute([$id]);
            $comment = $stmt->fetch(PDO::FETCH_ASSOC);
            if ($comment) {
                if ($action === 'approve' && $comment['status'] !== 'approved') {
                    $pdo->prepare("UPDATE comments SET status = 'approved' WHERE id = ?")->execute([$id]);
                    $pdo->prepare('UPDATE posts SET comment_count = comment_count + 1 WHERE id = ?')->execute([$comment['post_id']]);
                } elseif ($action === 'delete') {
                    $pdo->prepare('DELETE FROM comments WHERE id = ?')->execute([$id]);
                    if ($comment['status'] === 'approved') {
                        $pdo->prepare('UPDATE posts SET comment_count = GREATEST(0, comment_count - 1) WHERE id = ?')->execute([$comment['post_id']]);
                    }
                }
                $_SESSION['message'] = $action === 'approve' ? 'Yorum onaylandı.' : 'Yorum silindi.';
                $_SESSION['message_type'] = 'alert-success';
            }
            $pdo->commit();
        } catch (PDOException $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            error_log('Yorum yönetimi hatası: ' . $e->getMessage());
            $_SESSION['message'] = 'İşlem sırasında hata oluştu.';
            $_SESSION['message_type'] = 'alert-error';
        }
    }
    header('Location: comments.php?status=' . urlencode(in_array($from_status, ['all','approved','pending'], true) ? $from_status : 'all'));
    exit;
}

// FİLTRELEME VE VERİ ÇEKME
$status_filter = $_GET['status'] ?? 'all';
$sql = "SELECT c.*, p.title AS post_title, p.slug AS post_slug
        FROM comments c 
        LEFT JOIN posts p ON c.post_id = p.id";

$params = [];
if ($status_filter === 'approved') {
    $sql .= " WHERE c.status = 'approved'";
} elseif ($status_filter === 'pending') {
    $sql .= " WHERE c.status = 'pending'";
}

$sql .= " ORDER BY c.created_at DESC";

try {
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $comments = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    $error = "Veriler alınamadı.";
}
?>
<!DOCTYPE html><html lang="tr"><head><?php include 'includes/head.php'; ?></head><body><?php include 'includes/menu.php'; ?><main class="main-content"><section class="studio-hero"><div><div class="hero-eyebrow">TOPLULUK YÖNETİMİ</div><h1>Okur yorumları, tek yerde.</h1><p>Geri bildirimleri incele, onayla ve topluluğu güvenle yönet.</p></div><a href="comments.php?status=pending" class="btn btn-primary"><i class="fa-regular fa-clock"></i> Bekleyenleri göster</a></section>
<div class="page-header"><div><div class="section-eyebrow">OKURLAR</div><h1 class="page-title">Yorumlar</h1><p class="text-muted">Yorumları durumuna göre filtrele, moderasyon işlemlerini gerçekleştir.</p></div></div>
<?php if ($message): ?><div class="alert <?= $message_type==='alert-error'?'alert-error':'alert-success' ?>"><?= htmlspecialchars($message,ENT_QUOTES,'UTF-8') ?></div><?php endif; ?>
<div class="filter-bar"><a class="filter-btn <?= $status_filter==='all'?'active':'' ?>" href="comments.php?status=all">Tüm yorumlar</a><a class="filter-btn <?= $status_filter==='pending'?'active':'' ?>" href="comments.php?status=pending">Onay bekleyenler</a><a class="filter-btn <?= $status_filter==='approved'?'active':'' ?>" href="comments.php?status=approved">Onaylananlar</a></div>
<section class="studio-card"><div class="card-header"><div><h3>Yorum akışı</h3><p class="section-subtitle"><?= count($comments??[]) ?> kayıt görüntüleniyor</p></div></div>
<?php if (empty($comments)): ?><div class="empty-state"><span class="studio-empty-icon"><i class="fa-regular fa-comments"></i></span><div class="studio-empty-title">Henüz yorum yok</div><p>Bu filtreye uygun bir yorum bulunamadı.</p></div><?php endif; ?>
<?php foreach (($comments??[]) as $comment): ?><article class="comment-item"><div class="comment-avatar"><?= htmlspecialchars(mb_strtoupper(mb_substr((string)$comment['author'],0,1,'UTF-8'),'UTF-8'),ENT_QUOTES,'UTF-8') ?></div><div class="comment-content"><div class="comment-header"><div><div class="comment-author"><?= htmlspecialchars($comment['author'],ENT_QUOTES,'UTF-8') ?></div><div class="comment-meta"><?= date('d.m.Y H:i',strtotime($comment['created_at'])) ?></div></div><span class="badge <?= $comment['status']==='pending'?'badge-warning':'badge-success' ?>"><?= $comment['status']==='pending'?'Onay bekliyor':'Onaylandı' ?></span></div>
<div class="comment-text"><?= nl2br(htmlspecialchars($comment['content']??'',ENT_QUOTES,'UTF-8')) ?></div><div style="display:flex;justify-content:space-between;gap:14px;align-items:center;flex-wrap:wrap"><a class="comment-post-link" href="/yazi/<?= rawurlencode($comment['post_slug']??'') ?>#comments" target="_blank" rel="noopener"><i class="fa-solid fa-link"></i> <?= htmlspecialchars($comment['post_title']??'Yazı',ENT_QUOTES,'UTF-8') ?></a><div class="comment-actions">
<?php if ($comment['status']==='pending'): ?><form method="post" action="comments.php"><input type="hidden" name="csrf_token" value="<?= htmlspecialchars(admin_csrf_token(),ENT_QUOTES,'UTF-8') ?>"><input type="hidden" name="id" value="<?= (int)$comment['id'] ?>"><input type="hidden" name="action" value="approve"><input type="hidden" name="status" value="<?= htmlspecialchars($status_filter,ENT_QUOTES,'UTF-8') ?>"><button type="submit" class="btn btn-primary btn-sm"><i class="fa-solid fa-check"></i> Onayla</button></form><?php endif; ?>
<form method="post" action="comments.php" onsubmit="return confirm('Bu yorumu silmek istiyor musun?')"><input type="hidden" name="csrf_token" value="<?= htmlspecialchars(admin_csrf_token(),ENT_QUOTES,'UTF-8') ?>"><input type="hidden" name="id" value="<?= (int)$comment['id'] ?>"><input type="hidden" name="action" value="delete"><input type="hidden" name="status" value="<?= htmlspecialchars($status_filter,ENT_QUOTES,'UTF-8') ?>"><button class="btn btn-danger btn-sm" type="submit"><i class="fa-solid fa-trash"></i> Sil</button></form></div></div></div></article><?php endforeach; ?>
</section></main></body></html>