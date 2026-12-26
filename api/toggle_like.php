<?php
header("Content-Type: application/json; charset=UTF-8");
require_once __DIR__ . '/security_headers.php';
header("Access-Control-Allow-Methods: POST");
header("Access-Control-Allow-Headers: Content-Type, Access-Control-Allow-Headers, Authorization, X-Requested-With");

require_once 'db.php';
require_once __DIR__ . '/auth_header.php';
require_once __DIR__ . '/request_throttle.php';
blogiumThrottle('toggle_like.php', 120, 60);

// Yardımcı fonksiyon: Token'ı doğrular ve kullanıcı ID'sini döndürür
function getUserIdFromToken($db, $token) {
    if (empty($token)) return null;
    $query = "SELECT user_id FROM auth_tokens WHERE token = :token AND expires > NOW()";
    $stmt = $db->prepare($query);
    $fingerprint = blogiumTokenHash($token);
    $stmt->bindValue(':token', $fingerprint);
    $stmt->execute();
    $result = $stmt->fetch();
    return $result ? $result['user_id'] : null;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(["status" => "error", "message" => "Sadece POST metodu kabul edilir."], JSON_UNESCAPED_UNICODE);
    exit();
}

$data = json_decode(file_get_contents("php://input"));

if (!isset($data->token) || !isset($data->post_id) || !is_numeric($data->post_id)) {
    http_response_code(400);
    echo json_encode(["status" => "error", "message" => "Eksik veya geçersiz parametre."], JSON_UNESCAPED_UNICODE);
    exit();
}

$userId = getUserIdFromToken($db, $data->token);

if (!$userId) {
    http_response_code(401); // Unauthorized
    echo json_encode(["status" => "error", "message" => "Geçersiz veya süresi dolmuş token. Lütfen tekrar giriş yapın."], JSON_UNESCAPED_UNICODE);
    exit();
}

$postId = filter_var($data->post_id, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
if (!$postId) { http_response_code(400); echo json_encode(['status' => 'error', 'message' => 'Geçersiz yazı kimliği.'], JSON_UNESCAPED_UNICODE); exit; }

try {
    $db->beginTransaction();
    $lock = $db->prepare('SELECT id FROM posts WHERE id = ? FOR UPDATE');
    $lock->execute([$postId]);
    if (!$lock->fetchColumn()) { $db->rollBack(); http_response_code(404); echo json_encode(['status'=>'error','message'=>'Yazı bulunamadı.']); exit; } // İşlemleri güvenli hale getirmek için transaction başlat

    // 1. Kullanıcı bu gönderiyi daha önce beğenmiş mi?
    $checkQuery = "SELECT id FROM user_likes WHERE user_id = :user_id AND post_id = :post_id";
    $checkStmt = $db->prepare($checkQuery);
    $checkStmt->bindParam(':user_id', $userId);
    $checkStmt->bindParam(':post_id', $postId);
    $checkStmt->execute();

    if ($checkStmt->fetchColumn() !== false) {
        // Beğenmiş, o zaman beğeniyi geri al (UNLIKE)
        $deleteQuery = "DELETE FROM user_likes WHERE user_id = :user_id AND post_id = :post_id";
        $deleteStmt = $db->prepare($deleteQuery);
        $deleteStmt->bindParam(':user_id', $userId);
        $deleteStmt->bindParam(':post_id', $postId);
        $deleteStmt->execute();

        // Gönderinin like_count'ını 1 azalt
        $updateQuery = "UPDATE posts SET like_count = GREATEST(0, like_count - 1) WHERE id = :post_id";
        $message = "Beğeni geri alındı.";
    } else {
        // Beğenmemiş, o zaman beğen (LIKE)
        $insertQuery = "INSERT INTO user_likes (user_id, post_id) VALUES (:user_id, :post_id)";
        $insertStmt = $db->prepare($insertQuery);
        $insertStmt->bindParam(':user_id', $userId);
        $insertStmt->bindParam(':post_id', $postId);
        $insertStmt->execute();
        
        // Gönderinin like_count'ını 1 artır
        $updateQuery = "UPDATE posts SET like_count = like_count + 1 WHERE id = :post_id";
        $message = "Gönderi beğenildi.";
    }

    $updateStmt = $db->prepare($updateQuery);
    $updateStmt->bindParam(':post_id', $postId);
    $updateStmt->execute();

    $db->commit();

    // Return the canonical stored count and current membership to the app.
    $countStmt = $db->prepare('SELECT like_count FROM posts WHERE id = :pid');
    $countStmt->execute([':pid' => $postId]);
    $count = (int)$countStmt->fetchColumn();
    $stateStmt = $db->prepare('SELECT 1 FROM user_likes WHERE user_id = :uid AND post_id = :pid LIMIT 1');
    $stateStmt->execute([':uid' => $userId, ':pid' => $postId]);
    $active = $stateStmt->fetchColumn() !== false;

    http_response_code(200);
    echo json_encode([
        'status' => 'success', 'message' => $message,
        'like_count' => $count, 'is_liked' => $active,
    ], JSON_UNESCAPED_UNICODE);

} catch (Exception $e) {
    if ($db->inTransaction()) $db->rollBack(); // Hata olursa geri al
    http_response_code(500);
    echo json_encode(["status" => "error", "message" => "İşlem sırasında sunucu hatası oluştu."], JSON_UNESCAPED_UNICODE);
}
?>