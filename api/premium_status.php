<?php
declare(strict_types=1);
require_once __DIR__.'/security_headers.php';
header('Cache-Control: private, no-store');
require_once __DIR__.'/premium_helpers.php';
require_once __DIR__.'/play_subscription_store.php';
if ($_SERVER['REQUEST_METHOD'] !== 'GET') premium_reply(405,['status'=>'error','message'=>'Yöntem desteklenmiyor.']);
$userId=premium_user_id($db);
if ($userId<1) premium_reply(401,['status'=>'error','message'=>'Oturum geçersiz.']);
try { premium_reply(200,['status'=>'success']+play_subscription_status($db,$userId)); }
catch (Throwable $e) {
    error_log('Premium status failed: '.get_class($e));
    premium_reply(503,['status'=>'error','message'=>'Premium durumu kontrol edilemedi.']);
}
