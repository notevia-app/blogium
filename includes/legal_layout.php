<?php
/** Shared, database-independent legal page layout. Content below is authored HTML, not visitor input. */
function blogium_render_legal_page(string $title, string $summary, string $body): void {
    $page_title = $title;
    $page_description = $summary;
    $page_url = 'https://www.blogium.net' . parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);
    include __DIR__ . '/header.php';
    ?>
    <style>
      .legal-wrap{max-width:960px;padding:50px 20px 70px;margin:0 auto;color:var(--text-main)}
      .legal-hero{background:linear-gradient(125deg,#18233f,#233c67);padding:40px;border-radius:24px;color:#fff;margin-bottom:24px}
      .legal-hero .legal-eyebrow{font-size:12px;font-weight:750;letter-spacing:.1em;text-transform:uppercase;opacity:.75}
      .legal-hero h1{font-size:clamp(28px,4vw,42px);font-weight:800;margin:12px 0 8px;color:#fff;line-height:1.2}
      .legal-hero p{font-size:15px;line-height:1.75;color:#e2e8f0;max-width:710px}
      .legal-content{background:var(--surface);border:1px solid var(--border);border-radius:22px;padding:40px 46px;line-height:1.85;font-size:15px;overflow-wrap:anywhere}
      .legal-content h2{font-size:22px;color:var(--text-heading);margin:30px 0 10px;padding-top:14px;border-top:1px solid var(--border)}
      .legal-content h2:first-child{border-top:0;margin-top:0;padding-top:0}
      .legal-content h3{font-size:17px;color:var(--text-heading);margin:19px 0 8px}
      .legal-content p{margin:10px 0 15px}
      .legal-content ul,.legal-content ol{margin:8px 0 18px 23px}.legal-content li{margin-bottom:7px}
      .legal-content a{color:var(--link-indigo);text-decoration:underline;text-underline-offset:3px}
      .legal-content table{border-collapse:collapse;width:100%;font-size:13px;margin:15px 0;display:block;overflow-x:auto}
      .legal-content th,.legal-content td{border:1px solid var(--border);padding:9px 12px;text-align:left;vertical-align:top}
      .legal-content th{background:var(--surface-soft)}
      .legal-note{background:var(--surface-soft);border-left:3px solid #2563eb;padding:14px 18px;border-radius:6px}
      .legal-nav{display:flex;gap:14px;flex-wrap:wrap;font-size:13px;margin:25px 0 0}
      .legal-nav a{color:var(--link-indigo);text-decoration:underline}
      @media(max-width:650px){.legal-wrap{padding:25px 12px 48px}.legal-hero{padding:27px 23px}.legal-content{padding:26px 20px}}
    </style>
    <main class="legal-wrap" id="main-content">
      <div class="legal-hero">
        <div class="legal-eyebrow">Blogium • Şeffaflık ve bilgi</div>
        <h1><?= htmlspecialchars($title, ENT_QUOTES, 'UTF-8') ?></h1>
        <p><?= htmlspecialchars($summary, ENT_QUOTES, 'UTF-8') ?></p>
      </div>
      <article class="legal-content">
        <?= $body ?>
        <nav class="legal-nav" aria-label="Yasal sayfalar">
          <a href="/gizlilik-politikasi">Gizlilik</a>
          <a href="/cerez-politikasi">Çerezler</a>
          <a href="/kvkk-aydinlatma">KVKK</a>
          <a href="/kullanim-kosullari">Kullanım Koşulları</a>
          <a href="/hesap-silme">Hesap Silme</a>
          <a href="/iletisim">İletişim</a>
        </nav>
      </article>
    </main>
    <?php include __DIR__ . '/footer.php';
}
