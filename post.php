<?php
/**
 * Post Görüntüleme Sayfası - v14 (Giriş Kartı, Tema Uyumu ve Temiz Auth/Arama Linkleri)
 */

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
require_once __DIR__ . '/includes/web_csrf.php';
require_once __DIR__ . '/includes/performance.php';
require_once __DIR__ . '/includes/auth_return.php';

function format_turkish_date($date_string) {
    if (empty($date_string)) return 'Bilinmiyor';
    try {
        $date = new DateTime($date_string);
        $aylar = ['Ocak', 'Şubat', 'Mart', 'Nisan', 'Mayıs', 'Haziran', 'Temmuz', 'Ağustos', 'Eylül', 'Ekim', 'Kasım', 'Aralık'];
        return $date->format('d') . ' ' . $aylar[$date->format('n') - 1] . ' ' . $date->format('Y');
    } catch (Exception $e) { return 'Geçersiz Tarih'; }
}

require_once __DIR__ . '/adminpanel/includes/db.php';
if (!isset($pdo)) {
    if (!empty($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) == 'xmlhttprequest') {
        header('Content-Type: application/json');
        echo json_encode(['status' => 'error', 'message' => 'Kritik: Veritabanı bağlantısı kurulamadı.']);
        exit;
    }
    die("Kritik Sistem Hatası: Veritabanı bağlantısı kurulamadı.");
}

// --- AJAX YORUM İŞLEME BLOĞU ---
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['ajax_comment'])) {
    blogium_require_csrf();

    header('Content-Type: application/json');
    $response = ['status' => 'error', 'message' => 'Geçersiz yorum isteği.'];

    if (isset($_SESSION['user_id']) && isset($_SESSION['username'])) {
        $post_id = filter_input(INPUT_POST, 'post_id', FILTER_VALIDATE_INT);
        $content = trim($_POST['content'] ?? '');

        $post_stmt = $pdo->prepare("SELECT allow_comments FROM posts WHERE id = ?");
        $post_stmt->execute([$post_id]);
        $post_settings = $post_stmt->fetch(PDO::FETCH_ASSOC);
        $allow_comments = $post_settings['allow_comments'] ?? 'no';

        if ($post_id && !empty($content) && $allow_comments !== 'no') {
            try {
                $current_time_for_db = date('Y-m-d H:i:s');
                $comment_status = ($allow_comments === 'moderated') ? 'pending' : 'approved';

                $comment_stmt = $pdo->prepare("INSERT INTO comments (post_id, author, content, status, created_at) VALUES (?, ?, ?, ?, ?)");
                $comment_stmt->execute([$post_id, $_SESSION['username'], $content, $comment_status, $current_time_for_db]);

                if ($comment_status === 'approved') {
                    $pdo->prepare("UPDATE posts SET comment_count = comment_count + 1 WHERE id = ?")->execute([$post_id]);
                    $author = $_SESSION['username'];
                    $response = [
                        'status' => 'success',
                        'message' => 'Yorumunuz başarıyla yayınlandı. Teşekkür ederiz!',
                        'comment' => [
                            'author' => htmlspecialchars($author, ENT_QUOTES, 'UTF-8'),
                            'content' => nl2br(htmlspecialchars($content, ENT_QUOTES, 'UTF-8')),
                            'created_at' => format_turkish_date($current_time_for_db),
                            'author_initial' => htmlspecialchars(mb_strtoupper(mb_substr($author, 0, 1, 'UTF-8'), 'UTF-8'), ENT_QUOTES, 'UTF-8')
                        ]
                    ];
                } else {
                    $response = [
                        'status' => 'info',
                        'message' => 'Yorumunuz editör onayı için gönderildi. Teşekkürler!'
                    ];
                }
            } catch (PDOException $e) {
                error_log("AJAX Comment Error: " . $e->getMessage());
                $response = ['status' => 'error', 'message' => 'Veritabanı hatası nedeniyle yorum eklenemedi.'];
            }
        } elseif (empty($content)) {
            $response = ['status' => 'error', 'message' => 'Yorum alanı boş bırakılamaz.'];
        } else {
            $response = ['status' => 'error', 'message' => 'Bu yazıya yorum yapılamaz.'];
        }
    } else {
        $response = ['status' => 'error', 'message' => 'Yorum yapmak için giriş yapmalısınız.'];
    }

    echo json_encode($response);
    exit;
}

// --- NORMAL SAYFA YÜKLENME AKIŞI ---
$slug = $_GET['slug'] ?? null;
if (!is_string($slug) || !preg_match('/^[a-z0-9-]{1,180}$/i', $slug)) {
    require __DIR__ . '/errors/400.php'; exit;
}
if (empty($slug)) {
    http_response_code(400); $page_title = "Hatalı İstek";
    require_once __DIR__ . '/includes/content_safety.php';
    include __DIR__ . '/includes/header.php';
    echo "<main class='post-page-container'><div class='container-center'><p>Geçersiz istek.</p></div></main>";
    exit;
}

try {
    $stmt = $pdo->prepare(
        "SELECT p.*, c.name as category_name, c.slug as category_slug
         FROM posts p LEFT JOIN categories c ON p.category_id = c.id
         WHERE p.slug = ? LIMIT 1"
    );
    $stmt->execute([$slug]);
    $post = $stmt->fetch(PDO::FETCH_ASSOC);

    if ($post && $_SERVER['REQUEST_METHOD'] === 'GET') {
        $update_view_stmt = $pdo->prepare("UPDATE posts SET views = views + 1, view_count = view_count + 1 WHERE id = ?");
        $update_view_stmt->execute([$post['id']]);
    }
} catch (PDOException $e) {
    error_log("DB Sorgu Hatası: " . $e->getMessage());
    require __DIR__ . '/errors/500.php'; exit;
}

if ($post === false) {
    require __DIR__ . '/errors/404.php'; exit;
}

$post_id = (int)($post['id'] ?? 0);
$post_title = $post['title'] ?? 'Başlık Bulunamadı';
$post_content = $post['content'] ?? '<p>İçerik bulunamadı.</p>';
$post_image = $post['image_url'] ?? '';
$post_created_at = $post['created_at'] ?? null;
$allow_comments = $post['allow_comments'] ?? 'yes';
$like_count = (int)($post['like_count'] ?? 0);
$save_count = (int)($post['save_count'] ?? 0);
$comment_count = (int)($post['comment_count'] ?? 0);
$category_id = (int)($post['category_id'] ?? 0);
$category_name = $post['category_name'] ?? 'Kategorisiz';
$category_slug = $post['category_slug'] ?? '#';
$tags = !empty($post['tags']) ? explode(',', $post['tags']) : [];
$is_logged_in = isset($_SESSION['user_id']);

// Döngüsüz, uzantısız ve bot güvenli giriş/kayıt URL'leri.
$post_request_uri = (string) ($_SERVER['REQUEST_URI'] ?? ('/yazi/' . $slug));
$post_signin_url = blogium_auth_url('/signin', $post_request_uri);
$post_signup_url = blogium_auth_url('/signup', $post_request_uri);

$user_has_liked = false; $user_has_saved = false;
if ($is_logged_in) {
    $user_id = $_SESSION['user_id'];
    try {
        $like_stmt = $pdo->prepare("SELECT id FROM user_likes WHERE user_id = ? AND post_id = ?");
        $like_stmt->execute([$user_id, $post_id]);
        if ($like_stmt->fetch()) { $user_has_liked = true; }

        $save_stmt = $pdo->prepare("SELECT id FROM saved_posts WHERE user_id = ? AND post_id = ?");
        $save_stmt->execute([$user_id, $post_id]);
        if ($save_stmt->fetch()) { $user_has_saved = true; }
    } catch (PDOException $e) { error_log("Etkileşim hatası: " . $e->getMessage()); }
}

$comments = []; $related_posts = [];
try {
    $commentStmt = $pdo->prepare("SELECT * FROM comments WHERE post_id = ? AND status = 'approved' ORDER BY created_at DESC");
    $commentStmt->execute([$post_id]);
    $comments = $commentStmt->fetchAll(PDO::FETCH_ASSOC);
    if ($category_id > 0) {
        $relatedStmt = $pdo->prepare("SELECT title, slug, image_url FROM posts WHERE category_id = ? AND id != ? ORDER BY RAND() LIMIT 3");
        $relatedStmt->execute([$category_id, $post_id]);
        $related_posts = $relatedStmt->fetchAll(PDO::FETCH_ASSOC);
    }
} catch (PDOException $e) { error_log("Ek veri çekme hatası: " . $e->getMessage()); }

$page_title = trim((string)($post['meta_title'] ?? '')) ?: $post['title'];
$page_description = trim((string)($post['meta_description'] ?? '')) ?: mb_substr(strip_tags($post['content']), 0, 160);
$page_keywords = $post['tags'] ?? 'blog, teknoloji, kültür, girişimcilik, dijital, güncel haberler';
$page_url = "https://www.blogium.net/yazi/" . $post['slug'];
$page_image = !empty($post['image_url'])
    ? (preg_match('~^https?://~i', $post['image_url']) ? $post['image_url'] : 'https://www.blogium.net/' . ltrim($post['image_url'], '/'))
    : 'https://www.blogium.net/logo.png';
$page_type = 'article';
$page_article_schema = [
    '@context' => 'https://schema.org',
    '@type' => 'BlogPosting',
    'headline' => $post['title'],
    'description' => $page_description,
    'datePublished' => date('c', strtotime((string)$post['created_at'])),
    'image' => $page_image,
    'author' => ['@type' => 'Organization', 'name' => 'Blogium'],
    'publisher' => ['@type' => 'Organization', 'name' => 'Blogium'],
    'mainEntityOfPage' => $page_url,
    'inLanguage' => 'tr-TR',
];
$page_breadcrumb_schema = [
    '@context' => 'https://schema.org', '@type' => 'BreadcrumbList',
    'itemListElement' => [
        ['@type'=>'ListItem', 'position'=>1, 'name'=>'Ana Sayfa', 'item'=>'https://www.blogium.net/'],
        ['@type'=>'ListItem', 'position'=>2, 'name'=>$category_name, 'item'=>'https://www.blogium.net/kategori/' . rawurlencode($category_slug)],
        ['@type'=>'ListItem', 'position'=>3, 'name'=>$post_title, 'item'=>$page_url],
    ],
];
if (blogium_local_post_image($post_image)) $page_preload_image = $post_image;

require_once __DIR__ . '/includes/content_safety.php';
include __DIR__ . '/includes/header.php';
?>
<style>
    :root { --primary-color: #4338ca; --primary-hover: #3730a3; }
    html[data-theme="dark"] { --primary-color: #8fa8ff; --primary-hover: #a5b4fc; }
    .main-wrapper { display: grid; grid-template-columns: 1fr minmax(auto, 840px) 1fr; gap: 30px; max-width: 1400px; margin: 0 auto; padding: 0 20px; align-items: flex-start; }
    .left-ad-column, .right-ad-column { padding-top: 40px; }
    .sticky-ad-placeholder { position: -webkit-sticky; position: sticky; top: 20px; width: 100%; min-height: 250px; display: flex; align-items: center; justify-content: center; background-color: var(--page-bg); border: 2px dashed var(--border); border-radius: 12px; font-size: 14px; color: var(--text-faint); text-align: center; padding: 20px; }
    .sticky-ad-placeholder small { display: block; margin-top: 5px; }
    .post-page-container { margin: 40px 0; padding: 0; width: 100%; }
    .post-content-area { background-color: var(--surface); border: 1px solid var(--border); border-radius: 16px; box-shadow: 0 8px 30px rgba(0,0,0,0.05); overflow: hidden; }
    .post-header { padding: 40px 40px 20px 40px; }
    .category-badge { display: inline-block; background-color: var(--accent-surface); color: var(--link-deep); padding: 6px 12px; border-radius: 20px; font-size: 13px; font-weight: 600; text-decoration: none; margin-bottom: 15px; }
    .post-main-title { font-size: 38px; font-weight: 800; color: var(--text-heading); line-height: 1.2; margin: 0 0 20px 0; }

    /* Üst Aksiyon Çubuğu Stilleri */
    .post-meta-wrapper { display: flex; justify-content: space-between; align-items: center; margin-top: 15px; }
    .post-meta-info { display: flex; align-items: center; gap: 15px; font-size: 14px; color: var(--text-muted); }
    .top-actions-bar { display: flex; gap: 10px; align-items: center; }
    .top-action-btn {
        background: var(--page-bg);
        border: 1px solid var(--border-soft);
        border-radius: 50%;
        width: 42px;
        height: 42px;
        display: flex;
        align-items: center;
        justify-content: center;
        font-size: 16px;
        color: var(--text-faint);
        cursor: pointer;
        transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1);
    }
    .top-action-btn:hover {
        background: var(--surface);
        border-color: var(--border);
        color: var(--primary-color);
        transform: translateY(-3px);
        box-shadow: 0 10px 15px -3px rgba(0,0,0,0.05);
    }
    .top-action-btn.liked { color: var(--danger-accent); background: var(--danger-surface-soft); border-color: var(--danger-border-soft); }
    .top-action-btn.liked:hover { box-shadow: 0 10px 15px -3px rgba(225,29,72,0.1); }
    .top-action-btn.saved { color: var(--info-bright); background: var(--info-surface); border-color: var(--info-border); }
    .top-action-btn.saved:hover { box-shadow: 0 10px 15px -3px rgba(2,132,199,0.1); }

    .featured-image-wrapper { width: 100%; max-height: 450px; overflow: hidden; }
    .featured-image { width: 100%; height: 100%; object-fit: cover; }
    .post-body { padding: 40px; font-size: 18px; line-height: 1.75; color: var(--text-main); }
    .post-body p, .post-body ul, .post-body ol, .post-body blockquote { margin-bottom: 1.5em; }
    .post-body h2, .post-body h3 { font-weight: 700; color: var(--text-heading); margin: 2em 0 1em 0; }
    .post-body a { color: var(--link-indigo); text-decoration: none; font-weight: 500; }
    .post-body a:hover { color: var(--link-hover); text-decoration: underline; }
    .post-body blockquote { border-left: 4px solid var(--link-indigo); padding-left: 20px; font-style: italic; color: var(--text-secondary); }
    .post-footer { padding: 0 40px 40px 40px; }
    .post-tags { display: flex; flex-wrap: wrap; gap: 10px; margin-bottom: 30px; }
    .tag-link { background-color: var(--surface-soft); color: var(--text-secondary); border: 1px solid var(--border-soft); padding: 8px 15px; border-radius: 20px; text-decoration: none; font-size: 13px; transition: background-color 0.15s ease, color 0.15s ease; }
    .tag-link:hover { background-color: var(--surface-raised); color: var(--text-heading); }

    /* Alt Aksiyon Çubuğu Stilleri */
    .post-actions { display: flex; justify-content: center; gap: 15px; padding: 20px 0; border-top: 1px solid var(--border-soft); }
    .action-btn { background: var(--page-bg); border: 1px solid var(--border); color: var(--text-secondary); padding: 10px 20px; border-radius: 25px; font-size: 14px; font-weight: 500; cursor: pointer; transition: all 0.2s; display: inline-flex; align-items: center; justify-content: center; gap: 8px; text-decoration: none; }
    .action-btn:hover { background: var(--surface-soft); transform: translateY(-2px); }
    .action-btn.liked { background-color: var(--pink-surface); color: var(--pink-text); border-color: var(--pink-border); }
    .action-btn.saved { background-color: var(--info-surface); color: var(--info-text); border-color: var(--info-border); }

    .related-posts-section, .comments-section, .ad-placeholder-wrapper { margin-top: 60px; }
    .section-title { font-size: 24px; font-weight: 700; color: var(--text-heading); margin-bottom: 25px; text-align: center; }
    .post-grid { display: grid; grid-template-columns: repeat(3, 1fr); gap: 25px; }
    .related-post-card { background: var(--surface); border: 1px solid var(--border); border-radius: 12px; box-shadow: 0 4px 20px rgba(0,0,0,0.04); overflow: hidden; transition: all 0.3s; text-decoration: none; }
    .related-post-card:hover { transform: translateY(-5px); box-shadow: 0 8px 30px rgba(0,0,0,0.08); }
    .related-post-card .card-image { width: 100%; height: 160px; object-fit: cover; }
    .related-post-card .card-content { padding: 20px; }
    .related-post-card .card-title { font-size: 16px; font-weight: 600; color: var(--text-heading); margin: 0; line-height: 1.4; }
    .comment-form-wrapper, .comments-list-container { background: var(--surface); border: 1px solid var(--border); padding: 30px; border-radius: 16px; box-shadow: 0 8px 30px rgba(0,0,0,0.05); }
    .comments-list-container { margin-top: 24px; padding-top: 10px; padding-bottom: 10px; }
    .comment-form .form-header { margin-bottom: 15px; display: flex; align-items: center; gap: 10px; }
    .comment-form textarea { width: 100%; height: 120px; padding: 15px; background: var(--surface-soft); color: var(--text-main); border: 1px solid var(--border); border-radius: 12px; font-size: 16px; resize: vertical; }
    .comment-form textarea:focus-visible { border-color: var(--link-indigo); outline: 2px solid var(--link-indigo); outline-offset: 2px; }
    .comment-form .form-footer { display: flex; justify-content: flex-end; align-items: center; margin-top: 12px; }
    .comment-form .action-btn { background: linear-gradient(135deg, #4338ca 0%, #6366f1 100%); color: #fff; border: none; border-radius: 10px; padding: 11px 22px; font-weight: 600; box-shadow: 0 4px 14px rgba(67, 56, 202, 0.25); }
    .comment-form .action-btn:hover { background: linear-gradient(135deg, #4338ca 0%, #6366f1 100%); filter: brightness(1.07); }
    .comment-card { display: flex; gap: 15px; padding: 20px 0; border-bottom: 1px solid var(--border-soft); }
    .comment-card:last-child { border-bottom: none; }
    .comment-avatar { width: 40px; height: 40px; background: var(--accent-surface); color: var(--link-indigo); border-radius: 50%; display: flex; align-items: center; justify-content: center; font-weight: 600; flex-shrink: 0; }
    .comment-content .comment-header { display: flex; align-items: baseline; gap: 10px; margin-bottom: 5px; }
    .comment-header strong { font-weight: 600; color: var(--text-heading); }
    .comment-date { font-size: 13px; color: var(--text-faint); }
    .comments-closed-prompt { text-align: center; padding: 40px; color: var(--text-muted); }

    /* Yenilenen Yorum Giriş Kartı */
    .login-prompt {
        display: flex;
        flex-direction: column;
        align-items: center;
        text-align: center;
        gap: 10px;
        padding: 32px 24px;
        background-color: var(--surface-soft);
        border: 1px solid var(--border);
        border-radius: 14px;
    }
    .login-prompt-icon {
        width: 52px;
        height: 52px;
        border-radius: 50%;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        background-color: var(--accent-surface);
        border: 1px solid var(--accent-border);
        color: var(--link-indigo);
        font-size: 22px;
        margin-bottom: 4px;
    }
    .login-prompt-title {
        margin: 0;
        font-size: 19px;
        font-weight: 700;
        color: var(--text-heading);
    }
    .login-prompt-desc {
        margin: 0 0 10px 0;
        max-width: 440px;
        font-size: 14.5px;
        line-height: 1.6;
        color: var(--text-secondary);
    }
    .login-prompt-actions {
        display: flex;
        flex-wrap: wrap;
        justify-content: center;
        gap: 12px;
        width: 100%;
    }
    .login-prompt-btn {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        gap: 8px;
        min-height: 44px;
        min-width: 148px;
        padding: 0 22px;
        border-radius: 10px;
        font-size: 14.5px;
        font-weight: 600;
        line-height: 1;
        text-decoration: none;
        white-space: nowrap;
        transition: transform 0.14s ease, box-shadow 0.18s ease, background-color 0.18s ease, border-color 0.18s ease, filter 0.18s ease;
    }
    .login-prompt-btn-primary {
        background: linear-gradient(135deg, #4338ca 0%, #6366f1 100%);
        color: #ffffff;
        border: 1px solid transparent;
        box-shadow: 0 6px 16px rgba(67, 56, 202, 0.28);
    }
    .login-prompt-btn-primary:hover {
        filter: brightness(1.07);
        box-shadow: 0 8px 20px rgba(79, 70, 229, 0.36);
        transform: translateY(-1px);
    }
    html[data-theme="dark"] .login-prompt-btn-primary {
        background: linear-gradient(135deg, #4f46e5 0%, #6366f1 100%);
        box-shadow: 0 6px 18px rgba(99, 102, 241, 0.3);
    }
    .login-prompt-btn-secondary {
        background-color: var(--surface);
        color: var(--text-heading);
        border: 1px solid var(--border-strong);
    }
    .login-prompt-btn-secondary:hover {
        background-color: var(--surface-raised);
        border-color: var(--link-indigo);
        transform: translateY(-1px);
    }
    .login-prompt-btn:focus-visible { outline: 3px solid var(--link-indigo); outline-offset: 2px; }

    .no-comments-prompt { text-align: center; padding: 44px 20px; background-color: transparent; border-radius: 12px; color: var(--text-secondary); }
    .no-comments-prompt i { font-size: 28px; color: var(--link-indigo); margin-bottom: 12px; display: block; }
    .no-comments-prompt p { font-size: 16px; font-weight: 500; margin: 0; }
    .mobile-action-bar { position: fixed; bottom: 0; left: 0; right: 0; background: var(--surface); border-top: 1px solid var(--border); padding: 10px 15px; box-shadow: 0 -5px 20px rgba(0,0,0,0.08); display: none; align-items: center; gap: 10px; z-index: 999; transform: translateY(0); transition: transform 0.3s ease-in-out; }
    .mobile-action-bar.is-hidden { transform: translateY(100%); }
    .mobile-action-bar .action-btn { padding: 10px; width: 45px; height: 45px; justify-content: center; font-size: 18px; }
    .mobile-action-bar .action-btn span { display: none; }
    .mobile-action-bar .comment-cta-btn { flex-grow: 1; height: 45px; text-decoration: none; background: linear-gradient(135deg, #4338ca 0%, #6366f1 100%); color: #fff; display: inline-flex; align-items: center; justify-content: center; gap: 8px; font-size: 15px; font-weight: 600; border-radius: 12px; }
    .ad-placeholder { width: 100%; min-height: 100px; display: flex; align-items: center; justify-content: center; background-color: var(--page-bg); border: 2px dashed var(--border); border-radius: 12px; font-size: 14px; color: var(--text-faint); text-align: center; padding: 20px; }
    .ad-placeholder small { display: block; margin-top: 5px; }

    #comment-message-box { margin-bottom: 20px; border-radius: 12px; padding: 15px 20px; display: none; opacity: 0; transition: opacity 0.4s ease-in-out; border: 1px solid transparent; font-weight: 500; }
    #comment-message-box.show { display: block; opacity: 1; }
    #comment-message-box.success { background-color: var(--success-surface); border-color: var(--success-border); color: var(--success-text); }
    #comment-message-box.info { background-color: var(--info-surface); border-color: var(--info-border); color: var(--info-text); }
    #comment-message-box.error { background-color: var(--danger-surface); border-color: var(--danger-border); color: var(--danger-text); }

    .post-inline-toast {
        position: fixed;
        bottom: 24px;
        left: 50%;
        transform: translateX(-50%);
        background: var(--text-heading);
        color: var(--surface);
        padding: 12px 18px;
        border-radius: 10px;
        font-size: 14px;
        font-weight: 600;
        box-shadow: 0 10px 26px rgba(0, 0, 0, 0.28);
        z-index: 30001;
        max-width: 92vw;
        text-align: center;
    }

    @media (max-width: 1200px) { .main-wrapper { grid-template-columns: 1fr; padding: 0; } .left-ad-column, .right-ad-column { display: none; } .post-page-container { margin: 0 0 100px 0; } }
    @media (max-width: 768px) {
        .post-content-area { border-radius: 0; border-left: none; border-right: none; }
        .post-header, .post-body, .post-footer { padding-left: 25px; padding-right: 25px; }
        .post-header { padding-top: 25px; padding-bottom: 20px; }
        .post-body { padding-top: 30px; padding-bottom: 30px; font-size: 17px; }
        .post-main-title { font-size: 28px; }
        .post-grid { grid-template-columns: 1fr; gap: 15px; padding: 0 15px; }
        .comments-section, .related-posts-section, .ad-placeholder-wrapper { margin-top: 40px; }
        .comment-form-wrapper, .comments-list-container { border-radius: 12px; margin-left: 15px; margin-right: 15px; padding: 20px; }
        .post-actions.desktop-actions { display: none; }
        .mobile-action-bar { display: flex; }
        .desktop-only { display: none !important; }
    }
    @media (max-width: 520px) {
        .login-prompt { padding: 26px 18px; }
        .login-prompt-btn { width: 100%; min-width: 0; }
    }
</style>

<div class="main-wrapper">
    <aside class="left-ad-column">
        <div class="sticky-ad-placeholder"><span>SOL REKLAM ALANI <br><small>(Örn: 160x600)</small></span></div>
    </aside>

    <main class="post-page-container">
        <article class="post-content-area">
            <div class="post-header">
                <a href="/kategori/<?= htmlspecialchars($category_slug, ENT_QUOTES, 'UTF-8') ?>" class="category-badge"><?= htmlspecialchars($category_name, ENT_QUOTES, 'UTF-8') ?></a>
                <h1 class="post-main-title"><?= htmlspecialchars($post_title, ENT_QUOTES, 'UTF-8') ?></h1>

                <div class="post-meta-wrapper">
                    <div class="post-meta-info">
                        <span>Blogium Ekibi</span> •
                        <time datetime="<?= date('Y-m-d', strtotime($post_created_at ?? 'now')) ?>"><?= format_turkish_date($post_created_at) ?></time>
                    </div>
                    <!-- Üst Aksiyon (İkon) Çubuğu -->
                    <div class="top-actions-bar">
                        <button class="top-action-btn like-btn desktop-only <?= $user_has_liked ? 'liked' : '' ?>" data-post-id="<?= $post_id ?>" data-action="like" title="Beğen" aria-label="Yazıyı beğen">
                            <i class="<?= $user_has_liked ? 'fas' : 'far' ?> fa-heart"></i>
                        </button>
                        <button class="top-action-btn save-btn desktop-only <?= $user_has_saved ? 'saved' : '' ?>" data-post-id="<?= $post_id ?>" data-action="save" title="Kaydet" aria-label="Yazıyı kaydet">
                            <i class="<?= $user_has_saved ? 'fas' : 'far' ?> fa-bookmark"></i>
                        </button>
                        <button class="top-action-btn share-btn" onclick="sharePost()" title="Paylaş" aria-label="Yazıyı paylaş">
                            <i class="far fa-share-square"></i>
                        </button>
                    </div>
                </div>
            </div>

            <?php if ($post_image): ?>
                <div class="featured-image-wrapper">
                    <img src="<?= htmlspecialchars(blogium_image_url($post_image, 720), ENT_QUOTES, 'UTF-8') ?>"
                         <?php if ($featured_srcset = blogium_image_srcset($post_image)): ?>srcset="<?= htmlspecialchars($featured_srcset, ENT_QUOTES, 'UTF-8') ?>" sizes="(max-width: 900px) 94vw, 840px"<?php endif; ?>
                         alt="<?= htmlspecialchars($post_title, ENT_QUOTES, 'UTF-8') ?>"
                         class="featured-image" width="1200" height="720" decoding="async" loading="eager" fetchpriority="high">
                </div>
            <?php endif; ?>

            <div class="post-body"><?= blogium_safe_rich_html($post_content) ?></div>

            <div class="post-footer">
                <?php if (!empty($tags)): ?>
                    <div class="post-tags">
                        <?php foreach ($tags as $tag): ?>
                            <?php
                                $clean_tag = trim($tag);
                                if ($clean_tag === '') continue;
                                $tag_href = str_contains($clean_tag, '/')
                                    ? '/search?q=' . rawurlencode($clean_tag)
                                    : '/arama/' . rawurlencode($clean_tag);
                            ?>
                            <a href="<?= htmlspecialchars($tag_href, ENT_QUOTES, 'UTF-8') ?>" rel="nofollow" class="tag-link">#<?= htmlspecialchars($clean_tag, ENT_QUOTES, 'UTF-8') ?></a>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>

                <!-- Masaüstü Alt Aksiyon Çubuğu -->
                <div class="post-actions desktop-actions">
                    <button class="action-btn like-btn <?= $user_has_liked ? 'liked' : '' ?>" data-post-id="<?= $post_id ?>" data-action="like">
                        <i class="<?= $user_has_liked ? 'fas' : 'far' ?> fa-heart"></i>
                        <span><?= $user_has_liked ? 'Beğenildi' : 'Beğen' ?></span>(<span class="like-count"><?= $like_count ?></span>)
                    </button>
                    <button class="action-btn save-btn <?= $user_has_saved ? 'saved' : '' ?>" data-post-id="<?= $post_id ?>" data-action="save">
                        <i class="<?= $user_has_saved ? 'fas' : 'far' ?> fa-bookmark"></i>
                        <span><?= $user_has_saved ? 'Kaydedildi' : 'Kaydet' ?></span>(<span class="save-count"><?= $save_count ?></span>)
                    </button>
                    <button class="action-btn share-btn" onclick="sharePost()">
                        <i class="far fa-share-square"></i><span>Paylaş</span>
                    </button>
                </div>
            </div>
        </article>

        <section class="ad-placeholder-wrapper">
            <div class="ad-placeholder"><span>REKLAM ALANI <br><small>(Örn: 728x90)</small></span></div>
        </section>

        <?php if (!empty($related_posts)): ?>
        <section class="related-posts-section">
            <h2 class="section-title">Bunlar da Hoşunuza Gidebilir</h2>
            <div class="post-grid">
                <?php foreach ($related_posts as $related): ?>
                <a href="/yazi/<?= urlencode($related['slug']) ?>" class="related-post-card">
                    <img src="<?= htmlspecialchars(blogium_image_url($related['image_url'] ?? null, 400), ENT_QUOTES, 'UTF-8') ?>" alt="<?= htmlspecialchars($related['title'] ?? '', ENT_QUOTES, 'UTF-8') ?>" class="card-image" loading="lazy" decoding="async" width="400" height="250">
                    <div class="card-content"><h3 class="card-title"><?= htmlspecialchars($related['title'], ENT_QUOTES, 'UTF-8') ?></h3></div>
                </a>
                <?php endforeach; ?>
            </div>
        </section>
        <?php endif; ?>

        <section class="ad-placeholder-wrapper">
            <div class="ad-placeholder"><span>REKLAM ALANI <br><small>(Örn: 300x250)</small></span></div>
        </section>

        <section id="comments-section" class="comments-section">
            <h2 id="comments-count-title" class="section-title">Yorumlar (<?= $comment_count ?>)</h2>

            <?php if ($allow_comments !== 'no'): ?>
                <div class="comment-form-wrapper">
                    <?php if ($is_logged_in): ?>
                        <div id="comment-message-box"></div>
                        <form id="comment-form" action="/yazi/<?= urlencode($slug) ?>" method="POST" class="comment-form">
                            <input type="hidden" name="post_id" value="<?= $post_id ?>">
                            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(blogium_csrf_token(), ENT_QUOTES, 'UTF-8') ?>">
                            <div class="form-header">
                                <div class="comment-avatar"><i class="fas fa-user"></i></div><span><strong><?= htmlspecialchars($_SESSION['username'], ENT_QUOTES, 'UTF-8') ?></strong> olarak yorum yap</span>
                            </div>
                            <textarea name="content" placeholder="Düşüncelerinizi bizimle paylaşın..." required></textarea>
                            <div class="form-footer"><button type="submit" name="submit_comment" class="action-btn">Yorumu Gönder</button></div>
                        </form>
                    <?php else: ?>
                        <div class="login-prompt">
                            <div class="login-prompt-icon" aria-hidden="true">
                                <i class="far fa-comments"></i>
                            </div>
                            <h3 class="login-prompt-title">Sohbete katılın</h3>
                            <p class="login-prompt-desc">Bu yazı hakkında düşüncelerinizi paylaşmak ve diğer okuyucularla etkileşime geçmek için giriş yapın veya ücretsiz hesap oluşturun.</p>
                            <div class="login-prompt-actions">
                                <a href="<?= htmlspecialchars($post_signin_url, ENT_QUOTES, 'UTF-8') ?>" rel="nofollow" class="login-prompt-btn login-prompt-btn-primary">
                                    <i class="fas fa-sign-in-alt" aria-hidden="true"></i>
                                    <span>Giriş Yap</span>
                                </a>
                                <a href="<?= htmlspecialchars($post_signup_url, ENT_QUOTES, 'UTF-8') ?>" rel="nofollow" class="login-prompt-btn login-prompt-btn-secondary">
                                    <i class="fas fa-user-plus" aria-hidden="true"></i>
                                    <span>Kayıt Ol</span>
                                </a>
                            </div>
                        </div>
                    <?php endif; ?>
                </div>

                <div class="comments-list-container">
                    <div id="comments-list">
                        <?php foreach ($comments as $comment): ?>
                        <div class="comment-card">
                            <div class="comment-avatar"><?= htmlspecialchars(mb_strtoupper(mb_substr($comment['author'], 0, 1, 'UTF-8'), 'UTF-8'), ENT_QUOTES, 'UTF-8') ?></div>
                            <div class="comment-content">
                                <div class="comment-header"><strong><?= htmlspecialchars($comment['author'], ENT_QUOTES, 'UTF-8') ?></strong><span class="comment-date"><?= format_turkish_date($comment['created_at']) ?></span></div>
                                <div class="comment-body"><p><?= nl2br(htmlspecialchars($comment['content'], ENT_QUOTES, 'UTF-8')) ?></p></div>
                            </div>
                        </div>
                        <?php endforeach; ?>
                    </div>
                    <div id="no-comments-prompt" class="no-comments-prompt" style="<?= !empty($comments) ? 'display: none;' : '' ?>">
                        <i class="fas fa-comment-dots"></i>
                        <p>Henüz yorum yapılmamış. İlk yorumu siz yapın!</p>
                    </div>
                </div>

            <?php else: ?>
                <div class="comments-closed-prompt"><p><i class="fas fa-lock"></i> Bu yazıya yorumlar kapatılmıştır.</p></div>
            <?php endif; ?>
        </section>
    </main>

    <aside class="right-ad-column">
        <div class="sticky-ad-placeholder"><span>SAĞ REKLAM ALANI <br><small>(Örn: 160x600)</small></span></div>
    </aside>
</div>

<!-- Mobil Alt Aksiyon Çubuğu -->
<div class="mobile-action-bar">
    <button class="action-btn like-btn <?= $user_has_liked ? 'liked' : '' ?>" data-post-id="<?= $post_id ?>" data-action="like">
        <i class="<?= $user_has_liked ? 'fas' : 'far' ?> fa-heart"></i><span class="like-count"><?= $like_count ?></span>
    </button>
    <button class="action-btn save-btn <?= $user_has_saved ? 'saved' : '' ?>" data-post-id="<?= $post_id ?>" data-action="save">
        <i class="<?= $user_has_saved ? 'fas' : 'far' ?> fa-bookmark"></i><span class="save-count"><?= $save_count ?></span>
    </button>
    <button class="action-btn share-btn" onclick="sharePost()" aria-label="Yazıyı paylaş">
        <i class="far fa-share-square" aria-hidden="true"></i>
    </button>
    <?php if ($is_logged_in): ?>
        <a href="#comments-section" class="comment-cta-btn">Yorum Yap</a>
    <?php else: ?>
        <a href="<?= htmlspecialchars($post_signin_url, ENT_QUOTES, 'UTF-8') ?>" rel="nofollow" class="comment-cta-btn"><i class="fas fa-sign-in-alt" aria-hidden="true"></i><span>Giriş Yap</span></a>
    <?php endif; ?>
</div>

<script>
function showPostToast(message) {
    const existing = document.querySelector('.post-inline-toast');
    if (existing) existing.remove();
    const toast = document.createElement('div');
    toast.className = 'post-inline-toast';
    toast.setAttribute('role', 'status');
    toast.textContent = message;
    document.body.appendChild(toast);
    setTimeout(() => { toast.remove(); }, 3500);
}

// Paylaşım API Fonksiyonu (pano yedeği ile)
function sharePost() {
    if (navigator.share) {
        navigator.share({
            title: <?= json_encode($post_title) ?>,
            text: <?= json_encode($page_description) ?>,
            url: window.location.href
        })
        .catch(() => {});
        return;
    }
    const url = window.location.href;
    const fallbackCopy = () => {
        const ta = document.createElement('textarea');
        ta.value = url;
        ta.setAttribute('readonly', '');
        ta.style.position = 'fixed';
        ta.style.top = '-9999px';
        document.body.appendChild(ta);
        ta.select();
        try {
            document.execCommand('copy');
            showPostToast('Bağlantı kopyalandı! İstediğiniz yerde paylaşabilirsiniz.');
        } catch (e) {
            showPostToast('Bağlantı otomatik kopyalanamadı.');
        }
        document.body.removeChild(ta);
    };
    if (navigator.clipboard && navigator.clipboard.writeText) {
        navigator.clipboard.writeText(url)
            .then(() => showPostToast('Bağlantı kopyalandı! İstediğiniz yerde paylaşabilirsiniz.'))
            .catch(fallbackCopy);
    } else {
        fallbackCopy();
    }
}

document.addEventListener('DOMContentLoaded', function() {
    const isUserLoggedIn = <?= $is_logged_in ? 'true' : 'false' ?>;
    const signinFallbackUrl = <?= json_encode($post_signin_url) ?>;

    document.querySelectorAll('[data-post-id][data-action]').forEach(button => {
        button.addEventListener('click', function(e) {
            e.preventDefault();
            if (!isUserLoggedIn) {
                if (window.BlogiumAuth && typeof window.BlogiumAuth.goToLogin === 'function') {
                    window.BlogiumAuth.goToLogin();
                } else {
                    location.assign(signinFallbackUrl);
                }
                return;
            }
            const postId = this.dataset.postId;
            const actionType = this.dataset.action;
            const handlerUrl = actionType === 'like' ? '/handle_like.php' : '/handle_save.php';
            const allButtons = document.querySelectorAll(`[data-post-id="${postId}"][data-action="${actionType}"]`);

            fetch(handlerUrl, {
                method: 'POST',
                headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                body: `post_id=${encodeURIComponent(postId)}&csrf_token=${encodeURIComponent(<?= json_encode(blogium_csrf_token()) ?>)}`
            })
            .then(response => response.json())
            .then(data => {
                if (data.status === 'success') {
                    allButtons.forEach(btn => {
                        const countSpan = btn.querySelector(`.${actionType}-count`);
                        const textSpan = btn.querySelector('span:not([class])');
                        const icon = btn.querySelector('i');

                        const newCount = actionType === 'like' ? data.new_like_count : data.new_save_count;
                        if (countSpan) { countSpan.textContent = newCount; }

                        btn.classList.toggle(actionType === 'like' ? 'liked' : 'saved', data.action === actionType + 'd');

                        if (textSpan) {
                            textSpan.textContent = data.action === actionType + 'd' ? (actionType === 'like' ? 'Beğenildi' : 'Kaydedildi') : (actionType === 'like' ? 'Beğen' : 'Kaydet');
                        }

                        if (icon) {
                            icon.classList.toggle('fas', data.action === actionType + 'd');
                            icon.classList.toggle('far', data.action !== actionType + 'd');
                        }
                    });
                } else {
                    showPostToast(data.message || 'Bir hata oluştu.');
                }
            })
            .catch(error => console.error('Hata:', error));
        });
    });

    const mobileActionBar = document.querySelector('.mobile-action-bar');
    if (mobileActionBar) {
        let lastScrollTop = 0;
        window.addEventListener('scroll', function() {
            const scrollTop = window.pageYOffset || document.documentElement.scrollTop;
            if (scrollTop > lastScrollTop && scrollTop > 100) {
                mobileActionBar.classList.add('is-hidden');
            } else {
                mobileActionBar.classList.remove('is-hidden');
            }
            lastScrollTop = scrollTop <= 0 ? 0 : scrollTop;
        }, { passive: true });
    }

    const commentForm = document.getElementById('comment-form');
    if (commentForm) {
        const messageBox = document.getElementById('comment-message-box');
        const commentTextarea = commentForm.querySelector('textarea');

        const showMessage = (type, text) => {
            messageBox.textContent = text;
            messageBox.className = '';
            messageBox.classList.add(type, 'show');
            setTimeout(() => { messageBox.classList.remove('show'); }, 5000);
        };

        commentForm.addEventListener('submit', function(e) {
            e.preventDefault();
            const submitButton = commentForm.querySelector('button[type="submit"]');
            const originalButtonText = submitButton.innerHTML;
            submitButton.disabled = true;
            submitButton.innerHTML = 'Gönderiliyor...';
            messageBox.classList.remove('show', 'success', 'info', 'error');
            const formData = new FormData(commentForm);
            formData.append('ajax_comment', '1');

            fetch(window.location.href, {
                method: 'POST',
                body: formData
            })
            .then(response => response.json())
            .then(data => {
                if (data.status === 'success') {
                    showMessage('success', data.message);
                    commentTextarea.value = '';
                    const newCommentHtml = `<div class="comment-card" style="opacity:0; transform: translateY(-20px); transition: all 0.4s ease-out;"><div class="comment-avatar">${data.comment.author_initial}</div><div class="comment-content"><div class="comment-header"><strong>${data.comment.author}</strong><span class="comment-date">${data.comment.created_at}</span></div><div class="comment-body"><p>${data.comment.content}</p></div></div></div>`;
                    const commentsList = document.getElementById('comments-list');
                    commentsList.insertAdjacentHTML('afterbegin', newCommentHtml);
                    const newCommentElement = commentsList.firstElementChild;
                    setTimeout(() => { newCommentElement.style.opacity = '1'; newCommentElement.style.transform = 'translateY(0)'; }, 50);
                    const noCommentsPrompt = document.getElementById('no-comments-prompt');
                    if (noCommentsPrompt) { noCommentsPrompt.style.display = 'none'; }
                    const commentsTitle = document.getElementById('comments-count-title');
                    const currentCountText = commentsTitle.innerText.match(/\((\d+)\)/);
                    const currentCount = currentCountText ? parseInt(currentCountText[1], 10) : 0;
                    commentsTitle.innerText = `Yorumlar (${currentCount + 1})`;
                } else if (data.status === 'info') {
                    showMessage('info', data.message);
                    commentTextarea.value = '';
                } else {
                    showMessage('error', data.message);
                }
            })
            .catch(error => {
                console.error('Yorum gönderme hatası:', error);
                showMessage('error', 'Ağ hatası: Yorumunuz gönderilemedi.');
            })
            .finally(() => {
                submitButton.disabled = false;
                submitButton.innerHTML = originalButtonText;
            });
        });
    }
});
</script>

<?php
include __DIR__ . '/includes/footer.php';
?>
