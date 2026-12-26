<?php
/** Blogium web authentication: hashed rotating remember-me tokens, password-bound sessions. */
if (session_status() === PHP_SESSION_NONE) {
    ini_set('session.use_strict_mode', '1');
    ini_set('session.cookie_httponly', '1');
    ini_set('session.cookie_samesite', 'Lax');
    if (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ini_set('session.cookie_secure', '1');
    session_start();
}
require_once __DIR__ . '/adminpanel/includes/db.php';
require_once __DIR__ . '/includes/web_auth_tokens.php';

// The verifier detects password changes made on another device, including mobile.
if (isset($_SESSION['user_id'])) {
    try {
        $check = $pdo->prepare('SELECT password FROM blog_users WHERE id = ? LIMIT 1');
        $check->execute([$_SESSION['user_id']]);
        $passwordHash = $check->fetchColumn();
        $expected = is_string($passwordHash) ? hash('sha256', $passwordHash) : '';
        if ($expected === '' || (!empty($_SESSION['blogium_pass_stamp'])
            && !hash_equals((string)$_SESSION['blogium_pass_stamp'], $expected))) {
            // Password changed: reject the old PHP session AND its remember-me cookie.
            unset($_SESSION['user_id'], $_SESSION['username'], $_SESSION['email'], $_SESSION['blogium_pass_stamp']);
            blogium_web_forget_cookie();
            unset($_COOKIE['remember_me_token']);
        } elseif (empty($_SESSION['blogium_pass_stamp'])) {
            // Existing pre-upgrade PHP sessions need revalidation via a remember cookie.
            // This migrates legitimate old web cookies instead of silently breaking them.
            unset($_SESSION['user_id'], $_SESSION['username'], $_SESSION['email']);
        }
    } catch (Throwable $e) {
        error_log('Authentication session check failed: ' . $e->getMessage());
        // Do not silently keep a session whose integrity cannot be verified.
        unset($_SESSION['user_id'], $_SESSION['username'], $_SESSION['email'], $_SESSION['blogium_pass_stamp']);
    }
}

if (!isset($_SESSION['user_id']) && !empty($_COOKIE['remember_me_token'])) {
    $raw = (string)$_COOKIE['remember_me_token'];
    if (blogium_web_token_is_new($raw) || preg_match('/^[a-f0-9]{64}$/D', $raw)) {
        try {
            $stored = blogium_web_token_is_new($raw) ? blogium_web_token_key($raw) : $raw;
            $stmt = $pdo->prepare('SELECT t.id, u.id AS user_id, u.username, u.email, u.password
                FROM auth_tokens t JOIN blog_users u ON u.id = t.user_id
                WHERE t.token = ? AND t.expires > NOW() LIMIT 1');
            $stmt->execute([$stored]);
            $user = $stmt->fetch(PDO::FETCH_ASSOC);
            if ($user) {
                // Rotate every time a cookie is used to create a new PHP session;
                // migrate legacy plaintext web tokens in the same operation.
                $fresh = 'bw1_' . bin2hex(random_bytes(32));
                $expires = new DateTimeImmutable('+30 days');
                $rotate = $pdo->prepare('UPDATE auth_tokens SET token = ?, expires = ? WHERE id = ? AND token = ?');
                $rotate->execute([blogium_web_token_key($fresh), $expires->format('Y-m-d H:i:s'), $user['id'], $stored]);
                if ($rotate->rowCount() === 1) {
                    session_regenerate_id(true);
                    $_SESSION['user_id'] = (int)$user['user_id'];
                    $_SESSION['username'] = $user['username'];
                    $_SESSION['email'] = $user['email'];
                    $_SESSION['blogium_pass_stamp'] = hash('sha256', (string)$user['password']);
                    blogium_web_cookie($fresh, $expires->getTimestamp());
                } else {
                    blogium_web_forget_cookie();
                }
            } else {
                blogium_web_forget_cookie();
            }
        } catch (Throwable $e) {
            error_log('Web remember-me error: ' . $e->getMessage());
            blogium_web_forget_cookie();
        }
    } else {
        blogium_web_forget_cookie();
    }
}
