<?php
declare(strict_types=1);
require_once __DIR__.'/play_verification.php';
/** All time fields in this module are UTC; no client-supplied entitlement values are trusted. */
function play_key(): string {
    $encoded = play_private_setting('play_token_encryption_key','BLOGIUM_PLAY_TOKEN_ENCRYPTION_KEY');
    $key = base64_decode($encoded, true);
    if ($key === false || strlen($key) !== SODIUM_CRYPTO_SECRETBOX_KEYBYTES) {
        throw new RuntimeException('Play token encryption key is not configured');
    }
    return $key;
}
function play_encrypt_token(string $token): string {
    $nonce = random_bytes(SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);
    return base64_encode($nonce.sodium_crypto_secretbox($token, $nonce, play_key()));
}
function play_decrypt_token(string $ciphertext): string {
    $raw = base64_decode($ciphertext, true);
    if (!is_string($raw) || strlen($raw) <= SODIUM_CRYPTO_SECRETBOX_NONCEBYTES) throw new RuntimeException('Invalid ciphertext');
    $nonce = substr($raw, 0, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);
    $decoded = sodium_crypto_secretbox_open(substr($raw,SODIUM_CRYPTO_SECRETBOX_NONCEBYTES), $nonce, play_key());
    if (!is_string($decoded)) throw new RuntimeException('Cannot decrypt purchase token');
    return $decoded;
}
function play_user_obfuscated_id(int $userId): string {
    return hash_hmac('sha256','blogium-play-user:'.$userId,play_key());
}
/** @return array{state:string,expiry:string,base_plan:string,ack:string} */
function play_parse_entitlement(array $resource): array {
    $state = (string)($resource['subscriptionState'] ?? '');
    $expiry = 0;
    $basePlan = '';
    foreach (($resource['lineItems'] ?? []) as $line) {
        if (!is_array($line) || ($line['productId'] ?? null) !== BLOGIUM_PLAY_PRODUCT) continue;
        $time = strtotime((string)($line['expiryTime'] ?? ''));
        $base = (string)($line['offerDetails']['basePlanId'] ?? '');
        if ($time !== false && $time > $expiry && in_array($base,['monthly','yearly'],true)) {
            $expiry=$time; $basePlan=$base;
        }
    }
    // No unknown state may grant entitlement. A canceled subscription is valid until expiry.
    $canGrant = in_array($state, ['SUBSCRIPTION_STATE_ACTIVE',
      'SUBSCRIPTION_STATE_IN_GRACE_PERIOD','SUBSCRIPTION_STATE_CANCELED'],true);
    return ['state'=>$state,'expiry'=>gmdate('Y-m-d H:i:s',max(0,$expiry)),
      'base_plan'=>$basePlan,'ack'=>(string)($resource['acknowledgementState'] ?? ''),
      'entitled'=>$canGrant && $expiry>time() && $basePlan!==''];
}
/**
 * Verify against Google Play every time this is called; require identity binding;
 * transactions + UNIQUE token hash prevent cross-account claims under concurrency.
 * A non-null userId means an authenticated user explicitly submitted this token.
 * null only refreshes tokens already owned by a known user (RTDN/cron).
 */
function play_verify_and_store(PDO $db, string $token, ?int $userId = null): array {
    if (strlen($token)<16 || strlen($token)>4096 || preg_match('/[\x00-\x1F\x7F]/',$token)) {
        throw new InvalidArgumentException('Invalid purchase token');
    }
    $resource = play_subscription_lookup($token);
    if ($resource === null) throw new RuntimeException('Play verification unavailable');
    $parsed = play_parse_entitlement($resource);
    if ($parsed['base_plan'] === '') throw new InvalidArgumentException('Unrecognized product or base plan');
    $hash = hash('sha256',$token);
    $linked = (string)($resource['linkedPurchaseToken'] ?? '');
    $linkedHash = ($linked!=='' && $linked!==$token) ? hash('sha256',$linked) : null;
    $external = (string)($resource['externalAccountIdentifiers']['obfuscatedExternalAccountId'] ?? '');
    $db->beginTransaction();
    try {
        $stmt=$db->prepare('SELECT user_id FROM blogium_play_subscriptions WHERE purchase_token_hash=? FOR UPDATE');
        $stmt->execute([$hash]); $owner=$stmt->fetchColumn();
        $oldOwner=false;
        if ($linkedHash!==null) {
            $stmt->execute([$linkedHash]); $oldOwner=$stmt->fetchColumn();
        }
        if ($owner !== false && $oldOwner !== false && (int)$owner !== (int)$oldOwner) {
            throw new DomainException('Conflicting purchase owners');
        }
        if ($userId === null) {
            $userId = $owner !== false ? (int)$owner : ($oldOwner !== false ? (int)$oldOwner : null);
            if ($userId === null) { $db->rollBack(); return ['unlinked'=>true,'premium'=>false]; }
        } elseif (($owner !== false && (int)$owner !== $userId) ||
                  ($oldOwner !== false && (int)$oldOwner !== $userId)) {
            throw new DomainException('Purchase belongs to a different account');
        }
        if ($external !== '' && !hash_equals(play_user_obfuscated_id($userId),$external)) {
            throw new DomainException('Google Play account binding mismatch');
        }
        // Lock the account row; concurrent requests for the same user serialize.
        $lock=$db->prepare('SELECT id FROM blog_users WHERE id=? FOR UPDATE');
        $lock->execute([$userId]);
        if ($lock->fetchColumn()===false) throw new DomainException('Account missing');
        // Fail closed for unacknowledged purchases. Only server acknowledges purchases.
        $ack = $parsed['ack'];
        if ($ack === 'ACKNOWLEDGEMENT_STATE_PENDING' && $parsed['entitled']) {
            if (play_acknowledge_subscription($token)) $ack='ACKNOWLEDGEMENT_STATE_ACKNOWLEDGED';
        }
        $cipher = play_encrypt_token($token);
        $put=$db->prepare('INSERT INTO blogium_play_subscriptions
            (user_id,product_id,base_plan_id,purchase_token_hash,purchase_token_ciphertext,
             subscription_state,acknowledgement_state,expires_at,last_verified_at,created_at,updated_at)
            VALUES (?,?,?,?,?,?,?,?,UTC_TIMESTAMP(),UTC_TIMESTAMP(),UTC_TIMESTAMP())
            ON DUPLICATE KEY UPDATE
             base_plan_id=VALUES(base_plan_id), subscription_state=VALUES(subscription_state),
             acknowledgement_state=VALUES(acknowledgement_state), expires_at=VALUES(expires_at),
             last_verified_at=UTC_TIMESTAMP(),updated_at=UTC_TIMESTAMP()');
        $put->execute([$userId,BLOGIUM_PLAY_PRODUCT,$parsed['base_plan'],$hash,$cipher,
            $parsed['state'],$ack,$parsed['expiry']]);
        $db->commit();
        return ['premium'=>$parsed['entitled'] && $ack === 'ACKNOWLEDGEMENT_STATE_ACKNOWLEDGED',
          'base_plan_id'=>$parsed['base_plan'],'state'=>$parsed['state'],
          'expires_at'=>str_replace(' ','T',$parsed['expiry']).'Z',
          'acknowledged'=>$ack === 'ACKNOWLEDGEMENT_STATE_ACKNOWLEDGED'];
    } catch (Throwable $e) {
        if ($db->inTransaction()) $db->rollBack();
        throw $e;
    }
}
function play_subscription_status(PDO $db, int $userId): array {
    $query=$db->prepare('SELECT purchase_token_ciphertext, last_verified_at FROM blogium_play_subscriptions
        WHERE user_id=? ORDER BY last_verified_at ASC LIMIT 20');
    $query->execute([$userId]); $rows=$query->fetchAll(PDO::FETCH_ASSOC);
    $now=time();
    foreach ($rows as $row) {
        $last=strtotime(($row['last_verified_at'] ?? '').' UTC');
        if ($last===false || $last>$now-300) continue;
        try { play_verify_and_store($db,play_decrypt_token((string)$row['purchase_token_ciphertext'])); }
        catch (DomainException $e) { error_log('Play status ownership mismatch'); }
        catch (Throwable $e) { error_log('Play status verification unavailable'); }
    }
    $status=$db->prepare("SELECT base_plan_id, expires_at, last_verified_at FROM blogium_play_subscriptions
      WHERE user_id=? AND product_id=? AND subscription_state IN
        ('SUBSCRIPTION_STATE_ACTIVE','SUBSCRIPTION_STATE_CANCELED','SUBSCRIPTION_STATE_IN_GRACE_PERIOD')
        AND acknowledgement_state='ACKNOWLEDGEMENT_STATE_ACKNOWLEDGED'
        AND expires_at > UTC_TIMESTAMP() AND last_verified_at > DATE_SUB(UTC_TIMESTAMP(), INTERVAL 20 MINUTE)
      ORDER BY expires_at DESC LIMIT 1");
    $status->execute([$userId,BLOGIUM_PLAY_PRODUCT]); $active=$status->fetch(PDO::FETCH_ASSOC);
    return ['premium'=>$active!==false,'product_id'=>$active?BLOGIUM_PLAY_PRODUCT:null,
      'base_plan_id'=>$active?$active['base_plan_id']:null,
      'expires_at'=>$active?str_replace(' ','T',$active['expires_at']).'Z':null];
}
