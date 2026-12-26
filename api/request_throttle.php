<?php
/** Cross-request rate limiting for mutation endpoints on shared PHP hosting. */
function blogiumThrottle(string $action, int $limit, int $windowSeconds = 60): void {
    $ip = (string)($_SERVER['REMOTE_ADDR'] ?? 'unknown');
    $path = sys_get_temp_dir() . '/blogium_ratelimit_' . hash('sha256', $action . '|' . $ip);
    $handle = @fopen($path, 'c+');
    if (!$handle) return; // Prefer availability over failing legitimate requests.
    if (!flock($handle, LOCK_EX)) { fclose($handle); return; }
    $raw = stream_get_contents($handle);
    $state = json_decode($raw ?: '', true);
    $now = time();
    if (!is_array($state) || ($state['start'] ?? 0) < $now - $windowSeconds) {
        $state = ['start' => $now, 'count' => 0];
    }
    $state['count']++;
    ftruncate($handle, 0);
    rewind($handle);
    fwrite($handle, json_encode($state));
    fflush($handle);
    flock($handle, LOCK_UN);
    fclose($handle);
    if ($state['count'] > $limit) {
        // Avoid logging sensitive addresses, emails, or token data.
        error_log('Blogium suspicious activity: rate-limit key=' .
            substr(hash('sha256', $action), 0, 16) . ', ip_hash=' .
            substr(hash('sha256', $ip), 0, 16));
        http_response_code(429);
        header('Retry-After: ' . max(1, $windowSeconds - ($now - $state['start'])));
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['status' => 'error', 'message' => 'Çok fazla istek. Lütfen biraz sonra tekrar deneyin.']);
        exit;
    }
}

/** Local compatibility function for the existing login/registration limits. */
function blogium_rate_or_429(string $key, int $limit, int $windowSeconds): void {
    blogiumThrottle($key, $limit, $windowSeconds);
}
