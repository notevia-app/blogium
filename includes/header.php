<?php
// header.php

require_once __DIR__ . '/../init.php';
require_once __DIR__ . '/visitor_tracking.php';
require_once __DIR__ . '/aggregate_traffic.php';
require_once __DIR__ . '/auth_return.php';

if (isset($pdo) && ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'GET') {
    // Toplu sayaç izin durumundan bağımsızdır: kişi/IP/çerez kaydetmez.
    blogiumAggregatePageview($pdo, (string) ($_SERVER['REQUEST_URI'] ?? '/'));
    // Önceki ayrıntılı IP analitiği yalnızca açık izinle çalışmaya devam eder.
    blogiumTrackVisit($pdo, (string) ($_SERVER['REQUEST_URI'] ?? '/'));
}

// --- TÜM SİTE İÇİN GEREKLİ GENEL VERİLER ---
$menu_items = [];
if (isset($pdo)) {
    try {
        $menu_stmt = $pdo->query("SELECT * FROM header_menu ORDER BY id ASC");
        $menu_items = $menu_stmt->fetchAll(PDO::FETCH_ASSOC);
    } catch (PDOException $e) { error_log("Header menü hatası: ".$e->getMessage()); }
}

$is_logged_in = isset($_SESSION['user_id']);
$username = $_SESSION['username'] ?? '';

// Döngüsüz, uzantısız ve bot güvenli giriş/kayıt URL'leri.
$current_request_uri = (string) ($_SERVER['REQUEST_URI'] ?? '/');
$signin_url = blogium_auth_url('/signin', $current_request_uri);
$signup_url = blogium_auth_url('/signup', $current_request_uri);

if (!defined('HEAD_RENDERED')) {
    include __DIR__ . '/head.php';
}

$brand_name = $site_title ?? 'Blogium';
$brand_wordmark = trim((string) $brand_name) !== '' ? preg_replace('/\.+$/u', '', (string) $brand_name) : 'Blogium';
?>
<body>

<style>
        * { margin: 0; padding: 0; box-sizing: border-box; }
        body { font-family: 'Inter', -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif; background-color: var(--page-bg); color: var(--text-heading); }
        .header { background: var(--surface); box-shadow: 0 2px 4px rgba(0, 0, 0, 0.05); border-bottom: 1px solid var(--border-gray); position: sticky; top: 0; z-index: 1000; }
        .header-top { max-width: 1200px; margin: 0 auto; padding: 0 20px; display: flex; align-items: center; justify-content: space-between; height: 70px; }
        .logo-section { display: flex; align-items: center; gap: 12px; }
        .logo { width: 40px; height: 40px; }
        .logo img { width: 100%; height: 100%; object-fit: contain; }
        .site-title { display:inline-flex; align-items:center; gap:0; font-size: 24px; font-weight: 850; letter-spacing: -.06em; color: var(--text-heading); text-decoration: none; line-height: 1; transition: color .25s ease, opacity .25s ease; }
        .site-title:hover { opacity: .9; }
        .site-title-word { color: inherit; }
        .site-title-dot { color: var(--link-indigo); }
        .search-container { flex: 1; max-width: 600px; margin: 0 40px; position: relative; }
        .search-box { width: 100%; height: 45px; background: var(--surface-soft); border: 1px solid var(--border); border-radius: 25px; padding: 0 50px 0 20px; font-size: 16px; }
        .search-btn { position: absolute; right: 15px; top: 50%; transform: translateY(-50%); background: none; border: none; color: var(--text-neutral); font-size: 18px; cursor: pointer; }
        .user-section { display: flex; align-items: center; gap: 12px; }
        .mobile-icons { display: none; align-items: center; gap: 12px; flex-shrink: 0; }
        .mobile-icons > .icon-btn {
            width: 38px; height: 38px; flex: 0 0 38px; display: inline-flex; align-items: center; justify-content: center;
            padding: 0; background: var(--surface-soft); color: var(--text-heading); border: 1px solid var(--border);
            border-radius: 50%; box-shadow: none; line-height: 1; cursor: pointer; -webkit-tap-highlight-color: transparent;
            transition: background-color .18s ease, border-color .18s ease, color .18s ease;
        }
        .mobile-icons > .icon-btn svg {
            display: block; width: 19px; height: 19px; fill: none; stroke: currentColor; stroke-width: 1.8;
            stroke-linecap: round; stroke-linejoin: round; pointer-events: none;
        }
        .mobile-icons > .icon-btn:hover { background: var(--surface-raised); }
        .mobile-icons > .icon-btn:focus-visible { outline: 3px solid var(--link-indigo); outline-offset: 3px; }
        @media (prefers-reduced-motion: reduce) { .mobile-icons > .icon-btn { transition: none; } }

        .profile-dropdown, .more-dropdown { position: relative; }
        .profile-btn {
            height: 40px;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 8px;
            padding: 0 16px;
            border-radius: 999px;
            background: var(--surface-soft);
            border: 1px solid var(--border);
            color: var(--text-heading);
            font-size: 14px;
            font-weight: 600;
            line-height: 1;
            text-decoration: none;
            white-space: nowrap;
            flex-shrink: 0;
            cursor: pointer;
            transition: background-color .18s ease, border-color .18s ease, box-shadow .18s ease, transform .12s ease, filter .18s ease;
        }
        .profile-btn:hover { background: var(--surface-raised); border-color: var(--border-strong); }
        .profile-btn i { font-size: 13px; line-height: 1; }
        .profile-btn.profile-btn-login {
            padding: 0 18px;
            background: linear-gradient(135deg, #4338ca 0%, #6366f1 100%);
            border-color: transparent;
            color: #ffffff;
            box-shadow: 0 4px 14px rgba(67, 56, 202, 0.28);
        }
        .profile-btn.profile-btn-login:hover {
            background: linear-gradient(135deg, #4338ca 0%, #6366f1 100%);
            border-color: transparent;
            filter: brightness(1.07);
            box-shadow: 0 6px 18px rgba(79, 70, 229, 0.36);
            transform: translateY(-1px);
        }
        .profile-btn.profile-btn-login:active { transform: translateY(0); }
        html[data-theme="dark"] .profile-btn.profile-btn-login {
            background: linear-gradient(135deg, #4f46e5 0%, #6366f1 100%);
            box-shadow: 0 4px 16px rgba(99, 102, 241, 0.32);
        }
        .dropdown-menu { position: absolute; top: 100%; right: 0; background: var(--surface); border: 1px solid var(--border); border-radius: 12px; box-shadow: 0 10px 40px rgba(0, 0, 0, 0.18); min-width: 200px; opacity: 0; visibility: hidden; transform: translateY(-10px); transition: all 0.3s ease; margin-top: 10px; z-index: 1001; }
        .dropdown-menu.show { opacity: 1; visibility: visible; transform: translateY(0); }
        .dropdown-item { display: block; padding: 12px 16px; color: var(--text-darkgray); text-decoration: none; border-radius: 8px; margin: 4px; }
        .dropdown-item:hover { background-color: var(--surface-soft); color: var(--link-lavender); }
        .dropdown-item i { margin-right: 8px; width: 16px; text-align: center; }

        .nav-menu { background: var(--surface); border-top: 1px solid var(--border-soft); }
        .nav-container { max-width: 1200px; margin: 0 auto; padding: 0 20px; display: flex; justify-content: center; align-items: center; min-height: 50px; }
        .nav-items { display: flex; list-style: none; gap: 30px; }
        .nav-item { position: relative; }
        .nav-link { color: var(--text-secondary); text-decoration: none; font-weight: 500; padding: 15px 0; transition: color 0.2s ease; position: relative; display: flex; align-items: center; gap: 5px; }
        .nav-link:hover { color: var(--text-heading); }
        .nav-link::after { content: ''; position: absolute; bottom: -1px; left: 0; width: 0; height: 2px; background: var(--link-indigo); transition: width 0.25s ease; }
        .nav-link:hover::after { width: 100%; }

        .nav-dropdown-menu {
            position: absolute; top: 100%; right: 0; background: var(--surface); border-radius: 12px;
            box-shadow: 0 10px 40px rgba(0, 0, 0, 0.15); min-width: 220px; opacity: 0; visibility: hidden;
            transform: translateY(10px); transition: all 0.3s ease; z-index: 1002; padding: 5px; margin-top: 0;
        }
        .nav-more-btn { border: 0; background: transparent; font: inherit; cursor: pointer; }
        .more-dropdown:focus-within .nav-dropdown-menu,
        .more-dropdown:hover .nav-dropdown-menu { opacity: 1; visibility: visible; transform: translateY(0); }
        .more-dropdown:hover .fa-chevron-down { transform: rotate(180deg); transition: transform 0.3s; }

        a:focus-visible, button:focus-visible { outline: 3px solid var(--link-indigo); outline-offset: 3px; }
        .mobile-search-bar { background: var(--page-bg); padding: 0 20px; border-top: 1px solid var(--border-gray); max-height: 0; overflow: hidden; transition: max-height 0.3s ease-in-out, padding 0.3s ease-in-out; }
        .mobile-search-bar.show { max-height: 80px; padding: 15px 20px; }
        .mobile-search-bar form { display: flex; align-items: center; width: 100%; }
        .mobile-search-bar .search-box { height: 40px; border-radius: 20px; }
        .mobile-search-bar .search-btn { position: static; transform: none; color: var(--text-neutral); margin-left: -40px; }

        .mobile-sidebar {
            position: fixed; top: 0; right: -100%; width: 340px; height: 100vh; background: var(--surface);
            z-index: 2000; transition: right 0.4s cubic-bezier(0.16, 1, 0.3, 1); display: flex;
            flex-direction: column; box-shadow: -15px 0 40px rgba(0, 0, 0, 0.12);
        }
        .mobile-sidebar.show { right: 0; }
        .sidebar-header { padding: 20px 24px; border-bottom: 1px solid var(--border-soft); display: flex; justify-content: space-between; align-items: center; background: var(--surface); }
        .sidebar-title { font-size: 18px; font-weight: 700; color: var(--text-heading); letter-spacing: -0.5px; }
        .close-btn { background: var(--page-bg); border: 1px solid var(--border); width: 36px; height: 36px; border-radius: 50%; color: var(--text-muted); font-size: 16px; cursor: pointer; display: flex; align-items: center; justify-content: center; transition: all 0.2s; }
        .close-btn:hover { background: var(--danger-surface-hover); color: var(--danger-accent); border-color: var(--danger-border); transform: rotate(90deg); }
        .sidebar-content { flex-grow: 1; overflow-y: auto; padding: 20px; }

        .sidebar-user-card {
            background: linear-gradient(135deg, var(--page-bg) 0%, var(--surface-soft) 100%);
            padding: 16px; border-radius: 14px; display: flex; align-items: center; gap: 14px;
            margin-bottom: 20px; border: 1px solid var(--border);
        }
        .sidebar-user-card .avatar { width: 48px; height: 48px; background: linear-gradient(135deg, #4f46e5 0%, #6d28d9 100%); color: #fff; border-radius: 50%; display: flex; align-items: center; justify-content: center; font-size: 20px; font-weight: 600; box-shadow: 0 4px 10px rgba(79,70,229,0.3); }
        .sidebar-user-card .user-info h4 { margin: 0; font-size: 16px; font-weight: 600; color: var(--text-heading); }
        .sidebar-user-card .user-info span { font-size: 13px; color: var(--text-secondary); }

        .sidebar-auth-grid { display: grid; grid-template-columns: 1fr 1fr; gap: 10px; margin-bottom: 20px; }
        .sidebar-auth-grid .btn { text-align: center; padding: 12px; border-radius: 10px; text-decoration: none; font-weight: 600; font-size: 14px; transition: all 0.2s; }
        .sidebar-auth-grid .btn-login { background: var(--surface-soft); color: var(--text-main); border: 1px solid var(--border); }
        .sidebar-auth-grid .btn-login:hover { background: var(--surface-raised); }
        .sidebar-auth-grid .btn-signup { background: linear-gradient(135deg, #4f46e5 0%, #6d28d9 100%); color: #ffffff; box-shadow: 0 4px 12px rgba(79,70,229,0.25); }

        .sidebar-nav { list-style: none; padding: 0; margin: 0; }
        .sidebar-nav-item { margin-bottom: 4px; }
        .sidebar-nav-item a, .accordion-toggle {
            display: flex; align-items: center; padding: 12px 16px; text-decoration: none;
            color: var(--text-main); font-weight: 500; font-size: 15px; border-radius: 10px; transition: all 0.2s;
        }
        .sidebar-nav-item a:hover, .accordion-toggle:hover { background: var(--page-bg); color: var(--link-lavender); }
        .sidebar-nav-item i, .accordion-toggle i { width: 24px; margin-right: 12px; text-align: center; font-size: 16px; color: var(--text-faint); transition: color 0.2s; }
        .sidebar-nav-item a:hover i, .accordion-toggle:hover i { color: var(--link-lavender); }

        .accordion-toggle { cursor: pointer; width: 100%; border: none; background: none; justify-content: space-between; }
        .accordion-toggle .fa-chevron-down { transition: transform 0.3s ease; width: auto; margin-right: 0; color: var(--text-faint); }
        .accordion-toggle.active .fa-chevron-down { transform: rotate(180deg); }
        .accordion-content { display: none; background: var(--surface-soft); border-radius: 10px; margin-top: 2px; overflow: hidden; }
        .accordion-content.open { display: block; animation: accordionOpen 0.25s ease-out; }
        @keyframes accordionOpen { from { opacity: 0; transform: translateY(-6px); } to { opacity: 1; transform: translateY(0); } }
        .accordion-content .sidebar-nav { padding: 8px 0; }
        .accordion-content .sidebar-nav-item a { padding: 10px 16px 10px 40px; font-size: 14px; color: var(--text-muted); }

        .sidebar-divider { height: 1px; background: var(--surface-soft); margin: 15px 0; }
        .sidebar-footer { padding: 20px; text-align: center; font-size: 13px; color: var(--text-secondary); border-top: 1px solid var(--border-soft); background: var(--surface); }
        .sidebar-overlay { position: fixed; top: 0; left: 0; width: 100%; height: 100%; background: rgba(15, 23, 42, 0.6); backdrop-filter: blur(4px); z-index: 1500; opacity: 0; visibility: hidden; transition: all 0.3s ease; }
        .sidebar-overlay.show { opacity: 1; visibility: visible; }

        .blogium-toast {
            position: fixed; bottom: 20px; left: 50%; transform: translateX(-50%);
            background: var(--danger-surface); color: var(--danger-text); border: 1px solid var(--danger-border);
            padding: 12px 18px; border-radius: 10px; font-size: 14px; font-weight: 500;
            box-shadow: 0 10px 25px rgba(0,0,0,0.18); z-index: 30001;
        }

        @media (max-width: 768px) { .search-container, .user-section, .nav-menu { display: none; } .mobile-icons { display: flex; } .header-top { padding: 0 15px; } .logo-section { flex-grow: 1; } }
        @media (max-width: 480px) { .mobile-sidebar { width: 100%; } }
        @media (max-width: 480px) { .header-top { padding: 0 12px; } .logo-section { gap: 8px; } .site-title { font-size: clamp(19px, 5vw, 24px); } .mobile-icons { gap: 10px; } }
</style>

<header class="header">
    <div class="header-top">
        <div class="logo-section">
            <a href="/" class="site-title" aria-label="<?= htmlspecialchars($brand_wordmark, ENT_QUOTES, 'UTF-8') ?> ana sayfa"><span class="site-title-word"><?= htmlspecialchars($brand_wordmark, ENT_QUOTES, 'UTF-8') ?></span><span class="site-title-dot">.</span></a>
        </div>
        <div class="search-container">
            <form action="/search" method="GET" data-blogium-search>
                <input type="text" name="q" class="search-box" placeholder="Arama yapın...">
                <button type="submit" class="search-btn" aria-label="Ara"><i class="fas fa-search"></i></button>
            </form>
        </div>
        <div class="user-section">
            <button type="button" class="blogium-theme-toggle" aria-label="Karanlık temayı aç" aria-pressed="false" title="Karanlık / açık tema" onclick="toggleBlogiumTheme()">
                <svg class="theme-moon" viewBox="0 0 24 24" aria-hidden="true"><path d="M20.9 13.1A9 9 0 0 1 10.9 3.1a9 9 0 1 0 10 10Z"/></svg>
                <svg class="theme-sun" viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="12" r="4"/><path d="M12 2v2m0 16v2M4.93 4.93l1.42 1.42m11.3 11.3 1.42 1.42M2 12h2m16 0h2M4.93 19.07l1.42-1.42m11.3-11.3 1.42-1.42"/></svg>
            </button>
            <?php if ($is_logged_in): ?>
                <div class="profile-dropdown">
                    <button type="button" class="profile-btn" aria-label="Hesap menüsü" onclick="toggleDesktopDropdown(event)">
                        <i class="fas fa-user"></i><span><?= htmlspecialchars($username, ENT_QUOTES, 'UTF-8'); ?></span><i class="fas fa-chevron-down"></i>
                    </button>
                    <div class="dropdown-menu" id="profileDropdown">
                        <a href="/liked_post" rel="nofollow" class="dropdown-item"><i class="fas fa-heart"></i> Beğenilenler</a>
                        <a href="/saved_post" rel="nofollow" class="dropdown-item"><i class="fas fa-bookmark"></i> Kaydedilenler</a>
                        <a href="/account_settings" rel="nofollow" class="dropdown-item"><i class="fas fa-cog"></i> Ayarlar</a>
                        <a href="/logout" rel="nofollow" class="dropdown-item"><i class="fas fa-sign-out-alt"></i> Çıkış</a>
                    </div>
                </div>
            <?php else: ?>
                <a href="<?= htmlspecialchars($signin_url, ENT_QUOTES, 'UTF-8') ?>" rel="nofollow" class="profile-btn profile-btn-login"><i class="fas fa-sign-in-alt" aria-hidden="true"></i><span>Giriş Yap</span></a>
            <?php endif; ?>
        </div>
        <div class="mobile-icons">
            <button type="button" class="blogium-theme-toggle" aria-label="Karanlık temayı aç" aria-pressed="false" title="Karanlık / açık tema" onclick="toggleBlogiumTheme()">
                <svg class="theme-moon" viewBox="0 0 24 24" aria-hidden="true"><path d="M20.9 13.1A9 9 0 0 1 10.9 3.1a9 9 0 1 0 10 10Z"/></svg>
                <svg class="theme-sun" viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="12" r="4"/><path d="M12 2v2m0 16v2M4.93 4.93l1.42 1.42m11.3 11.3 1.42 1.42M2 12h2m16 0h2M4.93 19.07l1.42-1.42m11.3-11.3 1.42-1.42"/></svg>
            </button>
            <button type="button" class="icon-btn" aria-label="Arama alanını aç" aria-controls="mobileSearchBar" onclick="toggleMobileSearch()">
                <svg viewBox="0 0 24 24" aria-hidden="true" focusable="false"><circle cx="10.8" cy="10.8" r="6.7"/><path d="m16 16 4.2 4.2"/></svg>
            </button>
            <button type="button" class="icon-btn" aria-label="Menüyü aç" aria-controls="mobileSidebar" onclick="toggleSidebar()">
                <svg viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="M4 7h16M4 12h16M4 17h16"/></svg>
            </button>
        </div>
    </div>

    <nav class="nav-menu">
        <div class="nav-container">
            <ul class="nav-items">
                <?php foreach ($menu_items as $item): ?>
                    <li class="nav-item">
                        <a href="<?= htmlspecialchars($item['url'], ENT_QUOTES, 'UTF-8'); ?>" class="nav-link"><?= htmlspecialchars($item['title'], ENT_QUOTES, 'UTF-8'); ?></a>
                    </li>
                <?php endforeach; ?>

                <li class="nav-item more-dropdown">
                    <button type="button" class="nav-link nav-more-btn" aria-label="Daha fazla sayfa">
                        Daha Fazla <i class="fas fa-chevron-down" style="font-size: 9px; transition: transform 0.3s;" aria-hidden="true"></i>
                    </button>
                    <div class="nav-dropdown-menu">
                        <a href="/hakkimizda" class="dropdown-item">Hakkımızda</a>
                        <a href="/iletisim" class="dropdown-item">İletişim</a>
                        <a href="/gizlilik-politikasi" class="dropdown-item">Gizlilik Politikası</a>
                        <a href="/kullanici-sozlesmesi" class="dropdown-item">Kullanıcı Sözleşmesi</a>
                    </div>
                </li>
            </ul>
        </div>
    </nav>

    <div class="mobile-search-bar" id="mobileSearchBar">
        <form action="/search" method="GET" data-blogium-search>
            <input type="text" name="q" class="search-box" placeholder="Arama yapın...">
            <button type="submit" class="search-btn" aria-label="Ara"><i class="fas fa-search"></i></button>
        </form>
    </div>
</header>

<div class="sidebar-overlay" id="sidebarOverlay" onclick="closeAllModals()"></div>

<aside class="mobile-sidebar" id="mobileSidebar">
    <div class="sidebar-header">
        <h3 class="sidebar-title">Menü</h3>
        <button type="button" class="close-btn" aria-label="Menüyü kapat" onclick="closeSidebar()"><i class="fas fa-times"></i></button>
    </div>
    <div class="sidebar-content">
        <?php if ($is_logged_in): ?>
            <div class="sidebar-user-card">
                <div class="avatar"><?= htmlspecialchars(mb_strtoupper(mb_substr($username, 0, 1, 'UTF-8'), 'UTF-8'), ENT_QUOTES, 'UTF-8') ?></div>
                <div class="user-info">
                    <h4><?= htmlspecialchars($username, ENT_QUOTES, 'UTF-8'); ?></h4>
                    <span>Aktif Hesap</span>
                </div>
            </div>
        <?php else: ?>
            <div class="sidebar-auth-grid">
                <a href="<?= htmlspecialchars($signin_url, ENT_QUOTES, 'UTF-8') ?>" rel="nofollow" class="btn btn-login">Giriş Yap</a>
                <a href="<?= htmlspecialchars($signup_url, ENT_QUOTES, 'UTF-8') ?>" rel="nofollow" class="btn btn-signup">Kayıt Ol</a>
            </div>
        <?php endif; ?>

        <ul class="sidebar-nav">
            <li class="sidebar-nav-item"><a href="/"><i class="fas fa-home"></i> Anasayfa</a></li>

            <?php if ($is_logged_in): ?>
                <li class="sidebar-nav-item"><a href="/account_settings" rel="nofollow"><i class="fas fa-cog"></i> Hesap Ayarları</a></li>
                <li class="sidebar-nav-item"><a href="/liked_post" rel="nofollow"><i class="fas fa-heart"></i> Beğenilenler</a></li>
                <li class="sidebar-nav-item"><a href="/saved_post" rel="nofollow"><i class="fas fa-bookmark"></i> Kaydedilenler</a></li>
            <?php endif; ?>

            <li class="sidebar-nav-item"><a href="/random" rel="nofollow"><i class="fas fa-random"></i> Rastgele Yazı</a></li>

            <li class="sidebar-divider" aria-hidden="true"></li>

            <li class="sidebar-nav-item">
                <button type="button" class="accordion-toggle" aria-expanded="false" onclick="toggleMobileAccordion(this)">
                    <span><i class="fas fa-folder-open"></i> Kategoriler</span>
                    <i class="fas fa-chevron-down"></i>
                </button>
                <div class="accordion-content">
                    <ul class="sidebar-nav">
                        <?php foreach ($menu_items as $item): ?>
                            <li class="sidebar-nav-item"><a href="<?= htmlspecialchars($item['url'], ENT_QUOTES, 'UTF-8'); ?>"><i class="fas fa-angle-right"></i> <?= htmlspecialchars($item['title'], ENT_QUOTES, 'UTF-8'); ?></a></li>
                        <?php endforeach; ?>
                    </ul>
                </div>
            </li>

            <li class="sidebar-nav-item">
                <button type="button" class="accordion-toggle" aria-expanded="false" onclick="toggleMobileAccordion(this)">
                    <span><i class="fas fa-building"></i> Kurumsal</span>
                    <i class="fas fa-chevron-down"></i>
                </button>
                <div class="accordion-content">
                    <ul class="sidebar-nav">
                        <li class="sidebar-nav-item"><a href="/hakkimizda"><i class="fas fa-angle-right"></i> Hakkımızda</a></li>
                        <li class="sidebar-nav-item"><a href="/iletisim"><i class="fas fa-angle-right"></i> İletişim</a></li>
                        <li class="sidebar-nav-item"><a href="/gizlilik-politikasi"><i class="fas fa-angle-right"></i> Gizlilik Politikası</a></li>
                        <li class="sidebar-nav-item"><a href="/kullanici-sozlesmesi"><i class="fas fa-angle-right"></i> Kullanıcı Sözleşmesi</a></li>
                    </ul>
                </div>
            </li>

            <?php if ($is_logged_in): ?>
                <li class="sidebar-divider" aria-hidden="true"></li>
                <li class="sidebar-nav-item"><a href="/logout" rel="nofollow" style="color: var(--danger-accent);"><i class="fas fa-sign-out-alt" style="color: var(--danger-accent);"></i> Çıkış Yap</a></li>
            <?php endif; ?>
        </ul>
    </div>
    <footer class="sidebar-footer">
        <?= htmlspecialchars($brand_name, ENT_QUOTES, 'UTF-8') ?> &copy; <?= date('Y') ?> - Tüm hakları saklıdır.
    </footer>
</aside>

<script>
(function () {
    const root = document.documentElement;
    const media = window.matchMedia ? window.matchMedia('(prefers-color-scheme: dark)') : null;
    function syncThemeButtons() {
        const dark = root.dataset.theme === 'dark';
        document.querySelectorAll('.blogium-theme-toggle').forEach(button => {
            button.setAttribute('aria-label', dark ? 'Açık temayı aç' : 'Karanlık temayı aç');
            button.setAttribute('aria-pressed', String(dark));
            button.title = dark ? 'Açık temaya geç' : 'Karanlık temaya geç';
        });
        const meta = document.querySelector('meta[name="theme-color"]');
        if (meta) meta.content = dark ? '#0c0e14' : '#f6f7fb';
    }
    window.toggleBlogiumTheme = function () {
        const next = root.dataset.theme === 'dark' ? 'light' : 'dark';
        root.classList.add('theme-transition');
        root.dataset.theme = next;
        try { localStorage.setItem('blogium-theme', next); } catch (e) {}
        syncThemeButtons();
        clearTimeout(window.blogiumThemeTimer);
        window.blogiumThemeTimer = setTimeout(() => { root.classList.remove('theme-transition'); }, 400);
    };
    if (media) {
        const onChange = e => {
            let manual = null;
            try { manual = localStorage.getItem('blogium-theme'); } catch (err) {}
            if (manual === 'light' || manual === 'dark') return;
            root.dataset.theme = e.matches ? 'dark' : 'light';
            syncThemeButtons();
        };
        if (media.addEventListener) media.addEventListener('change', onChange);
        else if (media.addListener) media.addListener(onChange);
    }
    window.addEventListener('storage', function (e) {
        if (e.key !== 'blogium-theme') return;
        root.dataset.theme = e.newValue === 'dark' || e.newValue === 'light'
            ? e.newValue : (media && media.matches ? 'dark' : 'light');
        syncThemeButtons();
    });
    syncThemeButtons();
})();

function showHeaderToast(message) {
    const existing = document.querySelector('.blogium-toast');
    if (existing) existing.remove();
    const toast = document.createElement('div');
    toast.className = 'blogium-toast';
    toast.setAttribute('role', 'alert');
    toast.textContent = message;
    document.body.appendChild(toast);
    setTimeout(() => { toast.remove(); }, 4000);
}

function toggleDesktopDropdown(event) { event.stopPropagation(); document.getElementById('profileDropdown').classList.toggle('show'); }
function toggleSidebar() {
    closeAllModals(true);
    document.getElementById('mobileSidebar').classList.add('show');
    document.getElementById('sidebarOverlay').classList.add('show');
    document.body.style.overflow = 'hidden';
}
function closeSidebar() { document.getElementById('mobileSidebar').classList.remove('show'); document.getElementById('sidebarOverlay').classList.remove('show'); document.body.style.overflow = 'auto'; }
function closeDesktopDropdown() { const dropdown = document.getElementById('profileDropdown'); if (dropdown) dropdown.classList.remove('show'); }

function toggleMobileSearch() {
    const searchBar = document.getElementById('mobileSearchBar');
    const isOpening = !searchBar.classList.contains('show');
    closeAllModals(true);
    searchBar.classList.toggle('show');
    if (isOpening) { setTimeout(() => searchBar.querySelector('input').focus(), 300); }
}

function closeAllModals(keepSearchOpen = false) {
    closeSidebar();
    closeDesktopDropdown();
    if (!keepSearchOpen) {
        const searchBar = document.getElementById('mobileSearchBar');
        if (searchBar) searchBar.classList.remove('show');
    }
}

document.addEventListener('click', function(event) {
    const dropdown = document.getElementById('profileDropdown');
    const profileBtn = document.querySelector('.profile-btn');
    if (dropdown && profileBtn && !profileBtn.contains(event.target) && !dropdown.contains(event.target)) {
        dropdown.classList.remove('show');
    }
});

window.addEventListener('resize', function() {
    if (window.innerWidth > 768) { closeAllModals(); }
});

function toggleMobileAccordion(button) {
    const content = button.nextElementSibling;
    if (!content || !content.classList.contains('accordion-content')) return;
    const open = !content.classList.contains('open');
    content.classList.toggle('open', open);
    content.style.setProperty('display', open ? 'block' : 'none', 'important');
    content.style.setProperty('max-height', open ? 'none' : '0', 'important');
    button.classList.toggle('active', open);
    button.setAttribute('aria-expanded', String(open));
}

// Arama formlarını doğrudan temiz /arama/... adresine yönlendirerek 301 sıçramasını önle.
document.addEventListener('submit', function(e) {
    const form = e.target.closest('form[data-blogium-search]');
    if (!form) return;
    const input = form.querySelector('input[name="q"]');
    const query = input ? input.value.trim() : '';
    if (!query) { e.preventDefault(); return; }
    if (!query.includes('/')) {
        e.preventDefault();
        location.assign('/arama/' + encodeURIComponent(query));
    }
});

// Oturumu arka planda kapat: uzantısız ve uzantılı /logout bağlantılarını destekler.
document.addEventListener('click', async function(e) {
    const link = e.target.closest('a[href^="/logout"]');
    if (!link) return;
    e.preventDefault();
    if (link.dataset.loggingOut === '1') return;
    link.dataset.loggingOut = '1';
    link.style.pointerEvents = 'none';
    try {
        const response = await fetch('/logout', {
            method: 'GET',
            headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' },
            credentials: 'same-origin',
            cache: 'no-store'
        });
        if (!response.ok || !(await response.json()).success) throw new Error('Çıkış tamamlanamadı');

        const sidebar = document.getElementById('mobileSidebar');
        if (sidebar) {
            const userCard = sidebar.querySelector('.sidebar-user-card');
            if (userCard) {
                const authGrid = document.createElement('div');
                authGrid.className = 'sidebar-auth-grid';
                authGrid.innerHTML = '<a href="/signin" rel="nofollow" class="btn btn-login">Giriş Yap</a>' +
                                     '<a href="/signup" rel="nofollow" class="btn btn-signup">Kayıt Ol</a>';
                userCard.replaceWith(authGrid);
            }
            sidebar.querySelectorAll('a[href^="/account_settings"], a[href^="/liked_post"], a[href^="/saved_post"]').forEach(a => {
                const item = a.closest('.sidebar-nav-item');
                if (item) item.remove();
            });
            const logoutLink = sidebar.querySelector('a[href^="/logout"]');
            if (logoutLink) {
                const item = logoutLink.closest('.sidebar-nav-item');
                if (item) {
                    const separator = item.previousElementSibling;
                    if (separator && separator.classList.contains('sidebar-divider')) separator.remove();
                    item.remove();
                }
            }
        }
        const profile = document.querySelector('.user-section .profile-dropdown');
        if (profile) {
            const login = document.createElement('a');
            login.className = 'profile-btn profile-btn-login';
            login.rel = 'nofollow';
            login.href = (window.BlogiumAuth && typeof window.BlogiumAuth.loginUrl === 'function')
                ? window.BlogiumAuth.loginUrl() : '/signin';
            login.innerHTML = '<i class="fas fa-sign-in-alt" aria-hidden="true"></i><span>Giriş Yap</span>';
            profile.replaceWith(login);
        }
        document.querySelectorAll('.save-btn').forEach(btn => {
            btn.setAttribute('aria-pressed', 'false');
            const icon = btn.querySelector('i');
            if (icon) { icon.classList.remove('fas'); icon.classList.add('far'); }
        });
        if (/^\/(?:account_settings|saved_post|liked_post)(?:\.php)?\/?$/i.test(location.pathname)) {
            location.replace('/');
            return;
        }
        closeSidebar();
    } catch (err) {
        console.error('Oturum kapatma hatası:', err);
        showHeaderToast('Oturum kapatılamadı. Lütfen tekrar deneyin.');
        link.dataset.loggingOut = '0';
        link.style.pointerEvents = '';
    }
});
</script>
<?php /* NOT: </body></html> burada KAPATILMAZ; sayfa ve footer.php kapatır. */ ?>
