<?php
define('HEAD_RENDERED', true); // header.php'nin <head> kısmını ikinci kez basmasını engeller

if (!isset($pdo)) {
    require_once __DIR__ . '/../adminpanel/includes/db.php';
}

$base_url = 'https://www.blogium.net';

$site_settings = $site_settings ?? [];
if (isset($pdo) && !$site_settings) {
    try {
        $settings_stmt = $pdo->query("SELECT * FROM settings ORDER BY id ASC LIMIT 1");
        $site_settings = $settings_stmt->fetch(PDO::FETCH_ASSOC) ?: [];
    } catch (PDOException $e) {
        $site_settings = [];
    }
}

$site_title    = trim($site_settings['site_title'] ?? '') ?: 'Blogium';
$site_slogan   = trim($site_settings['site_slogan'] ?? '');
$default_desc  = trim($site_settings['seo_description'] ?? '')
                 ?: (trim($site_settings['site_desc'] ?? '') ?: 'Blogium modern blog platformu.');
$default_keywords = trim($site_settings['meta_tags'] ?? '') ?: 'blog, teknoloji, bilim';

if (!isset($page_title)) {
    $final_title = $site_slogan !== '' ? $site_title . ' - ' . $site_slogan : $site_title;
} else {
    $final_title = $page_title . ' - ' . $site_title;
}

$final_desc     = $page_description ?? $default_desc;
$final_keywords = $page_keywords ?? $default_keywords;

// Canonical URL'den döngü/takip parametrelerini ve .php uzantısını temizle.
if (isset($page_url) && is_string($page_url) && $page_url !== '') {
    $final_url = $page_url;
} else {
    $raw_req = (string) ($_SERVER['REQUEST_URI'] ?? '/');
    $req_parts = parse_url($raw_req);
    $clean_path = (is_array($req_parts) && isset($req_parts['path']) && $req_parts['path'] !== '')
        ? $req_parts['path'] : '/';
    if (preg_match('~^(.+?)\.php$~i', $clean_path, $m)) {
        $clean_path = $m[1];
    }
    if ($clean_path === '/index') {
        $clean_path = '/';
    }
    $clean_query = '';
    if (is_array($req_parts) && !empty($req_parts['query'])) {
        $q_params = [];
        parse_str($req_parts['query'], $q_params);
        $ignored_keys = ['redirect', 'scroll', '__blogium_return_scroll', 'fbclid', 'gclid'];
        $q_params = array_filter(
            $q_params,
            static function ($k) use ($ignored_keys): bool {
                $lk = strtolower((string) $k);
                return !in_array($lk, $ignored_keys, true) && !str_starts_with($lk, 'utm_');
            },
            ARRAY_FILTER_USE_KEY
        );
        if (!empty($q_params)) {
            $clean_query = '?' . http_build_query($q_params, '', '&', PHP_QUERY_RFC3986);
        }
    }
    $final_url = $base_url . $clean_path . $clean_query;
}

$logo_path = '/logo.png';
$logo_full = preg_match('~^https?://~i', $logo_path) ? $logo_path : $base_url . '/' . ltrim($logo_path, '/');
$final_image = $page_image ?? $logo_full;
if (!preg_match('~^https?://~i', (string)$final_image)) {
    $final_image = $base_url . '/' . ltrim((string)$final_image, '/');
}

$favicon_version = '20261119a';

$org_schema = [
    '@context' => 'https://schema.org',
    '@type'    => 'Organization',
    'name'     => $site_title,
    'url'      => $base_url . '/',
    'logo'     => $logo_full,
];
$website_schema = [
    '@context' => 'https://schema.org',
    '@type'    => 'WebSite',
    'name'     => $site_title,
    'url'      => $base_url . '/',
];
$json_flags = JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG;
?>
<!DOCTYPE html>
<html lang="tr">
<head>
    <!-- Blogium consent: run before any Google Analytics / AdSense network request. -->
    <link rel="stylesheet" href="/assets/css/blogium-consent.css?v=4">
    <script src="/assets/js/blogium-consent.js?v=5"></script>
    <script src="/assets/js/blogium-auth-return.js?v=2" defer></script>

    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="robots" content="<?= htmlspecialchars($page_robots ?? 'index, follow', ENT_QUOTES, 'UTF-8') ?>">
    <meta name="author" content="<?= htmlspecialchars($site_title, ENT_QUOTES, 'UTF-8') ?>">
    <meta name="theme-color" content="#f6f7fb">
    <meta name="google-adsense-account" content="ca-pub-9606147377305479">
    <!-- The OS preference is used until the visitor chooses a theme manually. -->
    <script>
    (function () {
        var root = document.documentElement;
        var preference = null;
        try { preference = localStorage.getItem('blogium-theme'); } catch (e) {}
        var systemDark = window.matchMedia && window.matchMedia('(prefers-color-scheme: dark)').matches;
        root.dataset.theme = (preference === 'dark' || preference === 'light')
            ? preference : (systemDark ? 'dark' : 'light');
        var themeMeta = document.querySelector('meta[name="theme-color"]');
        if (themeMeta) themeMeta.content = root.dataset.theme === 'dark' ? '#0c0e14' : '#f6f7fb';
    })();
    </script>
    <style id="blogium-theme-foundation">
    :root {
        color-scheme: light;
        --page-bg: #f6f7fb;
        --surface: #ffffff;
        --surface-soft: #eef1f6;
        --surface-raised: #e2e7f0;
        --border: #dde3ec;
        --border-gray: #dde3ec;
        --border-soft: #eef1f6;
        --border-strong: #c3ccda;
        --border-muted: #d5dce7;
        --text-heading: #0f172a;
        --text-deep: #090d16;
        --text-black: #0f172a;
        --text-main: #1e293b;
        --text-darkgray: #334155;
        --text-secondary: #475569;
        --text-muted: #526074;
        --text-neutral: #526074;
        --text-faint: #64748b;
        --link-indigo: #4338ca;
        --link-lavender: #4f46e5;
        --link-deep: #3730a3;
        --link-hover: #3730a3;
        --accent-surface: #eef2ff;
        --accent-border: #c7d2fe;
        --danger-surface: #fef2f2;
        --danger-surface-soft: #fff5f5;
        --danger-surface-hover: #fee2e2;
        --danger-border: #fecaca;
        --danger-border-soft: #ffe4e6;
        --danger-text: #991b1b;
        --danger-accent: #e11d48;
        --success-surface: #ecfdf5;
        --success-border: #a7f3d0;
        --success-text: #065f46;
        --info-surface: #f0f9ff;
        --info-border: #bae6fd;
        --info-text: #075985;
        --info-bright: #0284c7;
        --warning-surface: #fffbeb;
        --warning-text: #92400e;
        --pink-surface: #fdf2f8;
        --pink-border: #fbcfe8;
        --pink-text: #9d174d;
        --progress-color: #4338ca;
    }
    html[data-theme="dark"] {
        color-scheme: dark;
        --page-bg: #0c0e14;
        --surface: #141822;
        --surface-soft: #1c2230;
        --surface-raised: #252d3f;
        --border: #2a3347;
        --border-gray: #2a3347;
        --border-soft: #1f2636;
        --border-strong: #3b4760;
        --border-muted: #2a3347;
        --text-heading: #f8fafc;
        --text-deep: #ffffff;
        --text-black: #f8fafc;
        --text-main: #e2e8f0;
        --text-darkgray: #d2dbe8;
        --text-secondary: #b8c4d6;
        --text-muted: #8e9db5;
        --text-neutral: #8e9db5;
        --text-faint: #75849c;
        --link-indigo: #8fa8ff;
        --link-lavender: #a5b4fc;
        --link-deep: #c7d2fe;
        --link-hover: #c7d2fe;
        --accent-surface: #1e2540;
        --accent-border: #374470;
        --danger-surface: #2e161b;
        --danger-surface-soft: #261317;
        --danger-surface-hover: #3d1d24;
        --danger-border: #6e2b38;
        --danger-border-soft: #53222c;
        --danger-text: #fda4af;
        --danger-accent: #fb7185;
        --success-surface: #112a22;
        --success-border: #235c48;
        --success-text: #6ee7b7;
        --info-surface: #13253a;
        --info-border: #244c73;
        --info-text: #7dd3fc;
        --info-bright: #38bdf8;
        --warning-surface: #2d2310;
        --warning-text: #fcd34d;
        --pink-surface: #2f1928;
        --pink-border: #643354;
        --pink-text: #f9a8d4;
        --progress-color: #8fa8ff;
    }
    html[data-theme="dark"] body { background-color: var(--page-bg); color: var(--text-main); }
    html[data-theme="dark"] input:not([type="checkbox"]):not([type="radio"]),
    html[data-theme="dark"] textarea, html[data-theme="dark"] select {
        background-color: var(--surface-soft); color: var(--text-main); border-color: var(--border);
    }
    html[data-theme="dark"] input::placeholder, html[data-theme="dark"] textarea::placeholder { color: var(--text-muted); opacity: 1; }
    html[data-theme="dark"] .post-body :where(pre, code) { background: var(--surface-soft); color: var(--text-main); }
    html[data-theme="dark"] .post-body :where(table, th, td) { border-color: var(--border); }
    html[data-theme="dark"] :is(.post-body, .page-content-container) [style*="color:#000"],
    html[data-theme="dark"] :is(.post-body, .page-content-container) [style*="color: #000"],
    html[data-theme="dark"] :is(.post-body, .page-content-container) [style*="color:black"],
    html[data-theme="dark"] :is(.post-body, .page-content-container) [style*="color: black"] { color: var(--text-main) !important; }
    html[data-theme="dark"] :is(.post-body, .page-content-container) [style*="background-color:#fff"],
    html[data-theme="dark"] :is(.post-body, .page-content-container) [style*="background-color: #fff"] { background-color: var(--surface) !important; }

    html[data-theme="dark"] { scrollbar-color: var(--border-strong) var(--page-bg); }
    .blogium-theme-toggle {
        width: 40px; height: 40px; flex: 0 0 40px; display: inline-flex; align-items: center; justify-content: center;
        border: 1px solid var(--border); border-radius: 50%; background: var(--surface-soft);
        color: var(--text-heading); cursor: pointer; padding: 0; line-height: 1;
        transition: background-color .18s ease, border-color .18s ease, color .18s ease;
    }
    .blogium-theme-toggle:hover { background: var(--surface-raised); }
    .blogium-theme-toggle:focus-visible { outline: 3px solid var(--link-indigo); outline-offset: 3px; }
    .blogium-theme-toggle svg { width: 19px; height: 19px; fill: none; stroke: currentColor; stroke-width: 1.8; stroke-linecap: round; stroke-linejoin: round; }
    .blogium-theme-toggle .theme-sun { display: none; }
    html[data-theme="dark"] .blogium-theme-toggle .theme-sun { display: block; }
    html[data-theme="dark"] .blogium-theme-toggle .theme-moon { display: none; }
    .blogium-loading-bar {
        position: fixed; inset: 0 0 auto 0; height: 3px; z-index: 30000;
        background-color: var(--progress-color); pointer-events: none;
        transform: scaleX(0); transform-origin: left center; opacity: 0;
        transition: transform .28s ease-out, opacity .18s ease-out;
    }
    html.theme-transition,
    html.theme-transition body,
    html.theme-transition .header,
    html.theme-transition .sidebar,
    html.theme-transition .post-card,
    html.theme-transition .sidebar-widget,
    html.theme-transition .save-btn,
    html.theme-transition .blogium-theme-toggle,
    html.theme-transition input,
    html.theme-transition textarea,
    html.theme-transition button,
    html.theme-transition a {
        transition-property: background-color, color, border-color, box-shadow;
        transition-duration: 0.35s;
        transition-timing-function: ease;
    }
    @media (prefers-reduced-motion: reduce) {
        html.theme-transition,
        html.theme-transition * { transition-duration: 0.01ms !important; }
    }
    .blogium-loading-bar.is-loading { opacity: 1; }
    @media (max-width: 768px) {
        .mobile-icons .blogium-theme-toggle { width: 38px; height: 38px; flex-basis: 38px; }
    }
    @media (prefers-reduced-motion: reduce) {
        .blogium-loading-bar, .blogium-theme-toggle { transition: none; }
    }
    </style>

    <title><?= htmlspecialchars($final_title, ENT_QUOTES, 'UTF-8') ?></title>
    <meta name="description" content="<?= htmlspecialchars($final_desc, ENT_QUOTES, 'UTF-8') ?>">
    <meta name="keywords" content="<?= htmlspecialchars($final_keywords, ENT_QUOTES, 'UTF-8') ?>">

    <link rel="canonical" href="<?= htmlspecialchars($final_url, ENT_QUOTES, 'UTF-8') ?>" />

    <script type="application/ld+json"><?= json_encode($org_schema, $json_flags) ?></script>
    <?php if (!empty($page_article_schema)): ?>
    <script type="application/ld+json"><?= json_encode($page_article_schema, $json_flags) ?></script>
    <?php endif; ?>
    <?php if (!empty($page_breadcrumb_schema)): ?>
    <script type="application/ld+json"><?= json_encode($page_breadcrumb_schema, $json_flags) ?></script>
    <?php endif; ?>
    <?php if (!isset($page_title)): ?>
    <script type="application/ld+json"><?= json_encode($website_schema, $json_flags) ?></script>
    <?php endif; ?>

    <meta property="og:title" content="<?= htmlspecialchars($final_title, ENT_QUOTES, 'UTF-8') ?>">
    <meta property="og:description" content="<?= htmlspecialchars($final_desc, ENT_QUOTES, 'UTF-8') ?>">
    <meta property="og:image" content="<?= htmlspecialchars($final_image, ENT_QUOTES, 'UTF-8') ?>">
    <meta property="og:image:secure_url" content="<?= htmlspecialchars($final_image, ENT_QUOTES, 'UTF-8') ?>">
    <meta property="og:url" content="<?= htmlspecialchars($final_url, ENT_QUOTES, 'UTF-8') ?>">
    <meta property="og:type" content="<?= htmlspecialchars($page_type ?? 'website', ENT_QUOTES, 'UTF-8') ?>">
    <meta property="og:site_name" content="<?= htmlspecialchars($site_title, ENT_QUOTES, 'UTF-8') ?>">

    <meta name="twitter:card" content="summary_large_image">
    <meta name="twitter:title" content="<?= htmlspecialchars($final_title, ENT_QUOTES, 'UTF-8') ?>">
    <meta name="twitter:description" content="<?= htmlspecialchars($final_desc, ENT_QUOTES, 'UTF-8') ?>">
    <meta name="twitter:image" content="<?= htmlspecialchars($final_image, ENT_QUOTES, 'UTF-8') ?>">

    <link rel="icon" type="image/svg+xml" href="/favicon.svg?v=<?= $favicon_version ?>" />
    <link rel="icon" type="image/png" sizes="96x96" href="/favicon-96x96.png?v=<?= $favicon_version ?>" />
    <link rel="icon" type="image/x-icon" sizes="any" href="/favicon.ico?v=<?= $favicon_version ?>" />
    <link rel="shortcut icon" type="image/x-icon" href="/favicon.ico?v=<?= $favicon_version ?>" />
    <link rel="apple-touch-icon" sizes="180x180" href="/apple-touch-icon.png?v=<?= $favicon_version ?>" />
    <meta name="apple-mobile-web-app-title" content="<?= htmlspecialchars($site_title, ENT_QUOTES, 'UTF-8') ?>" />
    <link rel="manifest" href="/site.webmanifest?v=20261119a" />

    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.1.1/css/all.min.css" media="print" onload="this.media='all'">
    <noscript><link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.1.1/css/all.min.css"></noscript>
    <?php if (!empty($page_preload_image) && function_exists('blogium_local_post_image') && blogium_local_post_image((string)$page_preload_image)): ?>
    <link rel="preload" as="image"
          href="<?= htmlspecialchars(blogium_image_url($page_preload_image, 720), ENT_QUOTES, 'UTF-8') ?>"
          imagesrcset="<?= htmlspecialchars(blogium_image_srcset($page_preload_image), ENT_QUOTES, 'UTF-8') ?>"
          imagesizes="(max-width: 992px) 90vw, (max-width: 1200px) 50vw, 45vw"
          fetchpriority="high">
    <?php endif; ?>
    <?php if (!empty($extra_head)) echo $extra_head; ?>
</head>
