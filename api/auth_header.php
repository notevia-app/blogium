<?php
/** Authorization: Bearer token for native app. Legacy query tokens disabled by default. */
function blogiumRequestToken(): ?string {
    $header = $_SERVER['HTTP_AUTHORIZATION'] ?? $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? '';
    if (preg_match('/^Bearer\s+([A-Za-z0-9._~-]{16,512})$/i', trim($header), $match)) {
        return $match[1];
    }
    if (function_exists('getallheaders')) {
        foreach (getallheaders() as $name => $value) {
            if (strcasecmp((string)$name, 'Authorization') === 0 &&
                preg_match('/^Bearer\s+([A-Za-z0-9._~-]{16,512})$/i', trim((string)$value), $match)) {
                return $match[1];
            }
        }
    }
    // Tokens in URLs leak via access logs and shared URLs. Legacy mode is opt-in only.
    if (getenv('BLOGIUM_LEGACY_QUERY_TOKEN') === '1') {
        $legacy = $_GET['token'] ?? null;
        return is_string($legacy) && preg_match('/^[A-Za-z0-9._~-]{16,512}$/', $legacy) ? $legacy : null;
    }
    return null;
}

/** Only a SHA-256 fingerprint is persisted in the database. */
function blogiumTokenHash(string $raw): string {
    return hash('sha256', $raw);
}
