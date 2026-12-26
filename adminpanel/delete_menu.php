<?php
ini_set('session.gc_maxlifetime', 3600);
session_start();
require_once __DIR__ . '/includes/security.php';
if (empty($_SESSION['admin_logged_in'])) { http_response_code(403); exit('Forbidden'); }
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') { http_response_code(405); exit('Method Not Allowed'); }
require __DIR__ . '/includes/db.php';
$id = filter_input(INPUT_POST, 'id', FILTER_VALIDATE_INT);
if ($id && $id > 0) {
    $pdo->prepare('DELETE FROM header_menu WHERE id = ?')->execute([$id]);
}
header('Location: manage_menu.php');
exit;
