<?php
require_once __DIR__ . '/excerpt.php';
header('Cache-Control: private, no-store');
header("Content-Type: application/json; charset=UTF-8");
require_once __DIR__ . '/security_headers.php';

require_once 'db.php';

try {
    // SORGUNUN GÜNCELLENMESİ: Post modeli için gerekli tüm alanları seçiyoruz.
    $query = "SELECT 
                p.id, p.title, p.slug, p.meta_description, LEFT(p.content, 1400) AS preview_html, p.image_url, 
                p.created_at, p.views AS view_count, p.like_count, p.comment_count, p.save_count,
                c.name as category_name
              FROM posts p
              LEFT JOIN categories c ON p.category_id = c.id
              ORDER BY p.created_at DESC 
              LIMIT 5";
    
    $stmt = $db->prepare($query);
    $stmt->execute();
    
    $posts = $stmt->fetchAll();
    foreach ($posts as &$row) {
        $row['excerpt'] = blogiumExcerpt($row['preview_html'] ?? '');
        unset($row['preview_html']);
    }
    unset($row);

    http_response_code(200);
    echo json_encode(["status" => "success", "data" => $posts], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);

} catch (Exception $e) {
    http_response_code(500);
    echo json_encode(["status" => "error", "message" => "Sunucu işlemi başarısız oldu."], JSON_UNESCAPED_UNICODE);
}
?>