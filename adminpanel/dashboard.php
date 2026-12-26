<?php
/**
 * Blogium - Modern Dashboard v3.1
 * Estetik Grid Tasarımı ve Canlı İstatistikler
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

// --- YARDIMCI FONKSİYONLAR ---
function trDate($date){
    $aylar = ['Ocak','Şubat','Mart','Nisan','Mayıs','Haziran','Temmuz','Ağustos','Eylül','Ekim','Kasım','Aralık'];
    return date("d", strtotime($date)) . ' ' . $aylar[date("n", strtotime($date))-1] . ' ' . date("Y", strtotime($date));
}

function getGreeting() {
    $hour = date('H');
    if ($hour >= 5 && $hour < 12) return "Günaydın";
    if ($hour >= 12 && $hour < 18) return "Tünaydın";
    if ($hour >= 18 && $hour < 22) return "İyi Akşamlar";
    return "İyi Geceler";
}

// --- VERİLERİ ÇEKME ---
try {
    // 1. Europe/Istanbul günü ve ayı: aralık sorguları indeks kullanabilir.
    $timezone = new DateTimeZone('Europe/Istanbul');
    $todayStart = new DateTimeImmutable('today', $timezone);
    $tomorrowStart = $todayStart->modify('+1 day');
    $monthStart = $todayStart->modify('first day of this month');
    $nextMonthStart = $monthStart->modify('+1 month');
    $yearStart = $todayStart->setDate((int)$todayStart->format('Y'), 1, 1);
    $nextYearStart = $yearStart->modify('+1 year');

    // 2. Kişisel tanımlayıcı içermeyen toplu sayfa görüntülemeleri.
    // DATE/MONTH/YEAR(visit_date) yerine indeks-dostu sınırlar.
    try {
        $stmt = $pdo->prepare('SELECT COALESCE(SUM(views),0) FROM blogium_pageviews_hourly WHERE hour_start >= ? AND hour_start < ?');
        $stmt->execute([$todayStart->format('Y-m-d H:i:s'), $tomorrowStart->format('Y-m-d H:i:s')]);
        $count_today = (int)$stmt->fetchColumn();
        $stmt->execute([$monthStart->format('Y-m-d H:i:s'), $nextMonthStart->format('Y-m-d H:i:s')]);
        $count_month = (int)$stmt->fetchColumn();
        $stmt->execute([$yearStart->format('Y-m-d H:i:s'), $nextYearStart->format('Y-m-d H:i:s')]);
        $count_year = (int)$stmt->fetchColumn();
    } catch (PDOException $e) {
        error_log('Dashboard ziyaret istatistikleri: ' . $e->getMessage());
        $count_today = $count_month = $count_year = 0;
    }

    // 3. İçerik Sayaçları
    $total_posts = $pdo->query("SELECT COUNT(*) FROM posts")->fetchColumn();
    $pending_comments = $pdo->query("SELECT COUNT(*) FROM comments WHERE status = 'pending'")->fetchColumn();

    // 4. Popüler İçerikler
    $popular_posts = $pdo->query("SELECT title, views, slug, created_at FROM posts ORDER BY views DESC LIMIT 5")->fetchAll();

    // 5. Son Yorumlar
    $recent_comments = $pdo->query("
        SELECT c.author, c.content, c.status, c.created_at, p.title as post_title 
        FROM comments c 
        LEFT JOIN posts p ON c.post_id = p.id 
        ORDER BY c.created_at DESC LIMIT 5
    ")->fetchAll();

} catch (PDOException $e) {
    $error = "Veriler alınamadı.";
}

// İzleme panosu: sorgular tek tek korunur; tablo yoksa panel çalışmaya devam eder.
$count_today = (int)($count_today ?? 0);
$count_month = (int)($count_month ?? 0);
$count_year = (int)($count_year ?? 0);
$total_posts = (int)($total_posts ?? 0);
$pending_comments = (int)($pending_comments ?? 0);
$popular_posts = $popular_posts ?? [];
$recent_comments = $recent_comments ?? [];
$today_posts = 0;
$last_week_posts = 0;
$total_reads = 0;
$ai_pending = 0;
$ai_published = 0;
$recent_posts = [];
$category_stats = [];
$daily_visits = [];
$chartToday = new DateTimeImmutable('today', new DateTimeZone('Europe/Istanbul'));
for ($i = 6; $i >= 0; $i--) {
    $date = $chartToday->modify("-{$i} days")->format('Y-m-d');
    $daily_visits[$date] = 0;
}
try {
    $today_posts = (int)$pdo->query("SELECT COUNT(*) FROM posts WHERE created_at >= CURDATE() AND created_at < CURDATE() + INTERVAL 1 DAY")->fetchColumn();
    $last_week_posts = (int)$pdo->query("SELECT COUNT(*) FROM posts WHERE created_at >= CURDATE() - INTERVAL 6 DAY")->fetchColumn();
    $total_reads = (int)$pdo->query('SELECT COALESCE(SUM(views), 0) FROM posts')->fetchColumn();
    $recent_posts = $pdo->query("SELECT title, slug, created_at, views FROM posts ORDER BY created_at DESC LIMIT 6")->fetchAll(PDO::FETCH_ASSOC);
    $category_stats = $pdo->query("SELECT c.name, COUNT(p.id) AS total FROM categories c LEFT JOIN posts p ON p.category_id = c.id GROUP BY c.id, c.name ORDER BY total DESC, c.name ASC LIMIT 6")->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    error_log('Dashboard content metrics: ' . $e->getMessage());
}
try {
    $chartStart = $chartToday->modify('-6 days')->format('Y-m-d H:i:s');
    $chartEnd = $chartToday->modify('+1 day')->format('Y-m-d H:i:s');
    $visitStmt = $pdo->prepare('SELECT DATE(hour_start) AS day, SUM(views) AS total FROM blogium_pageviews_hourly WHERE hour_start >= ? AND hour_start < ? GROUP BY DATE(hour_start) ORDER BY day ASC');
    $visitStmt->execute([$chartStart, $chartEnd]);
    $visitRows = $visitStmt->fetchAll(PDO::FETCH_ASSOC);
    foreach ($visitRows as $row) {
        if (isset($daily_visits[$row['day']])) $daily_visits[$row['day']] = (int)$row['total'];
    }
} catch (PDOException $e) {
    error_log('Dashboard visit chart: ' . $e->getMessage());
}
try {
    $aiCounters = $pdo->query("SELECT status, COUNT(*) AS total FROM auto_post_topics WHERE status IN ('candidate', 'published') GROUP BY status")->fetchAll(PDO::FETCH_ASSOC);
    foreach ($aiCounters as $row) {
        if ($row['status'] === 'candidate') $ai_pending = (int)$row['total'];
        if ($row['status'] === 'published') $ai_published = (int)$row['total'];
    }
} catch (PDOException $e) { /* AI tablosu isteğe bağlı. */ }
$max_visits = max(1, max($daily_visits));
$max_category = max(1, (int)max(array_merge([0], array_column($category_stats, 'total'))));
$admin_name = $_SESSION['admin_username'] ?? 'Yönetici';
?>
<!DOCTYPE html><html lang="tr"><head><?php include 'includes/head.php'; ?></head><body><?php include 'includes/menu.php'; ?><main class="main-content"><section class="studio-hero"><div><div class="hero-eyebrow">BLOGIUM · YAYIN MERKEZİ</div><h1><?= htmlspecialchars(getGreeting(),ENT_QUOTES,'UTF-8') ?>, <?= htmlspecialchars($admin_name,ENT_QUOTES,'UTF-8') ?> <span aria-hidden="true">✦</span></h1><p>Sitenin performansı, içerik akışı ve editoryal sıran tek ekranda. Bugün neler olduğunu buradan yönetebilirsin.</p></div><a class="btn btn-primary" href="add_post.php"><i class="fa-solid fa-plus"></i> Yeni yazı oluştur</a></section>
<div class="studio-metrics">
<div class="studio-metric"><div><div class="stat-value"><?= number_format((int)$count_today, 0, ',', '.') ?></div><div class="stat-label">Bugünkü sayfa gösterimi</div></div><div class="metric-icon metric-violet"><i class="fa-solid fa-eye"></i></div></div>
<div class="studio-metric"><div><div class="stat-value"><?= number_format((int)$count_month, 0, ',', '.') ?></div><div class="stat-label">Bu ay sayfa gösterimi</div></div><div class="metric-icon metric-blue"><i class="fa-solid fa-chart-line"></i></div></div>
<div class="studio-metric"><div><div class="stat-value"><?= number_format((int)$total_posts, 0, ',', '.') ?></div><div class="stat-label">Yayındaki yazılar</div></div><div class="metric-icon metric-green"><i class="fa-regular fa-newspaper"></i></div></div>
<div class="studio-metric"><div><div class="stat-value"><?= number_format((int)$pending_comments, 0, ',', '.') ?></div><div class="stat-label">Onay bekleyen yorum</div></div><div class="metric-icon metric-amber"><i class="fa-regular fa-comments"></i></div></div>
</div>
<div class="studio-two-columns">
<section class="studio-card"><div class="card-header"><div><h3>Sayfa gösterimi eğilimi</h3><p class="section-subtitle">Son 7 gün · izin durumundan bağımsız, tekil kişi sayısı değil</p></div><span class="badge badge-blue">7 GÜN</span></div><div class="studio-chart">
<?php foreach ($daily_visits as $day=>$count): ?><div class="studio-chart-col"><div class="studio-chart-number"><?= (int)$count ?></div><div class="studio-chart-bar" style="height:<?= max(4,round(((int)$count/$max_visits)*150)) ?>px"></div><div class="studio-chart-label"><?= date('d.m',strtotime($day)) ?></div></div><?php endforeach; ?>
</div><div class="studio-inset"><div class="studio-mini-stat"><span class="studio-muted-caption">Toplam okunma</span><strong><?= number_format((int)$total_reads,0,',','.') ?></strong><small>Tüm yazıların toplam görüntülenmesi</small></div></div></section>
<section class="studio-card"><div class="card-header"><div><h3>Editör masası</h3><p class="section-subtitle">İçerik üretiminin durumu</p></div><i class="fa-solid fa-wand-magic-sparkles" style="color:var(--violet)"></i></div>
<div class="studio-list-row"><span class="studio-list-icon"><i class="fa-regular fa-clock"></i></span><div class="studio-list-text"><strong>Üretim bekleyen konular</strong><small>AI konu havuzundaki taslaklar</small></div><span class="badge badge-warning"><?= (int)$ai_pending ?></span></div>
<div class="studio-list-row"><span class="studio-list-icon mint"><i class="fa-solid fa-check"></i></span><div class="studio-list-text"><strong>Yayımlanan AI konuları</strong><small>Otomasyonun tamamladıkları</small></div><span class="badge badge-success"><?= (int)$ai_published ?></span></div>
<div class="studio-list-row"><span class="studio-list-icon amber"><i class="fa-solid fa-plus"></i></span><div class="studio-list-text"><strong>Son 7 günün yazıları</strong><small>Güncel yayın performansı</small></div><span class="badge badge-blue"><?= (int)$last_week_posts ?></span></div>
<div class="studio-inset"><a href="topic_pool.php" class="btn btn-primary" style="width:100%"><i class="fa-solid fa-list-check"></i> AI Konu Havuzunu Yönet <i class="fa-solid fa-arrow-right"></i></a></div></section>
</div>
<div class="studio-two-columns">
<section class="studio-card"><div class="card-header"><div><h3>Son yayımlananlar</h3><p class="section-subtitle">İçerik akışına hızlı erişim</p></div><a class="studio-link" href="posts.php">Tüm yazılar <i class="fa-solid fa-arrow-right"></i></a></div>
<?php if (!$recent_posts): ?><div class="empty-state"><span class="studio-empty-icon"><i class="fa-regular fa-newspaper"></i></span><div class="studio-empty-title">Henüz yazı yok</div></div><?php endif; ?>
<?php foreach ($recent_posts as $post): ?><div class="studio-list-row"><span class="studio-list-icon"><i class="fa-regular fa-file-lines"></i></span><div class="studio-list-text"><a href="/yazi/<?= rawurlencode($post['slug']) ?>" target="_blank" rel="noopener"><strong><?= htmlspecialchars($post['title'],ENT_QUOTES,'UTF-8') ?></strong></a><small><?= date('d.m.Y',strtotime($post['created_at'])) ?></small></div><span class="badge badge-blue"><?= number_format((int)$post['views']) ?> <i class="fa-regular fa-eye"></i></span></div><?php endforeach; ?></section>
<section class="studio-card"><div class="card-header"><div><h3>Kategori dağılımı</h3><p class="section-subtitle">En çok içerik barındıran alanlar</p></div><a class="studio-link" href="categories.php">Yönet</a></div><div class="studio-inset">
<?php foreach ($category_stats as $cat): ?><div style="margin-bottom:18px"><div style="display:flex;justify-content:space-between;gap:10px;margin-bottom:8px;font-size:.83rem"><strong><?= htmlspecialchars($cat['name'],ENT_QUOTES,'UTF-8') ?></strong><span class="studio-muted-caption"><?= (int)$cat['total'] ?> yazı</span></div><div class="studio-progress-track"><div class="studio-progress-fill" style="width:<?= max(2,min(100,round((int)$cat['total']/$max_category*100))) ?>%"></div></div></div><?php endforeach; ?>
<?php if (!$category_stats): ?><p class="text-muted">Kategori verisi bulunamadı.</p><?php endif; ?></div></section>
</div>
<div class="quick-actions-bar"><a href="add_post.php" class="btn btn-primary"><i class="fa-solid fa-plus"></i> Yeni yazı</a><a href="comments.php?status=pending" class="btn btn-secondary"><i class="fa-regular fa-comments"></i> Yorumları yönet</a><a href="topic_pool.php" class="btn btn-secondary"><i class="fa-solid fa-wand-magic-sparkles"></i> AI konular</a><a href="settings.php" class="btn btn-secondary"><i class="fa-solid fa-sliders"></i> Site ayarları</a></div></main></body></html>