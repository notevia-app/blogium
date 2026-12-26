<?php
require_once __DIR__ . '/includes/pagination.php';
/**
 * Blogium — Kaydedilen Yazılar
 * Yalnızca tasarım yenilemesi; tablo veya API değişikliği gerektirmez.
 */
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
require_once __DIR__ . '/includes/web_csrf.php';
if (!isset($_SESSION['user_id'])) {
    header('Location: /signin.php?redirect=' . rawurlencode($_SERVER['REQUEST_URI'] ?? '/'));
    exit;
}
require_once __DIR__ . '/adminpanel/includes/db.php';
require_once __DIR__ . '/includes/performance.php';
if (!isset($pdo)) {
    error_log('Koleksiyon veritabanı bağlantısı kurulamadı.');
    http_response_code(503);
    exit('Sayfa şu anda kullanılamıyor.');
}
$limit = 10;
$page = isset($_GET['page']) && is_numeric($_GET['page']) ? (int)$_GET['page'] : 1;
$page = max(1, min(10000, $page));
$offset = ($page - 1) * $limit;
$collection_posts = [];
$total_items = 0;
$total_pages = 0;
try {
    $count_stmt = $pdo->prepare('SELECT COUNT(*) FROM saved_posts WHERE user_id = ?');
    $count_stmt->execute([(int)$_SESSION['user_id']]);
    $total_items = (int)$count_stmt->fetchColumn();
    $total_pages = (int)ceil($total_items / $limit);

    $stmt = $pdo->prepare(
        'SELECT p.id, p.title, p.slug, p.content, p.image_url, p.created_at, p.like_count, p.comment_count, p.save_count
         FROM posts p INNER JOIN saved_posts col ON p.id = col.post_id
         WHERE col.user_id = :user_id ORDER BY col.created_at DESC
         LIMIT :limit OFFSET :offset'
    );
    $stmt->bindValue(':user_id', (int)$_SESSION['user_id'], PDO::PARAM_INT);
    $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
    $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
    $stmt->execute();
    $collection_posts = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    error_log('Koleksiyon listesi yükleme hatası: ' . $e->getMessage());
}
$page_robots = 'noindex, nofollow';
$page_title = 'Kaydedilen Yazılar';
$extra_head = <<<'COLLECTION_STYLE'
<style>
/* Blogium koleksiyon sayfaları — yalnızca saved_post.php / liked_post.php */
.library-page {
  --library-accent: #262626;
  --library-accent-soft: #f1f1f1;
  --library-accent-text: #202020;
  --library-shadow: 0 12px 38px rgba(0,0,0,.045);
  background: var(--page-bg,#f8fafc);
  color: var(--text-main,#334155);
  min-height: 75vh;
  padding: 40px 20px 88px;
}
.library-page--liked {
  --library-accent: #e6485c;
  --library-accent-soft: #fff0f2;
  --library-accent-text: #b91c36;
}
html[data-theme="dark"] .library-page {
  --library-accent: #e7e7e7;
  --library-accent-soft: #292929;
  --library-accent-text: #f0f0f0;
  --library-shadow: 0 12px 35px rgba(0,0,0,.16);
}
html[data-theme="dark"] .library-page--liked {
  --library-accent: #fb7185;
  --library-accent-soft: #392126;
  --library-accent-text: #fda4af;
}
.library-page .library-shell { max-width: 1180px; margin: 0 auto; }
.library-page .library-breadcrumbs { display:flex; align-items:center; gap:8px; flex-wrap:wrap; font-size:12px; margin:0 0 23px; color:var(--text-muted,#64748b); }
.library-page .library-breadcrumbs a { color:inherit; text-decoration:none; }
.library-page .library-breadcrumbs a:hover { color:var(--text-heading,#1e293b); }
.library-page .library-breadcrumbs i { font-size:9px; opacity:.7; }
.library-page .library-breadcrumbs span[aria-current] { color:var(--text-heading,#1e293b); font-weight:650; }
.library-page .library-hero {
  background:var(--surface,#fff); border:1px solid var(--border,#e2e8f0);
  border-radius:24px; padding:30px 34px; position:relative; overflow:hidden;
  display:flex; align-items:center; gap:22px; box-shadow:var(--library-shadow);
}
.library-page .library-hero::after {
  content:""; position:absolute; width:235px; height:235px; border:1px solid var(--border,#e2e8f0);
  border-radius:50%; right:-78px; top:-125px; pointer-events:none; opacity:.75;
  box-shadow:0 0 0 32px var(--surface-soft,#f1f5f9);
}
.library-page .library-symbol {
  width:64px; height:64px; flex:0 0 64px; display:grid; place-items:center;
  border-radius:19px; font-size:25px; background:var(--library-accent-soft);
  color:var(--library-accent-text); position:relative; z-index:1;
}
.library-page .library-hero-copy { position:relative; z-index:1; min-width:0; flex:1; }
.library-page .library-eyebrow { font-size:11px; font-weight:800; letter-spacing:.15em; text-transform:uppercase; color:var(--text-muted,#64748b); margin:0 0 7px; }
.library-page .library-title { margin:0; color:var(--text-heading,#1e293b); font-size:clamp(27px,3vw,37px); line-height:1.16; letter-spacing:-.045em; font-weight:800; }
.library-page .library-subtitle { font-size:14px; color:var(--text-secondary,#64748b); line-height:1.7; margin:12px 0 0; max-width:650px; }
.library-page .library-total {
  position:relative; z-index:1; flex:0 0 auto; display:flex; flex-direction:column;
  align-items:center; justify-content:center; min-width:88px;
  border-left:1px solid var(--border,#e2e8f0); padding:4px 0 4px 24px;
}
.library-page .library-total strong { color:var(--text-heading,#1e293b); font-size:30px; line-height:1; font-weight:800; font-variant-numeric:tabular-nums; }
.library-page .library-total span { font-size:11px; color:var(--text-muted,#64748b); margin-top:8px; white-space:nowrap; }
.library-page .library-tabs {
  display:flex; gap:7px; align-items:center; width:max-content; max-width:100%;
  background:var(--surface,#fff); border:1px solid var(--border,#e2e8f0);
  border-radius:15px; padding:5px; margin:26px 0 34px;
}
.library-page .library-tab {
  display:inline-flex; justify-content:center; align-items:center; gap:9px; padding:11px 18px;
  border-radius:11px; color:var(--text-muted,#64748b); text-decoration:none; font-size:13px;
  font-weight:700; transition:background-color .2s,color .2s; white-space:nowrap;
}
.library-page .library-tab:hover { background:var(--surface-soft,#f1f5f9); color:var(--text-heading,#1e293b); }
.library-page .library-tab[aria-current="page"] {
  background:var(--surface-soft,#f1f5f9); color:var(--text-heading,#1e293b);
  box-shadow:inset 0 0 0 1px var(--border,#e2e8f0);
}
.library-page .library-tab[aria-current="page"] i { color:var(--library-accent); }
.library-page .library-section-head { display:flex; justify-content:space-between; align-items:end; gap:12px; margin:0 0 20px; }
.library-page .library-section-head h2 { margin:0; font-size:21px; letter-spacing:-.03em; font-weight:800; color:var(--text-heading,#1e293b); }
.library-page .library-section-head p { margin:5px 0 0; font-size:13px; color:var(--text-muted,#64748b); }
.library-page .library-section-count { font-size:12px; font-weight:700; color:var(--text-muted,#64748b); white-space:nowrap; }
.library-page .library-grid { display:grid; grid-template-columns:repeat(3,minmax(0,1fr)); gap:21px; }
.library-page .library-card {
  min-width:0; border:1px solid var(--border,#e2e8f0); background:var(--surface,#fff);
  border-radius:19px; overflow:hidden; display:flex; flex-direction:column;
  box-shadow:0 5px 16px rgba(0,0,0,.025);
  transition:transform .22s ease,box-shadow .22s ease,border-color .22s ease;
}
.library-page .library-card:hover { transform:translateY(-4px); box-shadow:var(--library-shadow); border-color:var(--border-strong,#cbd5e1); }
.library-page .library-card-media { display:block; position:relative; aspect-ratio:16/10; width:100%; overflow:hidden; background:var(--surface-soft,#f1f5f9); }
.library-page .library-card-media img { width:100%; height:100%; object-fit:cover; display:block; transition:transform .45s ease; }
.library-page .library-card:hover .library-card-media img { transform:scale(1.035); }
.library-page .library-action,
.library-page .library-corner-icon {
  position:absolute; z-index:2; right:13px; top:13px; width:38px; height:38px;
  display:flex; align-items:center; justify-content:center; border-radius:12px;
  background:var(--surface,#fff); color:var(--text-heading,#1e293b);
  box-shadow:0 2px 12px rgba(0,0,0,.15); border:1px solid var(--border,#e2e8f0);
  font-size:15px;
}
.library-page .library-action { cursor:pointer; transition:background-color .2s,color .2s,transform .2s; }
.library-page .library-action:hover { background:var(--surface-raised,#e2e8f0); transform:translateY(-1px); }
.library-page .library-action:disabled { cursor:wait; opacity:.65; }
.library-page .library-action[aria-pressed="false"] { color:var(--text-muted,#64748b); }
.library-page .library-corner-icon { color:var(--library-accent); pointer-events:none; }
.library-page .library-card-body { padding:18px 19px 19px; display:flex; flex-direction:column; flex:1; }
.library-page .library-card-kicker { font-size:11px; letter-spacing:.045em; font-weight:750; color:var(--text-muted,#64748b); text-transform:uppercase; display:flex; align-items:center; gap:6px; margin-bottom:8px; }
.library-page .library-card-kicker i { color:var(--library-accent); }
.library-page .library-card-title { font-size:17px; font-weight:750; line-height:1.42; margin:0 0 9px; letter-spacing:-.018em; min-height:2.84em; }
.library-page .library-card-title a { color:var(--text-heading,#1e293b); text-decoration:none; display:-webkit-box; -webkit-line-clamp:2; -webkit-box-orient:vertical; overflow:hidden; }
.library-page .library-card-title a:hover { color:var(--library-accent-text); }
.library-page .library-card-excerpt { font-size:13px; color:var(--text-secondary,#64748b); line-height:1.65; margin:0 0 20px; display:-webkit-box; -webkit-line-clamp:3; -webkit-box-orient:vertical; overflow:hidden; min-height:4.95em; overflow-wrap:anywhere; }
.library-page .library-card-footer { border-top:1px solid var(--border-soft,#f1f5f9); padding-top:15px; margin-top:auto; display:flex; justify-content:space-between; align-items:center; gap:9px; }
.library-page .library-card-date, .library-page .library-card-stats { font-size:11px; font-weight:600; color:var(--text-muted,#64748b); }
.library-page .library-card-date { display:flex; align-items:center; gap:6px; white-space:nowrap; }
.library-page .library-card-stats { display:flex; align-items:center; gap:12px; }
.library-page .library-card-stats span { display:inline-flex; align-items:center; gap:5px; }
.library-page .library-empty { grid-column:1/-1; background:var(--surface,#fff); border:1px dashed var(--border-strong,#cbd5e1); border-radius:22px; text-align:center; padding:65px 24px; }
.library-page .library-empty-icon { width:76px; height:76px; border-radius:24px; display:grid; place-items:center; margin:0 auto 22px; font-size:29px; background:var(--library-accent-soft); color:var(--library-accent-text); }
.library-page .library-empty h3 { font-size:22px; letter-spacing:-.035em; color:var(--text-heading,#1e293b); margin:0 0 9px; }
.library-page .library-empty p { color:var(--text-secondary,#64748b); font-size:14px; line-height:1.7; margin:0 auto 25px; max-width:380px; }
.library-page .library-cta {
  display:inline-flex; align-items:center; justify-content:center; gap:9px;
  background:var(--text-heading,#1e293b); color:var(--surface,#fff); text-decoration:none;
  padding:12px 22px; border-radius:12px; font-size:13px; font-weight:750; border:1px solid var(--border);
  transition:opacity .2s,transform .2s;
}
.library-page .library-cta:hover { opacity:.86; transform:translateY(-2px); }
.library-page .library-pagination { display:flex; justify-content:center; flex-wrap:wrap; gap:7px; margin-top:35px; }
.library-page .library-page-link {
  min-width:41px; height:41px; display:inline-flex; align-items:center; justify-content:center;
  padding:0 12px; background:var(--surface,#fff); color:var(--text-main,#334155);
  text-decoration:none; border:1px solid var(--border,#e2e8f0); border-radius:11px; font-size:13px; font-weight:750;
}
.library-page .library-page-link:hover { border-color:var(--border-strong,#cbd5e1); background:var(--surface-soft,#f1f5f9); }
.library-page .library-page-link[aria-current="page"] { background:var(--text-heading,#1e293b); color:var(--surface,#fff); border-color:var(--text-heading,#1e293b); }
.library-page :is(a,button):focus-visible { outline:3px solid var(--text-heading,#1e293b); outline-offset:3px; }
@media(max-width:1000px) { .library-page .library-grid { grid-template-columns:repeat(2,minmax(0,1fr)); } }
@media(max-width:660px) {
  .library-page { padding:24px 15px 65px; }
  .library-page .library-breadcrumbs { margin-bottom:16px; }
  .library-page .library-hero { border-radius:19px; padding:21px; align-items:flex-start; gap:14px; }
  .library-page .library-symbol { width:46px; height:46px; flex-basis:46px; border-radius:13px; font-size:20px; }
  .library-page .library-title { font-size:26px; }
  .library-page .library-subtitle { font-size:13px; margin-top:8px; }
  .library-page .library-total { border:0; padding:0; align-items:end; min-width:38px; }
  .library-page .library-total strong { font-size:22px; }
  .library-page .library-total span { font-size:10px; }
  .library-page .library-tabs { width:100%; margin:20px 0 27px; }
  .library-page .library-tab { flex:1; padding:11px 8px; }
  .library-page .library-grid { grid-template-columns:minmax(0,1fr); gap:17px; }
  .library-page .library-section-head h2 { font-size:19px; }
  .library-page .library-card-body { padding:17px; }
  .library-page .library-empty { padding:55px 20px; }
}
@media(prefers-reduced-motion:reduce) {
  .library-page *, .library-page *::before, .library-page *::after { transition-duration:.01ms !important; animation-duration:.01ms !important; }
}
</style>
COLLECTION_STYLE;
$extra_head .= blogium_pagination_assets();
include __DIR__ . '/includes/header.php';

function collection_date(?string $dateString): string {
    if (!$dateString) return 'Tarih yok';
    try {
        $date = new DateTime($dateString);
        $months = [1=>'Ocak',2=>'Şubat',3=>'Mart',4=>'Nisan',5=>'Mayıs',6=>'Haziran',7=>'Temmuz',8=>'Ağustos',9=>'Eylül',10=>'Ekim',11=>'Kasım',12=>'Aralık'];
        return $date->format('d') . ' ' . $months[(int)$date->format('n')] . ' ' . $date->format('Y');
    } catch (Exception $e) {
        return 'Tarih yok';
    }
}
function collection_short_number($value): string {
    $n = (int)$value;
    if ($n >= 1000000) return number_format($n / 1000000, 1, ',', '.') . ' Mn';
    if ($n >= 1000) return number_format($n / 1000, 1, ',', '.') . ' B';
    return (string)$n;
}
function collection_excerpt(?string $content, int $length = 160): string {
    $plain = trim(preg_replace('/\s+/u', ' ', strip_tags((string)$content)) ?? '');
    if (mb_strlen($plain, 'UTF-8') <= $length) return $plain;
    return rtrim(mb_substr($plain, 0, $length, 'UTF-8')) . '…';
}
?>

<main class="library-page library-page--saved">
  <div class="library-shell">
    <nav class="library-breadcrumbs" aria-label="Sayfa yolu">
      <a href="/">Anasayfa</a><i class="fas fa-chevron-right" aria-hidden="true"></i>
      <span>Koleksiyonum</span><i class="fas fa-chevron-right" aria-hidden="true"></i>
      <span aria-current="page">Kaydedilen Yazılar</span>
    </nav>

    <section class="library-hero" aria-labelledby="library-title">
      <div class="library-symbol"><i class="fas fa-bookmark" aria-hidden="true"></i></div>
      <div class="library-hero-copy">
        <p class="library-eyebrow">Kişisel koleksiyonun</p>
        <h1 class="library-title" id="library-title">Kaydedilen Yazılar</h1>
        <p class="library-subtitle">Sonra okumak için ayırdığın tüm içerikler, kendi dijital kitaplığında bir arada.</p>
      </div>
      <div class="library-total" aria-label="Toplam <?= $total_items ?> yazı">
        <strong id="collection-total"><?= $total_items ?></strong>
        <span>toplam yazı</span>
      </div>
    </section>

    <nav class="library-tabs" aria-label="Koleksiyon sekmeleri">
      <a class="library-tab" href="/saved_post.php" aria-current="page">
        <i class="fas fa-bookmark" aria-hidden="true"></i> Kaydedilenler
      </a>
      <a class="library-tab" href="/liked_post.php" >
        <i class="fas fa-heart" aria-hidden="true"></i> Beğenilenler
      </a>
    </nav>

    <section aria-labelledby="library-section-title">
      <div class="library-section-head">
        <div>
          <h2 id="library-section-title">Okuma listen</h2>
          <p>İlginizi çeken içeriklere istediğiniz zaman geri dönün.</p>
        </div>
        <span class="library-section-count"><?= $total_items ?> içerik</span>
      </div>
      <div class="library-grid">
        <?php if (!$collection_posts): ?>
          <div class="library-empty">
            <div class="library-empty-icon"><i class="fas fa-bookmark" aria-hidden="true"></i></div>
            <h3>Kitaplığın henüz boş</h3>
            <p>İlgini çeken bir yazıdaki kaydet simgesine dokun; burada senin için saklayalım.</p>
            <a href="/" class="library-cta">Yazıları keşfet <i class="fas fa-arrow-right" aria-hidden="true"></i></a>
          </div>
        <?php else: ?>
          <?php foreach ($collection_posts as $index => $post):
            $postLink = '/yazi/' . rawurlencode($post['slug']);
            $imgUrl = blogium_image_url($post['image_url'] ?? null, 720);
            $srcset = blogium_image_srcset($post['image_url'] ?? null);
          ?>
          <article class="library-card">
            <div class="library-card-media">
              <a href="<?= htmlspecialchars($postLink, ENT_QUOTES, 'UTF-8') ?>" aria-label="<?= htmlspecialchars($post['title'], ENT_QUOTES, 'UTF-8') ?>">
                <img src="<?= htmlspecialchars($imgUrl, ENT_QUOTES, 'UTF-8') ?>"
                     <?php if ($srcset): ?>srcset="<?= htmlspecialchars($srcset, ENT_QUOTES, 'UTF-8') ?>" sizes="(max-width: 660px) 90vw, (max-width: 1000px) 45vw, 360px"<?php endif; ?>
                     alt="<?= htmlspecialchars($post['title'] ?? '', ENT_QUOTES, 'UTF-8') ?>"
                     width="720" height="450" decoding="async" loading="<?= $index === 0 ? 'eager' : 'lazy' ?>">
              </a>
              <button type="button" class="library-action" aria-label="Kaydedilenlerden kaldır" aria-pressed="true" title="Kaydedilenlerden kaldır" onclick="toggleSave(this, <?= (int)$post['id'] ?>)"><i class="fas fa-bookmark" aria-hidden="true"></i></button>
            </div>
            <div class="library-card-body">
              <div class="library-card-kicker"><i class="fas fa-bookmark" aria-hidden="true"></i> Okuma listende</div>
              <h3 class="library-card-title">
                <a href="<?= htmlspecialchars($postLink, ENT_QUOTES, 'UTF-8') ?>"><?= htmlspecialchars($post['title'] ?? 'Başlıksız', ENT_QUOTES, 'UTF-8') ?></a>
              </h3>
              <p class="library-card-excerpt"><?= htmlspecialchars(collection_excerpt($post['content'] ?? ''), ENT_QUOTES, 'UTF-8') ?></p>
              <div class="library-card-footer">
                <span class="library-card-date"><i class="far fa-calendar-alt" aria-hidden="true"></i><?= collection_date($post['created_at'] ?? null) ?></span>
                <span class="library-card-stats">
                  <span title="Beğeni"><i class="far fa-heart" aria-hidden="true"></i><?= collection_short_number($post['like_count'] ?? 0) ?></span>
                  <span title="Yorum"><i class="far fa-comment" aria-hidden="true"></i><?= collection_short_number($post['comment_count'] ?? 0) ?></span>
                </span>
              </div>
            </div>
          </article>
          <?php endforeach; ?>
        <?php endif; ?>
      </div>

      <?= blogium_pagination_html((int)$page, (int)$total_pages) ?>
    </section>
  </div>
</main>
<script>
function toggleSave(button, postId) {
    if (button.disabled) return;
    button.disabled = true;
    const icon = button.querySelector('i');
    fetch('/api_save_post.php', {
        method: 'POST',
        credentials: 'same-origin',
        headers: {'Content-Type': 'application/x-www-form-urlencoded'},
        body: 'post_id=' + encodeURIComponent(postId) + '&csrf_token=' + encodeURIComponent(<?= json_encode(blogium_csrf_token()) ?>)
    })
    .then(response => { if (!response.ok) throw new Error('HTTP ' + response.status); return response.json(); })
    .then(data => {
        if (data.status === 'not_logged_in') {
            location.href = '/signin.php';
            return;
        }
        if (data.status !== 'success') throw new Error('Kaydetme isteği başarısız');
        const isSaved = data.action === 'saved';
        button.setAttribute('aria-pressed', String(isSaved));
        button.setAttribute('aria-label', isSaved ? 'Kaydedilenlerden kaldır' : 'Tekrar kaydet');
        button.title = isSaved ? 'Kaydedilenlerden kaldır' : 'Tekrar kaydet';
        if (icon) icon.className = isSaved ? 'fas fa-bookmark' : 'far fa-bookmark';
    })
    .catch(error => {
        console.error('Kaydetme hatası:', error);
        alert('İşlem tamamlanamadı, lütfen tekrar deneyin.');
    })
    .finally(() => { button.disabled = false; });
}
</script>
<?php include __DIR__ . '/includes/footer.php'; ?>
