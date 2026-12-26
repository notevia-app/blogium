<?php
/** Blogium: veritabanı gerektirmeyen, güvenli HTTP hata ekranı. */
$code = (int)($blogium_error_code ?? 404);
if (!in_array($code, [400, 403, 404, 500, 503], true)) $code = 404;
http_response_code($code);
header('Content-Type: text/html; charset=UTF-8');
header('X-Robots-Tag: noindex, nofollow', true);
header('Cache-Control: no-store, max-age=0', true);
$messages = [
  400 => ['Geçersiz bağlantı', 'Bu adresi doğrulayamadık. Bağlantıyı kontrol edebilir veya ana sayfadan devam edebilirsin.', 'Bağlantı hatası'],
  403 => ['Bu alana erişilemiyor', 'İstediğin içerik için erişim iznin bulunmuyor.', 'Erişim kısıtlı'],
  404 => ['Aradığın sayfa burada değil', 'Bağlantı değişmiş veya içerik kaldırılmış olabilir. Yeni bir konu keşfetmeye ne dersin?', 'Sayfa bulunamadı'],
  500 => ['Kısa bir aksaklık yaşandı', 'İsteğini şu anda tamamlayamadık. Biraz sonra tekrar deneyebilirsin.', 'Sunucu hatası'],
  503 => ['Şu an bakımdayız', 'Blogium kısa süre sonra yeniden burada olacak.', 'Geçici bakım'],
];
[$heading, $summary, $short] = $messages[$code];
?>
<!doctype html>
<html lang="tr">
<head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<meta name="robots" content="noindex,nofollow">
<title><?= htmlspecialchars($short, ENT_QUOTES, 'UTF-8') ?> - Blogium</title>
<link rel="icon" type="image/x-icon" href="/favicon.ico?v=20261103b">
<style>
:root{color-scheme:light dark;font-family:Inter,system-ui,-apple-system,'Segoe UI',sans-serif}
*{box-sizing:border-box}body{margin:0;background:#f5f7fc;color:#15203b;min-height:100vh;display:flex;flex-direction:column}
header{max-width:1120px;margin:0 auto;width:100%;padding:27px 24px;display:flex;justify-content:space-between;align-items:center}
.brand{font-weight:850;font-size:1.55rem;letter-spacing:-.06em;color:#1a38a8;text-decoration:none}
main{width:min(100% - 36px,920px);margin:auto;text-align:center;padding:32px 0 72px}
.illustration{width:130px;height:130px;background:radial-gradient(circle at 30% 30%,#e6edff,#dbeafe 65%,#f0f5ff);border-radius:40px;margin:0 auto 24px;display:flex;justify-content:center;align-items:center;transform:rotate(-7deg);box-shadow:0 20px 50px #2749a512}
.illustration span{font-size:62px;color:#3756b5;font-weight:850;letter-spacing:-.09em;transform:rotate(7deg)}
.kicker{letter-spacing:.15em;text-transform:uppercase;color:#4764b0;font-size:.75rem;font-weight:800}
h1{font-size:clamp(2rem,5vw,3.7rem);letter-spacing:-.055em;line-height:1.08;margin:14px 0 17px}p{font-size:1.08rem;line-height:1.75;color:#60708a;max-width:560px;margin:0 auto 30px}
.actions{display:flex;justify-content:center;flex-wrap:wrap;gap:12px}.btn{display:inline-flex;align-items:center;justify-content:center;text-decoration:none;border-radius:12px;padding:14px 22px;font-weight:750;font-size:.94rem;background:#2648b8;color:white}
footer{text-align:center;color:#8290a5;font-size:.8rem;padding:22px 15px}
@media(prefers-color-scheme:dark){body{background:#0b1020;color:#f1f5ff}.brand{color:#a5bbff}.illustration{background:#1c2a4c;box-shadow:none}.illustration span{color:#b6c8ff}.kicker{color:#9bb2ff}}
</style>
</head>
<body>
<header><a class="brand" href="/" aria-label="Blogium ana sayfa">Blogium<span style="color:#6a91ff">.</span></a></header>
<main role="main"><div class="illustration" aria-hidden="true"><span><?= $code ?></span></div><div class="kicker">BLOGIUM / <?= $code ?></div><h1><?= htmlspecialchars($heading, ENT_QUOTES, 'UTF-8') ?></h1><p><?= htmlspecialchars($summary, ENT_QUOTES, 'UTF-8') ?></p><div class="actions"><a class="btn" href="/">Ana sayfaya dön →</a></div></main>
<footer>© <?= date('Y') ?> Blogium · Her satırda yeni bir ufuk</footer>
</body></html>
