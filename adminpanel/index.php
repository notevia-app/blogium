<?php
/**
 * Blogium - Yönetici Girişi v3.0
 * Güvenli ve Modern Tasarım
 */

// Güvenli oturum ayarları
ini_set('session.use_only_cookies', 1);
ini_set('session.cookie_httponly', 1);
ini_set('session.cookie_secure', isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on');
ini_set('session.cookie_samesite', 'Strict');

// --- OTURUM SÜRESİ AYARI (1 SAAT) ---
ini_set('session.gc_maxlifetime', 3600); // Sunucu tarafında oturumu 1 saat (3600 sn) tut
session_set_cookie_params(3600); // Tarayıcı çerezini 1 saat tut

session_start();

// Eğer son işlemden bu yana 1 saat (3600 saniye) geçtiyse oturumu kapat
if (isset($_SESSION['LAST_ACTIVITY']) && (time() - $_SESSION['LAST_ACTIVITY'] > 3600)) {
    session_unset();     // Değişkenleri temizle
    session_destroy();   // Oturumu yok et
    header("Location: index.php?timeout=1"); // Giriş sayfasına yönlendir
    exit;
}

// Son işlem zamanını şu an olarak güncelle
$_SESSION['LAST_ACTIVITY'] = time();
// ------------------------------------

// 1. OTURUM KONTROLÜ
if (isset($_SESSION['admin_logged_in'])) {
    header("Location: dashboard.php");
    exit;
}

require 'includes/db.php';
require_once __DIR__ . '/../includes/rate_limit.php';

$message = '';

// 2. BRUTE FORCE KORUMASI (Saldırı Önleme)
if (!isset($_SESSION['login_attempts'])) { $_SESSION['login_attempts'] = 0; }
if (!isset($_SESSION['lockout_time'])) { $_SESSION['lockout_time'] = 0; }

// Kilitlenme süresi doldu mu?
if (time() < $_SESSION['lockout_time']) {
    $remaining = $_SESSION['lockout_time'] - time();
    $message = "Çok fazla hatalı deneme. Lütfen " . ceil($remaining / 60) . " dakika sonra tekrar deneyin.";
} else {
    // 3. CSRF TOKEN OLUŞTURMA
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    $csrf_token = $_SESSION['csrf_token'];

    // 4. FORM İŞLEME
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        // Token Kontrolü
        if (!isset($_POST['csrf_token']) || !hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'])) {
            $message = "Güvenlik uyarısı: Geçersiz istek.";
        } else {
            $username = trim($_POST['username'] ?? '');
            $password = $_POST['password'] ?? '';

            if (empty($username) || empty($password)) {
                $message = "Lütfen tüm alanları doldurun.";
            } elseif (!blogium_rate_allow('admin-login-ip|' . ($_SERVER['REMOTE_ADDR'] ?? 'unknown'), 35, 900)
                || !blogium_rate_allow('admin-login-user|' . hash('sha256', mb_strtolower($username, 'UTF-8')) . '|' . ($_SERVER['REMOTE_ADDR'] ?? 'unknown'), 8, 900)) {
                http_response_code(429);
                $message = "Çok fazla giriş denemesi. Lütfen 15 dakika sonra tekrar deneyin.";
            } else {
                // Admin Sorgulama
                $stmt = $pdo->prepare("SELECT * FROM admins WHERE username = ?");
                $stmt->execute([$username]);
                $admin = $stmt->fetch();

                if ($admin && password_verify($password, $admin['password'])) {
                    // BAŞARILI GİRİŞ
                    session_regenerate_id(true); // Session Fixation Koruması

                    $_SESSION['admin_logged_in'] = true;
                    $_SESSION['admin_username'] = $admin['username'];
                    
                    // Sayaçları sıfırla
                    unset($_SESSION['login_attempts']);
                    unset($_SESSION['lockout_time']);

                    header("Location: dashboard.php");
                    exit;
                } else {
                    // BAŞARISIZ GİRİŞ
                    $_SESSION['login_attempts']++;
                    $message = "Kullanıcı adı veya şifre hatalı.";

                    // 5. Hata Limiti (5 Deneme)
                    if ($_SESSION['login_attempts'] >= 5) {
                        $_SESSION['lockout_time'] = time() + (15 * 60); // 15 dakika kilitle
                        $message = "Çok fazla hatalı giriş. Hesabınız geçici olarak kilitlendi.";
                    }
                }
            }
        }
    }
}
?>
<!DOCTYPE html><html lang="tr"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="robots" content="noindex,nofollow"><title>Giriş Yap · Blogium Studio</title>
<link rel="preconnect" href="https://fonts.googleapis.com"><link rel="preconnect" href="https://fonts.gstatic.com" crossorigin><link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700;800&family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet"><link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css" rel="stylesheet">
<style>
:root{--purple:#674cf4;--ink:#20253c;--muted:#8f9aae}*{box-sizing:border-box}body{margin:0;min-height:100vh;display:grid;place-items:center;padding:24px;background:#f2f3fa;color:var(--ink);font-family:'DM Sans',sans-serif;background-image:radial-gradient(circle at 12% 12%,#e8e2ff,transparent 34%),radial-gradient(circle at 95% 90%,#e2ecff,transparent 42%)}.signin-frame{display:grid;grid-template-columns:1fr 440px;max-width:1110px;width:100%;border-radius:30px;overflow:hidden;background:white;box-shadow:0 30px 95px rgba(35,32,87,.1);min-height:610px}.signin-showcase{background:linear-gradient(130deg,#2f266c,#6647de);color:white;padding:56px 52px;display:flex;flex-direction:column;justify-content:space-between;position:relative;overflow:hidden}.signin-showcase:before{content:"";position:absolute;width:460px;height:460px;border:1px solid rgba(255,255,255,.16);border-radius:50%;right:-150px;bottom:-130px;box-shadow:0 0 0 56px rgba(255,255,255,.045),0 0 0 120px rgba(255,255,255,.025)}.signin-showcase>*{position:relative;z-index:1}.signin-logo{font:800 1.5rem 'Plus Jakarta Sans',sans-serif;letter-spacing:-.08em}.signin-logo i{font-size:1.05rem;letter-spacing:0;margin-right:12px;background:white;border-radius:12px;padding:12px;color:var(--purple)}.signin-kicker{font-weight:800;font-size:.73rem;letter-spacing:.14em;color:#c4baff}.signin-showcase h1{font:800 clamp(2rem,4vw,3.1rem)/1.12 'Plus Jakarta Sans',sans-serif;letter-spacing:-.06em;max-width:450px;margin:14px 0 22px}.signin-showcase p{color:#dbd4ff;line-height:1.8;max-width:430px}.signin-foot{display:flex;align-items:center;gap:10px;color:#cbc5f5;font-size:.78rem}.signin-form{padding:62px 46px;display:flex;flex-direction:column;justify-content:center}.signin-form .tiny{font-size:.72rem;font-weight:800;letter-spacing:.12em;color:var(--purple);margin-bottom:10px}.signin-form h2{font:800 2rem 'Plus Jakarta Sans',sans-serif;letter-spacing:-.055em;margin:0 0 8px}.signin-form .subtitle{font-size:.89rem;color:var(--muted);margin-bottom:34px;line-height:1.7}.signin-field{margin-bottom:18px}.signin-label{font-weight:800;display:block;margin-bottom:9px;font-size:.81rem}.signin-input{width:100%;border:1px solid #e4e7f0;border-radius:14px;padding:14px 16px;font:inherit;outline:none}.signin-input:focus{border-color:#8d7bf0;box-shadow:0 0 0 4px #f0ebff}.signin-submit{width:100%;border:0;border-radius:13px;background:var(--purple);padding:15px;color:#fff;font-weight:800;font:700 .93rem 'DM Sans',sans-serif;cursor:pointer;margin-top:7px}.signin-submit:hover{background:#5235e2}.signin-submit:disabled{opacity:.5;cursor:not-allowed}.signin-alert{background:#fff0f4;border:1px solid #ffd9e4;border-radius:13px;padding:14px 16px;color:#a62d52;font-size:.83rem;margin-bottom:22px}.signin-note{font-size:.75rem;color:#a5adbc;margin-top:23px;text-align:center}@media(max-width:900px){.signin-frame{grid-template-columns:1fr;max-width:490px;min-height:unset}.signin-showcase{display:none}.signin-form{padding:42px 27px}}
</style></head><body><div class="signin-frame"><aside class="signin-showcase"><div class="signin-logo"><i class="fa-solid fa-bolt"></i>blogium.</div><div><div class="signin-kicker">HOŞ GELDİN, EDİTÖR</div><h1>Fikirler burada hikâyeye dönüşür.</h1><p>Blogium Studio ile içeriklerini üret, AI konu kuyruğunu denetle ve yayınlarını tek merkezden yönet.</p></div><div class="signin-foot"><i class="fa-solid fa-shield-halved"></i> Güvenli editoryal çalışma alanı</div></aside><main class="signin-form"><div class="tiny">BLOGIUM STUDIO</div><h2>Yönetici Girişi</h2><p class="subtitle">Devam etmek için yönetici hesabınla oturum aç.</p>
<?php if (!empty($message)): ?><div class="signin-alert"><i class="fa-solid fa-circle-exclamation"></i> <?= htmlspecialchars($message,ENT_QUOTES,'UTF-8') ?></div><?php endif; ?>
<form method="post" action="index.php"><input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf_token??'',ENT_QUOTES,'UTF-8') ?>"><div class="signin-field"><label class="signin-label" for="username">Kullanıcı adı</label><input id="username" class="signin-input" name="username" required autocomplete="username" placeholder="Kullanıcı adın" <?= time()<($_SESSION['lockout_time']??0)?'disabled':'' ?>></div><div class="signin-field"><label class="signin-label" for="password">Şifre</label><input id="password" class="signin-input" type="password" name="password" required autocomplete="current-password" placeholder="Şifreni gir" <?= time()<($_SESSION['lockout_time']??0)?'disabled':'' ?>></div><button class="signin-submit" type="submit" <?= time()<($_SESSION['lockout_time']??0)?'disabled':'' ?>>Panele giriş yap <i class="fa-solid fa-arrow-right"></i></button></form><div class="signin-note">© <?= date('Y') ?> Blogium • Yönetici erişimi</div></main></div></body></html>