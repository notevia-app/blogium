<?php
// api/db.php

// GÜVENLİK KONTROLÜ KODU BURADAN KALDIRILDI

// Hata raporlamayı açalım (geliştirme aşamasında faydalıdır)
ini_set('display_errors', 0);
ini_set('log_errors', 1);
date_default_timezone_set('Europe/Istanbul');
error_reporting(E_ALL);


$config = require '/home/blo3e2mnet/blogium-config.php';

// Veritabanı bağlantı bilgileri
define('DB_HOST', $config['host']);
define('DB_USER', $config['user']);
define('DB_PASS', $config['pass']);
define('DB_NAME', $db = $config['db']);

// Veritabanı bağlantısını oluşturma
try {
    $db = new PDO("mysql:host=" . DB_HOST . ";dbname=" . DB_NAME . ";charset=utf8mb4", DB_USER, DB_PASS);
    $db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $db->setAttribute(PDO::ATTR_EMULATE_PREPARES, false);
    $db->exec("SET time_zone = '+03:00'");
    $db->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    http_response_code(500);
    echo json_encode([
        "status" => "error",
        "message" => "Veritabanı bağlantısı kurulamadı."
    ]);
    exit();
}
?>