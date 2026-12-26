<?php
/**
 * Blogium post-view de-duplication.
 * Each signed-in account (or unauthenticated IP + user agent) counts at most
 * once per article per 30 minutes. Works across rapid app exits/reopens.
 * Uses a file lock to avoid duplicate increments under concurrent requests.
 * For multi-server hosting, move this to shared Redis using atomic SET NX EX.
 */
function blogiumRecordPostView(PDO $db, int $postId, ?int $userId): bool {
    $identity = $userId !== null
        ? 'user:' . $userId
        : 'guest:' . ($_SERVER['REMOTE_ADDR'] ?? '') . '|' .
          substr((string)($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 200);
    $key = hash('sha256', 'blogium-view-v1|' . $postId . '|' . $identity);
    $dir = __DIR__ . '/cache/views';
    if (!is_dir($dir) && !@mkdir($dir, 0700, true) && !is_dir($dir)) {
        error_log('Blogium: view throttle cache is not writable');
        return false; // Fail closed: do not inflate views when lock is unavailable.
    }
    $file = $dir . '/' . $key . '.view';
    $fh = @fopen($file, 'c+');
    if ($fh === false) { error_log('Blogium: view counter lock open failed'); return false; }
    try {
        if (!flock($fh, LOCK_EX)) return false;
        rewind($fh);
        $last = (int)trim((string)stream_get_contents($fh));
        $now = time();
        if ($last > 0 && $now - $last < 1800) return false;
        $stmt = $db->prepare('UPDATE posts SET views = views + 1, view_count = view_count + 1 WHERE id = :id');
        $stmt->execute([':id' => $postId]);
        if (!$stmt->rowCount()) return false;
        rewind($fh);
        ftruncate($fh, 0);
        fwrite($fh, (string)$now);
        fflush($fh);
        return true;
    } finally {
        flock($fh, LOCK_UN);
        fclose($fh);
    }
}
