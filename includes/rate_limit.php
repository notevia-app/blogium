<?php
/** Basic per-client throttling; shared tmp filesystem required for multi-worker consistency. */
function blogium_rate_allow(string $scope, int $maximum, int $windowSeconds): bool {
    $base = sys_get_temp_dir() . '/blogium-ratelimit-';
    $file = $base . hash('sha256', $scope);
    $handle = @fopen($file, 'c+');
    if (!$handle) { error_log('Rate limiter storage unavailable'); return false; }
    @chmod($file, 0600);
    try {
        if (!flock($handle, LOCK_EX)) return false;
        $raw = stream_get_contents($handle);
        $state = json_decode($raw ?: '', true);
        $now = time();
        if (!is_array($state) || ($state['start'] ?? 0) + $windowSeconds <= $now) $state = ['start' => $now, 'hits' => 0];
        $allowed = $state['hits'] < $maximum;
        if ($allowed) {
            $state['hits']++;
            rewind($handle);
            ftruncate($handle, 0);
            fwrite($handle, json_encode($state));
            fflush($handle);
        }
        flock($handle, LOCK_UN);
        return $allowed;
    } finally { fclose($handle); }
}
function blogium_rate_or_429(string $scope, int $maximum, int $windowSeconds): void {
    $ip = $_SERVER['REMOTE_ADDR'] ?? 'unknown';
    if (!blogium_rate_allow($scope . '|' . $ip, $maximum, $windowSeconds)) {
        http_response_code(429);
        header('Content-Type: application/json; charset=utf-8');
        header('Retry-After: ' . (string)$windowSeconds);
        echo json_encode(['status' => 'error', 'message' => 'Çok fazla deneme. Lütfen daha sonra tekrar deneyin.'], JSON_UNESCAPED_UNICODE);
        exit;
    }
}
