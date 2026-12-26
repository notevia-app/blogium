<?php
require_once __DIR__ . '/includes/pagination.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Doğrudan eski PHP URL'si açıldıysa tercih edilen kategori yoluna 301 yönlendir.
// Apache iç yönlendirmeleri REQUEST_URI içinde /kategori/... biçiminde kalır.
$incomingPath = parse_url((string)($_SERVER['REQUEST_URI'] ?? ''), PHP_URL_PATH);
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'GET'
    && is_string($incomingPath) && preg_match('~^/(?:category|category\.php)/?$~i', $incomingPath)
    && isset($_GET['slug']) && is_string($_GET['slug'])
    && preg_match('/^[a-z0-9-]{1,180}$/iD', $_GET['slug'])) {
    $destination = '/kategori/' . rawurlencode($_GET['slug']);
    $p = filter_input(INPUT_GET, 'page', FILTER_VALIDATE_INT);
    if (is_int($p) && $p > 1) $destination .= '?page=' . min($p, 10000);
    header('Location: https://www.blogium.net' . $destination, true, 301);
    exit;
}

require_once __DIR__ . '/adminpanel/includes/db.php';
require_once __DIR__ . '/includes/performance.php';

// URL'den kategori slug'ını al
$category_slug = $_GET['slug'] ?? '';
if (!is_string($category_slug) || !preg_match('/^[a-z0-9-]{1,180}$/i', $category_slug)) {
    require __DIR__ . '/errors/400.php'; exit;
}

// Slug boşsa anasayfaya yönlendir
if (empty($category_slug)) {
    header("Location: /"); 
    exit;
}

// --- SAYFALAMA AYARLARI ---
$limit = 10; // Sayfa başına gösterilecek yazı sayısı
$page = isset($_GET['page']) && is_numeric($_GET['page']) ? (int)$_GET['page'] : 1;
if ($page < 1) $page = 1;
$page = min($page, 10000);
$offset = ($page - 1) * $limit;

$category = null;
$posts = [];
$total_posts = 0;
$total_pages = 0;

try {
    // 1. Kategoriyi Bul
    $stmt_category = $pdo->prepare("SELECT id, name, slug FROM categories WHERE slug = ? LIMIT 1");
    $stmt_category->execute([$category_slug]);
    $category = $stmt_category->fetch(PDO::FETCH_ASSOC);

    if ($category) {
        // 2. Toplam Yazı Sayısını Bul (Sayfalama Hesabı İçin)
        $stmt_count = $pdo->prepare("SELECT COUNT(*) FROM posts WHERE category_id = ?");
        $stmt_count->execute([$category['id']]);
        $total_posts = $stmt_count->fetchColumn();
        $total_pages = ceil($total_posts / $limit);

        // 3. O sayfaya ait yazıları çek (LIMIT ve OFFSET ile)
        $stmt_posts = $pdo->prepare("
            SELECT * FROM posts 
            WHERE category_id = :cat_id 
            ORDER BY created_at DESC 
            LIMIT :limit OFFSET :offset
        ");
        
        // PDO bindValue kullanarak integer olarak gönderiyoruz (LIMIT için önemli)
        $stmt_posts->bindValue(':cat_id', $category['id'], PDO::PARAM_INT);
        $stmt_posts->bindValue(':limit', $limit, PDO::PARAM_INT);
        $stmt_posts->bindValue(':offset', $offset, PDO::PARAM_INT);
        $stmt_posts->execute();
        
        $posts = $stmt_posts->fetchAll(PDO::FETCH_ASSOC);

        // SEO Ayarları
        $categoryName = trim((string)$category['name']);
        $page_title = $categoryName . ' Yazıları' . ($page > 1 ? ' - Sayfa ' . $page : '');
        $page_description = $categoryName . ' hakkında merak uyandıran yazılar, güncel gelişmeler ve anlaşılır rehberler Blogium’da. ' . ($page > 1 ? 'Sayfa ' . $page . '.' : 'Keşfetmeye başla.');
        $page_keywords = $categoryName . ', ' . $categoryName . ' yazıları, Blogium';
        $page_url = 'https://www.blogium.net/kategori/' . rawurlencode($category['slug']) . ($page > 1 ? '?page=' . $page : '');
        $page_image = 'https://www.blogium.net/logo.png';
        $page_type = 'website';
        $page_breadcrumb_schema = [
            '@context' => 'https://schema.org', '@type' => 'BreadcrumbList',
            'itemListElement' => [
                ['@type' => 'ListItem', 'position' => 1, 'name' => 'Ana Sayfa', 'item' => 'https://www.blogium.net/'],
                ['@type' => 'ListItem', 'position' => 2, 'name' => $categoryName, 'item' => 'https://www.blogium.net/kategori/' . rawurlencode($category['slug'])],
            ],
        ];
        // Boş ve sayfa sınırını aşan kategori sonuçlarını dizine ekletme.
        if ($total_posts === 0 || $page > 1) $page_robots = 'noindex, follow';

    } else {
        // Kategori Yoksa 404
        require __DIR__ . "/errors/404.php"; exit;
    }

} catch (PDOException $e) {
    error_log("Kategori sayfası DB hatası: " . $e->getMessage());
    require __DIR__ . "/errors/500.php"; exit;
}

/** Helper Fonksiyonlar **/
function format_turkish_date($date_string) {
    if (empty($date_string)) return '';
    $timestamp = strtotime($date_string);
    if ($timestamp === false) return '';
    $aylar = [1=>'Ocak', 2=>'Şubat', 3=>'Mart', 4=>'Nisan', 5=>'Mayıs', 6=>'Haziran', 7=>'Temmuz', 8=>'Ağustos', 9=>'Eylül', 10=>'Ekim', 11=>'Kasım', 12=>'Aralık'];
    return date('d', $timestamp) . ' ' . $aylar[(int)date('m', $timestamp)] . ' ' . date('Y', $timestamp);
}

// Anasayfadaki sayı formatlama fonksiyonu (View count için gerekli)
function format_number_short($number) {
    if (!is_numeric($number)) return 0;
    if ($number >= 1000000) return round($number / 1000000, 1) . ' Mn';
    elseif ($number >= 1000) return round($number / 1000, 1) . ' Bin';
    return $number;
}

$extra_head = ($extra_head ?? '') . blogium_pagination_assets();
include __DIR__ . '/includes/header.php';
?>

<style>
    /* Kategori Sayfası Genel Stilleri */
    .category-page-container {
        max-width: 1200px;
        margin: 40px auto;
        padding: 0 20px;
    }
    .category-header {
        padding: clamp(30px, 5vw, 60px);
        background: linear-gradient(135deg, var(--accent-surface), var(--surface) 72%);
        border-radius: 24px;
        margin-bottom: 34px;
        text-align: left;
        box-shadow: 0 12px 45px rgba(38,74,145,.07);
        border: 1px solid var(--accent-border);
        position: relative;
        overflow: hidden;
    }
    .category-header::after { content:'';position:absolute;right:-90px;top:-120px;width:310px;height:310px;border:42px solid var(--accent-border);border-radius:50%;opacity:.55;pointer-events:none; }
    .category-breadcrumb { display:flex; gap:9px; align-items:center; font-size:.78rem; font-weight:700; color:var(--text-muted); position:relative; z-index:1; margin-bottom:18px; }
    .category-breadcrumb a { color:var(--link-indigo); text-decoration:none; }
    .category-eyebrow { display:inline-block;position:relative;z-index:1;color:var(--link-indigo);font-size:.75rem;font-weight:850;letter-spacing:.13em;text-transform:uppercase;margin:0 0 10px; }
    .category-header h1 {
        font-size: clamp(30px, 4.5vw, 46px);
        letter-spacing:-.045em;
        line-height:1.15;
        font-weight: 820;
        color: var(--text-heading);
        margin: 0 0 14px;
        position:relative; z-index:1;
    }
    .category-header p {
        font-size: 15px;
        max-width:540px;
        line-height:1.7;
        color: var(--text-muted);
        position:relative; z-index:1;
        margin:0;
    }

    /* Post Grid Stilleri (Anasayfa ile uyumlu) */
    .post-grid-container {
        display: grid;
        grid-template-columns: repeat(auto-fill, minmax(340px, 1fr));
        gap: 30px;
    }
    
    .post-card {
        background-color: var(--surface);
        border-radius: 16px;
        box-shadow: 0 4px 12px rgba(0, 0, 0, 0.05);
        text-decoration: none;
        color: inherit;
        overflow: hidden;
        display: flex;
        flex-direction: column;
        transition: transform 0.2s ease-in-out, box-shadow 0.2s ease-in-out;
    }
    .post-card:hover {
        transform: translateY(-5px);
        box-shadow: 0 10px 20px rgba(0, 0, 0, 0.08);
    }
    .post-image-wrapper {
        width: 100%;
        aspect-ratio: 16 / 9;
        overflow: hidden;
    }
    .post-image {
        width: 100%;
        height: 100%;
        object-fit: cover;
        transition: transform 0.3s ease;
    }
    .post-card:hover .post-image {
        transform: scale(1.05);
    }
    .post-content {
        padding: 20px;
        display: flex;
        flex-direction: column;
        flex-grow: 1;
    }
    .post-title {
        font-size: 20px;
        font-weight: 600;
        color: var(--text-heading);
        margin: 0 0 10px 0;
        line-height: 1.4;
    }
    .post-snippet {
        font-size: 14px;
        color: var(--text-secondary);
        line-height: 1.6;
        margin: 0;
        flex-grow: 1;
        margin-bottom: 20px;
    }
    .post-footer {
        display: flex;
        justify-content: space-between;
        align-items: center;
        border-top: 1px solid var(--border-soft);
        padding-top: 15px;
    }
    .post-date { font-size: 13px; font-weight: 500; color: var(--text-muted); }
    .post-stats { display: flex; align-items: center; gap: 15px; font-size: 13px; color: var(--text-muted); }
    .post-stats span { display: flex; align-items: center; gap: 5px; }

    /* PAGINATION (SAYFALAMA) STİLLERİ */
    .pagination-wrapper {
        margin-top: 60px;
        display: flex;
        justify-content: center;
        align-items: center;
        gap: 8px;
    }
    .page-link {
        display: flex;
        align-items: center;
        justify-content: center;
        min-width: 40px;
        height: 40px;
        padding: 0 10px;
        background-color: var(--surface);
        border: 1px solid var(--border);
        border-radius: 8px;
        color: var(--text-muted);
        text-decoration: none;
        font-weight: 600;
        font-size: 14px;
        transition: all 0.2s;
        box-shadow: 0 2px 4px rgba(0,0,0,0.03);
    }
    .page-link:hover {
        border-color: #667eea;
        color: var(--link-lavender);
        transform: translateY(-2px);
    }
    .page-link.active {
        background-color: #667eea;
        border-color: #667eea;
        color: #fff;
    }

    /* Hata/Boş Mesaj Stili */
    .no-posts-message {
        grid-column: 1 / -1;
        text-align: center;
        padding: 60px 20px;
        background-color: var(--surface);
        border-radius: 16px;
    }
    .no-posts-message i { font-size: 40px; color: #cbd5e1; margin-bottom: 20px; }
    .no-posts-message h3 { font-size: 20px; color: var(--text-heading); margin-bottom: 10px; }
    .no-posts-message p { color: var(--text-muted); }

    @media (max-width: 768px) {
        .category-header h1 { font-size: 26px; }
        .post-grid-container { grid-template-columns: 1fr; }
    }
</style>

<main class="category-page-container">

    <?php if ($category): ?>
    
        <div class="category-header">
            <nav class="category-breadcrumb" aria-label="İçerik yolu"><a href="/">Ana Sayfa</a><span aria-hidden="true">/</span><span><?= htmlspecialchars($category['name'], ENT_QUOTES, 'UTF-8') ?></span></nav>
            <div class="category-eyebrow">BLOGIUM / KEŞFET</div>
            <h1><?= htmlspecialchars($category['name'], ENT_QUOTES, 'UTF-8') ?> Yazıları</h1>
            <p><?= htmlspecialchars($categoryName ?? $category['name'], ENT_QUOTES, 'UTF-8') ?> kategorisindeki <?= (int)$total_posts ?> içeriği keşfet.<?= $page > 1 ? ' · Sayfa ' . (int)$page : '' ?></p>
        </div>

        <div class="post-grid-container">
            <?php if (!empty($posts)): ?>
                <?php foreach ($posts as $post): ?>
                    <a href="/yazi/<?= htmlspecialchars($post['slug']) ?>" class="post-card">
                        <div class="post-image-wrapper">
                            <img src="<?= htmlspecialchars(blogium_image_url($post['image_url'] ?? null, 400), ENT_QUOTES, 'UTF-8') ?>" <?php if ($category_srcset = blogium_image_srcset($post['image_url'] ?? null)): ?>srcset="<?= htmlspecialchars($category_srcset, ENT_QUOTES, 'UTF-8') ?>" sizes="(max-width: 768px) 90vw, 350px"<?php endif; ?> alt="<?= htmlspecialchars($post['title']) ?>" class="post-image" loading="lazy" decoding="async" width="400" height="250">
                        </div>
                        <div class="post-content">
                            <h2 class="post-title"><?= htmlspecialchars($post['title']) ?></h2>
                            <p class="post-snippet"><?= htmlspecialchars(mb_substr(strip_tags($post['content']), 0, 110)) ?>...</p>
                            <div class="post-footer">
                                <span class="post-date"><?= format_turkish_date($post['created_at']) ?></span>
                                <div class="post-stats">
                                    <span><i class="fas fa-eye"></i> <?= format_number_short($post['views'] ?? 0) ?></span>
                                    <span><i class="fas fa-heart"></i> <?= format_number_short($post['like_count'] ?? 0) ?></span>
                                    <span><i class="fas fa-comment"></i> <?= format_number_short($post['comment_count'] ?? 0) ?></span>
                                </div>
                            </div>
                        </div>
                    </a>
                <?php endforeach; ?>
            <?php else: ?>
                <div class="no-posts-message">
                    <i class="fas fa-folder-open"></i>
                    <h3>Henüz Yazı Eklenmemiş</h3>
                    <p>Bu kategoride henüz bir yazı bulunmuyor.</p>
                </div>
            <?php endif; ?>
        </div>

        <?= blogium_pagination_html((int)$page, (int)$total_pages) ?>
        <?php else: ?>
        <div class="no-posts-message">
            <i class="fas fa-exclamation-triangle"></i>
            <h3>Kategori Bulunamadı</h3>
            <p>Aradığınız kategori mevcut değil.</p>
        </div>
    <?php endif; ?>

</main>

<?php
include __DIR__ . '/includes/footer.php';
?>