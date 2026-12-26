<?php
/** Minimal Firebase Cloud Messaging HTTP v1 client, without Google composer SDK. */
function blogium_fcm_access_token(string $credentialPath): ?string {
    if (!is_file($credentialPath) || !is_readable($credentialPath)) return null;
    $sa = json_decode(file_get_contents($credentialPath), true);
    if (!is_array($sa) || empty($sa['private_key']) || empty($sa['client_email'])) return null;
    $now = time();
    $b64 = static fn(string $value): string => rtrim(strtr(base64_encode($value), '+/', '-_'), '=');
    $header = $b64(json_encode(['alg' => 'RS256', 'typ' => 'JWT']));
    $payload = $b64(json_encode(['iss' => $sa['client_email'], 'sub' => $sa['client_email'], 'aud' => 'https://oauth2.googleapis.com/token', 'iat' => $now, 'exp' => $now + 3600, 'scope' => 'https://www.googleapis.com/auth/firebase.messaging']));
    $signed = $header . '.' . $payload;
    $signature = '';
    if (!openssl_sign($signed, $signature, $sa['private_key'], OPENSSL_ALGO_SHA256)) return null;
    $jwt = $signed . '.' . $b64($signature);
    $ch = curl_init('https://oauth2.googleapis.com/token');
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_POST => true, CURLOPT_POSTFIELDS => http_build_query(['grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer', 'assertion' => $jwt]), CURLOPT_TIMEOUT => 25]);
    $body = curl_exec($ch); $code = curl_getinfo($ch, CURLINFO_HTTP_CODE); curl_close($ch);
    if ($body === false || $code !== 200) return null;
    $result = json_decode($body, true);
    return is_string($result['access_token'] ?? null) ? $result['access_token'] : null;
}
function blogium_fcm_send(string $accessToken, string $projectId, array $message): bool {
    $ch = curl_init('https://fcm.googleapis.com/v1/projects/' . rawurlencode($projectId) . '/messages:send');
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_POST => true, CURLOPT_HTTPHEADER => ['Authorization: Bearer ' . $accessToken, 'Content-Type: application/json; charset=utf-8'], CURLOPT_POSTFIELDS => json_encode(['message' => $message], JSON_UNESCAPED_UNICODE), CURLOPT_TIMEOUT => 25]);
    $response = curl_exec($ch); $code = curl_getinfo($ch, CURLINFO_HTTP_CODE); curl_close($ch);
    if ($code !== 200) error_log('FCM request failed, status: ' . (int)$code);
    return $response !== false && $code === 200;
}
