<?php
// verify_email.php

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
require_once __DIR__ . '/includes/auth_return.php';
$auth_redirect = blogium_auth_safe_redirect($_GET['redirect'] ?? '/');
$auth_scroll = blogium_auth_scroll($_GET['scroll'] ?? 0);
$auth_query = blogium_auth_query($auth_redirect, $auth_scroll);
require_once __DIR__ . '/adminpanel/includes/db.php';

$message = '';
$is_success = false;
$token = $_GET['token'] ?? '';

if (empty($token)) {
    $message = "Geçersiz doğrulama bağlantısı.";
} else {
    try {
        // Token'a sahip, süresi dolmamış ve henüz doğrulanmamış kullanıcıyı bul
        $stmt = $pdo->prepare(
            "SELECT id FROM blog_users 
             WHERE verification_token = ? AND verification_token_expiry > NOW() AND email_verified = 0 
             LIMIT 1"
        );
        $stmt->execute([$token]);
        $user = $stmt->fetch(PDO::FETCH_ASSOC);

        if ($user) {
            // Kullanıcıyı doğrulanmış olarak işaretle ve token'ı temizle
            $update_stmt = $pdo->prepare(
                "UPDATE blog_users 
                 SET email_verified = 1, verification_token = NULL, verification_token_expiry = NULL 
                 WHERE id = ?"
            );
            $update_stmt->execute([$user['id']]);

            $is_success = true;
            $message = "Hesabınız başarıyla doğrulandı! Artık giriş yapabilirsiniz.";
        } else {
            $message = "Bu doğrulama bağlantısı geçersiz veya süresi dolmuş. Lütfen tekrar kayıt olmayı deneyin.";
        }
    } catch (PDOException $e) {
        error_log("Email verification error: " . $e->getMessage());
        $message = "Doğrulama sırasında bir veritabanı hatası oluştu.";
    }
}

$page_robots = 'noindex, nofollow';
$page_title = 'Hesap Doğrulama';
include __DIR__ . '/includes/header.php';
?>

<main class="auth-page">
    <div class="auth-container">
        <div class="auth-card">
            <h1 class="auth-title">Hesap Doğrulama</h1>
            <div class="<?= $is_success ? 'success-box' : 'error-box' ?>" style="margin-top: 20px;">
                <?= $message ?>
            </div>
            <?php if ($is_success): ?>
            <div class="switch-auth" style="border-top: none; padding-top: 20px;">
                <a href="/signin.php?<?= htmlspecialchars($auth_query, ENT_QUOTES, 'UTF-8') ?>" class="btn-submit" style="text-decoration:none;">Giriş Yap</a>
            </div>
            <?php endif; ?>
        </div>
    </div>
</main>

<!-- Stiller signin.php sayfanızla aynı olmalı -->
<style>
    /* Temel Stiller */
    .auth-page { 
        display: flex; 
        align-items: center; 
        justify-content: center; 
        min-height: 80vh; 
        background-color: var(--page-bg); 
        padding: 40px 20px; 
        box-sizing: border-box;
    }
    .auth-container { 
        width: 100%; 
        max-width: 450px; 
        box-sizing: border-box;
    }
    .auth-card { 
        background-color: var(--surface); 
        padding: 40px; 
        border-radius: 16px; 
        box-shadow: 0 10px 25px rgba(0, 0, 0, 0.07); 
        box-sizing: border-box; /* Genişlik hesaplamasını düzeltir */
        width: 100%;
    }
    .auth-title { 
        text-align: center; 
        font-size: 28px; 
        font-weight: 700; 
        color: var(--text-heading); 
        margin: 0; 
    }
    .error-box, .success-box { 
        padding: 15px; 
        border-radius: 8px; 
        margin-bottom: 20px; 
        text-align: center; 
        border: 1px solid transparent; 
        box-sizing: border-box;
    }
    .error-box { background: var(--danger-surface); color: var(--danger-text); border-color: var(--danger-border); }
    .success-box { background: var(--success-surface); color: var(--success-text); border-color: var(--success-border); }
    .btn-submit { 
        display: block; 
        width: 100%; 
        background: linear-gradient(135deg, #667eea 0%, #764ba2 100%); 
        color: white; 
        border: none; 
        padding: 14px; 
        border-radius: 8px; 
        font-size: 16px; 
        font-weight: 600; 
        cursor: pointer; 
        box-sizing: border-box; /* Butonun dışarı taşmasını engeller */
        text-align: center;
    }
    .switch-auth { 
        text-align: center; 
        margin-top: 30px; 
        padding-top: 20px; 
        border-top: 1px solid var(--border-soft); 
        font-size: 15px; 
    }

    /* Mobil Cihazlar İçin Responsive (Duyarlı) Tasarım Ayarları */
    @media (max-width: 480px) {
        .auth-page {
            padding: 20px 15px; /* Sayfa kenar boşluklarını azalt */
        }
        .auth-card {
            padding: 25px 20px; /* Kartın iç boşluğunu daralt */
        }
        .auth-title {
            font-size: 24px; /* Mobilde başlığı biraz küçült */
        }
    }
</style>

<?php include __DIR__ . '/includes/footer.php'; ?>