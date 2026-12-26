<?php
require_once __DIR__ . '/excerpt.php';
header('Content-Type: application/json; charset=UTF-8');
require_once __DIR__ . '/security_headers.php';
header('Cache-Control: no-store');
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/request_throttle.php';
blogiumThrottle('public-search', 90, 60);

$term = trim((string)($_GET['query'] ?? ''));
if ($term === '' || mb_strlen($term, 'UTF-8') > 100) {
    http_response_code(400);
    echo json_encode(['status'=>'error','message'=>'1–100 karakter uzunluğunda bir arama girin.'], JSON_UNESCAPED_UNICODE);
    exit;
}
// Escape SQL LIKE meta-characters without modifying the actual search text.
$escaped = str_replace(['\\','%','_'], ['\\\\','\\%','\\_'], $term);
$like = '%' . $escaped . '%';
$page = max(1, min(10000, (int)($_GET['page'] ?? 1)));
$limit = 30;
$offset = ($page - 1) * $limit;
try {
    $countStmt = $db->prepare("SELECT COUNT(*) FROM posts p
        WHERE p.title LIKE :q1 OR p.content LIKE :q2 OR p.tags LIKE :q3 OR p.meta_description LIKE :q4");
    $countStmt->execute([':q1'=>$like,':q2'=>$like,':q3'=>$like,':q4'=>$like]);
    $total = (int)$countStmt->fetchColumn();
    $stmt = $db->prepare("SELECT p.id,p.title,p.slug,p.meta_description,p.image_url,p.created_at,
        p.views AS view_count,p.like_count,p.comment_count,p.save_count,
        c.name AS category_name,
        LEFT(p.content, 900) AS preview_html
        FROM posts p LEFT JOIN categories c ON c.id=p.category_id
        WHERE p.title LIKE :q1 OR p.content LIKE :q2 OR p.tags LIKE :q3 OR p.meta_description LIKE :q4
        ORDER BY (CASE WHEN p.title LIKE :q5 THEN 0 ELSE 1 END),p.created_at DESC
        LIMIT :limit OFFSET :offset");
    $stmt->bindValue(':q1', $like);
    $stmt->bindValue(':q2', $like);
    $stmt->bindValue(':q3', $like);
    $stmt->bindValue(':q4', $like);
    $stmt->bindValue(':q5', $like);
    $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
    $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
    $stmt->execute();
    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
    foreach ($rows as &$row) {
        $row['excerpt'] = blogiumExcerpt($row['preview_html'] ?? '');
        unset($row['preview_html']);
    }
    echo json_encode(['status'=>'success','data'=>$rows,
        'pagination'=>['page'=>$page,'per_page'=>$limit,'total_records'=>$total,
            'total_pages'=>max(1,(int)ceil($total/$limit))]],
        JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
} catch (Throwable $e) {
    error_log('Blogium search error: ' . $e->getMessage());
    http_response_code(500);
    echo json_encode(['status'=>'error','message'=>'Arama şu anda tamamlanamadı.'], JSON_UNESCAPED_UNICODE);
}
