<?php
// Oturumu başlat
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// --- SEO ve Sayfa Değişkenleri ---
$page_title = "İletişim";
$page_description = "Blogium ile iletişime geçin. Künye bilgileri, sorularınız, önerileriniz veya iş birliği teklifleriniz için bize ulaşın.";
$page_keywords = "iletişim, bize ulaşın, künye, imprint, destek, e-posta, form, blogium iletişim";
// Temiz URL yapısını kullanarak canonical URL'yi oluştur.
$page_url = "https://www.blogium.net/iletisim";
$page_image = "https://www.blogium.net/logo.png"; 

// --- CLOUDFLARE AYARLARI ---
$private = require '/home/blo3e2mnet/blogium-config.php';
$cf_secret_key = getenv('BLOGIUM_TURNSTILE_SECRET') ?: ($private['turnstile_secret'] ?? ''); 

$flash_message = null;
// Session'da bekleyen bir mesaj varsa al ve sonra hemen sil
if (isset($_SESSION['flash_message'])) {
    $flash_message = $_SESSION['flash_message'];
    unset($_SESSION['flash_message']);
}

// PHPMailer entegrasyonu
require_once __DIR__ . '/includes/mail.php';

// Form gönderildi mi kontrol et
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    
    // 1. ADIM: CLOUDFLARE CAPTCHA KONTROLÜ
    $turnstile_response = $_POST['cf-turnstile-response'] ?? '';
    $captcha_success = false;

    if (!empty($turnstile_response)) {
        // Cloudflare'e doğrulama isteği gönder
        $verify_url = 'https://challenges.cloudflare.com/turnstile/v0/siteverify';
        $data = [
            'secret' => $cf_secret_key,
            'response' => $turnstile_response,
            'remoteip' => $_SERVER['REMOTE_ADDR']
        ];

        $curl = curl_init();
        curl_setopt($curl, CURLOPT_URL, $verify_url);
        curl_setopt($curl, CURLOPT_POST, true);
        curl_setopt($curl, CURLOPT_POSTFIELDS, $data);
        curl_setopt($curl, CURLOPT_RETURNTRANSFER, true);
        $response = curl_exec($curl);
        curl_close($curl);
        
        $response_data = json_decode($response);
        if (!empty($response_data->success)) {
            $captcha_success = true;
        }
    }

    if (!$captcha_success) {
        $flash_message = ['type' => 'error', 'text' => 'Güvenlik doğrulaması başarısız. Lütfen robot olmadığınızı doğrulayın.'];
    } else {
        // 2. ADIM: CAPTCHA BAŞARILIYSA FORM VERİLERİNİ İŞLE
        
        // Form verilerini temizle
        $name = strip_tags(trim($_POST['name'] ?? ''));
        $email = trim(filter_input(INPUT_POST, 'email', FILTER_SANITIZE_EMAIL));
        $subject = strip_tags(trim($_POST['subject'] ?? ''));
        $message = strip_tags(trim($_POST['message'] ?? ''));

        // Basit doğrulama
        if (empty($name) || empty($email) || empty($subject) || empty($message) || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $flash_message = ['type' => 'error', 'text' => 'Lütfen tüm alanları doğru bir şekilde doldurun.'];
        } else {
            $to_email = 'info@blogium.net';
            $email_subject = "Blog İletişim Formu: " . $subject;
            $email_body_html = "
            <p>Yeni bir iletişim formu mesajı aldınız.</p>
            <p><strong>Gönderen:</strong> " . htmlspecialchars($name) . "</p>
            <p><strong>E-posta:</strong> <a href='mailto:" . htmlspecialchars($email) . "'>" . htmlspecialchars($email) . "</a></p>
            <p><strong>Konu:</strong> " . htmlspecialchars($subject) . "</p>
            <p><strong>Mesaj:</strong><br>" . nl2br(htmlspecialchars($message)) . "</p>
            <hr>
            <p>Bu mesaj Blogium web sitesi iletişim formu aracılığıyla gönderilmiştir.</p>
            ";
            
            if (send_email($to_email, $email_subject, $email_body_html)) {
                // Mesajı session'a atıyoruz ve POST isteğini temizlemek için sayfayı yeniden yüklüyoruz
                $_SESSION['flash_message'] = ['type' => 'success', 'text' => 'Teşekkürler! Mesajınız başarıyla gönderildi. En kısa sürede size geri döneceğiz.'];
                header("Location: " . $_SERVER['REQUEST_URI']);
                exit;
            } else {
                $flash_message = ['type' => 'error', 'text' => 'Üzgünüz, mesajınız gönderilirken bir hata oluştu. Lütfen mail.php ayarlarını veya sunucu loglarını kontrol edin.'];
            }
        }
    }
}

// Gerekli dosyaları dahil et
include __DIR__ . '/includes/header.php';
?>

<script src="https://challenges.cloudflare.com/turnstile/v0/api.js" async defer></script>
<style>
.blogium-contact{max-width:1160px;margin:0 auto;padding:42px 20px 80px;color:var(--text-main)}
.contact-breadcrumb{display:flex;align-items:center;gap:9px;color:var(--text-muted);font-size:12px;margin:0 0 28px}
.contact-breadcrumb a{color:inherit;text-decoration:none}.contact-breadcrumb a:hover{color:var(--link-indigo)}
.contact-intro{max-width:760px;margin-bottom:35px}
.contact-eyebrow{display:inline-flex;align-items:center;gap:8px;color:var(--link-indigo);font-size:12px;font-weight:800;letter-spacing:.1em;text-transform:uppercase}
.contact-intro h1{font-size:clamp(32px,4.4vw,51px);line-height:1.13;letter-spacing:-.04em;color:var(--text-heading);font-weight:800;margin:14px 0 13px}
.contact-intro p{font-size:16px;line-height:1.85;color:var(--text-secondary);max-width:610px;margin:0}
.contact-layout{display:grid;grid-template-columns:minmax(0,1.55fr) minmax(280px,.9fr);gap:24px;align-items:start}
.contact-card{background:var(--surface);border:1px solid var(--border);border-radius:22px;box-shadow:0 18px 50px rgba(15,23,42,.045)}
.contact-form-card{padding:34px 38px 38px}.contact-aside{display:flex;flex-direction:column;gap:18px}
.contact-side-card{padding:26px 27px}
.contact-card-title{display:flex;align-items:center;gap:12px;margin-bottom:7px}
.contact-card-title i{width:40px;height:40px;display:inline-grid;place-items:center;border-radius:12px;background:var(--surface-soft);color:var(--link-indigo);font-size:15px;flex-shrink:0}
.contact-card-title h2{color:var(--text-heading);font-weight:750;font-size:20px;letter-spacing:-.02em;margin:0}
.contact-card-subtitle{font-size:13px;line-height:1.7;color:var(--text-secondary);margin:4px 0 26px}
.contact-form-grid{display:grid;grid-template-columns:1fr 1fr;gap:0 16px}
.contact-field{min-width:0;margin-bottom:20px}.contact-field.full{grid-column:1/-1}
.contact-field label{display:block;margin-bottom:8px;color:var(--text-heading);font-size:13px;font-weight:700}
.contact-field input,.contact-field textarea{appearance:none;display:block;width:100%;background:var(--surface-soft);color:var(--text-main);font:inherit;font-size:14px;border:1px solid var(--border);border-radius:11px;padding:13px 14px;outline:none;transition:border-color .2s,box-shadow .2s,background .2s}
.contact-field input{height:47px}.contact-field textarea{min-height:165px;resize:vertical;line-height:1.7}
.contact-field input::placeholder,.contact-field textarea::placeholder{color:var(--text-faint)}
.contact-field input:focus,.contact-field textarea:focus{border-color:#818cf8;box-shadow:0 0 0 3px rgba(99,102,241,.12);background:var(--surface)}
.contact-captcha{margin:6px 0 15px;min-height:65px;overflow:hidden}
.contact-submit{width:100%;border:1px solid #4f46e5;border-radius:12px;background:#4f46e5;color:white;font:700 14px/1.3 inherit;font-family:Inter,system-ui,sans-serif;padding:15px 19px;cursor:pointer;display:flex;align-items:center;justify-content:center;gap:10px;transition:background .2s,box-shadow .2s,transform .2s}
.contact-submit:hover{background:#4338ca;box-shadow:0 10px 22px rgba(79,70,229,.2);transform:translateY(-1px)}
.contact-privacy{color:var(--text-secondary);font-size:11px;line-height:1.65;margin:13px 0 0}
.contact-privacy a,.contact-side-link{color:var(--link-indigo);text-decoration:none}.contact-privacy a:hover,.contact-side-link:hover{text-decoration:underline}
.contact-alert{padding:14px 17px;border-radius:12px;line-height:1.6;font-size:13px;margin:0 0 24px;border:1px solid}
.contact-alert.success{background:var(--success-surface);border-color:var(--success-border);color:var(--success-text)}
.contact-alert.error{background:var(--danger-surface);border-color:var(--danger-border);color:var(--danger-text)}
.contact-side-label{font-size:11px;text-transform:uppercase;letter-spacing:.095em;font-weight:750;color:var(--text-faint);margin:21px 0 8px}
.contact-email{display:inline-flex;align-items:center;gap:9px;color:var(--text-heading);font-size:15px;font-weight:700;overflow-wrap:anywhere;text-decoration:none}.contact-email:hover{color:var(--link-indigo)}
.contact-side-copy{font-size:13px;line-height:1.7;color:var(--text-secondary);margin:7px 0 0}
.contact-links{display:flex;flex-wrap:wrap;gap:10px;margin-top:18px}
.contact-link-chip{display:inline-flex;align-items:center;gap:6px;border:1px solid var(--border);border-radius:9px;padding:9px 11px;font-size:12px;font-weight:600;color:var(--text-secondary);text-decoration:none;transition:background .2s,color .2s}
.contact-link-chip:hover{background:var(--surface-soft);color:var(--text-heading)}
.contact-kunye-list{list-style:none;margin:12px 0 0;padding:0;display:grid;gap:12px}
.contact-kunye-list li{display:grid;grid-template-columns:90px 1fr;gap:10px;font-size:13px;line-height:1.55}
.contact-kunye-list strong{font-weight:650;color:var(--text-muted)}.contact-kunye-list span{color:var(--text-heading)}
.contact-note{margin:17px 0 0;padding-top:15px;border-top:1px solid var(--border);color:var(--text-secondary);font-size:12px;line-height:1.7}
@media(max-width:870px){.contact-layout{grid-template-columns:1fr}.contact-aside{display:grid;grid-template-columns:1fr 1fr}.blogium-contact{padding-top:28px}}
@media(max-width:650px){.blogium-contact{padding:22px 14px 52px}.contact-form-card{padding:23px 20px}.contact-side-card{padding:22px 20px}.contact-layout{gap:15px}.contact-aside{grid-template-columns:1fr;gap:15px}.contact-form-grid{grid-template-columns:1fr}.contact-intro{margin-bottom:25px}.contact-intro p{font-size:14px}.contact-field{margin-bottom:16px}.contact-kunye-list li{grid-template-columns:78px 1fr}}
@media(prefers-reduced-motion:reduce){.blogium-contact *{transition:none!important}}
</style>
<main class="blogium-contact" id="main-content">
  <nav class="contact-breadcrumb" aria-label="Konum"><a href="/">Ana sayfa</a><i class="fas fa-chevron-right" aria-hidden="true" style="font-size:9px"></i><span aria-current="page">İletişim</span></nav>
  <header class="contact-intro">
    <div class="contact-eyebrow"><i class="far fa-comment-dots" aria-hidden="true"></i> Bize ulaşın</div>
    <h1>Bir mesaj uzağınızdayız.</h1>
    <p>Bir soru, içerik önerisi, teknik sorun veya iş birliği fikriniz mi var? Aşağıdaki formdan bize yazabilirsiniz.</p>
  </header>
  <div class="contact-layout">
    <section class="contact-card contact-form-card" aria-labelledby="contact-form-title">
      <div class="contact-card-title"><i class="far fa-paper-plane" aria-hidden="true"></i><h2 id="contact-form-title">Mesaj gönder</h2></div>
      <p class="contact-card-subtitle">Alanları doldurun; mesajınız doğrudan Blogium iletişim adresine iletilir.</p>
      <?php if ($flash_message): ?>
      <div class="contact-alert <?= htmlspecialchars($flash_message['type'], ENT_QUOTES, 'UTF-8') === 'success' ? 'success' : 'error' ?>" role="status"><?= htmlspecialchars($flash_message['text'], ENT_QUOTES, 'UTF-8') ?></div>
      <?php endif; ?>
      <form action="/iletisim" method="POST">
        <div class="contact-form-grid">
          <div class="contact-field"><label for="name">Ad soyad</label><input type="text" id="name" name="name" required autocomplete="name" placeholder="Adınız ve soyadınız" value="<?= htmlspecialchars($_POST['name'] ?? '', ENT_QUOTES, 'UTF-8') ?>"></div>
          <div class="contact-field"><label for="email">E-posta adresi</label><input type="email" id="email" name="email" required autocomplete="email" placeholder="ornek@eposta.com" value="<?= htmlspecialchars($_POST['email'] ?? '', ENT_QUOTES, 'UTF-8') ?>"></div>
          <div class="contact-field full"><label for="subject">Konu</label><input type="text" id="subject" name="subject" required placeholder="Mesajınızın konusu" value="<?= htmlspecialchars($_POST['subject'] ?? '', ENT_QUOTES, 'UTF-8') ?>"></div>
          <div class="contact-field full"><label for="message">Mesajınız</label><textarea id="message" name="message" required placeholder="Size nasıl yardımcı olabiliriz?"><?= htmlspecialchars($_POST['message'] ?? '', ENT_QUOTES, 'UTF-8') ?></textarea></div>
        </div>
        <div class="contact-captcha"><div class="cf-turnstile" data-sitekey="0x4AAAAAACWLRH2GHEGNB7k_"></div></div>
        <button type="submit" class="contact-submit">Mesajı gönder <i class="fas fa-arrow-right" aria-hidden="true"></i></button>
        <p class="contact-privacy">Mesajınıza yanıt verebilmek için ilettiğiniz bilgiler işlenir. Ayrıntılar için <a href="/kvkk-aydinlatma">KVKK aydınlatma metnini</a> inceleyebilirsiniz.</p>
      </form>
    </section>
    <aside class="contact-aside" aria-label="İletişim ve künye">
      <section class="contact-card contact-side-card">
        <div class="contact-card-title"><i class="far fa-envelope" aria-hidden="true"></i><h2>İletişim bilgileri</h2></div>
        <p class="contact-side-copy">Form yerine e-posta göndermeyi de tercih edebilirsiniz.</p>
        <p class="contact-side-label">E-posta</p>
        <a class="contact-email" href="mailto:info@blogium.net">info@blogium.net <i class="fas fa-arrow-up-right-from-square" aria-hidden="true" style="font-size:11px"></i></a>
        <div class="contact-links"><a class="contact-link-chip" href="/gizlilik-politikasi">Gizlilik</a><a class="contact-link-chip" href="/hesap-silme">Hesap silme</a></div>
      </section>
      <section class="contact-card contact-side-card">
        <div class="contact-card-title"><i class="far fa-address-card" aria-hidden="true"></i><h2>Künye</h2></div>
        <ul class="contact-kunye-list">
          <li><strong>Yayıncı</strong><span>PrimeTech Studio</span></li>
          <li><strong>Konum</strong><span>İstanbul, Türkiye</span></li>
          <li><strong>İletişim</strong><span>info@blogium.net</span></li>
        </ul>
        <p class="contact-note">Blogium web sitesi ve mobil uygulamasına ilişkin soru ve taleplerinizi iletişim kanallarımızdan iletebilirsiniz.</p>
      </section>
    </aside>
  </div>
</main>
<?php include __DIR__ . '/includes/footer.php'; ?>
