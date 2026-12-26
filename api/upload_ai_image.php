<?php
header('Content-Type: application/json; charset=utf-8');

$private = require '/home/blo3e2mnet/blogium-config.php';
$secret = getenv('BLOGIUM_IMAGE_UPLOAD_SECRET') ?: ($private['image_upload_secret'] ?? '');
if ($secret === '') { http_response_code(503); echo json_encode(['error' => 'Service unavailable']); exit; }

$auth = $_SERVER['HTTP_AUTHORIZATION'] ?? '';

if (!hash_equals('Bearer ' . $secret, $auth)) {
    http_response_code(401);
    echo json_encode(['error' => 'Unauthorized']);
    exit;
}

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') { http_response_code(405); exit; }
if ((int)($_SERVER['CONTENT_LENGTH'] ?? 0) > 450000) { http_response_code(413); exit; }
$data = json_decode(file_get_contents('php://input'), true);
if (!is_array($data)) { http_response_code(400); echo json_encode(['error' => 'Invalid JSON']); exit; }

$base64 = $data['image'] ?? '';

if (str_starts_with($base64, 'data:')) {
    $base64 = explode(',', $base64, 2)[1] ?? '';
}

$image = base64_decode($base64, true);

if (!$image || strlen($image) > 300 * 1024) {
    http_response_code(400);
    echo json_encode(['error' => 'Invalid image or size exceeded']);
    exit;
}

$info = @getimagesizefromstring($image);

if (!$info || $info[2] !== IMAGETYPE_JPEG) {
    http_response_code(400);
    echo json_encode(['error' => 'Only JPEG images are accepted']);
    exit;
}

$directory = dirname(__DIR__) . '/assets/post_images/';

if (!is_dir($directory) &&
    !mkdir($directory, 0755, true)) {
    http_response_code(500);
    echo json_encode(['error' => 'Directory creation failed']);
    exit;
}

$filename = 'ai_' . bin2hex(random_bytes(12)) . '.jpg';

if (file_put_contents($directory . $filename, $image) === false) {
    http_response_code(500);
    echo json_encode(['error' => 'Image could not be saved']);
    exit;
}

echo json_encode([
    'success' => true,
    'image_url' => '/assets/post_images/' . $filename
]);