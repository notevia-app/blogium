<?php
/** Run by a PRIVATE cron command, never from the web:
 * cd /path/to/public_html && /usr/local/bin/php api/notification_worker.php
 */
if (PHP_SAPI !== 'cli') { http_response_code(403); exit; }
require_once __DIR__ . '/send_notification.php';
$processed = 0;
while ($processed++ < 12) {
    try {
        $db->beginTransaction();
        // Safe under concurrent workers; no extra queues or services needed.
        $job = $db->query("SELECT id,post_id,title,body,attempts FROM app_notification_jobs
            WHERE ((status='pending' AND available_at <= NOW()) OR
                (status='running' AND claimed_at < DATE_SUB(NOW(), INTERVAL 15 MINUTE)))
            ORDER BY id LIMIT 1 FOR UPDATE SKIP LOCKED")->fetch(PDO::FETCH_ASSOC);
        if (!$job) { $db->commit(); break; }
        $update = $db->prepare("UPDATE app_notification_jobs SET status='running',claimed_at=NOW(),attempts=attempts+1
            WHERE id = :id");
        $update->execute([':id'=>$job['id']]);
        $db->commit();
    } catch (Throwable $e) {
        if ($db->inTransaction()) $db->rollBack();
        error_log('FCM background queue claiming failed');
        break;
    }
    try {
        // CLI mode never requeues, even when BLOGIUM_FCM_ASYNC_QUEUE=1.
        $result = sendNotificationToAll($job['title'], $job['body'], (int)$job['post_id']);
        if (!str_starts_with($result, 'FCM:')) throw new RuntimeException('FCM transport not configured');
        $done = $db->prepare("UPDATE app_notification_jobs SET status=:status,last_error=:error WHERE id=:id");
        $partiallyFailed = preg_match('/başarısız ([1-9][0-9]*)/u', $result) === 1;
        $done->execute([':id'=>$job['id'],
            ':status'=>$partiallyFailed ? 'partial' : 'done',
            ':error'=>$partiallyFailed ? 'Some FCM tokens failed; inspect server logs.' : null]);
    } catch (Throwable $e) {
        $attempt = (int)$job['attempts']+1;
        $retry = $attempt < 4 ? 'pending' : 'failed';
        $delay = min(3600, (int)pow(2,$attempt)*60);
        $update = $db->prepare('UPDATE app_notification_jobs
            SET status=:status,available_at=DATE_ADD(NOW(), INTERVAL :delay SECOND),
                last_error=:message WHERE id=:id');
        $update->bindValue(':status',$retry);
        $update->bindValue(':delay',$delay,PDO::PARAM_INT);
        $update->bindValue(':message','FCM delivery failed');
        $update->bindValue(':id',$job['id'],PDO::PARAM_INT);
        $update->execute();
    }
}
