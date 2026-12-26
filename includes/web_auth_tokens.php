<?php
/** Web-only token fingerprints. Android API hashes and token wire format are unchanged. */
function blogium_web_token_key(string $raw): string {
    return 'web:' . hash('sha256', $raw);
}
function blogium_web_token_is_new(string $raw): bool {
    return (bool)preg_match('/^bw1_[a-f0-9]{64}$/D', $raw);
}
function blogium_web_cookie(string $raw, int $expiry): void {
    setcookie('remember_me_token', $raw, [
        'expires' => $expiry, 'path' => '/', 'secure' => true,
        'httponly' => true, 'samesite' => 'Lax'
    ]);
}
function blogium_web_forget_cookie(): void {
    blogium_web_cookie('', time() - 3600);
}
function blogium_web_issue_token(PDO $pdo, int $userId): void {
    $raw = 'bw1_' . bin2hex(random_bytes(32));
    $expires = new DateTimeImmutable('+30 days');
    $query = $pdo->prepare('INSERT INTO auth_tokens (user_id, token, expires) VALUES (?, ?, ?)');
    $query->execute([$userId, blogium_web_token_key($raw), $expires->format('Y-m-d H:i:s')]);
    blogium_web_cookie($raw, $expires->getTimestamp());
}
function blogium_web_revoke_token(PDO $pdo, string $raw): void {
    if (blogium_web_token_is_new($raw)) {
        $stored = blogium_web_token_key($raw);
    } elseif (preg_match('/^[a-f0-9]{64}$/D', $raw)) {
        // One-way backward compatibility for previously issued web remember-me cookies.
        $stored = $raw;
    } else {
        return;
    }
    $query = $pdo->prepare('DELETE FROM auth_tokens WHERE token = ?');
    $query->execute([$stored]);
}
function blogium_web_revoke_user_tokens(PDO $pdo, int $userId): void {
    // Security-critical: revoke web AND Android bearer sessions after a password change.
    $query = $pdo->prepare('DELETE FROM auth_tokens WHERE user_id = ?');
    $query->execute([$userId]);
    blogium_web_forget_cookie();
}
