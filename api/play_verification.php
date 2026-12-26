<?php
declare(strict_types=1);
/** Google Play Publisher calls. Service account JSON must remain outside public_html. */
const BLOGIUM_PLAY_PACKAGE = 'com.blogium.app';
const BLOGIUM_PLAY_PRODUCT = 'blogium_plus';
/** Reuse the site's private configuration outside the public document root. */
function play_private_setting(string $configKey, string $envKey): string {
    $environment = getenv($envKey);
    if (is_string($environment) && $environment !== '') return $environment;
    static $config = null;
    if ($config === null) {
        $file = dirname(__DIR__, 2).'/blogium-config.php';
        try { $read = is_readable($file) ? require $file : []; }
        catch (Throwable $e) { $read = []; }
        $config = is_array($read) ? $read : [];
    }
    return isset($config[$configKey]) && is_string($config[$configKey]) ? $config[$configKey] : '';
}
function play_http(string $url, string $method = 'GET', ?string $bearer = null, ?string $body = null): array {
    $ch = curl_init($url);
    if ($ch === false) return [0, null];
    $headers = ['Accept: application/json'];
    if ($bearer !== null) $headers[] = 'Authorization: Bearer '.$bearer;
    if ($body !== null) $headers[] = 'Content-Type: application/json';
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_FOLLOWLOCATION => false,
        CURLOPT_CONNECTTIMEOUT => 4, CURLOPT_TIMEOUT => 13, CURLOPT_HTTPHEADER => $headers,
        CURLOPT_SSL_VERIFYPEER => true, CURLOPT_SSL_VERIFYHOST => 2,
        CURLOPT_CUSTOMREQUEST => $method, CURLOPT_MAXREDIRS => 0]);
    if ($body !== null) curl_setopt($ch, CURLOPT_POSTFIELDS, $body);
    $raw = curl_exec($ch);
    $code = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
    curl_close($ch);
    if ($raw === false || !is_string($raw) || strlen($raw) > 1048576) return [0, null];
    return [$code, json_decode($raw, true)];
}
function play_access_token(): ?string {
    static $cached = null;
    static $expires = 0;
    if ($cached !== null && $expires > time()) return $cached;
    $path = play_private_setting('play_service_account_file','BLOGIUM_PLAY_SERVICE_ACCOUNT_FILE');
    $real = $path === '' ? false : realpath($path);
    if ($real === false || str_contains(str_replace('\\','/',$real), '/public_html/') || !is_readable($real)) return null;
    $creds = json_decode((string)file_get_contents($real), true);
    if (!is_array($creds) || empty($creds['private_key']) || empty($creds['client_email'])) return null;
    $enc = static fn(string $text): string => rtrim(strtr(base64_encode($text), '+/', '-_'), '=');
    $now = time();
    $head = $enc('{"alg":"RS256","typ":"JWT"}');
    $claim = $enc((string)json_encode(['iss'=>$creds['client_email'],
        'scope'=>'https://www.googleapis.com/auth/androidpublisher',
        'aud'=>'https://oauth2.googleapis.com/token','iat'=>$now,'exp'=>$now+3000]));
    $unsigned = $head.'.'.$claim;
    if (!openssl_sign($unsigned, $sig, $creds['private_key'], OPENSSL_ALGO_SHA256)) return null;
    $ch = curl_init('https://oauth2.googleapis.com/token');
    if ($ch === false) return null;
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER=>true, CURLOPT_FOLLOWLOCATION=>false,
        CURLOPT_CONNECTTIMEOUT=>4,CURLOPT_TIMEOUT=>13,CURLOPT_SSL_VERIFYPEER=>true,
        CURLOPT_SSL_VERIFYHOST=>2,CURLOPT_POST=>true,
        CURLOPT_POSTFIELDS=>http_build_query(['grant_type'=>'urn:ietf:params:oauth:grant-type:jwt-bearer',
            'assertion'=>$unsigned.'.'.$enc($sig)])]);
    $raw = curl_exec($ch); $status = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE); curl_close($ch);
    $decoded = is_string($raw) ? json_decode($raw,true) : null;
    if ($status === 200 && is_string($decoded['access_token'] ?? null)) {
        $cached = $decoded['access_token'];
        $expires = time() + max(60, min(3000, (int)($decoded['expires_in'] ?? 3000) - 120));
        return $cached;
    }
    return null;
}
function play_subscription_lookup(string $token): ?array {
    $access = play_access_token(); if ($access === null) return null;
    [$http,$result] = play_http('https://androidpublisher.googleapis.com/androidpublisher/v3/applications/'
        .BLOGIUM_PLAY_PACKAGE.'/purchases/subscriptionsv2/tokens/'.rawurlencode($token), 'GET', $access);
    if ($http !== 200 || !is_array($result)) return null;
    return $result;
}
function play_acknowledge_subscription(string $token): bool {
    $access = play_access_token(); if ($access === null) return false;
    $url = 'https://androidpublisher.googleapis.com/androidpublisher/v3/applications/'
        .BLOGIUM_PLAY_PACKAGE.'/purchases/subscriptions/'.BLOGIUM_PLAY_PRODUCT
        .'/tokens/'.rawurlencode($token).':acknowledge';
    [$http,] = play_http($url,'POST',$access,'{}');
    return $http >= 200 && $http < 300;
}
