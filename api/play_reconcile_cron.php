<?php
declare(strict_types=1);
// CLI ONLY. Configure a cron every 10-15 minutes, no HTTP secret or public URL.
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require_once __DIR__.'/db.php';
require_once __DIR__.'/play_subscription_store.php';
$jobs=$db->query('SELECT purchase_token_ciphertext FROM blogium_play_subscriptions
  WHERE last_verified_at < DATE_SUB(UTC_TIMESTAMP(), INTERVAL 10 MINUTE)
  ORDER BY last_verified_at ASC LIMIT 50')->fetchAll(PDO::FETCH_ASSOC);
$good=0;$failed=0;
foreach ($jobs as $row) {
    try {
        $purchase=play_decrypt_token((string)$row['purchase_token_ciphertext']);
        play_verify_and_store($db,$purchase);
        $good++;
    } catch (Throwable $e) { $failed++; error_log('Play cron refresh error: '.get_class($e)); }
}
fwrite(STDOUT,"Play billing sync: verified=$good failed=$failed\n");
