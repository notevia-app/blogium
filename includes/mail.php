<?php

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;

require_once __DIR__ . '/phpmailer/PHPMailer.php';
require_once __DIR__ . '/phpmailer/SMTP.php';
require_once __DIR__ . '/phpmailer/Exception.php';

/**
 * Sitedeki tüm e-postaları göndermek için genel bir fonksiyon.
 * @param string $to_email Alıcının e-posta adresi.
 * @param string $subject E-postanın konusu.
 * @param string $body E-postanın HTML içeriği.
 * @return bool Gönderim başarılıysa true, değilse false döner.
 */
function send_email($to_email, $subject, $body, $reply_to = null) {
    $mail = new PHPMailer(true);

    try {
        // --- HATA AYIKLAMAYI GEÇİCİ OLARAK BURAYA EKLEYEBİLİRSİNİZ ---
        //$mail->SMTPDebug = PHPMailer::DEBUG_SERVER; 

        // Sunucu ayarları
        $mail->isSMTP();
        $mail->Host       = 'smtp.turkticaret.net';
        $mail->SMTPAuth   = true;
        $mail->Username   = 'no-reply@blogium.net';
        // SMTP parolası yalnızca public_html dışındaki özel yapılandırmada bulunur.
        $private = require '/home/blo3e2mnet/blogium-config.php';
        $mail->Password = getenv('BLOGIUM_SMTP_PASSWORD') ?: ($private['smtp_password'] ?? '');
        if ($mail->Password === '') { throw new \RuntimeException('SMTP password not configured'); }
        $mail->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS; // 'tls' yerine bu sabiti kullanmak daha iyidir.
        $mail->Port       = 587;
        
        $mail->CharSet = 'UTF-8';

        // Gönderen ve Alıcı
        $mail->setFrom('no-reply@blogium.net', 'Blogium');
        $mail->addAddress($to_email);
        if (is_string($reply_to) && filter_var($reply_to, FILTER_VALIDATE_EMAIL)) {
            $mail->addReplyTo($reply_to);
        }

        // İçerik
        $mail->isHTML(true);
        $mail->Subject = $subject;
        $mail->Body    = $body;

        $mail->send();
        return true;

    } catch (\Throwable $e) {
        error_log("Mail gönderilemedi: " . $e->getMessage());
        return false;
    }
}