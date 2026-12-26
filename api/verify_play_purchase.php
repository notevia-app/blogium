<?php
declare(strict_types=1);
require_once __DIR__.'/security_headers.php';
header('Cache-Control: no-store');
require_once __DIR__.'/premium_helpers.php';
require_once __DIR__.'/play_subscription_store.php';
require_once __DIR__.'/request_throttle.php';
if ($_SERVER['REQUEST_METHOD'] !== 'POST') premium_reply(405,['status'=>'error','message'=>'Yöntem desteklenmiyor.']);
$userId=premium_user_id($db);
if ($userId<1) premium_reply(401,['status'=>'error','message'=>'Oturum geçersiz.']);
blogium_rate_or_429('play-verify-'.$userId,15,600);
if (isset($_SERVER['CONTENT_LENGTH']) && (int)$_SERVER['CONTENT_LENGTH']>8192)
    premium_reply(413,['status'=>'error','message'=>'İstek çok büyük.']);
$data=json_decode((string)file_get_contents('php://input'),true);
$token=$data['purchase_token']??null;
$product=$data['product_id']??null;
if (!is_array($data) || $product!==BLOGIUM_PLAY_PRODUCT || !is_string($token))
    premium_reply(422,['status'=>'error','message'=>'Ürün veya satın alma bilgisi hatalı.']);
try {
    $result=play_verify_and_store($db,$token,$userId);
    if (empty($result['premium'])) premium_reply(409,['status'=>'error',
      'message'=>'Satın alma henüz etkin veya onaylanmış değil. Daha sonra tekrar deneyin.']);
    premium_reply(200,['status'=>'success']+$result);
} catch (InvalidArgumentException|DomainException $e) {
    premium_reply(409,['status'=>'error','message'=>'Satın alma bu hesaba bağlanamıyor veya geçerli değil.']);
} catch (Throwable $e) {
    error_log('Play purchase verification failed: '.get_class($e));
    premium_reply(503,['status'=>'error','message'=>'Google Play doğrulaması şu anda tamamlanamıyor.']);
}
