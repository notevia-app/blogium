<?php
/**
 * Blogium - Dinamik Sayfa Şablonu
 * Tüm statik sayfalar (Gizlilik, Sözleşme vb.) bu tasarımı kullanır.
 */

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . '/adminpanel/includes/db.php';

// URL'den gelen slug'ı al (örn: gizlilik-politikasi)
$page_slug = defined('BLOGIUM_PAGE_SLUG') ? BLOGIUM_PAGE_SLUG : ($_GET['slug'] ?? '');
if (!is_string($page_slug) || !preg_match('/^[a-z0-9-]{1,180}$/i', $page_slug)) {
    require __DIR__ . '/errors/400.php'; exit;
}

// Güvenlik: Slug boşsa anasayfaya at
if (empty($page_slug)) {
    header("Location: /");
    exit;
}

$page = null;

try {
    $stmt = $pdo->prepare("SELECT * FROM pages WHERE slug = ? LIMIT 1");
    $stmt->execute([$page_slug]);
    $page = $stmt->fetch(PDO::FETCH_ASSOC);

    if ($page) {
        $page_title = trim((string)($page['meta_title'] ?? '')) ?: $page['title'];
        // Eğer panelden meta girilmediyse içeriğin ilk 150 karakterini al
        $page_description = trim((string)($page['meta_description'] ?? '')) ?: mb_substr(trim(preg_replace('/\s+/u', ' ', strip_tags($page['content']))), 0, 160, 'UTF-8');
        $page_keywords = $page['meta_keywords'] ?? 'blogium, ' . str_replace('-', ' ', $page_slug);
        $page_url = "https://www.blogium.net/" . rawurlencode($page['slug']);
        // Kapak resmi yoksa varsayılan logo
        $page_image = !empty($page['cover_image']) ? $page['cover_image'] : 'https://www.blogium.net/logo.png';
    } else {
        // Sayfa bulunamadıysa 404
        require __DIR__ . '/errors/404.php'; exit;
    }

} catch (PDOException $e) {
    error_log('Sayfa sorgusu başarısız: ' . $e->getMessage());
    require __DIR__ . '/errors/500.php'; exit;
}

require_once __DIR__ . '/includes/content_safety.php';
include __DIR__ . '/includes/header.php';
?>

<style>
.blogium-page{padding:34px 18px 80px;max-width:1140px;margin:0 auto;color:var(--text-main)}
.blogium-page-path{font-size:12px;color:var(--text-muted);display:flex;align-items:center;gap:10px;margin:0 0 24px}
.blogium-page-path a{color:inherit;text-decoration:none}.blogium-page-path a:hover{color:var(--link-indigo)}
.blogium-page-hero{background:linear-gradient(125deg,#1c2b49,#263b61 85%);color:#f8fafc;padding:50px clamp(22px,5vw,58px);border-radius:25px;position:relative;overflow:hidden}
.blogium-page-hero:after{content:'';position:absolute;width:330px;height:330px;border:1px solid rgba(255,255,255,.12);border-radius:50%;right:-115px;top:-170px;pointer-events:none}
.blogium-page-label{display:inline-flex;align-items:center;gap:8px;padding:7px 12px;background:rgba(255,255,255,.085);border:1px solid rgba(255,255,255,.14);border-radius:99px;font-size:11px;font-weight:700;letter-spacing:.08em;text-transform:uppercase}
.blogium-page-hero h1{color:#fff;font-size:clamp(32px,5vw,49px);letter-spacing:-.04em;line-height:1.16;font-weight:800;max-width:730px;margin:20px 0 12px}
.blogium-page-hero p{color:#d8e4f6;max-width:700px;font-size:15px;line-height:1.8;margin:0}
.blogium-page-layout{display:block;margin-top:23px}
.blogium-page-article{background:var(--surface);border:1px solid var(--border);border-radius:19px;box-shadow:0 12px 34px rgba(15,23,42,.035)}
.blogium-page-article{padding:clamp(24px,4vw,48px);line-height:1.87;font-size:15px;overflow-wrap:anywhere}
.blogium-page-article h2,.blogium-page-article h3,.blogium-page-article h4{color:var(--text-heading);line-height:1.35;letter-spacing:-.02em;margin:29px 0 11px}
.blogium-page-article h2{font-size:24px}.blogium-page-article h3{font-size:20px}.blogium-page-article h4{font-size:18px}
.blogium-page-article p{margin:0 0 17px}.blogium-page-article p:empty{display:none}
.blogium-page-article ul,.blogium-page-article ol{padding-left:24px;margin:0 0 18px}.blogium-page-article li{padding-left:4px;margin-bottom:8px}
.blogium-page-article strong{color:var(--text-heading)}.blogium-page-article a{color:var(--link-indigo);text-underline-offset:3px}
.blogium-page-article img{max-width:100%;height:auto;border-radius:11px}.blogium-page-article blockquote{border-left:3px solid #818cf8;padding:12px 20px;margin:20px 0;background:var(--surface-soft);border-radius:5px}
.blogium-about-highlights{margin-top:22px;display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:15px}
.blogium-about-item{background:var(--surface);border:1px solid var(--border);border-radius:17px;padding:22px}
.blogium-about-item i{display:inline-grid;place-items:center;width:38px;height:38px;border-radius:10px;background:var(--surface-soft);color:var(--link-indigo);margin-bottom:14px}
.blogium-about-item h2{color:var(--text-heading);font-size:16px;margin:0 0 8px}.blogium-about-item p{color:var(--text-secondary);font-size:13px;line-height:1.8;margin:0}
@media(max-width:890px){.blogium-about-highlights{grid-template-columns:1fr 1fr}}
@media(max-width:600px){.blogium-page{padding:20px 12px 50px}.blogium-page-hero{padding:30px 22px;border-radius:18px}.blogium-page-hero p{font-size:13px}.blogium-page-article{padding:23px 20px}.blogium-page-article h2{font-size:21px}.blogium-about-highlights{grid-template-columns:1fr;gap:12px}}
/* Sabit sayfalardaki tum HTML tablolarina ortak, responsive gorunum */
.blogium-page-article .blogium-table-scroll{width:100%;max-width:100%;overflow-x:auto;overscroll-behavior-x:contain;-webkit-overflow-scrolling:touch;margin:20px 0 26px;border:1px solid var(--border);border-radius:14px;background:var(--surface);scrollbar-width:thin}
.blogium-page-article table{width:100%;border-spacing:0;border-collapse:separate;table-layout:auto;margin:0;font-size:14px;line-height:1.65;text-align:left}
.blogium-page-article table th,.blogium-page-article table td{padding:15px 17px;vertical-align:top;overflow-wrap:break-word;word-break:normal;hyphens:none;border-bottom:1px solid var(--border)}
.blogium-page-article table th{font-weight:750;color:var(--text-heading);background:var(--surface-soft);white-space:normal;line-height:1.45}
.blogium-page-article table td{color:var(--text-main)}
.blogium-page-article table tbody tr:last-child td{border-bottom:0}
.blogium-page-article table tbody tr:nth-child(even) td{background:var(--surface-soft)}
.blogium-page-article table th+th,.blogium-page-article table td+td{border-left:1px solid var(--border)}
.blogium-page-article table code{font-size:.9em;white-space:normal;overflow-wrap:anywhere;background:var(--surface-soft);border:1px solid var(--border);border-radius:5px;padding:2px 5px}
@media(min-width:769px){.blogium-page-article table{min-width:620px}}
@media(max-width:768px){.blogium-page-article table{min-width:700px;font-size:13px}.blogium-page-article table th,.blogium-page-article table td{padding:12px 13px}.blogium-page-article .blogium-table-scroll{margin:16px 0 22px}}
@media(prefers-reduced-motion:reduce){.blogium-page *{transition:none!important}}
</style>
<main class="blogium-page" id="main-content">
  <nav class="blogium-page-path" aria-label="Konum"><a href="/">Ana sayfa</a><i class="fas fa-chevron-right" style="font-size:9px" aria-hidden="true"></i><span aria-current="page"><?= htmlspecialchars($page['title'],ENT_QUOTES,'UTF-8') ?></span></nav>
  <header class="blogium-page-hero">
    <div class="blogium-page-label"><i class="far fa-compass" aria-hidden="true"></i> Blogium</div>
    <h1><?= htmlspecialchars($page['title'],ENT_QUOTES,'UTF-8') ?></h1>
    <p><?php if ($page_slug === 'hakkimizda'): ?>Merakla başlayan her keşif yeni soruların kapısını aralar. Blogium'u ve yayın yaklaşımımızı tanıyın.<?php elseif ($page_slug === 'kullanici-sozlesmesi'): ?>Blogium web sitesini ve hesabınızı kullanırken geçerli olan temel kurallar ve sorumluluklar.<?php else: ?><?= htmlspecialchars($page_description ?: 'Blogium bilgi ve içerik platformu.', ENT_QUOTES, 'UTF-8') ?><?php endif; ?></p>
  </header>
  <div class="blogium-page-layout">
    <article class="blogium-page-article">
      <?= blogium_safe_rich_html($page['content']) ?>
    </article>
  </div>
  <?php if ($page_slug === 'hakkimizda'): ?>
  <section class="blogium-about-highlights" aria-label="Blogium yayın yaklaşımı">
    <div class="blogium-about-item"><i class="fas fa-lightbulb" aria-hidden="true"></i><h2>Merak odaklı</h2><p>Bilim, teknoloji, uzay, sanat ve gündelik hayata dair ilgi çekici konular.</p></div>
    <div class="blogium-about-item"><i class="far fa-bookmark" aria-hidden="true"></i><h2>Okuma deneyimi</h2><p>İlginizi çeken yazıları keşfedin, beğenin ve hesabınızda kaydedin.</p></div>
    <div class="blogium-about-item"><i class="far fa-comments" aria-hidden="true"></i><h2>Paylaşım</h2><p>Yorumlarınız ve önerilerinizle Blogium'un gelişimine katkıda bulunun.</p></div>
  </section>
  <?php endif; ?>
</main>
<script>
/* Veritabanindan gelen tablolari mobilde yatay kaydirilabilir kapsayiciya al. */
document.querySelectorAll('.blogium-page-article table').forEach(function (table) {
  if (table.parentElement && table.parentElement.classList.contains('blogium-table-scroll')) return;
  var container = document.createElement('div');
  container.className = 'blogium-table-scroll';
  container.setAttribute('role', 'region');
  container.setAttribute('aria-label', 'Tablo: yatay kaydirarak tum sutunlari gorebilirsiniz');
  container.setAttribute('tabindex', '0');
  table.parentNode.insertBefore(container, table);
  container.appendChild(table);
});
</script>
<?php include __DIR__ . '/includes/footer.php'; ?>
