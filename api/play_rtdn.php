<?php
declare(strict_types=1);
/** Authenticated Google Pub/Sub push endpoint. Never accept anonymous JSON. */
require_once __DIR__.'/security_headers.php';
require_once __DIR__.'/db.php';
require_once __DIR__.'/play_subscription_store.php';
header('Cache-Control: no-store');
function rtdn_reply(int $status): never { http_response_code($status); exit; }
if ($_SERVER['REQUEST_METHOD']!=='POST') rtdn_reply(405);
$audience=play_private_setting('play_pubsub_push_audience','BLOGIUM_PUBSUB_PUSH_AUDIENCE');
$expectedEmail=play_private_setting('play_pubsub_push_service_account','BLOGIUM_PUBSUB_PUSH_SERVICE_ACCOUNT');
if ($audience==='' || $expectedEmail==='') rtdn_reply(503);
if ((int)($_SERVER['CONTENT_LENGTH']??0)>16000) rtdn_reply(413);
$authorization=$_SERVER['HTTP_AUTHORIZATION']??$_SERVER['REDIRECT_HTTP_AUTHORIZATION']??'';
if ($authorization === '' && function_exists('getallheaders')) {
    foreach (getallheaders() as $name=>$value) {
        if (strcasecmp((string)$name,'Authorization')===0) { $authorization=(string)$value; break; }
    }
}
if (!preg_match('/^Bearer ([-_A-Za-z0-9.]{100,6000})$/',$authorization,$matches)) rtdn_reply(401);
// Google's tokeninfo service verifies Google's OIDC JWT signature and validity.
// Strict audience and dedicated push identity checks prevent forged delivery.
[$code,$claims]=play_http('https://oauth2.googleapis.com/tokeninfo?id_token='.rawurlencode($matches[1]));
if ($code!==200 || !is_array($claims) || ($claims['aud']??'')!==$audience ||
    ($claims['email']??'')!==$expectedEmail ||
    !in_array($claims['email_verified']??null,['true',true],true) ||
    !in_array($claims['iss']??'', ['https://accounts.google.com','accounts.google.com'],true)) rtdn_reply(401);
$json=json_decode((string)file_get_contents('php://input'),true);
if (!is_array($json) || !isset($json['message']['data']) || !is_string($json['message']['data'])) rtdn_reply(400);
$decoded=base64_decode($json['message']['data'],true);
$notice=$decoded!==false ? json_decode($decoded,true) : null;
if (!is_array($notice)) rtdn_reply(400);
if (isset($notice['testNotification'])) rtdn_reply(204);
if (($notice['packageName']??'')!==BLOGIUM_PLAY_PACKAGE) rtdn_reply(400);
$purchase=$notice['subscriptionNotification']['purchaseToken']??null;
if (!is_string($purchase)) rtdn_reply(204);
try {
    $result=play_verify_and_store($db,$purchase);
    // A notification for an unknown, unlinked subscription cannot safely choose a user.
    // Its owner must claim it through the authenticated Flutter flow.
    rtdn_reply(204);
} catch (InvalidArgumentException|DomainException $e) {
    error_log('Play RTDN rejected subscription linkage'); rtdn_reply(204);
} catch (Throwable $e) {
    error_log('Play RTDN transient error: '.get_class($e)); rtdn_reply(503);
}
