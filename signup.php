<?php
// signup.php
require_once __DIR__ . '/init.php';
require_once __DIR__ . '/includes/auth_return.php';
require_once __DIR__ . '/includes/mail.php';
require_once __DIR__ . '/includes/rate_limit.php';

header('X-Robots-Tag: noindex, nofollow, noarchive');

$auth_redirect = blogium_auth_safe_redirect($_POST['redirect'] ?? $_GET['redirect'] ?? '/');
$auth_scroll = blogium_auth_scroll($_POST['scroll'] ?? $_GET['scroll'] ?? 0);
$auth_query = blogium_auth_query($auth_redirect, $auth_scroll);
$signin_href = blogium_auth_url('/signin', $auth_redirect, $auth_scroll);

if (isset($_SESSION['user_id'])) {
    header('Location: ' . blogium_auth_destination($auth_redirect, $auth_scroll));
    exit;
}

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}
$csrf_token = $_SESSION['csrf_token'];

$message = '';
$username_value = '';
$email_value = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $posted_csrf = $_POST['csrf_token'] ?? null;
    if (!is_string($posted_csrf) || !hash_equals($_SESSION['csrf_token'], $posted_csrf)) {
        http_response_code(403);
        $message = 'Geçersiz form gönderimi.';
    } elseif (!blogium_rate_allow('signup|' . ($_SERVER['REMOTE_ADDR'] ?? 'unknown'), 12, 3600)) {
        http_response_code(429);
        $message = 'Çok fazla kayıt denemesi. Lütfen bir süre sonra yeniden deneyin.';
    } elseif (!isset($_POST['email'], $_POST['username'], $_POST['password'], $_POST['confirm'])
        || !is_string($_POST['email']) || !is_string($_POST['username'])
        || !is_string($_POST['password']) || !is_string($_POST['confirm'])) {
        $message = 'Lütfen tüm alanları geçerli biçimde doldurun.';
    } else {
        $email = trim($_POST['email']);
        $username = trim($_POST['username']);
        $password = $_POST['password'];
        $confirm = $_POST['confirm'];
        $terms = isset($_POST['terms']);

        $email_value = htmlspecialchars($email, ENT_QUOTES, 'UTF-8');
        $username_value = htmlspecialchars($username, ENT_QUOTES, 'UTF-8');

        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $message = 'Lütfen geçerli bir e-posta formatı girin.';
        } elseif (!preg_match('/^[a-z0-9._-]{3,20}$/', $username)) {
            $message = 'Kullanıcı adı 3-20 karakter arası, sadece küçük harf, rakam ve ._- içerebilir.';
        } elseif (strlen($password) < 8) {
            $message = 'Şifreniz en az 8 karakter uzunluğunda olmalıdır.';
        } elseif ($password !== $confirm) {
            $message = 'Girdiğiniz şifreler birbiriyle uyuşmuyor.';
        } elseif (!$terms) {
            $message = 'Kayıt olmak için kullanıcı sözleşmesini kabul etmelisiniz.';
        } else {
            try {
                $stmt = $pdo->prepare('SELECT id FROM blog_users WHERE email = ? OR username = ? LIMIT 1');
                $stmt->execute([$email, $username]);
                if ($stmt->fetch()) {
                    $message = 'Bu e-posta adresi veya kullanıcı adı zaten kullanımda.';
                } else {
                    $password_hashed = password_hash($password, PASSWORD_DEFAULT);
                    $token = bin2hex(random_bytes(32));
                    $expiry = date('Y-m-d H:i:s', time() + 60 * 30);

                    $insert_stmt = $pdo->prepare('INSERT INTO blog_users (username, email, password, email_verified, verification_token, verification_token_expiry) VALUES (?, ?, ?, 0, ?, ?)');
                    $insert_stmt->execute([$username, $email, $password_hashed, $token, $expiry]);

                    $verify_link = 'https://{{CANONICAL_HOST}}/verify_email?token=' . rawurlencode($token) . '&' . $auth_query;
                    $verify_link_html = htmlspecialchars($verify_link, ENT_QUOTES, 'UTF-8');
                    $subject = 'Blogium.net - Hesabınızı Doğrulayın';
                    $safe_username = htmlspecialchars($username, ENT_QUOTES, 'UTF-8');
                    $year = date('Y');

                    $body = <<<HTML
<!DOCTYPE html>
<html lang="tr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Hesap Doğrulama</title>
</head>
<body style="margin: 0; padding: 0; font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif; background-color: #f8fafc; color: #334155;">
    <table width="100%" cellpadding="0" cellspacing="0" style="background-color: #f8fafc; padding: 40px 20px; width: 100%;">
        <tr>
            <td align="center">
                <table width="100%" cellpadding="0" cellspacing="0" style="max-width: 600px; background-color: #ffffff; border-radius: 12px; overflow: hidden; box-shadow: 0 10px 25px rgba(0,0,0,0.05); width: 100%;">
                    <tr>
                        <td style="background: linear-gradient(135deg, #4f46e5 0%, #6d28d9 100%); background-color: #4f46e5; padding: 40px 20px; text-align: center;">
                            <h1 style="color: #ffffff; margin: 0; font-size: 28px; letter-spacing: 1px;">Blogium.net</h1>
                        </td>
                    </tr>
                    <tr>
                        <td style="padding: 40px 30px; line-height: 1.6;">
                            <h2 style="margin-top: 0; color: #1e293b; font-size: 20px;">Merhaba {$safe_username},</h2>
                            <p style="font-size: 16px; color: #475569; margin-bottom: 25px;">
                                Aramıza hoş geldiniz! Blogium.net'te hesap oluşturduğunuz için teşekkür ederiz. Topluluğumuza katılmak ve sitemizin tüm özelliklerinden yararlanmaya başlamak için lütfen e-posta adresinizi doğrulayın.
                            </p>
                            <div style="text-align: center; margin: 35px 0;">
                                <a href="{$verify_link_html}" style="background-color: #4f46e5; background-image: linear-gradient(135deg, #4f46e5 0%, #6d28d9 100%); color: #ffffff; text-decoration: none; padding: 14px 32px; border-radius: 8px; font-weight: 600; font-size: 16px; display: inline-block;">Hesabımı Doğrula</a>
                            </div>
                            <p style="font-size: 14px; color: #0f5132; background-color: #d1e7dd; padding: 15px; border-radius: 8px; text-align: center; font-weight: 500; border: 1px solid #badbcc;">
                                Bu doğrulama bağlantısı güvenlik amacıyla <strong>30 dakika</strong> içinde geçerliliğini yitirecektir.
                            </p>
                            <p style="font-size: 14px; color: #64748b; margin-top: 30px;">
                                Eğer butona tıklayamıyorsanız, aşağıdaki bağlantıyı kopyalayıp tarayıcınızın adres çubuğuna yapıştırabilirsiniz:
                            </p>
                            <p style="font-size: 13px; word-break: break-all; margin-top: 5px;">
                                <a href="{$verify_link_html}" style="color: #4f46e5;">{$verify_link_html}</a>
                            </p>
                        </td>
                    </tr>
                    <tr>
                        <td style="background-color: #f1f5f9; padding: 25px 20px; text-align: center; border-top: 1px solid #e2e8f0;">
                            <p style="margin: 0 0 10px 0; font-size: 13px; color: #64748b;">
                                Eğer bu hesabı siz oluşturmadıysanız, bu e-postayı güvenle görmezden gelebilirsiniz.
                            </p>
                            <p style="margin: 0; font-size: 12px; color: #94a3b8;">
                                &copy; {$year} Blogium.net. Tüm hakları saklıdır.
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

                    if (send_email($email, subject: $subject, body: $body)) {
                        $next_signin = blogium_auth_url('/signin', $auth_redirect, $auth_scroll);
                        $sep = str_contains($next_signin, '?') ? '&' : '?';
                        header('Location: ' . $next_signin . $sep . 'status=verification_sent');
                        exit;
                    }
                    $message = 'Kayıt oluşturuldu ancak doğrulama e-postası gönderilemedi.';
                }
            } catch (PDOException $e) {
                error_log('Signup Error: ' . $e->getMessage());
                $message = 'Kayıt sırasında bir veritabanı hatası oluştu.';
            }
        }
    }
}

$page_robots = 'noindex, nofollow';
$page_title = 'Kayıt Ol';
include __DIR__ . '/includes/header.php';
?>

<main class="auth-page">
    <div class="auth-container">
        <div class="auth-card">
            <h1 class="auth-title">Hesap Oluştur</h1>
            <p class="auth-subtitle">Topluluğumuza katılmak için formu doldurun.</p>

            <?php if ($message): ?>
                <div class="error-box"><?= htmlspecialchars($message, ENT_QUOTES, 'UTF-8') ?></div>
            <?php endif; ?>

            <form action="/signup" method="POST" class="auth-form" novalidate>
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf_token, ENT_QUOTES, 'UTF-8') ?>">
                <input type="hidden" name="redirect" value="<?= htmlspecialchars($auth_redirect, ENT_QUOTES, 'UTF-8') ?>">
                <input type="hidden" name="scroll" value="<?= $auth_scroll ?>">
                <div class="form-group">
                    <label for="username">Kullanıcı Adı</label>
                    <input type="text" id="username" name="username" value="<?= $username_value ?>" autocomplete="username" required>
                </div>
                <div class="form-group">
                    <label for="email">E-posta Adresi</label>
                    <input type="email" id="email" name="email" value="<?= $email_value ?>" autocomplete="email" required>
                </div>
                <div class="form-group">
                    <label for="password">Şifre</label>
                    <input type="password" id="password" name="password" autocomplete="new-password" required>
                </div>
                <div class="form-group">
                    <label for="confirm">Şifre (Tekrar)</label>
                    <input type="password" id="confirm" name="confirm" autocomplete="new-password" required>
                </div>
                <div class="options-row" style="margin-bottom: 20px;">
                    <div class="remember-me">
                        <input type="checkbox" id="terms" name="terms" required>
                        <label for="terms"><a href="/kullanim-kosullari" target="_blank" rel="noopener noreferrer">Kullanım Koşullarını</a> kabul ediyorum. <a href="/kvkk-aydinlatma" target="_blank" rel="noopener noreferrer">KVKK Aydınlatma Metnini</a> okudum.</label>
                    </div>
                </div>
                <button type="submit" class="btn-submit">Hesap Oluştur</button>
            </form>

            <div class="switch-auth">
                Zaten bir hesabın var mı? <a href="<?= htmlspecialchars($signin_href, ENT_QUOTES, 'UTF-8') ?>" rel="nofollow">Giriş Yap</a>
            </div>
        </div>
    </div>
</main>

<style>
    .auth-page { display: flex; align-items: center; justify-content: center; min-height: 80vh; background-color: var(--page-bg); padding: 40px 20px; }
    .auth-container { width: 100%; max-width: 450px; }
    .auth-card { background-color: var(--surface); border: 1px solid var(--border); padding: 40px; border-radius: 16px; box-shadow: 0 14px 34px rgba(0, 0, 0, 0.10); }
    html[data-theme="dark"] .auth-card { box-shadow: 0 18px 42px rgba(0, 0, 0, 0.42); }
    .auth-title { text-align: center; font-size: 28px; font-weight: 800; letter-spacing: -0.02em; color: var(--text-heading); margin: 0; }
    .auth-subtitle { text-align: center; font-size: 16px; color: var(--text-muted); margin: 10px 0 30px 0; }
    .error-box, .success-box { padding: 15px; border-radius: 10px; margin-bottom: 20px; text-align: center; border: 1px solid transparent; }
    .error-box { background: var(--danger-surface); color: var(--danger-text); border-color: var(--danger-border); }
    .form-group { margin-bottom: 20px; }
    .form-group label { display: block; font-size: 14px; font-weight: 600; color: var(--text-main); margin-bottom: 8px; }
    .form-group input { width: 100%; padding: 12px 15px; border: 1px solid var(--border); border-radius: 10px; font-size: 16px; background-color: var(--surface-soft); color: var(--text-main); transition: border-color 0.15s ease, box-shadow 0.15s ease; }
    .form-group input:focus-visible { border-color: var(--link-indigo); outline: 2px solid var(--link-indigo); outline-offset: 2px; }
    .options-row { display: flex; align-items: center; }
    .remember-me { display: flex; align-items: center; gap: 8px; }
    .remember-me label { margin-bottom: 0; color: var(--text-secondary); }
    .remember-me label a { color: var(--link-indigo); text-decoration: none; font-weight: 600; }
    .remember-me label a:hover { color: var(--link-hover); text-decoration: underline; }
    .btn-submit { width: 100%; background: linear-gradient(135deg, #4338ca 0%, #6366f1 100%); color: #ffffff; border: none; padding: 14px; border-radius: 10px; font-size: 16px; font-weight: 700; cursor: pointer; transition: transform 0.12s ease, opacity 0.15s ease; }
    .btn-submit:hover { opacity: 0.94; }
    .btn-submit:active { transform: translateY(1px); }
    .switch-auth { text-align: center; margin-top: 30px; padding-top: 20px; border-top: 1px solid var(--border-soft); font-size: 15px; color: var(--text-secondary); }
    .switch-auth a { color: var(--link-indigo); text-decoration: none; font-weight: 700; }
    .switch-auth a:hover { color: var(--link-hover); text-decoration: underline; }
</style>

<?php include __DIR__ . '/includes/footer.php'; ?>
