<?php
/**
 * Blogium - Yeni Sayfa Ekle v9.1 (UTF-8 Karakter Düzeltmesi)
 */

// --- OTURUM SÜRESİ AYARI (1 SAAT) ---
ini_set('session.gc_maxlifetime', 3600); // Sunucu tarafında oturumu 1 saat (3600 sn) tut
session_set_cookie_params(3600); // Tarayıcı çerezini 1 saat tut

session_start();
require_once __DIR__ . '/includes/security.php';

// Eğer son işlemden bu yana 1 saat (3600 saniye) geçtiyse oturumu kapat
if (isset($_SESSION['LAST_ACTIVITY']) && (time() - $_SESSION['LAST_ACTIVITY'] > 3600)) {
    session_unset();     // Değişkenleri temizle
    session_destroy();   // Oturumu yok et
    header("Location: index.php?timeout=1"); // Giriş sayfasına yönlendir
    exit;
}

// Son işlem zamanını şu an olarak güncelle
$_SESSION['LAST_ACTIVITY'] = time();
// ------------------------------------
if (!isset($_SESSION['admin_logged_in'])) { header("Location: index.php"); exit; }
require 'includes/db.php';

$message = ""; $message_type = "";

// GARANTİ SLUG FONKSİYONU
function generateSlug($str) {
    $str = trim($str);
    $char_map = [
        'Ş' => 's', 'ş' => 's',
        'İ' => 'i', 'ı' => 'i',
        'Ğ' => 'g', 'ğ' => 'g',
        'Ü' => 'u', 'ü' => 'u',
        'Ö' => 'o', 'ö' => 'o',
        'Ç' => 'c', 'ç' => 'c',
        ' ' => '-',
    ];
    $str = strtr($str, $char_map);
    $str = mb_strtolower($str, 'UTF-8');
    $str = preg_replace('/[^a-z0-9-]/', '', $str);
    $str = preg_replace('/-+/', '-', $str);
    return trim($str, '-');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $title = trim($_POST['title'] ?? '');
    
    // --- DÜZELTME BURADA ---
    // TinyMCE'den gelen HTML kodlarını (örn: &uuml;) gerçek karakterlere (ü) çeviriyoruz.
    $raw_content = $_POST['content'] ?? '';
    $content = html_entity_decode($raw_content, ENT_QUOTES, 'UTF-8');
    // -----------------------

    $slug_raw = trim($_POST['slug'] ?? '');
    
    // SEO Verileri
    $meta_title = trim($_POST['meta_title'] ?? '');
    $meta_desc = trim($_POST['meta_desc'] ?? '');

    // Slug Belirleme
    if (!empty($slug_raw)) {
        $slug = generateSlug($slug_raw);
    } else {
        $slug = generateSlug($title);
    }

    if (empty($slug)) { $slug = 'sayfa-' . time(); }

    // Fiziksel PHP dosyalari veya rezerve edilen sabit rotalar ile cakisilmamali.
    $reserved_slugs = ['iletisim', 'signin', 'signup', 'index', 'post', 'page', 'category', 'search', 'random', 'account_settings', 'gizlilik-politikasi', 'cerez-politikasi', 'kvkk-aydinlatma', 'kullanim-kosullari', 'hesap-silme', 'hakkimizda', 'kullanici-sozlesmesi'];
    $route_conflict = in_array($slug, $reserved_slugs, true) || is_file(__DIR__ . '/../' . $slug . '.php') || is_dir(__DIR__ . '/../' . $slug);
    // Çakışma Kontrolü
    $check = $pdo->prepare("SELECT id FROM pages WHERE slug = ?");
    $check->execute([$slug]);
    
    if ($route_conflict || $check->rowCount() > 0) {
        $message = "Bu URL (<strong>$slug</strong>) zaten kullanılıyor.";
        $message_type = "alert-error";
    } else {
        try {
            $insert = $pdo->prepare("INSERT INTO pages (title, slug, content, meta_title, meta_description, created_at) VALUES (?, ?, ?, ?, ?, NOW())");
            if ($insert->execute([$title, $slug, $content, $meta_title, $meta_desc])) {
                header("Location: pages.php?success=created");
                exit;
            } else {
                $message = "Veritabanı hatası oluştu.";
                $message_type = "alert-error";
            }
        } catch (PDOException $e) {
            $message = "İşlem gerçekleştirilemedi.";
            $message_type = "alert-error";
        }
    }
}
?>
<!DOCTYPE html><html lang="tr"><head><?php include 'includes/head.php'; ?><script src="https://cdnjs.cloudflare.com/ajax/libs/tinymce/6.8.2/tinymce.min.js" referrerpolicy="origin"></script></head><body><?php include 'includes/menu.php'; ?><main class="main-content"><section class="studio-hero"><div><div class="hero-eyebrow">SAYFA EDİTÖRÜ</div><h1>Yeni Sayfa Oluştur</h1><p>Kurumsal bir sayfa oluştur ve SEO ayrıntılarını belirle.</p></div><div class="studio-inline-actions"><a class="btn btn-primary" href="pages.php"><i class="fa-solid fa-arrow-left"></i> Listeye dön</a></div></section><div class="page-header"><div><div class="section-eyebrow">İÇERİK FORMU</div><h2 class="page-title">İçerik ve yayın ayarları</h2><p class="text-muted">Oluşturduğun sayfa, Gizlilik Politikası ve Hakkımızda ile aynı modern görünümde yayımlanır.</p></div></div><?php if (!empty($message)): ?><div class="alert <?= htmlspecialchars($message_type??'alert-success',ENT_QUOTES,'UTF-8') ?>"><?= $message ?></div><?php endif; ?><div class="studio-form-page"><form method="POST">
<input type="hidden" name="csrf_token" value="<?= htmlspecialchars(admin_csrf_token(), ENT_QUOTES, 'UTF-8') ?>">
            <div class="form-grid" >
                
                <div class="form-main">
                    <div class="card">
                        <div class="card-body">
                            <div class="form-group">
                                <label class="form-label">Sayfa Başlığı</label>
                                <input type="text" id="title" name="title" class="form-control" style="font-size: 1.1rem; font-weight: 600;" value="<?= htmlspecialchars($title ?? '') ?>" required>
                            </div>
                            
                            <div class="form-group">
                                <label class="form-label">Kalıcı Bağlantı (URL)</label>
                                <div class="permalink-box">
                                    <span>site.com/</span>
                                    <input type="text" id="slug" name="slug" class="permalink-input" placeholder="otomatik-olusturulur" value="<?= htmlspecialchars($slug_raw ?? '') ?>">
                                </div>
                            </div>
                            
                            <div class="form-group">
                                <label class="form-label">İçerik</label>
                                <textarea id="editor" name="content"><?= htmlspecialchars($content ?? '') ?></textarea>
                            </div>
                        </div>
                    </div>

                    <div class="card" style="margin-top: 20px;">
                        <div class="card-header">
                            <h3><i class="fas fa-search"></i> SEO Ayarları</h3>
                        </div>
                        <div class="card-body">
                            <div class="form-group">
                                <label class="form-label">SEO Başlığı (Meta Title)</label>
                                <input type="text" name="meta_title" class="form-control" placeholder="Google'da görünecek başlık" value="<?= htmlspecialchars($meta_title ?? '') ?>">
                            </div>
                            <div class="form-group">
                                <label class="form-label">SEO Açıklaması (Meta Description)</label>
                                <textarea name="meta_desc" class="form-control" rows="3" placeholder="Sayfa hakkında kısa özet."><?= htmlspecialchars($meta_desc ?? '') ?></textarea>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="form-sidebar">
                    <div class="card">
                        <div class="card-header"><h3>Yayımla</h3></div>
                        <div class="card-body"><button type="submit" class="btn btn-primary" style="width: 100%;"><i class="fas fa-save"></i> Oluştur</button></div>
                    </div>
                </div>
            </div>
        </form></div></main><script>
        tinymce.init({
            selector: '#editor', height: 500, menubar: true,
            // Bu ayar önemli: TinyMCE'nin de karakterleri çevirmesini engeller
            entity_encoding: 'raw', 
            plugins: 'advlist autolink lists link image charmap preview anchor searchreplace visualblocks code fullscreen insertdatetime media table code help wordcount',
            toolbar: 'undo redo | blocks | bold italic backcolor | alignleft aligncenter alignright alignjustify | bullist numlist outdent indent | removeformat | help',
            language: 'tr', content_style: 'body { font-family:Inter,sans-serif; font-size:16px; color:#333; }'
        });
        
        const titleInput = document.getElementById('title');
        const slugInput = document.getElementById('slug');
        
        function trToEn(text) { 
            return text.replace(/Ğ/g, 'G').replace(/Ü/g, 'U').replace(/Ş/g, 'S').replace(/İ/g, 'I').replace(/Ö/g, 'O').replace(/Ç/g, 'C')
                       .replace(/ğ/g, 'g').replace(/ü/g, 'u').replace(/ş/g, 's').replace(/ı/g, 'i').replace(/ö/g, 'o').replace(/ç/g, 'c'); 
        }
        
        titleInput.addEventListener('input', function() { 
            if (slugInput.value.length === 0) { 
                let slug = trToEn(this.value).toLowerCase().trim(); 
                slug = slug.replace(/[^a-z0-9\s-_]/g, '').replace(/\s+/g, '-').replace(/-+/g, '-'); 
                slugInput.value = slug; 
            }
        });
    </script></body></html>