<?php
require_once __DIR__ . '/adminpanel/includes/db.php';
if (session_status() === PHP_SESSION_NONE) session_start();
require_once __DIR__ . '/includes/web_csrf.php';
header('Content-Type: application/json; charset=utf-8');
blogium_require_csrf();
if (!isset($_SESSION['user_id'])) {
    http_response_code(401);
    echo json_encode(['status' => 'not_logged_in']);
    exit;
}
$postId = filter_input(INPUT_POST, 'post_id', FILTER_VALIDATE_INT);
if (!$postId || $postId < 1) {
    http_response_code(400);
    echo json_encode(['status' => 'error', 'message' => 'Geçersiz yazı kimliği.']);
    exit;
}
try {
    $pdo->beginTransaction();
    // Flutter ve web isteklerinin aynı yazıda yarışmasını önlemek için satır kilidi.
    $lock = $pdo->prepare('SELECT id FROM posts WHERE id = ? FOR UPDATE');
    $lock->execute([$postId]);
    if (!$lock->fetchColumn()) {
        $pdo->rollBack();
        http_response_code(404);
        echo json_encode(['status' => 'error', 'message' => 'Yazı bulunamadı.']);
        exit;
    }
    $userId = (int) $_SESSION['user_id'];
    $check = $pdo->prepare('SELECT id FROM saved_posts WHERE user_id = ? AND post_id = ? LIMIT 1');
    $check->execute([$userId, $postId]);
    if ($check->fetchColumn() !== false) {
        $pdo->prepare('DELETE FROM saved_posts WHERE user_id = ? AND post_id = ?')->execute([$userId, $postId]);
        $pdo->prepare('UPDATE posts SET save_count = GREATEST(0, save_count - 1) WHERE id = ?')->execute([$postId]);
        $action = 'removed';
    } else {
        $pdo->prepare('INSERT INTO saved_posts (user_id, post_id) VALUES (?, ?)')->execute([$userId, $postId]);
        $pdo->prepare('UPDATE posts SET save_count = save_count + 1 WHERE id = ?')->execute([$postId]);
        $action = 'saved';
    }
    $pdo->commit();
    echo json_encode(['status' => 'success', 'action' => $action]);
} catch (Throwable $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    error_log('api_save_post failed: ' . $e->getMessage());
    http_response_code(500);
    echo json_encode(['status' => 'error', 'message' => 'Kayıt işlemi başarısız oldu.']);
}
