<?php
// forgot_password.php

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Gerekli dosyalar
require_once __DIR__ . '/adminpanel/includes/db.php';
// --- HATA BURADAYDI, BU SATIRI EKLİYORUZ ---
require_once __DIR__ . '/includes/mail.php'; // Mail fonksiyonlarımızı içeren dosyayı dahil et
require_once __DIR__ . '/includes/rate_limit.php';

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;

// CSRF Token
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}
$csrf_token = $_SESSION['csrf_token'];

$message = '';
$is_success = false;


if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!isset($_POST['csrf_token']) || !hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'])) {
        $message = "Geçersiz form gönderimi.";
    } elseif (!blogium_rate_allow('password-reset|' . ($_SERVER['REMOTE_ADDR'] ?? 'unknown'), 6, 3600)) {
        http_response_code(429);
        $message = "Çok fazla sıfırlama isteği. Lütfen daha sonra tekrar deneyin.";
    } elseif (empty($_POST['email']) || !filter_var($_POST['email'], FILTER_VALIDATE_EMAIL)) {
        $message = "Lütfen geçerli bir e-posta adresi girin.";
    } else {
        $email = trim($_POST['email']);
        
        try {
            $stmt = $pdo->prepare("SELECT id FROM blog_users WHERE email = ? LIMIT 1");
            $stmt->execute([$email]);
            $user = $stmt->fetch(PDO::FETCH_ASSOC);

            if ($user) {
                $token = bin2hex(random_bytes(32));
                $expiry_time = date('Y-m-d H:i:s', time() + 60 * 15); // 15 dakika geçerlilik

                $update_stmt = $pdo->prepare("UPDATE blog_users SET reset_token = ?, reset_token_expiry = ? WHERE id = ?");
                $update_stmt->execute([$token, $expiry_time, $user['id']]);

                // E-posta içeriğini hazırla
                // E-posta içeriğini hazırla
                $reset_link = 'https://www.blogium.net/sifre-sifirla/' . rawurlencode($token);
                $subject = 'Blogium.net - Şifre Sıfırlama Talebi';
                
                // Gelişmiş HTML Mail Şablonu (HEREDOC formatında)
                $body = <<<HTML
<!DOCTYPE html>
<html lang="tr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Şifre Sıfırlama</title>
</head>
<body style="margin: 0; padding: 0; font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif; background-color: #f8fafc; color: #334155;">
    <table width="100%" cellpadding="0" cellspacing="0" style="background-color: #f8fafc; padding: 40px 20px; width: 100%;">
        <tr>
            <td align="center">
                <table width="100%" cellpadding="0" cellspacing="0" style="max-width: 600px; background-color: #ffffff; border-radius: 12px; overflow: hidden; box-shadow: 0 10px 25px rgba(0,0,0,0.05); width: 100%;">
                    <!-- Header -->
                    <tr>
                        <td style="background: linear-gradient(135deg, #667eea 0%, #764ba2 100%); background-color: #667eea; padding: 40px 20px; text-align: center;">
                            <h1 style="color: #ffffff; margin: 0; font-size: 28px; letter-spacing: 1px;">Blogium.net</h1>
                        </td>
                    </tr>
                    <!-- Content -->
                    <tr>
                        <td style="padding: 40px 30px; line-height: 1.6;">
                            <h2 style="margin-top: 0; color: #1e293b; font-size: 20px;">Merhaba,</h2>
                            <p style="font-size: 16px; color: #475569; margin-bottom: 25px;">
                                Hesabınız için bir şifre sıfırlama talebi aldık. Yeni şifrenizi belirlemek için aşağıdaki butona tıklayabilirsiniz.
                            </p>
                            
                            <!-- Action Button -->
                            <div style="text-align: center; margin: 35px 0;">
                                <a href="{$reset_link}" style="background-color: #667eea; background-image: linear-gradient(135deg, #667eea 0%, #764ba2 100%); color: #ffffff; text-decoration: none; padding: 14px 32px; border-radius: 8px; font-weight: 600; font-size: 16px; display: inline-block;">Şifremi Sıfırla</a>
                            </div>
                            
                            <!-- Warning Message -->
                            <p style="font-size: 14px; color: #e11d48; background-color: #fff1f2; padding: 15px; border-radius: 8px; text-align: center; font-weight: 500; border: 1px solid #ffe4e6;">
                                ⏳ Bu bağlantı güvenlik amacıyla <strong>15 dakika</strong> içinde geçerliliğini yitirecektir.
                            </p>
                            
                            <!-- Fallback Link -->
                            <p style="font-size: 14px; color: #64748b; margin-top: 30px;">
                                Eğer butona tıklayamıyorsanız, aşağıdaki bağlantıyı kopyalayıp tarayıcınızın adres çubuğuna yapıştırabilirsiniz:
                            </p>
                            <p style="font-size: 13px; word-break: break-all; margin-top: 5px;">
                                <a href="{$reset_link}" style="color: #667eea;">{$reset_link}</a>
                            </p>
                        </td>
                    </tr>
                    <!-- Footer -->
                    <tr>
                        <td style="background-color: #f1f5f9; padding: 25px 20px; text-align: center; border-top: 1px solid #e2e8f0;">
                            <p style="margin: 0 0 10px 0; font-size: 13px; color: #64748b;">
                                Eğer bu şifre sıfırlama talebini siz yapmadıysanız, lütfen bu e-postayı görmezden gelin. Hesabınız güvendedir.
                            </p>
                            <p style="margin: 0; font-size: 12px; color: #94a3b8;">
                                &copy; 2026 Blogium.net. Tüm hakları saklıdır.
                            </p>
                        </td>
                    </tr>
                </table>
            </td>
        </tr>
    </table>
</body>
</html>
HTML;
                
                // Genel mail fonksiyonu ile gönder
                send_email($email, $subject, $body);
            }
            
            $is_success = true;
            $message = "Eğer girdiğiniz e-posta adresi sistemimizde kayıtlı ise, şifre sıfırlama bağlantısı gönderilmiştir. Lütfen gelen kutunuzu kontrol edin.";

        } catch (PDOException $e) {
            error_log("Forgot Password Error: " . $e->getMessage());
            $message = "Bir hata oluştu. Lütfen daha sonra tekrar deneyin.";
        }
    }
}

$page_robots = 'noindex, nofollow';
$page_title = 'Şifremi Unuttum';
include __DIR__ . '/includes/header.php';
?>

<!-- HTML KODU DEĞİŞMEDİ, AYNI KALIYOR -->
<main class="auth-page">
    <div class="auth-container">
        <div class="auth-card">
            <h1 class="auth-title">Şifremi Unuttum</h1>
            <p class="auth-subtitle">Hesabınıza ait e-posta adresini girerek şifrenizi sıfırlayabilirsiniz.</p>

            <?php if ($message): ?>
                <div class="<?= $is_success ? 'success-box' : 'error-box' ?>">
                    <?= $message ?>
                </div>
            <?php endif; ?>

            <?php if (!$is_success): ?>
            <form action="/forgot_password.php" method="POST" class="auth-form">
                <input type="hidden" name="csrf_token" value="<?= $csrf_token ?>">
                <div class="form-group">
                    <label for="email">E-posta Adresiniz</label>
                    <input type="email" id="email" name="email" required autofocus>
                </div>
                <button type="submit" class="btn-submit">Sıfırlama Bağlantısı Gönder</button>
            </form>
            <?php endif; ?>

            <div class="switch-auth">
                <a href="/signin.php">Giriş Sayfasına Dön</a>
            </div>
        </div>
    </div>
</main>

<!-- STİL KODLARI DEĞİŞMEDİ, AYNI KALIYOR -->
<style>
    .auth-page { display: flex; align-items: center; justify-content: center; min-height: 80vh; background-color: var(--page-bg); padding: 40px 20px; }
    .auth-container { width: 100%; max-width: 450px; }
    .auth-card { background-color: var(--surface); padding: 40px; border-radius: 16px; box-shadow: 0 10px 25px rgba(0, 0, 0, 0.07); }
    .auth-title { text-align: center; font-size: 28px; font-weight: 700; color: var(--text-heading); margin: 0; }
    .auth-subtitle { text-align: center; font-size: 16px; color: var(--text-muted); margin: 10px 0 30px 0; }
    .error-box, .success-box { padding: 15px; border-radius: 8px; margin-bottom: 20px; text-align: center; border: 1px solid transparent; }
    .error-box { background: var(--danger-surface); color: var(--danger-text); border-color: var(--danger-border); }
    .success-box { background: var(--success-surface); color: var(--success-text); border-color: var(--success-border); }
    .form-group { margin-bottom: 20px; }
    .form-group label { display: block; font-size: 14px; font-weight: 500; color: var(--text-main); margin-bottom: 8px; }
    .form-group input[type="email"] { width: 100%; padding: 12px 15px; border: 1px solid var(--border); border-radius: 8px; font-size: 16px; }
    .btn-submit { width: 100%; background: linear-gradient(135deg, #667eea 0%, #764ba2 100%); color: white; border: none; padding: 14px; border-radius: 8px; font-size: 16px; font-weight: 600; cursor: pointer; transition: all 0.3s ease; }
    .switch-auth { text-align: center; margin-top: 30px; padding-top: 20px; border-top: 1px solid var(--border-soft); font-size: 15px; }
    .switch-auth a { color: var(--link-lavender); text-decoration: none; font-weight: 600; }
</style>

<?php include __DIR__ . '/includes/footer.php'; ?>