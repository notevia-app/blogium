<?php
ini_set('session.gc_maxlifetime', 3600);
session_set_cookie_params(3600);
session_start();
require_once __DIR__ . '/includes/security.php';
if (isset($_SESSION['LAST_ACTIVITY']) && time() - $_SESSION['LAST_ACTIVITY'] > 3600) {
    session_unset(); session_destroy(); header('Location: index.php?timeout=1'); exit;
}
$_SESSION['LAST_ACTIVITY'] = time();
if (empty($_SESSION['admin_logged_in'])) { header('Location: index.php'); exit; }
require_once __DIR__ . '/includes/db.php';
function poolEsc($value): string { return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8'); }
$allowed = ['candidate','published','failed','rejected','all'];
$filter = (string)($_GET['status'] ?? 'candidate');
if (!in_array($filter, $allowed, true)) $filter = 'candidate';
$query = trim((string)($_GET['q'] ?? ''));
$query = function_exists('mb_substr') ? mb_substr($query, 0, 120, 'UTF-8') : substr($query, 0, 120);
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    $id = filter_var($_POST['id'] ?? null, FILTER_VALIDATE_INT);
    $action = (string)($_POST['action'] ?? '');
    $returnFilter = (string)($_POST['return_status'] ?? 'candidate');
    if (!in_array($returnFilter, $allowed, true)) $returnFilter = 'candidate';
    $returnQuery = trim((string)($_POST['return_q'] ?? ''));
    $returnQuery = function_exists('mb_substr') ? mb_substr($returnQuery, 0, 120, 'UTF-8') : substr($returnQuery, 0, 120);
    try {
        if ($id && $id > 0 && $action === 'reject') {
            // Retained record is intentional: AI's isTopicUsed() reads all keys.
            $stmt = $pdo->prepare("UPDATE auto_post_topics SET status = 'rejected', used_at = NOW() WHERE id = ? AND status = 'candidate' AND post_id IS NULL");
            $stmt->execute([$id]);
            $_SESSION['pool_notice'] = $stmt->rowCount() ? 'Konu havuzdan çıkarıldı. Aynı başlık yeniden oluşturulmayacak.' : 'Konu kaldırılamadı; yayımlanmış veya işlenmiş olabilir.';
        } elseif ($id && $id > 0 && $action === 'restore') {
            $stmt = $pdo->prepare("UPDATE auto_post_topics SET status = 'candidate', used_at = NULL WHERE id = ? AND status = 'rejected' AND post_id IS NULL");
            $stmt->execute([$id]);
            $_SESSION['pool_notice'] = $stmt->rowCount() ? 'Konu yeniden üretim kuyruğuna eklendi.' : 'Konu geri alınamadı.';
        } else {
            $_SESSION['pool_notice'] = 'Geçersiz işlem.';
        }
    } catch (PDOException $e) {
        error_log('AI konu havuzu: ' . $e->getMessage());
        $_SESSION['pool_notice'] = 'Veritabanı işlemi başarısız.';
    }
    header('Location: topic_pool.php?' . http_build_query(['status'=>$returnFilter,'q'=>$returnQuery]));
    exit;
}
$notice = (string)($_SESSION['pool_notice'] ?? ''); unset($_SESSION['pool_notice']);
$rows = []; $counts = array_fill_keys(['candidate','published','failed','rejected'], 0); $dbError = '';
try {
    $stats = $pdo->query('SELECT status, COUNT(*) AS total FROM auto_post_topics GROUP BY status')->fetchAll(PDO::FETCH_ASSOC);
    foreach ($stats as $s) if (isset($counts[$s['status']])) $counts[$s['status']] = (int)$s['total'];
    $conditions = []; $args = [];
    if ($filter !== 'all') { $conditions[] = 't.status = ?'; $args[] = $filter; }
    if ($query !== '') { $conditions[] = '(t.topic LIKE ? OR t.angle LIKE ?)'; $args[] = '%' . $query . '%'; $args[] = '%' . $query . '%'; }
    $sql = 'SELECT t.id,t.topic,t.angle,t.score,t.status,t.post_id,t.created_at,t.used_at,c.name AS category_name,p.slug AS post_slug FROM auto_post_topics t LEFT JOIN categories c ON c.id=t.category_id LEFT JOIN posts p ON p.id=t.post_id';
    if ($conditions) $sql .= ' WHERE ' . implode(' AND ', $conditions);
    $sql .= " ORDER BY CASE t.status WHEN 'candidate' THEN 0 WHEN 'published' THEN 1 WHEN 'failed' THEN 2 ELSE 3 END, t.score DESC, t.id DESC LIMIT 250";
    $stmt = $pdo->prepare($sql); $stmt->execute($args); $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    error_log('AI pool list: ' . $e->getMessage());
    $dbError = 'Konu havuzu verileri alınamadı. auto_post_topics tablosunu kontrol et.';
}
?>
<!DOCTYPE html><html lang="tr"><head><?php include 'includes/head.php'; ?></head><body><?php include 'includes/menu.php'; ?><main class="main-content">
<section class="studio-hero"><div><div class="hero-eyebrow"><i class="fa-solid fa-wand-magic-sparkles"></i> AI EDİTÖR</div><h1>Konu Havuzu</h1><p>Yapay zekânın önerdiği içerikleri yayımlanmadan önce yönet. İstemediğin başlıkları tek tıkla üretim sırasından çıkar.</p></div><a href="posts.php" class="btn btn-primary"><i class="fa-regular fa-newspaper"></i> Yazılara git</a></section>
<div class="studio-metrics">
  <div class="studio-metric"><div><div class="stat-value"><?= $counts['candidate'] ?></div><div class="stat-label">Yayın bekleyen</div></div><div class="metric-icon metric-violet"><i class="fa-regular fa-clock"></i></div></div>
  <div class="studio-metric"><div><div class="stat-value"><?= $counts['published'] ?></div><div class="stat-label">Yayımlanan konu</div></div><div class="metric-icon metric-green"><i class="fa-solid fa-check"></i></div></div>
  <div class="studio-metric"><div><div class="stat-value"><?= $counts['rejected'] ?></div><div class="stat-label">Havuzdan çıkarılan</div></div><div class="metric-icon metric-red"><i class="fa-solid fa-ban"></i></div></div>
  <div class="studio-metric"><div><div class="stat-value"><?= $counts['failed'] ?></div><div class="stat-label">Üretim hatası</div></div><div class="metric-icon metric-amber"><i class="fa-solid fa-triangle-exclamation"></i></div></div>
</div>
<div class="page-header"><div><div class="section-eyebrow">EDİTORYAL PLANLAMA</div><h2 class="page-title">Önerilen konular</h2><p class="text-muted">Başlıkları, yaklaşım notlarını ve kategori bilgilerini incele.</p></div></div>
<?php if ($notice): ?><div class="alert alert-success"><i class="fa-solid fa-circle-check"></i> <?= poolEsc($notice) ?></div><?php endif; ?>
<?php if ($dbError): ?><div class="alert alert-error"><?= poolEsc($dbError) ?></div><?php endif; ?>
<div class="studio-card"><div class="studio-inset">
 <div class="filter-bar">
 <?php foreach (['candidate'=>'Bekleyen','published'=>'Yayımlanan','failed'=>'Başarısız','rejected'=>'Kaldırılan','all'=>'Tümü'] as $val=>$text): ?>
 <a class="filter-btn <?= $filter === $val ? 'active' : '' ?>" href="?<?= http_build_query(['status'=>$val,'q'=>$query]) ?>"><?= poolEsc($text) ?></a>
 <?php endforeach; ?></div>
 <form class="studio-search-form" method="get"><input type="hidden" name="status" value="<?= poolEsc($filter) ?>"><input name="q" class="form-control" type="search" placeholder="Konu veya açıklama ara..." value="<?= poolEsc($query) ?>" style="max-width:360px"><button class="btn btn-primary" type="submit"><i class="fa-solid fa-magnifying-glass"></i> Ara</button><?php if ($query!==''): ?><a href="topic_pool.php?status=<?= urlencode($filter) ?>" class="btn btn-secondary">Temizle</a><?php endif; ?></form>
 <p class="form-helper" style="margin:12px 0 0">En fazla 250 kayıt gösterilir. Sadece <strong>bekleyen</strong> konular kaldırılabilir; yayımlanmış yazılar etkilenmez.</p>
</div>
<div class="table-responsive"><table class="studio-table"><thead><tr><th>Konu / Yaklaşım</th><th>Kategori</th><th>Puan</th><th>Durum</th><th>İşlem</th></tr></thead><tbody>
<?php if (!$rows): ?><tr><td colspan="5"><div class="empty-state"><span class="studio-empty-icon"><i class="fa-solid fa-inbox"></i></span><div class="studio-empty-title">Bu listede konu yok</div><p>Filtreleri değiştirerek diğer konuları görebilirsin.</p></div></td></tr><?php endif; ?>
<?php foreach ($rows as $topic): ?>
<tr><td style="min-width:320px"><div class="table-title"><?= poolEsc($topic['topic']) ?></div><span class="table-subtitle"><?= poolEsc($topic['angle'] ?: 'Özel yaklaşım belirtilmemiş') ?></span><span class="table-subtitle">#<?= (int)$topic['id'] ?> · <?= poolEsc(date('d.m.Y', strtotime($topic['created_at']))) ?></span></td>
<td><span class="badge badge-blue"><?= poolEsc($topic['category_name'] ?: 'Kategorisiz') ?></span></td>
<td><strong><?= (int)$topic['score'] ?>/100</strong></td>
<td><span class="status-pill status-<?= poolEsc($topic['status']) ?>"><?= poolEsc(['candidate'=>'Bekliyor','published'=>'Yayımlandı','failed'=>'Başarısız','rejected'=>'Kaldırıldı'][$topic['status']] ?? $topic['status']) ?></span></td>
<td><div class="studio-inline-actions">
<?php if ($topic['status']==='candidate'): ?>
<form method="post" onsubmit="return confirm('Bu konuyu üretim kuyruğundan kaldırmak istiyor musun? Aynı konu tekrar önerilmeyecek.');"><input type="hidden" name="csrf_token" value="<?= poolEsc(admin_csrf_token()) ?>"><input type="hidden" name="id" value="<?= (int)$topic['id'] ?>"><input type="hidden" name="action" value="reject"><input type="hidden" name="return_status" value="<?= poolEsc($filter) ?>"><input type="hidden" name="return_q" value="<?= poolEsc($query) ?>"><button class="btn btn-danger btn-sm" type="submit"><i class="fa-solid fa-trash-can"></i> Kaldır</button></form>
<?php elseif ($topic['status']==='rejected'): ?>
<form method="post"><input type="hidden" name="csrf_token" value="<?= poolEsc(admin_csrf_token()) ?>"><input type="hidden" name="id" value="<?= (int)$topic['id'] ?>"><input type="hidden" name="action" value="restore"><input type="hidden" name="return_status" value="<?= poolEsc($filter) ?>"><input type="hidden" name="return_q" value="<?= poolEsc($query) ?>"><button class="btn btn-secondary btn-sm" type="submit"><i class="fa-solid fa-rotate-left"></i> Geri al</button></form>
<?php elseif ($topic['post_slug']): ?><a href="/yazi/<?= rawurlencode($topic['post_slug']) ?>" target="_blank" rel="noopener" class="btn btn-secondary btn-sm"><i class="fa-solid fa-arrow-up-right-from-square"></i> Yazıyı aç</a>
<?php else: ?><span class="studio-muted-caption">—</span><?php endif; ?>
</div></td></tr>
<?php endforeach; ?>
</tbody></table></div></div>
<div class="studio-card studio-inset studio-accent-panel"><div class="studio-section-heading"><div><h3 class="studio-subheading"><i class="fa-solid fa-circle-info" style="color:var(--violet)"></i> Kaldırılan konular neden saklanıyor?</h3><p class="section-subtitle">Başlığı silmek yerine “rejected” olarak arşivliyoruz. AI üreticisi tüm konu anahtarlarını kontrol ettiği için aynı konu sonraki cron'da tekrar seçilmez. İstersen geri alabilirsin.</p></div></div></div>
</main></body></html>
