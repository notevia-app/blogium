<?php
if (session_status() === PHP_SESSION_NONE) { session_start(); }
if (empty($_SESSION['admin_logged_in'])) { header('Location: index.php'); exit; }
$current = basename($_SERVER['SCRIPT_NAME'] ?? 'dashboard.php');
$name = (string)($_SESSION['admin_username'] ?? 'Yönetici');
$initial = function_exists('mb_substr') ? mb_strtoupper(mb_substr($name, 0, 1, 'UTF-8'), 'UTF-8') : strtoupper(substr($name, 0, 1));
$names = [
'dashboard.php'=>'Genel Bakış','performance.php'=>'Performans','posts.php'=>'Yazılar','add_post.php'=>'Yeni Yazı', 'edit_post.php'=>'Yazı Düzenle',
'categories.php'=>'Kategoriler','comments.php'=>'Yorumlar','topic_pool.php'=>'AI Konu Havuzu',
'manage_images.php'=>'Medya Galerisi','pages.php'=>'Sabit Sayfalar','manage_menu.php'=>'Menü Düzeni','settings.php'=>'Ayarlar',
'add_page.php'=>'Yeni Sayfa', 'edit_page.php'=>'Sayfa Düzenle', 'add_category.php'=>'Yeni Kategori', 'edit_category.php'=>'Kategori Düzenle'];
$label = $names[$current] ?? 'Yönetim Paneli';
$activePage = $current;
if ($current === 'edit_post.php') $activePage = 'posts.php';
if (in_array($current, ['add_page.php','edit_page.php'], true)) $activePage = 'pages.php';
if (in_array($current, ['add_category.php','edit_category.php'], true)) $activePage = 'categories.php';
?>
<div id="studioShade" class="studio-shade" data-sidebar-close></div>
<aside id="studioSidebar" class="studio-sidebar" aria-label="Yönetim menüsü">
  <a class="studio-brand" href="dashboard.php"><span class="studio-brand-icon"><i class="fa-solid fa-bolt"></i></span><span>blogium<span class="studio-brand-dot">.</span><small>STUDIO / KONTROL MERKEZİ</small></span></a>
  <div class="studio-workspace"><span class="workspace-icon"><i class="fa-solid fa-layer-group"></i></span><span><strong>Blogium Web</strong><small>İçerik yönetimi</small></span><i class="fa-solid fa-chevron-down workspace-chevron"></i></div>
  <nav class="studio-nav">
    <div class="nav-eyebrow">GENEL</div>
    <a class="nav-item <?= $activePage === 'dashboard.php' ? 'is-active' : '' ?>" href="dashboard.php"><i class="fa-solid fa-chart-pie"></i><span>Genel Bakış</span></a>
    <a class="nav-item <?= $activePage === 'performance.php' ? 'is-active' : '' ?>" href="performance.php"><i class="fa-solid fa-chart-line"></i><span>Performans</span></a>
    <div class="nav-eyebrow">İÇERİK STÜDYOSU</div>
    <a class="nav-item <?= $activePage === 'posts.php' ? 'is-active' : '' ?>" href="posts.php"><i class="fa-regular fa-newspaper"></i><span>Yazılar</span></a>
    <a class="nav-item <?= $activePage === 'add_post.php' ? 'is-active' : '' ?>" href="add_post.php"><i class="fa-solid fa-pen-nib"></i><span>Yeni Yazı</span><span class="nav-plus">+</span></a>
    <a class="nav-item <?= $activePage === 'topic_pool.php' ? 'is-active' : '' ?>" href="topic_pool.php"><i class="fa-solid fa-wand-magic-sparkles"></i><span>AI Konu Havuzu</span><span class="nav-tag">AI</span></a>
    <a class="nav-item <?= $activePage === 'categories.php' ? 'is-active' : '' ?>" href="categories.php"><i class="fa-solid fa-layer-group"></i><span>Kategoriler</span></a>
    <a class="nav-item <?= $activePage === 'comments.php' ? 'is-active' : '' ?>" href="comments.php"><i class="fa-regular fa-comments"></i><span>Yorumlar</span></a>
    <a class="nav-item <?= $activePage === 'manage_images.php' ? 'is-active' : '' ?>" href="manage_images.php"><i class="fa-regular fa-images"></i><span>Medya Galerisi</span></a>
    <div class="nav-eyebrow">YAYIN YÖNETİMİ</div>
    <a class="nav-item <?= $activePage === 'pages.php' ? 'is-active' : '' ?>" href="pages.php"><i class="fa-regular fa-file-lines"></i><span>Sabit Sayfalar</span></a>
    <a class="nav-item <?= $activePage === 'manage_menu.php' ? 'is-active' : '' ?>" href="manage_menu.php"><i class="fa-solid fa-bars-staggered"></i><span>Menü Düzeni</span></a>
    <a class="nav-item <?= $activePage === 'settings.php' ? 'is-active' : '' ?>" href="settings.php"><i class="fa-solid fa-sliders"></i><span>Ayarlar</span></a>
  </nav>
  <div class="studio-sidebar-footer">
    <a class="studio-go-site" href="/" target="_blank" rel="noopener noreferrer"><i class="fa-solid fa-arrow-up-right-from-square"></i> Siteyi görüntüle <i class="fa-solid fa-arrow-right"></i></a>
    <div class="studio-profile"><div class="studio-avatar"><?= htmlspecialchars($initial, ENT_QUOTES, 'UTF-8') ?></div><span class="studio-profile-name"><strong><?= htmlspecialchars($name, ENT_QUOTES, 'UTF-8') ?></strong><small>Yönetici</small></span><form method="post" action="logout.php" style="margin:0"><input type="hidden" name="csrf_token" value="<?= htmlspecialchars(admin_csrf_token(), ENT_QUOTES, 'UTF-8') ?>"><button type="submit" title="Çıkış yap" aria-label="Çıkış yap" class="logout-link" style="border:0;background:none;cursor:pointer"><i class="fa-solid fa-right-from-bracket"></i></button></form></div>
  </div>
</aside>
<header class="studio-topbar">
   <div class="studio-top-left"><button type="button" class="studio-menu-toggle" data-sidebar-toggle aria-label="Menüyü aç"><i class="fa-solid fa-bars"></i></button><span class="studio-location">BLOGIUM STUDIO</span><i class="fa-solid fa-chevron-right studio-chevron"></i><strong><?= htmlspecialchars($label, ENT_QUOTES, 'UTF-8') ?></strong></div>
   <div class="studio-top-right"><span class="studio-date"><i class="fa-regular fa-calendar"></i> <?= date('d.m.Y') ?></span><a href="add_post.php" class="studio-top-create"><i class="fa-solid fa-plus"></i><span>Yeni yazı</span></a><span class="studio-top-avatar"><?= htmlspecialchars($initial, ENT_QUOTES, 'UTF-8') ?></span></div>
</header>
<script id="blogium-studio-ui">
(function(){'use strict';
const body=document.body, sidebar=document.getElementById('studioSidebar'), shade=document.getElementById('studioShade');
const open=()=>{sidebar?.classList.add('open');shade?.classList.add('visible');body.classList.add('studio-mobile-open')}, close=()=>{sidebar?.classList.remove('open');shade?.classList.remove('visible');body.classList.remove('studio-mobile-open')};
document.querySelectorAll('[data-sidebar-toggle]').forEach(b=>b.addEventListener('click',()=>sidebar?.classList.contains('open')?close():open()));
document.querySelectorAll('[data-sidebar-close]').forEach(b=>b.addEventListener('click',close));
document.addEventListener('keydown',e=>{if(e.key==='Escape')close()});
window.addEventListener('resize',()=>{if(window.innerWidth>1024)close()});
})();

</script>
