<?php
/** Shared notification function; requires a private service-account JSON. */
require_once __DIR__ . '/db.php';
require_once dirname(__DIR__) . '/includes/fcm_client.php';
if (!function_exists('sendNotificationToAll')) {
    function sendNotificationToAll($title, $body, $post_id): string {
        global $db;
        // Optional durable asynchronous queue; enable only AFTER the SQL migration
        // and private CLI worker cron have been installed.
        if (getenv('BLOGIUM_FCM_ASYNC_QUEUE') === '1' && PHP_SAPI !== 'cli') {
            try {
                $key = hash('sha256', (string)$post_id . '|' . (string)$title . '|' . (string)$body);
                $q = $db->prepare('INSERT IGNORE INTO app_notification_jobs
                    (dedupe_key,post_id,title,body) VALUES (:key,:post_id,:title,:body)');
                $q->execute([':key'=>$key, ':post_id'=>(int)$post_id,
                    ':title'=>(string)$title, ':body'=>(string)$body]);
                return 'FCM bildirimi sıraya alındı.';
            } catch (Throwable $e) {
                error_log('FCM queue unavailable, synchronous fallback');
                // No lost notifications if queue/table is misconfigured.
            }
        }
        $keyFile = '/home/blo3e2mnet/service-account-key.json';
        if (!is_file($keyFile)) return 'FCM yapılandırılmamış.';
        $accessToken = blogium_fcm_access_token($keyFile);
        if (!$accessToken) return 'FCM kimlik doğrulaması başarısız.';
        $cover = null;
        $coverQuery = $db->prepare('SELECT image_url FROM posts WHERE id = :id LIMIT 1');
        $coverQuery->execute([':id' => (int)$post_id]);
        $source = $coverQuery->fetchColumn();
        if (is_string($source) && str_starts_with(ltrim($source,'/'), 'assets/post_images/')) {
            $cover = 'https://blogium.net/api/image.php?'.http_build_query([
                'src' => ltrim($source, '/'), 'w'=>750, 'q'=>80]);
        }
        $stmt = $db->query('SELECT token FROM fcm_tokens');
        $tokens = $stmt->fetchAll(PDO::FETCH_COLUMN);
        $success = $fail = 0;
        foreach ($tokens as $token) {
            if (!is_string($token) || $token === '') continue;
            $message = [
                'token' => $token,
                'notification' => ['title' => (string)$title, 'body' => (string)$body],
                'android' => [
                    'priority' => 'HIGH',
                    'notification' => array_filter([
                        'channel_id' => 'blogium_posts', 'image' => $cover,
                        'default_vibrate_timings' => true,
                    ], static fn($v) => $v !== null),
                ],
                'data' => [
                    'post_id' => (string)$post_id,
                    'click_action' => 'FLUTTER_NOTIFICATION_CLICK',
                    'image' => $cover ?? '',
                ],
            ];
            if (blogium_fcm_send($accessToken, 'blogiumapp-cd5d9', $message)) $success++; else $fail++;
        }
        return "FCM: başarılı {$success}, başarısız {$fail}";
    }
}
