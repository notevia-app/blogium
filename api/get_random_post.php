<?php
require_once __DIR__ . '/excerpt.php';
header('Cache-Control: private, no-store');
header("Content-Type: application/json; charset=UTF-8");
require_once __DIR__ . '/security_headers.php';

require_once 'db.php';

try {
    // MySQL'de rastgele satır seçmek için ORDER BY RAND() kullanılır.
    // Not: Bu yöntem çok büyük tablolarda (yüz binlerce satır) yavaş olabilir.
    // Ancak sizin mevcut tablonuz için gayet uygundur.
    $query = "SELECT 
                p.*, 
                c.name as category_name,
                c.slug as category_slug
              FROM posts p
              LEFT JOIN categories c ON p.category_id = c.id
              ORDER BY RAND() 
              LIMIT 1";
    
    $stmt = $db->prepare($query);
    $stmt->execute();
    
    $post = $stmt->fetch();

    if ($post) {
         // Suggested article impressions do NOT count as post views.
        $post['view_count'] = (int)($post['views'] ?? 0);

        // Etiketleri diziye dönüştür
        $post['tags'] = !empty($post['tags']) ? array_map('trim', explode(',', $post['tags'])) : [];
        $post['excerpt'] = blogiumExcerpt($post['content'] ?? '');
        unset($post['content']);
        
        http_response_code(200);
        echo json_encode(["status" => "success", "data" => $post], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
    } else {
        http_response_code(404);
        echo json_encode(["status" => "not_found", "message" => "Gönderi bulunamadı."], JSON_UNESCAPED_UNICODE);
    }

} catch (Exception $e) {
    http_response_code(500);
    echo json_encode(["status" => "error", "message" => "Sunucu işlemi başarısız oldu."], JSON_UNESCAPED_UNICODE);
}
?>