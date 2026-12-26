<?php
require_once __DIR__ . '/init.php';
require_once __DIR__ . '/includes/web_csrf.php';
require_once __DIR__ . '/includes/auth_return.php';

header('X-Robots-Tag: noindex, nofollow, noarchive');

$auth_redirect = blogium_auth_safe_redirect($_POST['redirect'] ?? $_GET['redirect'] ?? '/');
$auth_scroll = blogium_auth_scroll($_POST['scroll'] ?? $_GET['scroll'] ?? 0);
$signup_href = blogium_auth_url('/signup', $auth_redirect, $auth_scroll);

// Oturum zaten açıksa doğrudan istenen sayfaya dön.
if (isset($_SESSION['user_id'])) {
    header('Location: ' . blogium_auth_destination($auth_redirect, $auth_scroll));
    exit;
}

$error_message = null;
$success_message = null;

if (isset($_GET['status']) && $_GET['status'] === 'verification_sent') {
    $success_message = 'Kayıt başarılı! Lütfen hesabınızı aktive etmek için e-postanıza gönderilen bağlantıya tıklayın.';
}
if (isset($_GET['verified']) && $_GET['verified'] === 'true') {
    $success_message = 'Hesabınız başarıyla doğrulandı! Şimdi giriş yapabilirsiniz.';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!blogium_check_csrf()) {
        http_response_code(403);
        $error_message = 'Güvenlik doğrulaması başarısız. Lütfen sayfayı yenileyin.';
    } elseif (isset($_POST['username_or_email'], $_POST['password'])
        && is_string($_POST['username_or_email']) && is_string($_POST['password'])) {
        $username_or_email = trim($_POST['username_or_email']);
        $password = $_POST['password'];
        require_once __DIR__ . '/includes/rate_limit.php';

        if (!blogium_rate_allow('web-login|' . hash('sha256', $username_or_email) . '|' . ($_SERVER['REMOTE_ADDR'] ?? 'unknown'), 12, 900)) {
            http_response_code(429);
            $error_message = 'Çok fazla giriş denemesi. Lütfen biraz sonra tekrar deneyin.';
        } elseif ($username_or_email === '' || strlen($username_or_email) > 254 || $password === '') {
            $error_message = 'Lütfen tüm alanları doldurun.';
        } else {
            try {
                $stmt = $pdo->prepare(
                    'SELECT id, username, email, password, email_verified FROM blog_users WHERE username = ? OR email = ? LIMIT 1'
                );
                $stmt->execute([$username_or_email, $username_or_email]);
                $user = $stmt->fetch(PDO::FETCH_ASSOC);

                if ($user && password_verify($password, $user['password'])) {
                    if ((int)$user['email_verified'] === 0) {
                        $error_message = 'Giriş yapmadan önce hesabınızı doğrulamanız gerekmektedir. E-postanıza gönderilen bağlantıyı kontrol edin.';
                    } else {
                        session_regenerate_id(true);
                        $_SESSION['user_id'] = $user['id'];
                        $_SESSION['username'] = $user['username'];
                        $_SESSION['email'] = $user['email'];
                        $_SESSION['blogium_pass_stamp'] = hash('sha256', $user['password']);

                        if (isset($_POST['remember_me'])) {
                            blogium_web_issue_token($pdo, (int)$user['id']);
                        }

                        header('Location: ' . blogium_auth_destination($auth_redirect, $auth_scroll));
                        exit;
                    }
                } else {
                    $error_message = 'Kullanıcı adı/e-posta veya şifre hatalı.';
                }
            } catch (PDOException $e) {
                error_log('Giriş hatası: ' . $e->getMessage());
                $error_message = 'Giriş sırasında bir veritabanı hatası oluştu.';
            }
        }
    } else {
        $error_message = 'Lütfen tüm alanları doldurun.';
    }
}

$page_robots = 'noindex, nofollow';
$page_title = 'Giriş Yap';
include __DIR__ . '/includes/header.php';
?>

<main class="auth-page">
    <div class="auth-container">
        <div class="auth-card">
            <h1 class="auth-title">Giriş Yap</h1>
            <p class="auth-subtitle">Hesabınıza erişmek için bilgilerinizi girin.</p>

            <?php if ($error_message): ?>
                <div class="error-box"><?= htmlspecialchars($error_message, ENT_QUOTES, 'UTF-8') ?></div>
            <?php endif; ?>
            <?php if ($success_message): ?>
                <div class="success-box"><?= htmlspecialchars($success_message, ENT_QUOTES, 'UTF-8') ?></div>
            <?php endif; ?>

            <form action="/signin" method="POST" class="auth-form">
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(blogium_csrf_token(), ENT_QUOTES, 'UTF-8') ?>">
                <input type="hidden" name="redirect" value="<?= htmlspecialchars($auth_redirect, ENT_QUOTES, 'UTF-8') ?>">
                <input type="hidden" name="scroll" value="<?= $auth_scroll ?>">
                <div class="form-group">
                    <label for="username_or_email">Kullanıcı Adı veya E-posta</label>
                    <input type="text" id="username_or_email" name="username_or_email" autocomplete="username" required>
                </div>
                <div class="form-group">
                    <label for="password">Şifre</label>
                    <input type="password" id="password" name="password" autocomplete="current-password" required>
                </div>
                <div class="options-row">
                    <div class="remember-me">
                        <input type="checkbox" id="remember_me" name="remember_me">
                        <label for="remember_me">Beni Hatırla</label>
                    </div>
                    <a href="/forgot_password" rel="nofollow" class="forgot-link">Şifremi Unuttum</a>
                </div>
                <button type="submit" class="btn-submit">Giriş Yap</button>
            </form>

            <div class="switch-auth">
                Hesabınız yok mu? <a href="<?= htmlspecialchars($signup_href, ENT_QUOTES, 'UTF-8') ?>" rel="nofollow">Hemen Kayıt Olun</a>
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
    .success-box { background: var(--success-surface); color: var(--success-text); border-color: var(--success-border); }
    .form-group { margin-bottom: 20px; }
    .form-group label { display: block; font-size: 14px; font-weight: 600; color: var(--text-main); margin-bottom: 8px; }
    .form-group input { width: 100%; padding: 12px 15px; border: 1px solid var(--border); border-radius: 10px; font-size: 16px; background-color: var(--surface-soft); color: var(--text-main); transition: border-color 0.15s ease, box-shadow 0.15s ease; }
    .form-group input:focus-visible { border-color: var(--link-indigo); outline: 2px solid var(--link-indigo); outline-offset: 2px; }
    .options-row { display: flex; justify-content: space-between; align-items: center; margin-bottom: 25px; font-size: 14px; }
    .remember-me { display: flex; align-items: center; gap: 8px; }
    .remember-me label { margin-bottom: 0; color: var(--text-secondary); }
    .forgot-link { color: var(--link-indigo); text-decoration: none; font-weight: 600; }
    .forgot-link:hover { color: var(--link-hover); text-decoration: underline; }
    .btn-submit { width: 100%; background: linear-gradient(135deg, #4338ca 0%, #6366f1 100%); color: #ffffff; border: none; padding: 14px; border-radius: 10px; font-size: 16px; font-weight: 700; cursor: pointer; transition: transform 0.12s ease, opacity 0.15s ease; }
    .btn-submit:hover { opacity: 0.94; }
    .btn-submit:active { transform: translateY(1px); }
    .switch-auth { text-align: center; margin-top: 30px; padding-top: 20px; border-top: 1px solid var(--border-soft); font-size: 15px; color: var(--text-secondary); }
    .switch-auth a { color: var(--link-indigo); text-decoration: none; font-weight: 700; }
    .switch-auth a:hover { color: var(--link-hover); text-decoration: underline; }
</style>

<?php include __DIR__ . '/includes/footer.php'; ?>
