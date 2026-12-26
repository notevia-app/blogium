<?php
require_once __DIR__ . '/includes/pagination.php';
//index.php
ini_set('display_errors', 0);
ini_set('log_errors', 1);
error_reporting(E_ALL);

// Kategori sayfaları ile ana sayfa filtreleri AYRI yolları kullanır:
// ?category=bilim => /kategori/bilim  (category.php)
// ?filtre=bilim   => /filtre/bilim   (index.php)
// Apache iç rewrite'lerinde REQUEST_URI özgün /filtre/ veya /kategori/ yoludur.
$isFilterAjax = strcasecmp((string)($_SERVER['HTTP_X_REQUESTED_WITH'] ?? ''), 'XMLHttpRequest') === 0;
if ($isFilterAjax) {
    header('X-Robots-Tag: noindex, nofollow');
    header('Cache-Control: private, no-store, max-age=0');
}
$incomingPath = (string)(parse_url((string)($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH) ?: '/');
$isHomepagePath = in_array($incomingPath, ['/', '/index', '/index.php'], true);
// /filtre/bilim adresinin yolundaki slug tek otoritedir.
// Eski sayfalama sürümünün ürettiği ?page=2&filtre=yasam gibi kirli
// bağlantılar hem veri listesini hem aktif filtreyi yanlış göstermesin.
if (preg_match('~^/filtre/([a-z0-9-]{1,100})/?$~D', $incomingPath, $filterRouteMatch)) {
    $routeSlug = $filterRouteMatch[1];
    $originalQuery = (string)(parse_url((string)($_SERVER['REQUEST_URI'] ?? ''), PHP_URL_QUERY) ?? '');
    $originalParams = [];
    parse_str($originalQuery, $originalParams);
    $requestedPage = filter_var($originalParams['page'] ?? null, FILTER_VALIDATE_INT);
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'GET'
        && (array_key_exists('filtre', $originalParams)
            || array_key_exists('category', $originalParams)
            || (isset($originalParams['page']) && $requestedPage === 1))) {
        $cleanPath = '/filtre/' . rawurlencode($routeSlug);
        if (is_int($requestedPage) && $requestedPage > 1) {
            $cleanPath .= '?page=' . min($requestedPage, 10000);
        }
        header('Location: https://www.blogium.net' . $cleanPath, true, 301);
        exit;
    }
    // Rewrite ve query aynı adı kullansa da görünür /filtre/ slug'ı önceliklidir.
    $_GET['filtre'] = $routeSlug;
}

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'GET' && $isHomepagePath) {
    $legacySlug = null;
    $legacyPrefix = null;
    if (isset($_GET['category'])) {
        // Gerçek kategori parametresi hiçbir koşulda filtreye gönderilmez.
        $legacySlug = $_GET['category'];
        $legacyPrefix = '/kategori/';
    } elseif (isset($_GET['filtre']) && !$isFilterAjax) {
        // AJAX filtresi index.php üzerinde çalışmaya devam eder.
        $legacySlug = $_GET['filtre'];
        $legacyPrefix = '/filtre/';
    }
    if ($legacyPrefix !== null && is_string($legacySlug)
        && preg_match('/^[a-z0-9-]{1,100}$/D', $legacySlug)) {
        $target = $legacyPrefix . rawurlencode($legacySlug);
        $p = filter_var($_GET['page'] ?? null, FILTER_VALIDATE_INT);
        if (is_int($p) && $p > 1) $target .= '?page=' . min($p, 10000);
        header('Location: https://www.blogium.net' . $target, true, 301);
        exit;
    }
}




if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
require_once __DIR__ . '/includes/web_csrf.php';
require_once __DIR__ . '/includes/performance.php';

// Initialize the existing remember-me session before reading user-specific saved posts.
require_once __DIR__ . '/init.php';

// --- AYARLARI VERİTABANINDAN ÇEKME (admin paneli ve head.php ile aynı satır: en küçük id) ---
$site_settings = [];
try {
    $settings_stmt = $pdo->query("SELECT * FROM settings ORDER BY id ASC LIMIT 1");
    $site_settings = $settings_stmt->fetch(PDO::FETCH_ASSOC) ?: [];
} catch (PDOException $e) {
    error_log("Ayarlar çekilemedi: " . $e->getMessage());
}

// --- SEO: Başlık, açıklama, anahtar kelimeler, logo ve favicon includes/head.php tarafından
// panel ayarlarından üretilir. Anasayfada $page_title TANIMLANMAZ; böylece başlık
// "Site Başlığı - Slogan" olur. Burada sadece canonical adresi veriyoruz.
// Canonical is finalized after pagination/category validation, before head.php is rendered.
$page_url = 'https://www.blogium.net/';

// --- <head> İÇİNE EKLENECEK SAYFAYA ÖZEL İÇERİK (AdSense meta + anasayfa CSS) ---
ob_start();
?>
    <style>
    /* Global Reset & Responsive Box Sizing */
    *, *::before, *::after { box-sizing: border-box; }
    body, html { margin: 0; padding: 0; width: 100%; overflow-x: hidden; }
    body { background-color: var(--page-bg); color: var(--text-main); font-family: 'Inter', system-ui, sans-serif; }
    img { max-width: 100%; height: auto; display: block; }
    
    /* Quote Ticker */
    .quote-ticker-wrapper { background-color: #1e293b; color: #e2e8f0; padding: 10px 0; width: 100%; overflow: hidden; white-space: nowrap; box-shadow: 0 4px 6px -1px rgba(0,0,0,0.1); }
    .quote-ticker { overflow: hidden; width: 100%; }
    .quote-ticker p { display: inline-block; padding-left: 100%; animation: marquee 35s linear infinite; margin: 0; font-size: 14px; white-space: nowrap; }
    .quote-ticker p strong { color: #fff; font-weight: 600; }
    @keyframes marquee { 0% { transform: translateX(0); } 100% { transform: translateX(-100%); } }

    /* Container Standard */
    .container { width: 100%; max-width: 1400px; margin: 0 auto; padding: 0 20px; }

    /* Ads Container */
    .ad-placeholder { width: 100%; min-width: 250px; min-height: 100px; display: flex; flex-direction:column; align-items: center; justify-content: center; background-color: var(--surface-raised); border: 2px dashed var(--border-strong); border-radius: 12px; font-size: 14px; color: var(--text-muted); text-align: center; overflow:hidden; }
    .ad-placeholder small { margin-top: 5px; color: var(--text-secondary); font-size: 12px; }
    /* AdSense responsive birimi flex öğesi olarak 0px genişliğe düşmesin. */
    .ad-placeholder > ins.adsbygoogle { align-self: stretch; width: 100%; min-width: 0; }
    .top-banner-ad-container { margin: 30px auto; overflow: hidden; }
    .homepage-lead { display: contents; }
    .hero-image { background-color: #1e293b; }
    /* Allow the visible hero to be painted before the top advertising slot on phones. */
    @media (max-width: 992px) {
      .homepage-lead { display: flex; flex-direction: column; }
      .homepage-lead .hero-wrap { order: -1; width: 100%; }
      .homepage-lead .top-banner-ad-container { width: 100%; margin-top: 15px; }
    }

    /* Modern Magazin Hero Grid (Top 5 Posts) */
    .hero-magazine-wrapper { margin-bottom: 50px; }
    .hero-grid { display: grid; grid-template-columns: repeat(4, 1fr); grid-template-rows: repeat(2, 250px); gap: 20px; }
    .hero-item { position: relative; border-radius: 20px; overflow: hidden; display: block; background-color: #1e293b; text-decoration: none; transform: translateZ(0); box-shadow: 0 10px 25px -5px rgba(0,0,0,0.15); }
    .hero-item img { width: 100%; height: 100%; object-fit: cover; transition: transform 0.6s cubic-bezier(0.25, 1, 0.5, 1); opacity: 0.9; }
    .hero-item:hover img { transform: scale(1.08); opacity: 1; }
    .hero-overlay { position: absolute; inset: 0; background: linear-gradient(to top, rgba(15,23,42,0.95) 0%, rgba(15,23,42,0.4) 50%, transparent 100%); display: flex; flex-direction: column; justify-content: flex-end; padding: 25px; color: #fff; z-index: 2; pointer-events: none;}

    /* Grid Positions & Typography */
    .hero-item:nth-child(1) { grid-column: 1 / 3; grid-row: 1 / 3; } /* Large Left */
    .hero-item:nth-child(1) .hero-overlay { padding: 40px; }
    .hero-item:nth-child(1) h2 { font-size: 32px; font-weight: 800; margin: 0 0 12px 0; line-height: 1.25; text-shadow: 0 2px 10px rgba(0,0,0,0.6); }
    .hero-item:not(:nth-child(1)) h2 { font-size: 18px; font-weight: 700; margin: 0 0 10px 0; line-height: 1.35; text-shadow: 0 2px 8px rgba(0,0,0,0.6); }

    .hero-badge { background-color: #ef4444; color: #fff; font-size: 12px; font-weight: 800; padding: 6px 12px; border-radius: 6px; display: inline-block; margin-bottom: 12px; text-transform: uppercase; letter-spacing: 0.5px; align-self: flex-start; box-shadow: 0 4px 10px rgba(239, 68, 68, 0.4);}
    .hero-meta { color: #cbd5e1; font-size: 13px; font-weight: 500; display: flex; align-items: center; gap: 8px; }
    .hero-meta i { color: var(--text-faint); }

    /* Layout (Main + Sidebars) */
    .main-content-wrapper { display: grid; grid-template-columns: 280px minmax(0, 1fr) 280px; gap: 30px; align-items: flex-start; margin-bottom: 50px; }
    
    /* Sidebar Genel */
    .sidebar { display: flex; flex-direction: column; gap: 30px; position: sticky; top: 100px; }
    .sidebar-widget { background-color: var(--surface); border-radius: 16px; padding: 25px; box-shadow: 0 4px 12px rgba(0, 0, 0, 0.04); }
    .sidebar-widget-title { font-size: 17px; font-weight: 600; color: var(--text-heading); margin: 0 0 20px 0; padding-bottom: 10px; border-bottom: 1px solid var(--border-soft); }
    .sidebar-post-list { list-style: none; padding: 0; margin: 0; display: flex; flex-direction: column; gap: 15px; }
    .sidebar-post-list li a { color: var(--text-secondary); text-decoration: none; font-size: 14px; line-height: 1.5; transition: color 0.2s; font-weight: 500;}
    .sidebar-post-list li a:hover { color: var(--link-indigo); }
    
    /* Sidebar App Ad Banner */
    .sidebar-ad-banner { border-radius: 16px; overflow: hidden; box-shadow: 0 4px 12px rgba(0, 0, 0, 0.08); display: block; transition: transform 0.3s ease, box-shadow 0.3s ease; }
    .sidebar-ad-banner:hover { transform: translateY(-5px); box-shadow: 0 10px 25px rgba(0, 0, 0, 0.2); }
    .sidebar-ad-banner img { width: 100%; height: auto; display: block; }
    
    /* Category Filter */
    .category-filter-wrapper { margin-bottom: 30px; width: 100%; overflow: hidden; }
    .section-heading { font-size: 22px; font-weight: 700; color: var(--text-heading); margin: 0 0 20px 0; display: flex; align-items: center; gap: 10px; }
    .category-pills { display: flex; gap: 10px; overflow-x: auto; padding-bottom: 10px; scrollbar-width: none; width: 100%; -webkit-overflow-scrolling: touch; }
    .category-pills::-webkit-scrollbar { display: none; }
    .category-pill { background: var(--surface); color: var(--text-secondary); padding: 8px 18px; border-radius: 30px; font-size: 14px; font-weight: 600; text-decoration: none; white-space: nowrap; border: 1px solid var(--border); transition: all 0.2s ease; }
    .category-pill:hover { border-color: #4f46e5; color: var(--link-indigo); }
    .category-pill.active { background: #4f46e5; color: #fff; border-color: #4f46e5; box-shadow: 0 4px 10px rgba(102, 126, 234, 0.25); }

    /* Post Grid */
    .post-grid-container { display: grid; grid-template-columns: repeat(auto-fill, minmax(280px, 1fr)); gap: 25px; width: 100%; }
    .no-posts-message { grid-column: 1 / -1; text-align: center; font-size: 16px; color: var(--text-muted); padding: 40px; background-color: var(--surface); border-radius:16px; border: 1px dashed var(--border-strong);}
    
    /* Post Card */
    .post-card { background-color: var(--surface); border-radius: 16px; box-shadow: 0 4px 12px rgba(0, 0, 0, 0.04); overflow: hidden; display: flex; flex-direction: column; transition: transform 0.2s, box-shadow 0.2s; position: relative; }
    .post-card:hover { transform: translateY(-3px); box-shadow: 0 10px 20px rgba(0, 0, 0, 0.08); }
    .post-image-wrapper { width: 100%; aspect-ratio: 16 / 10; overflow: hidden; position: relative; background: var(--surface-soft); }
    .post-card img { width: 100%; height: 100%; object-fit: cover; transition: transform 0.3s ease; }
    .post-card:hover img { transform: scale(1.05); }
    
    /* Save Button */
    .save-btn {
    border: 1px solid var(--border);
    position: absolute;
    top: 12px;
    right: 12px;
    width: 32px;
    height: 32px;

    background-color: var(--surface);
    color: var(--text-heading);

    border-radius: 8px;
    display: flex;
    align-items: center;
    justify-content: center;

    font-size: 15px;
    box-shadow: 0 2px 6px rgba(0,0,0,0.1);
    cursor: pointer;
    z-index: 10;
    text-decoration: none;

    transition:
        background-color 0.35s ease,
        color 0.35s ease,
        border-color 0.35s ease,
        transform 0.2s ease;
}

.save-btn:hover {
    background-color: var(--surface-raised);
    color: var(--text-heading);
    transform: scale(1.1);
}

    /* Kart içerikleri: bütün kartlarda aynı yükseklik */
    .post-content {
        height: 270px;
        padding: 20px;
        display: flex;
        flex-direction: column;
        min-height: 0;
        overflow: hidden;
    }

    .post-title {
        flex: 0 0 auto;
        margin: 0 0 10px 0;
        font-size: 18px;
        line-height: 1.4;
        font-weight: 600;
        display: -webkit-box;
        -webkit-box-orient: vertical;
        -webkit-line-clamp: 3;
        line-clamp: 3;
        overflow: hidden;
        overflow-wrap: anywhere;
    }

    .post-title a { color: var(--text-heading); text-decoration: none; transition: color 0.2s; }
    .post-title a:hover { color: var(--link-indigo); }

    .post-snippet {
        flex: 0 0 auto;
        min-height: 0;
        font-size: 14px;
        color: var(--text-secondary);
        line-height: 1.6;
        margin: 0 0 20px 0;
        display: -webkit-box;
        -webkit-box-orient: vertical;
        -webkit-line-clamp: var(--snippet-lines, 4);
        line-clamp: var(--snippet-lines, 4);
        overflow: hidden;
        overflow-wrap: anywhere;
    }

    .post-footer {
        flex: 0 0 auto;
        margin-top: auto;
        display: flex;
        justify-content: space-between;
        align-items: center;
        border-top: 1px solid var(--border-soft);
        padding-top: 15px;
    }
    .post-date { font-size: 12px; font-weight: 500; color: var(--text-muted); }
    .post-stats { display: flex; align-items: center; gap: 12px; font-size: 12px; color: var(--text-muted); font-weight: 500; }
    .post-stats span { display: flex; align-items: center; gap: 4px; }

    /* In-grid Ad */
    .ad-card-in-grid { grid-column: 1 / -1; padding: 20px; background-color: var(--surface); border-radius: 16px; box-shadow: 0 4px 12px rgba(0, 0, 0, 0.04); overflow:hidden;}

    /* Pagination */
    .pagination-wrapper { margin-top: 40px; display: flex; justify-content: center; align-items: center; gap: 6px; flex-wrap: wrap; }
    .page-link { display: flex; align-items: center; justify-content: center; min-width: 36px; height: 36px; padding: 0 10px; background-color: var(--surface); border: 1px solid var(--border); border-radius: 8px; color: var(--text-secondary); text-decoration: none; font-weight: 600; font-size: 14px; transition: all 0.2s; }
    .page-link:hover { border-color: #4f46e5; color: var(--link-indigo); }
    .page-link.active { background-color: #4f46e5; border-color: #4f46e5; color: #fff; }

    /* RESPONSIVE DESIGN */
    @media (max-width: 1200px) {
        .main-content-wrapper { grid-template-columns: minmax(0, 1fr) 280px; }
        .left-sidebar { display: none; }
    }

    @media (max-width: 850px) {
        .main-content-wrapper { grid-template-columns: minmax(0, 1fr); gap: 20px;}
        .right-sidebar { display: none; }
    }

    @media (max-width: 576px) {
        .post-grid-container { grid-template-columns: 1fr; }
    }

    /* Tek kaynaklı mobil slider tasarımı — masaüstü magazin gridi değişmez. */
    .hero-mobile-topline, .hero-mobile-controls { display: none; }
    @media (max-width: 992px) {
        .homepage-lead .hero-wrap { padding: 28px 20px 0; }
        .hero-magazine-wrapper { margin: 0; }
        .hero-mobile-topline {
            display: flex; align-items: center; justify-content: space-between;
            margin: 0 0 13px; gap: 10px;
        }
        .hero-mobile-eyebrow { display: flex; align-items: center; gap: 8px; font-size: 12px; font-weight: 800; color: var(--text-main); letter-spacing: .09em; }
        .hero-mobile-eyebrow::before { content: ''; width: 7px; height: 7px; border-radius: 50%; background: #6366f1; box-shadow: 0 0 0 4px #e0e7ff; }
        .hero-mobile-hint { font-size: 12px; color: var(--text-muted); }
        .hero-grid {
            display: flex; flex-wrap: nowrap; gap: 12px; grid-template-columns: none; grid-template-rows: none;
            overflow-x: auto; overflow-y: hidden; scroll-snap-type: x mandatory;
            scroll-padding-inline: 0; border-radius: 20px; scroll-behavior: smooth;
            scrollbar-width: none; -webkit-overflow-scrolling: touch; overscroll-behavior-x: contain;
            padding: 0;
        }
        .hero-grid::-webkit-scrollbar { display: none; }
        .hero-grid > .hero-item, .hero-grid > .hero-item:nth-child(1) {
            flex: 0 0 100%; width: 100%; min-width: 100%; height: clamp(320px, 90vw, 420px);
            border-radius: 20px; box-shadow: none; scroll-snap-align: start; scroll-snap-stop: always;
            transform: none; isolation: isolate;
        }
        .hero-item img { opacity: 1; transform: none; }
        .hero-item:hover img { transform: none; }
        .hero-overlay, .hero-item:nth-child(1) .hero-overlay {
            padding: 26px 23px 26px; background: linear-gradient(180deg, rgba(7,15,32,.08) 8%, rgba(7,15,32,.12) 30%, rgba(7,15,32,.70) 66%, rgba(7,15,32,.97) 100%);
        }
        .hero-item h2, .hero-item:nth-child(1) h2, .hero-item:not(:nth-child(1)) h2 {
            font-size: clamp(21px, 5.3vw, 28px); line-height: 1.27; font-weight: 800;
            letter-spacing: -.45px; margin: 0 0 13px; max-width: 30ch;
            display: -webkit-box; -webkit-box-orient: vertical; -webkit-line-clamp: 4; overflow: hidden;
        }
        .hero-badge { margin-bottom: 13px; border-radius: 9px; background: #f43f5e; padding: 8px 11px; font-size: 11px; box-shadow: none; }
        .hero-meta { font-size: 12px; color: #e2e8f0; }
        .hero-mobile-controls {
            display: flex; gap: 14px; align-items: center; justify-content: space-between;
            margin-top: 14px; min-height: 42px;
        }
        .hero-mobile-progress { display: flex; align-items: center; flex: 1; gap: 6px; }
        .hero-mobile-progress button {
            min-width: 10px; height: 5px; flex: 1; border: 0; border-radius: 999px;
            background: var(--border-muted); padding: 0; cursor: pointer; transition: background .2s;
        }
        .hero-mobile-progress button[aria-current="true"] { background: #4f46e5; }
        .hero-mobile-count { color: var(--text-muted); font-size: 12px; font-weight: 700; white-space: nowrap; font-variant-numeric: tabular-nums; }
        .hero-mobile-nav { display: flex; gap: 8px; }
        .hero-mobile-nav button {
            display: grid; place-items: center; width: 38px; height: 38px; border-radius: 12px;
            border: 1px solid var(--border); background: var(--surface); color: var(--text-heading);
            font-size: 20px; cursor: pointer;
        }
        .hero-mobile-nav button:disabled { color: var(--text-faint); opacity: .55; cursor: default; }
        .hero-mobile-nav button:focus-visible, .hero-mobile-progress button:focus-visible { outline: 3px solid #818cf8; outline-offset: 3px; }
        .homepage-lead .top-banner-ad-container { margin-top: 20px; margin-bottom: 24px; }
    }
    @media (prefers-reduced-motion: reduce) {
        .hero-grid { scroll-behavior: auto; }
        .hero-mobile-progress button { transition: none; }
    }
    </style>
<?php
$extra_head = ob_get_clean();
$extra_head .= blogium_pagination_assets();

// --- SAYFALAMA VE FİLTRE AYARLARI ---
$limit = 10;
$page = isset($_GET['page']) && is_numeric($_GET['page']) ? (int)$_GET['page'] : 1;
if ($page < 1) $page = 1;
$page = min($page, 10000);
$offset = ($page - 1) * $limit;

// Ana sayfa sadece 'filtre' parametresiyle filtrelenir; 'category' gerçek kategori yoludur.
$cat_slug = $_GET['filtre'] ?? '';
if (!is_string($cat_slug) || !preg_match('/^[a-z0-9-]{1,100}$/', $cat_slug)) {
    $cat_slug = '';
}

// --- VERİ ÇEKME İŞLEMLERİ ---

// 1. Günün Sözü
if (!empty($site_settings['daily_quote'])) {
    $quote_data = ['quote' => $site_settings['daily_quote'], 'author' => $site_settings['daily_quote_author'] ?? 'Blogium'];
} else {
    $quote_file = __DIR__ . '/quote_of_the_day.json';
    $quote_data = ['quote' => 'Sitemize hoş geldiniz!', 'author' => 'Blogium'];
    if (file_exists($quote_file)) {
        $quote_data = json_decode(file_get_contents($quote_file), true) ?: $quote_data;
    }
}

// 2. Kaydedilen Yazılar
$saved_post_ids = [];
if (isset($_SESSION['user_id'])) {
    try {
        $stmt_saved = $pdo->prepare("SELECT post_id FROM saved_posts WHERE user_id = ?");
        $stmt_saved->execute([$_SESSION['user_id']]);
        $saved_post_ids = $stmt_saved->fetchAll(PDO::FETCH_COLUMN);
    } catch (PDOException $e) {}
}

// 3. Kategoriler
try {
    $stmt_cats = $pdo->query("SELECT id, name, slug FROM categories ORDER BY name ASC");
    $categories = $stmt_cats->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    $categories = [];
}

// 4. Son Yazılar (Filtreleme ile)
try {
    $where_clause = "";
    $params = [];
    
    if ($cat_slug) {
        $stmt_cat_id = $pdo->prepare("SELECT id, name FROM categories WHERE slug = ?");
        $stmt_cat_id->execute([$cat_slug]);
        $current_cat = $stmt_cat_id->fetch(PDO::FETCH_ASSOC);
        
        if ($current_cat) {
            $where_clause = "WHERE category_id = :cat_id";
            $params[':cat_id'] = $current_cat['id'];
        } else {
            // An unknown category must not silently display every post.
            $where_clause = 'WHERE 1=0';
            $page_robots = 'noindex, follow';
        }
    }

    $total_stmt = $pdo->prepare("SELECT COUNT(*) FROM posts $where_clause");
    if(isset($params[':cat_id'])) $total_stmt->bindValue(':cat_id', $params[':cat_id'], PDO::PARAM_INT);
    $total_stmt->execute();
    $total_posts = $total_stmt->fetchColumn();
    $total_pages = ceil($total_posts / $limit);

    $stmt_recent = $pdo->prepare("SELECT * FROM posts $where_clause ORDER BY created_at DESC LIMIT :limit OFFSET :offset");
    if(isset($params[':cat_id'])) $stmt_recent->bindValue(':cat_id', $params[':cat_id'], PDO::PARAM_INT);
    $stmt_recent->bindValue(':limit', $limit, PDO::PARAM_INT);
    $stmt_recent->bindValue(':offset', $offset, PDO::PARAM_INT);
    $stmt_recent->execute();
    $recent_posts = $stmt_recent->fetchAll(PDO::FETCH_ASSOC);

} catch (PDOException $e) {
    $recent_posts = [];
    $total_pages = 0;
}

// 5. Popüler Yazılar (Üst Magazin Alanı İçin)
try {
    $stmt_popular = $pdo->query("SELECT title, slug, image_url, created_at FROM posts ORDER BY views DESC, id DESC LIMIT 5");
    $popular_posts = $stmt_popular->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    $popular_posts = [];
}

// 6. Rastgele Yazılar
try {
    $stmt_random = $pdo->query("SELECT title, slug FROM posts ORDER BY RAND() LIMIT 5");
    $random_posts = $stmt_random->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    $random_posts = [];
}

// Ana sayfa filtreleri için indekslenebilir kategori sayfalarıyla çakışmayan canonical.
// /?filtre=bilim ana sayfanın AJAX/JS'siz filtre görünümüdür; asıl kategori URL'si ayrıdır.
if ($cat_slug !== '') {
    $page_url = 'https://www.blogium.net/filtre/' . rawurlencode($cat_slug);
    if ($page > 1) $page_url .= '?page=' . $page;
} else {
    $page_url = 'https://www.blogium.net/' . ($page > 1 ? '?page=' . $page : '');
}

// Her ek liste sayfası ayrı URL olarak çalışır, ancak Google sonuçlarında
// anasayfanın ikinci ve sonraki sayfaları listelenmesin.
if ($page > 1 || $cat_slug !== '') $page_robots = 'noindex, follow';

// Place the current hero picture in the browser preload scanner before body scripts.
if (!empty($popular_posts[0]['image_url'])) {
    $page_preload_image = $popular_posts[0]['image_url'];
}

// Render shared header after gathering page data, so it can output preload/canonical metadata.
include __DIR__ . '/includes/header.php';

/** Orijinal kapak URL'si: görsel optimizasyon servisi hata verirse yedek kaynak. */
function blogium_original_cover_url(?string $path): string {
    $path = trim((string)$path);
    if ($path === '') return '/assets/img/no-image.png';
    if (preg_match('~^https?://~i', $path)) return $path;
    if (str_starts_with($path, '//')) return 'https:' . $path;
    // Yerel dosya yolunda protokol, traversal veya geçersiz karakter kabul etmeyelim.
    $relative = ltrim($path, '/');
    if (str_contains($relative, '..') || !preg_match('~^[a-zA-Z0-9_./%-]+$~', $relative)) {
        return '/assets/img/no-image.png';
    }
    return '/' . $relative;
}

function format_turkish_date($date_string) {
    if (empty($date_string)) return '';
    $timestamp = strtotime($date_string);
    $aylar = [1=>'Ocak', 2=>'Şubat', 3=>'Mart', 4=>'Nisan', 5=>'Mayıs', 6=>'Haziran', 7=>'Temmuz', 8=>'Ağustos', 9=>'Eylül', 10=>'Ekim', 11=>'Kasım', 12=>'Aralık'];
    return date('d', $timestamp) . ' ' . $aylar[(int)date('m', $timestamp)] . ' ' . date('Y', $timestamp);
}

function format_number_short($number) {
    if (!is_numeric($number)) return 0;
    if ($number >= 1000000) return round($number / 1000000, 1) . ' Mn';
    if ($number >= 1000) return round($number / 1000, 1) . ' B';
    return $number;
}

?>

<div class="quote-ticker-wrapper">
    <div class="quote-ticker">
        <p><?= htmlspecialchars($quote_data['quote']) ?> — <strong><?= htmlspecialchars($quote_data['author']) ?></strong></p>
    </div>
</div>

<div class="homepage-lead">
 <div class="container top-banner-ad-container">
    <div class="ad-placeholder">
        <span>ÜST BANNER REKLAM ALANI <br><small>(Örn: 970x90 veya Responsive)</small></span>
            <ins class="adsbygoogle" data-blogium-ad="1" style="display:block" data-ad-client="ca-pub-9606147377305479" data-ad-slot="1531240293" data-ad-format="auto" data-full-width-responsive="true"></ins>
        <!-- AdSense slot is initialized only after explicit ad consent by blogium-consent.js. -->
    </div>
</div> 

<div class="container hero-wrap">
    <?php if (!empty($popular_posts) && count($popular_posts) > 0): ?>
    <div class="hero-magazine-wrapper">
        <div class="hero-mobile-topline"><span class="hero-mobile-eyebrow">ÖNE ÇIKANLAR</span><span class="hero-mobile-hint">Kaydırarak keşfet</span></div>
        <div class="hero-grid">
            <?php 
            $count = 0;
            foreach ($popular_posts as $slide): 
                if($count >= 5) break;
            ?>
            <a href="/yazi/<?= urlencode($slide['slug']) ?>" class="hero-item">
                <img class="hero-image"
                     src="<?= htmlspecialchars(blogium_image_url($slide['image_url'] ?? null, 720), ENT_QUOTES, 'UTF-8') ?>"
                     <?php if ($hero_srcset = blogium_image_srcset($slide['image_url'] ?? null)): ?>srcset="<?= htmlspecialchars($hero_srcset, ENT_QUOTES, 'UTF-8') ?>" sizes="(max-width: 992px) 90vw, (max-width: 1200px) 50vw, 45vw"<?php endif; ?>
                     data-original-src="<?= htmlspecialchars(blogium_original_cover_url($slide['image_url'] ?? null), ENT_QUOTES, 'UTF-8') ?>"
                     onerror="if(!this.dataset.coverFallback){this.dataset.coverFallback='1';this.removeAttribute('srcset');this.removeAttribute('sizes');this.src=this.dataset.originalSrc;}else{this.onerror=null;this.src='/assets/img/no-image.png';}"
alt="<?= htmlspecialchars($slide['title'], ENT_QUOTES, 'UTF-8') ?>"
                     width="1200" height="720"
                     decoding="async" fetchpriority="<?= $count === 0 ? 'high' : 'low' ?>"
                     loading="<?= $count === 0 ? 'eager' : 'lazy' ?>">
                <div class="hero-overlay">
                    <?php if($count === 0): ?><span class="hero-badge"><i class="fas fa-fire"></i> Gündem</span><?php endif; ?>
                    <h2><?= htmlspecialchars($slide['title']) ?></h2>
                    <div class="hero-meta"><i class="far fa-clock"></i> <?= format_turkish_date($slide['created_at'] ?? '') ?></div>
                </div>
            </a>
            <?php $count++; endforeach; ?>
        </div>
        <?php if ($count > 1): ?>
        <div class="hero-mobile-controls" aria-label="Slider kontrolleri">
            <div class="hero-mobile-progress" aria-label="Slayt seçimi">
                <?php for ($i = 0; $i < $count; $i++): ?>
                <button type="button" data-hero-index="<?= $i ?>" aria-label="<?= $i + 1 ?>. yazıyı göster" aria-current="<?= $i === 0 ? 'true' : 'false' ?>"></button>
                <?php endfor; ?>
            </div>
            <span class="hero-mobile-count" aria-live="polite"><span id="heroSlideCurrent">01</span> / <?= str_pad((string)$count, 2, '0', STR_PAD_LEFT) ?></span>
            <div class="hero-mobile-nav">
                <button type="button" id="heroPrev" aria-label="Önceki yazı" disabled>&larr;</button>
                <button type="button" id="heroNext" aria-label="Sonraki yazı">&rarr;</button>
            </div>
        </div>
        <?php endif; ?>
    </div>
    <?php endif; ?>
</div>
</div><!-- .homepage-lead -->
<div class="container">
    <div class="main-content-wrapper">
        
        <aside class="sidebar left-sidebar">
            <div class="sidebar-ad-banner" aria-label="Blogium Mobil Uygulaması Yakında">
                <img src="/assets/img/reklam.webp" alt="Blogium Mobil Uygulaması Çok Yakında" loading="lazy" decoding="async" width="600" height="1075">
            </div>
        </aside>

        <main class="main-content">
            <div class="category-filter-wrapper">
                <h2 class="section-heading">
                    En Yeni İçerikler <?= isset($current_cat) ? '<span style="color:#667eea; font-weight: 500;">/ ' . htmlspecialchars($current_cat['name']) . '</span>' : '' ?>
                </h2>
                <div class="category-pills">
                    <a href="/" data-category="" class="category-pill <?= empty($cat_slug) ? 'active' : '' ?>">Tümü</a>
                    <?php foreach($categories as $cat): ?>
                        <a href="/filtre/<?= rawurlencode($cat['slug']) ?>"
                           class="category-pill <?= ($cat_slug === $cat['slug']) ? 'active' : '' ?>"
                           data-category="<?= htmlspecialchars($cat['slug'], ENT_QUOTES, 'UTF-8') ?>">
                            <?= htmlspecialchars($cat['name']) ?>
                        </a>
                    <?php endforeach; ?>
                </div>
            </div>

            <div class="post-grid-container">
                <?php if (empty($recent_posts)): ?>
                    <div class="no-posts-message">Bu kategoride henüz gönderi bulunmuyor.</div>
                <?php else: ?>
                    <?php 
                    $post_counter = 0;
                    foreach ($recent_posts as $post): 
                        $post_counter++;
                        $is_saved = in_array($post['id'], $saved_post_ids);
                        $icon_class = $is_saved ? 'fas fa-bookmark' : 'far fa-bookmark';
                        $post_link = "/yazi/" . urlencode($post['slug']);
                    ?>
                        <div class="post-card">
                            <div class="post-image-wrapper">
                                <button type="button" class="save-btn" title="Kaydet" aria-label="Yazıyı kaydet" aria-pressed="<?= $is_saved ? 'true' : 'false' ?>" onclick="toggleSave(this, <?= (int)$post['id'] ?>)">
                                    <i class="<?= $icon_class ?>" aria-hidden="true"></i>
                                </button>
                                <a href="<?= $post_link ?>">
                                    <img src="<?= htmlspecialchars(blogium_image_url($post['image_url'] ?? null, 400), ENT_QUOTES, 'UTF-8') ?>" <?php if ($card_srcset = blogium_image_srcset($post['image_url'] ?? null)): ?>srcset="<?= htmlspecialchars($card_srcset, ENT_QUOTES, 'UTF-8') ?>" sizes="(max-width: 576px) 90vw, (max-width: 1200px) 50vw, 320px"<?php endif; ?> data-original-src="<?= htmlspecialchars(blogium_original_cover_url($post['image_url'] ?? null), ENT_QUOTES, 'UTF-8') ?>" onerror="if(!this.dataset.coverFallback){this.dataset.coverFallback='1';this.removeAttribute('srcset');this.removeAttribute('sizes');this.src=this.dataset.originalSrc;}else{this.onerror=null;this.src='/assets/img/no-image.png';}" alt="<?= htmlspecialchars($post['title'], ENT_QUOTES, 'UTF-8') ?>" width="400" height="250" loading="lazy" decoding="async">
                                </a>
                            </div>
                            <div class="post-content">
                                <h2 class="post-title">
                                    <a href="<?= $post_link ?>"><?= htmlspecialchars($post['title']) ?></a>
                                </h2>
                                <?php
                                    $plain_content = trim(preg_replace('/\\s+/u', ' ', strip_tags($post['content'] ?? '')));
                                    $snippet_limit = 220;
                                    $snippet = mb_substr($plain_content, 0, $snippet_limit, 'UTF-8');
                                    $has_more_content = mb_strlen($plain_content, 'UTF-8') > $snippet_limit;

                                    if ($has_more_content) {
                                        $last_space = mb_strrpos($snippet, ' ', 0, 'UTF-8');
                                        if ($last_space !== false) {
                                            $snippet = mb_substr($snippet, 0, $last_space, 'UTF-8');
                                        }
                                    }
                                ?>
                                <p class="post-snippet"><?= htmlspecialchars($snippet, ENT_QUOTES, 'UTF-8') ?><?= $has_more_content ? '…' : '' ?></p>
                                <div class="post-footer">
                                    <span class="post-date"><?= format_turkish_date($post['created_at']) ?></span>
                                    <div class="post-stats">
                                        <span><i class="fas fa-eye"></i> <?= format_number_short($post['views'] ?? 0) ?></span>
                                        <span><i class="fas fa-heart"></i> <?= format_number_short($post['like_count'] ?? 0) ?></span>
                                    </div>
                                </div>
                            </div>
                        </div>

                    <?php 
                    // 6. yazıdan sonra reklam kartı
                    if ($post_counter == 6): ?>
                        <div class="ad-card-in-grid">
                            <div class="ad-placeholder">
                                <span>YAZI ARASI REKLAM ALANI<br><small>(Responsive)</small></span>
                                <ins class="adsbygoogle" data-blogium-ad="1" style="display:block" data-ad-client="ca-pub-9606147377305479" data-ad-slot="6971269235" data-ad-format="auto" data-full-width-responsive="true"></ins>
                                <!-- AdSense slot is initialized only after explicit ad consent by blogium-consent.js. -->
                            </div>
                        </div>
                    <?php endif; ?>
                    <?php endforeach; ?>
                <?php endif; ?> 
            </div>

            <?= blogium_pagination_html((int)$page, (int)$total_pages, $cat_slug ? ['filtre' => $cat_slug] : []) ?>
        </main>

        <aside class="sidebar right-sidebar">
            <?php if (!empty($random_posts)): ?>
            <div class="sidebar-widget">
                <h3 class="sidebar-widget-title">Rastgele Keşfet</h3>
                <ul class="sidebar-post-list">
                    <?php foreach ($random_posts as $post): ?>
                        <li><a href="/yazi/<?= urlencode($post['slug']) ?>"><?= htmlspecialchars($post['title']) ?></a></li>
                    <?php endforeach; ?>
                </ul>
            </div>
            <?php endif; ?>
            <div class="sidebar-widget" style="padding:0; overflow:hidden;">
                 <div class="ad-placeholder" style="min-height: 400px; border:none; border-radius:16px;">
                    <span>SAĞ DİKEY REKLAM<br><small>(Örn: 300x600)</small></span>
                 </div>
            </div>
        </aside>
    </div>
</div>



<script>
/*
 * Açıklama satır sayısını, başlığın kapladığı yüksekliğe göre hesaplar.
 * Kısa başlıklarda daha fazla açıklama görünür; kartın toplam boyu değişmez.
 */
function updatePostSnippetLines(root = document) {
    root.querySelectorAll('.post-card').forEach(card => {
        const content = card.querySelector('.post-content');
        const title = card.querySelector('.post-title');
        const snippet = card.querySelector('.post-snippet');
        const footer = card.querySelector('.post-footer');
        if (!content || !title || !snippet || !footer) return;

        snippet.style.setProperty('--snippet-lines', '4');

        const contentStyle = getComputedStyle(content);
        const titleStyle = getComputedStyle(title);
        const snippetStyle = getComputedStyle(snippet);
        const availableHeight =
            content.clientHeight -
            parseFloat(contentStyle.paddingTop) -
            parseFloat(contentStyle.paddingBottom) -
            title.offsetHeight -
            parseFloat(titleStyle.marginTop) -
            parseFloat(titleStyle.marginBottom) -
            footer.offsetHeight -
            parseFloat(snippetStyle.marginTop) -
            parseFloat(snippetStyle.marginBottom);

        const lineHeight = parseFloat(snippetStyle.lineHeight) || 22.4;
        const lineCount = Math.max(1, Math.floor(availableHeight / lineHeight));
        snippet.style.setProperty('--snippet-lines', String(lineCount));
    });
}

// Aktif kategori sadece listeyi değiştirir; sayfa ve kaydırma konumu korunur.
let activeFilterRequest = null;
let filterRequestSequence = 0;

function syncCategorySelection(slug) {
    document.querySelectorAll('.category-pill').forEach(el => {
        const key = el.dataset.category || '';
        const selected = key === slug;
        el.classList.toggle('active', selected);
        if (selected) el.setAttribute('aria-current', 'true');
        else el.removeAttribute('aria-current');
    });
}

function categoryFromUrl(url) {
    const parsed = new URL(url, window.location.href);
    const categoryPath = parsed.pathname.match(/^\/filtre\/([a-z0-9-]+)\/?$/i);
    return categoryPath ? categoryPath[1] : (parsed.searchParams.get('filtre') || '');
}
// Tek kaynak: filtre slug'ı URL yolundan okunur. Sorguda filtre tekrar edilmez.
function homepageCanonicalUrl(url) {
    const parsed = new URL(url, window.location.href);
    const slug = categoryFromUrl(parsed.href);
    const rawPage = parsed.searchParams.get('page');
    const page = rawPage && /^[1-9]\d{0,4}$/.test(rawPage) ? Number(rawPage) : 1;
    const base = slug ? '/filtre/' + encodeURIComponent(slug) : '/';
    return base + (page > 1 ? '?page=' + page : '');
}
function homepageFilterRequest(url) {
    // Apache /filtre/:slug -> index.php?filtre=:slug rewrite'ını kullanır.
    // Diğer parametrelerin eski filtreyi yeniden etkinleştirmesi engellenir.
    return homepageCanonicalUrl(url);
}
function scrollToLatestContents() {
    const heading = document.querySelector('.main-content .section-heading');
    if (!heading) return;
    const stickyHeader = document.querySelector('.header');
    const headerHeight = stickyHeader ? stickyHeader.getBoundingClientRect().height : 0;
    const targetY = Math.max(0, heading.getBoundingClientRect().top + window.scrollY - headerHeight - 18);
    const reduceMotion = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    window.scrollTo({ top: targetY, behavior: reduceMotion ? 'instant' : 'smooth' });
}

document.addEventListener('DOMContentLoaded', function() {
    updatePostSnippetLines();
    syncCategorySelection(categoryFromUrl(window.location.href));

    document.body.addEventListener('click', function(e) {
        if (!(e.target instanceof Element)) return;
        if (e.defaultPrevented || e.button !== 0 || e.ctrlKey || e.metaKey || e.shiftKey || e.altKey) return;

        const catLink = e.target.closest('.category-pill');
        if (catLink && (!catLink.target || catLink.target === '_self')) {
            e.preventDefault();
            filterCategory(catLink.dataset.category || '', catLink);
            return;
        }

        // Üçlü yeni sayfalamanın gerçek sınıfı .bp-number'dır; önceki
        // .page-link seçicisi tıklamaları yakalamıyor, tam yenileme yapıyordu.
        const pageLink = e.target.closest('.main-content .blogium-pagination .bp-number, .main-content .page-link');
        if (pageLink && (!pageLink.target || pageLink.target === '_self')) {
            const url = pageLink.getAttribute('href');
            if (url && url !== '#') {
                e.preventDefault();
                loadContent(url, true, null, true);
            }
        }
    });
});

function filterCategory(slug, element) {
    // href yedek davranıştır: JS çalışmasa bile ana sayfada filtre uygulanır.
    const url = slug ? '/filtre/' + encodeURIComponent(slug) : '/';
    const oldSlug = categoryFromUrl(window.location.href);
    if (slug === oldSlug && !window.location.search.includes('page=')) return;
    syncCategorySelection(slug);
    loadContent(url, true, oldSlug, true);
}

window.addEventListener('popstate', function() {
    loadContent(window.location.pathname + window.location.search, false);
});

function loadContent(url, updateHistory = true, previousSlug = null, scrollAfterLoad = false) {
    const requestNumber = ++filterRequestSequence;
    if (activeFilterRequest) activeFilterRequest.abort();
    const controller = new AbortController();
    activeFilterRequest = controller;
    if (window.blogiumProgress) window.blogiumProgress.start();

    // Birden çok hızlı filtre tıklaması eski yanıtın yeni içeriği ezmesine yol açmaz.
    fetch(homepageFilterRequest(url), {
        headers: { 'X-Requested-With': 'XMLHttpRequest' },
        credentials: 'same-origin',
        cache: 'no-store',
        signal: controller.signal
    })
    .then(response => {
        if (!response.ok) throw new Error('HTTP ' + response.status);
        return response.text();
    })
    .then(html => {
        if (requestNumber !== filterRequestSequence) return;
        const doc = new DOMParser().parseFromString(html, 'text/html');
        const newPosts = doc.querySelector('.post-grid-container');
        const currentPosts = document.querySelector('.post-grid-container');
        if (!newPosts || !currentPosts) throw new Error('Yazı listesi bulunamadı');

        // Sadece post listesi, sayfalama ve kategori başlığı güncellenir.
        // DOM değişimi sırasında tarayıcının otomatik scroll anchoring'i konumu kaydırabilir.
        const preservedScrollX = window.scrollX;
        const preservedScrollY = window.scrollY;
        currentPosts.innerHTML = newPosts.innerHTML;
        updatePostSnippetLines(currentPosts);

        // Eski .pagination-wrapper seçicisi artık kullanılmıyor.
        // İçerik değişince sayfa numaraları da değişmeli ve kayan 3'lü grup
        // yeni DOM öğesinde tekrar başlatılmalıdır.
        const currentPagination = document.querySelector('.main-content .blogium-pagination');
        const newPagination = doc.querySelector('.main-content .blogium-pagination');
        if (newPagination && currentPagination) {
            currentPagination.replaceWith(newPagination);
        } else if (newPagination) {
            currentPosts.insertAdjacentElement('afterend', newPagination);
        } else if (currentPagination) {
            currentPagination.remove();
        }
        if (newPagination && window.BlogiumPagination) {
            window.BlogiumPagination.init(newPagination);
        }

        const newHeading = doc.querySelector('.section-heading');
        const oldHeading = document.querySelector('.section-heading');
        if (newHeading && oldHeading) oldHeading.innerHTML = newHeading.innerHTML;

        document.querySelector('.filter-error-message')?.remove();
        const cleanUrl = homepageCanonicalUrl(url);
        if (updateHistory) history.pushState({}, '', cleanUrl);
        // In-place AJAX navigation also updates the canonical URL in the current document.
        const canonical = document.querySelector('link[rel="canonical"]');
        if (canonical) canonical.href = new URL(cleanUrl, location.origin).href;
        let robotsMeta = document.querySelector('meta[name="robots"]');
        if (robotsMeta) robotsMeta.content = categoryFromUrl(url) || new URL(url, location.origin).searchParams.has('page') ? 'noindex, follow' : 'index, follow';
        syncCategorySelection(categoryFromUrl(url));
        if (scrollAfterLoad) {
            // Filtre veya sayfa seçimi tam yenileme olmadan tamamlanır;
            // yeni yazıların başlığına bulunduğu konumdan yumuşakça kayar.
            scrollToLatestContents();
        } else if (!updateHistory) {
            // Tarayıcı geri/ileri tuşlarında sayfanın konumunu koru.
            window.scrollTo(preservedScrollX, preservedScrollY);
        }
        if (window.blogiumProgress) window.blogiumProgress.done();
        activeFilterRequest = null;
    })
    .catch(error => {
        if (error.name === 'AbortError' || requestNumber !== filterRequestSequence) return;
        console.error('İçerik yüklenirken hata:', error);
        if (window.blogiumProgress) window.blogiumProgress.done();
        activeFilterRequest = null;
        if (previousSlug !== null) syncCategorySelection(previousSlug);
        // Hata olduğunda kategori sayfasına yönlenip konumu bozma.
        // Kullanıcı mevcut listeyi görmeye devam eder ve yeniden deneyebilir.
        const message = document.querySelector('.filter-error-message') || document.createElement('p');
        message.className = 'filter-error-message';
        message.setAttribute('role', 'alert');
        message.textContent = 'Yazılar güncellenemedi. Bağlantınızı kontrol edip tekrar deneyin.';
        const list = document.querySelector('.post-grid-container');
        if (list && !message.isConnected) list.insertAdjacentElement('beforebegin', message);
    });
}

function toggleSave(btn, postId) {
    // Direct to login before firing a request that would fail with HTTP 401.
    if (!<?= isset($_SESSION['user_id']) ? 'true' : 'false' ?>) {
        window.BlogiumAuth.goToLogin();
        return;
    }
    const icon = btn.querySelector('i');

    fetch('api_save_post.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
        body: 'post_id=' + encodeURIComponent(postId) + '&csrf_token=' + encodeURIComponent(<?= json_encode(blogium_csrf_token()) ?>)
    })
    .then(response => {
        if (response.status === 401) { window.BlogiumAuth.goToLogin(); return null; }
        if (!response.ok) throw new Error('HTTP ' + response.status);
        return response.json();
    })
    .then(data => {
        if (!data) return;
        if (data.status === 'success') {
            if (data.action === 'saved') {
                icon.classList.remove('far'); 
                icon.classList.add('fas');
                btn.setAttribute('aria-pressed', 'true');
            } else if (data.action === 'removed') {
                icon.classList.remove('fas'); 
                icon.classList.add('far');
                btn.setAttribute('aria-pressed', 'false');
            }
        } else if (data.status === 'not_logged_in') {
            window.BlogiumAuth.goToLogin();
        }
    }).catch(error => console.error('Hata:', error));
}

// Mobile editorial slider. Native scroll snap handles touch dragging.
(function () {
    const track = document.querySelector('.hero-grid');
    const controls = document.querySelector('.hero-mobile-controls');
    if (!track || !controls) return;
    const slides = Array.from(track.querySelectorAll('.hero-item'));
    const markers = Array.from(controls.querySelectorAll('[data-hero-index]'));
    const prev = document.getElementById('heroPrev');
    const next = document.getElementById('heroNext');
    const label = document.getElementById('heroSlideCurrent');
    if (slides.length < 2 || !prev || !next || !label) return;
    let active = 0;
    function update(index) {
        active = Math.max(0, Math.min(slides.length - 1, index));
        label.textContent = String(active + 1).padStart(2, '0');
        markers.forEach((dot, i) => dot.setAttribute('aria-current', String(active === i)));
        prev.disabled = active === 0;
        next.disabled = active === slides.length - 1;
    }
    function go(index) {
        const i = Math.max(0, Math.min(slides.length - 1, index));
        const left = slides[i].offsetLeft - slides[0].offsetLeft;
        track.scrollTo({ left, behavior: matchMedia('(prefers-reduced-motion: reduce)').matches ? 'auto' : 'smooth' });
        update(i);
    }
    markers.forEach((marker, i) => marker.addEventListener('click', () => go(i)));
    prev.addEventListener('click', () => go(active - 1));
    next.addEventListener('click', () => go(active + 1));
    let pending = false;
    track.addEventListener('scroll', () => {
        if (pending || window.innerWidth > 992) return;
        pending = true;
        requestAnimationFrame(() => {
            const width = slides[0].getBoundingClientRect().width;
            if (width > 0) {
                const gap = parseFloat(getComputedStyle(track).columnGap) || 0;
                update(Math.round(track.scrollLeft / (width + gap)));
            }
            pending = false;
        });
    }, { passive: true });
    window.addEventListener('resize', () => { if (window.innerWidth <= 992) go(active); });
    update(0);
})();
</script>
<?php include __DIR__ . '/includes/footer.php'; ?>