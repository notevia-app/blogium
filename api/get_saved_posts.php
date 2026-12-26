<?php
require_once __DIR__ . '/excerpt.php';
header('Cache-Control: private, no-store');
header("Content-Type: application/json; charset=UTF-8");
require_once 'db.php';
require_once __DIR__ . '/auth_header.php';
ini_set('display_errors', 0);
error_reporting(E_ALL);

$token = blogiumRequestToken();
$page = max(1, min(10000, isset($_GET['page']) ? (int)$_GET['page'] : 1));
$limit = 6;
$offset = ($page - 1) * $limit;

if (!$token) { echo json_encode(["status" => "error", "message" => "Token eksik."]); exit(); }

// User ID Bul
$stmt = $db->prepare("SELECT user_id FROM auth_tokens WHERE token = :token AND expires > NOW() LIMIT 1");
$stmt->execute([':token' => blogiumTokenHash($token)]);
$user = $stmt->fetch(PDO::FETCH_ASSOC);
if (!$user) { echo json_encode(["status" => "error", "message" => "Geçersiz oturum."]); exit(); }
$userId = $user['user_id'];

try {
    // Toplam Sayıyı Bul
    $countQuery = $db->prepare("SELECT COUNT(*) as total FROM saved_posts WHERE user_id = :uid");
    $countQuery->execute([':uid' => $userId]);
    $totalRecords = $countQuery->fetch(PDO::FETCH_ASSOC)['total'];
    $totalPages = ceil($totalRecords / $limit);
    if ($totalPages == 0) $totalPages = 1;

    // Verileri Çek
    $query = "SELECT p.id, p.title, p.slug, p.meta_description, LEFT(p.content, 1400) AS preview_html, p.image_url, p.created_at, 
              p.views as view_count, p.like_count, p.comment_count,
              p.save_count as save_count,
              (SELECT COUNT(*) FROM user_likes WHERE post_id = p.id AND user_id = :uid1) as is_liked,
              1 as is_saved,
              c.name as category_name
              FROM saved_posts sp
              JOIN posts p ON sp.post_id = p.id
              LEFT JOIN categories c ON p.category_id = c.id
              WHERE sp.user_id = :uid2
              ORDER BY sp.created_at DESC
              LIMIT :limit OFFSET :offset";

    $stmt = $db->prepare($query);
    $stmt->bindValue(':uid1', $userId, PDO::PARAM_INT);
    $stmt->bindValue(':uid2', $userId, PDO::PARAM_INT);
    $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
    $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
    $stmt->execute();
    $posts = $stmt->fetchAll(PDO::FETCH_ASSOC);
    foreach ($posts as &$row) {
        $row['excerpt'] = blogiumExcerpt($row['preview_html'] ?? '');
        unset($row['preview_html']);
    }
    unset($row);

    if ($posts) {
        foreach ($posts as &$post) {
            $post['is_liked'] = ($post['is_liked'] > 0);
            $post['is_saved'] = true;
            $post['save_count'] = (int)$post['save_count'];
            $post['like_count'] = (int)$post['like_count'];
            $post['view_count'] = (int)$post['view_count'];
            $post['comment_count'] = (int)$post['comment_count'];
        }
    }

    echo json_encode([
        "status" => "success", 
        "data" => $posts ?: [],
        "pagination" => ["current_page" => $page, "total_pages" => $totalPages]
    ], JSON_UNESCAPED_UNICODE);

} catch (Exception $e) { echo json_encode(["status" => "error", "message" => "İşlem sırasında sunucu hatası oluştu."]); }
?>