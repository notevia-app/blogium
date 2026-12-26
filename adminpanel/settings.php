<?php
/**
 * Blogium - Site Ayarları v3.2
 * Düzeltmeler: hata gösterimi, güvenli dosya yükleme, CSRF, ayar satırı sıralaması
 */

// --- OTURUM SÜRESİ AYARI (1 SAAT) ---
ini_set('session.gc_maxlifetime', 3600);
session_set_cookie_params(3600);
session_start();
require_once __DIR__ . '/includes/security.php';

if (isset($_SESSION['LAST_ACTIVITY']) && (time() - $_SESSION['LAST_ACTIVITY'] > 3600)) {
    session_unset();
    session_destroy();
    header("Location: index.php?timeout=1");
    exit;
}
$_SESSION['LAST_ACTIVITY'] = time();
// ------------------------------------

if (!isset($_SESSION['admin_logged_in'])) { header("Location: index.php"); exit; }
require 'includes/db.php';

// CSRF token
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$message = '';
$message_type = ''; // 'success' veya 'error'

function setMessage(&$message, &$type, $text, $kind) {
    $message = $text;
    $type = $kind;
}

try {
    // Ayarları çek (her zaman aynı satır: en küçük id)
    $settings = $pdo->query("SELECT * FROM settings ORDER BY id ASC LIMIT 1")->fetch(PDO::FETCH_ASSOC);

    // Admin bilgilerini çek
    $admin_stmt = $pdo->prepare("SELECT * FROM admins WHERE username = ?");
    $admin_stmt->execute([$_SESSION['admin_username']]);
    $current_admin = $admin_stmt->fetch(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    error_log('Admin settings DB: ' . $e->getMessage());
    http_response_code(500); exit('Veritabanı işlemi başarısız.');
}

if (!$current_admin) { session_destroy(); header("Location: index.php"); exit; }

// Günün Sözü JSON dosyasını oku
$quote_file = __DIR__ . '/../quote_of_the_day.json';
$current_quote = ['quote' => '', 'author' => ''];
if (file_exists($quote_file)) {
    $json_content = file_get_contents($quote_file);
    $current_quote = json_decode($json_content, true) ?: $current_quote;
}

/**
 * Görsel yükleme.
 * Dönüş: string (yeni URL) | null (dosya seçilmedi) | false (geçersiz / hata)
 */
function uploadImageToRoot($fileField, $baseName, array $allowedExt) {
    if (!isset($_FILES[$fileField]) || $_FILES[$fileField]['error'] === UPLOAD_ERR_NO_FILE) {
        return null;
    }
    if ($_FILES[$fileField]['error'] !== UPLOAD_ERR_OK || $_FILES[$fileField]['size'] > 5 * 1024 * 1024) {
        return false;
    }

    $tmpName = $_FILES[$fileField]['tmp_name'];
    $ext = strtolower(pathinfo($_FILES[$fileField]['name'], PATHINFO_EXTENSION));
    if (!is_uploaded_file($tmpName) || !in_array($ext, $allowedExt, true)) return false;
    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $mime = (string)$finfo->file($tmpName);
    $mimeMap = [
        'png' => ['image/png'], 'jpg' => ['image/jpeg'], 'jpeg' => ['image/jpeg'],
        'webp' => ['image/webp'], 'ico' => ['image/x-icon', 'image/vnd.microsoft.icon', 'application/octet-stream'],
    ];
    if (!in_array($mime, $mimeMap[$ext] ?? [], true)) return false;
    if ($ext === 'ico' && file_get_contents($tmpName, false, null, 0, 4) !== "\x00\x00\x01\x00") return false;
    $info = @getimagesize($tmpName);
    if ($info === false || (int)($info[0] ?? 0) > 5000 || (int)($info[1] ?? 0) > 5000) return false;
    $rootPath = realpath(__DIR__ . '/..');
    if ($rootPath === false) return false;
    $targetPath = $rootPath . '/' . $baseName . '.' . $ext;
    if (move_uploaded_file($tmpName, $targetPath)) {
        return '/' . $baseName . '.' . $ext . '?v=' . time();
    }
    return false;
}

if ($_SERVER["REQUEST_METHOD"] === "POST") {

    if (!hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'] ?? '')) {
        setMessage($message, $message_type, "Güvenlik doğrulaması başarısız. Sayfayı yenileyip tekrar deneyin.", 'error');
    } else {

        // --- 1. SİTE AYARLARI GÜNCELLEME ---
        if (isset($_POST['update_site_settings'])) {
            $site_title      = trim($_POST['site_title'] ?? '');
            $site_slogan     = trim($_POST['site_slogan'] ?? '');
            $site_desc       = trim($_POST['site_desc'] ?? '');
            $seo_description = trim($_POST['seo_description'] ?? '');
            $meta_tags       = trim($_POST['meta_tags'] ?? '');

            $favicon_url = $settings['favicon_url'] ?? '';
            $logo_url    = $settings['logo_url'] ?? '';
            $errors = [];

            if ($site_title === '') {
                $errors[] = "Site başlığı boş bırakılamaz.";
            }
            if (mb_strlen($site_title, 'UTF-8') > 90 || mb_strlen($site_slogan, 'UTF-8') > 140) {
                $errors[] = "Site başlığı 90, slogan ise 140 karakteri geçemez.";
            }
            if (mb_strlen($seo_description, 'UTF-8') > 300 || mb_strlen($site_desc, 'UTF-8') > 1200) {
                $errors[] = "SEO açıklaması en fazla 300; footer açıklaması en fazla 1200 karakter olabilir.";
            }

            $new_fav = uploadImageToRoot('favicon', 'favicon', ['ico', 'png']);
            if ($new_fav === false) $errors[] = "Favicon yüklenemedi (yalnızca geçerli .ico veya .png).";
            elseif ($new_fav !== null) $favicon_url = $new_fav;

            $new_logo = uploadImageToRoot('logo', 'logo', ['png', 'jpg', 'jpeg', 'webp']);
            if ($new_logo === false) $errors[] = "Logo yüklenemedi (yalnızca geçerli .png, .jpg, .webp).";
            elseif ($new_logo !== null) $logo_url = $new_logo;

            if (empty($errors)) {
                try {
                    if ($settings) {
                        $sql = "UPDATE settings SET site_title=?, site_slogan=?, site_desc=?, seo_description=?, meta_tags=?, favicon_url=?, logo_url=? WHERE id=?";
                        $pdo->prepare($sql)->execute([$site_title, $site_slogan, $site_desc, $seo_description, $meta_tags, $favicon_url, $logo_url, $settings['id']]);
                    } else {
                        $sql = "INSERT INTO settings (site_title, site_slogan, site_desc, seo_description, meta_tags, favicon_url, logo_url) VALUES (?, ?, ?, ?, ?, ?, ?)";
                        $pdo->prepare($sql)->execute([$site_title, $site_slogan, $site_desc, $seo_description, $meta_tags, $favicon_url, $logo_url]);
                    }
                    $settings = $pdo->query("SELECT * FROM settings ORDER BY id ASC LIMIT 1")->fetch(PDO::FETCH_ASSOC);

                    // Günün sözünü kaydet (JSON)
                    $quote_data = [
                        'quote'      => trim($_POST['daily_quote'] ?? ''),
                        'author'     => trim($_POST['daily_quote_author'] ?? ''),
                        'updated_at' => date('Y-m-d H:i:s')
                    ];
                    $written = @file_put_contents($quote_file, json_encode($quote_data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));

                    if ($written !== false) {
                        $current_quote = $quote_data;
                        setMessage($message, $message_type, "Ayarlar ve Günün Sözü başarıyla güncellendi.", 'success');
                    } else {
                        setMessage($message, $message_type, "Ayarlar kaydedildi ancak Günün Sözü dosyası yazılamadı (quote_of_the_day.json için yazma izni gerekli).", 'error');
                    }
                } catch (PDOException $e) {
                    setMessage($message, $message_type, "Veritabanı işlemi başarısız.", 'error');
                }
            } else {
                setMessage($message, $message_type, implode(' ', $errors), 'error');
            }
        }

        // --- 2. ADMIN HESAP GÜNCELLEME ---
        if (isset($_POST['update_admin_settings'])) {
            $new_username     = trim($_POST['new_username'] ?? '');
            $current_password = $_POST['current_password'] ?? '';
            $new_password     = $_POST['new_password'] ?? '';
            $confirm_password = $_POST['confirm_password'] ?? '';
            $error = null;

            if ($new_username === '' || $current_password === '') {
                $error = "Kullanıcı adı ve mevcut şifre zorunludur.";
            } elseif (!preg_match('/^[\p{L}\p{N}_.-]{3,80}$/u', $new_username)) {
                $error = "Kullanıcı adı 3-80 karakter olmalı; harf, rakam, nokta, tire veya alt çizgi içermelidir.";
            } elseif (!password_verify($current_password, $current_admin['password'])) {
                $error = "Mevcut şifrenizi yanlış girdiniz.";
            }

            $password_to_update = $current_admin['password'];
            if ($error === null && $new_password !== '') {
                if ($new_password !== $confirm_password) {
                    $error = "Yeni şifreler birbiriyle uyuşmuyor.";
                } elseif (strlen($new_password) < 12) {
                    $error = "Yeni şifre en az 12 karakter olmalıdır.";
                } else {
                    $password_to_update = password_hash($new_password, PASSWORD_DEFAULT);
                }
            }

            if ($error !== null) {
                setMessage($message, $message_type, $error, 'error');
            } else {
                try {
                    $upd = $pdo->prepare("UPDATE admins SET username = ?, password = ? WHERE id = ?");
                    $upd->execute([$new_username, $password_to_update, $current_admin['id']]);
                    $_SESSION['admin_username'] = $new_username;
                    $current_admin['username'] = $new_username;
                    setMessage($message, $message_type, "Hesap bilgileri başarıyla güncellendi.", 'success');
                } catch (PDOException $e) {
                    setMessage($message, $message_type, "Hesap güncellenemedi (kullanıcı adı zaten kullanımda olabilir).", 'error');
                }
            }
        }
    }
}
?>
<!DOCTYPE html><html lang="tr"><head><?php include 'includes/head.php'; ?></head><body><?php include 'includes/menu.php'; ?><main class="main-content"><section class="studio-hero"><div><div class="hero-eyebrow">SİTE YAPILANDIRMASI</div><h1>Blogium’u istediğin gibi yönet.</h1><p>Görünüm, arama motoru bilgileri, yayın kimliği ve yönetici hesabı ayarlarını güncelle.</p></div></section><div class="page-header"><div><div class="section-eyebrow">KONTROL PANELİ</div><h2 class="page-title">Site Ayarları</h2><p class="text-muted">Sitenin kimliğini ve yönetici bilgilerini buradan düzenle.</p></div></div><?php if ($message): ?><div class="alert <?= $message_type==='success'?'alert-success':'alert-error' ?>"><?= htmlspecialchars($message,ENT_QUOTES,'UTF-8') ?></div><?php endif; ?>
<nav class="studio-settings-nav" aria-label="Ayar bölümleri"><a href="#site-general"><i class="fa-solid fa-globe"></i> Genel</a><a href="#site-seo"><i class="fa-solid fa-magnifying-glass"></i> SEO</a><a href="#site-visual"><i class="fa-regular fa-image"></i> Görseller</a><a href="#site-quote"><i class="fa-solid fa-quote-left"></i> Günün Sözü</a><a href="#site-account"><i class="fa-solid fa-shield-halved"></i> Yönetici</a></nav>
<div class="studio-two-columns studio-settings-layout"><section><form method="POST" enctype="multipart/form-data">
<input type="hidden" name="csrf_token" value="<?= htmlspecialchars(admin_csrf_token(), ENT_QUOTES, 'UTF-8') ?>">
                    <input type="hidden" name="update_site_settings" value="1">

                    <div class="card settings-card" id="site-quote" style="border-left: 4px solid var(--primary);">
                        <div class="card-header">
                            <h3><i class="fas fa-quote-left"></i> Günün Sözü</h3>
                        </div>
                        <div class="card-body">
                            <div class="form-group">
                                <label class="form-label">Söz</label>
                                <textarea name="daily_quote" class="form-control" rows="2" placeholder="Günün ilham verici sözünü buraya yazın..."><?= htmlspecialchars($current_quote['quote'] ?? '') ?></textarea>
                            </div>
                            <div class="form-group">
                                <label class="form-label">Yazar / Kaynak</label>
                                <input type="text" name="daily_quote_author" class="form-control" value="<?= htmlspecialchars($current_quote['author'] ?? '') ?>" placeholder="Örn: Albert Einstein">
                            </div>
                        </div>
                    </div>

                    <div class="card settings-card" id="site-general">
                        <div class="card-header">
                            <h3><i class="fas fa-globe"></i> Genel Bilgiler</h3>
                        </div>
                        <div class="card-body">
                            <div class="form-group">
                                <label class="form-label">Site Başlığı</label>
                                <input type="text" name="site_title" id="site_title" class="form-control" maxlength="90" value="<?= htmlspecialchars($settings['site_title'] ?? '') ?>" required>
                                <small class="form-hint">Arama sonuçlarında markanızın adı olarak kullanılır.</small>
                            </div>
                            <div class="form-group">
                                <label class="form-label">Site Sloganı</label>
                                <input type="text" name="site_slogan" id="site_slogan" class="form-control" maxlength="140" value="<?= htmlspecialchars($settings['site_slogan'] ?? '') ?>">
                                <small class="form-hint">Ana sayfanın başlık etiketinde site adından sonra görünür.</small>
                            </div>
                            <div class="serp-preview">
                                <div class="serp-title" id="serp_title"></div>
                                <div class="serp-desc" id="serp_desc"></div>
                            </div>
                            <small class="text-muted">Google önizlemesi. Gerçek sonuçlar, Google siteyi yeniden taradığında güncellenir.</small>
                        </div>
                    </div>

                    <div class="card settings-card" id="site-seo">
                        <div class="card-header">
                            <h3><i class="fas fa-search"></i> SEO Ayarları</h3>
                        </div>
                        <div class="card-body">
                            <div class="form-group">
                                <label class="form-label">SEO Açıklaması</label>
                                <textarea name="seo_description" id="seo_description" class="form-control" rows="3" maxlength="300"><?= htmlspecialchars($settings['seo_description'] ?? '') ?></textarea>
                                <span class="length-label" id="seo_desc_count" aria-live="polite"></span>
                                <small class="form-hint">Ana sayfa için doğal bir özet yazın; 120–160 karakter iyi bir başlangıçtır, kesin bir Google sınırı değildir.</small>
                            </div>
                            <div class="form-group">
                                <label class="form-label">Anahtar Kelimeler</label>
                                <input type="text" name="meta_tags" class="form-control" value="<?= htmlspecialchars($settings['meta_tags'] ?? '') ?>">
                            </div>
                            <div class="form-group">
                                <label class="form-label">Footer Açıklaması</label>
                                <textarea name="site_desc" class="form-control" rows="2" maxlength="1200"><?= htmlspecialchars($settings['site_desc'] ?? '') ?></textarea>
                            </div>
                        </div>
                    </div>

                    <div class="card settings-card" id="site-visual">
                        <div class="card-header">
                            <h3><i class="fas fa-images"></i> Görseller</h3>
                        </div>
                        <div class="card-body">
                            <div class="form-group">
                                <label class="form-label">Site Logosu</label>
                                <div class="file-input-wrapper">
                                    <?php if(!empty($settings['logo_url'])): ?>
                                        <img src="<?= htmlspecialchars($settings['logo_url']) ?>" class="preview-img" alt="Logo">
                                    <?php endif; ?>
                                    <input type="file" name="logo" class="form-control" accept=".png,.jpg,.jpeg,.webp">
                                </div>
                            </div>
                            <div class="form-group">
                                <label class="form-label">Favicon</label>
                                <div class="file-input-wrapper">
                                    <?php if(!empty($settings['favicon_url'])): ?>
                                        <img src="<?= htmlspecialchars($settings['favicon_url']) ?>" class="preview-img" alt="Favicon">
                                    <?php endif; ?>
                                    <input type="file" name="favicon" class="form-control" accept=".ico,.png">
                                </div>
                            </div>
                            <button type="submit" class="btn btn-primary" style="margin-top:10px;">
                                <i class="fas fa-save"></i> Ayarları Kaydet
                            </button>
                        </div>
                    </div>
                </form></section><aside><form method="POST">
<input type="hidden" name="csrf_token" value="<?= htmlspecialchars(admin_csrf_token(), ENT_QUOTES, 'UTF-8') ?>">
                    <input type="hidden" name="update_admin_settings" value="1">
                    <div class="card settings-card" id="site-account">
                        <div class="card-header">
                            <h3><i class="fas fa-user-shield"></i> Yönetici Hesabı</h3>
                        </div>
                        <div class="card-body">
                            <div class="form-group">
                                <label class="form-label">Kullanıcı Adı</label>
                                <input type="text" name="new_username" class="form-control" value="<?= htmlspecialchars($current_admin['username']) ?>" required>
                            </div>
                            <hr style="border:0; border-top:1px solid var(--border-color); margin: 20px 0;">
                            <div class="form-group">
                                <label class="form-label">Yeni Şifre</label>
                                <input type="password" name="new_password" class="form-control" minlength="12" placeholder="Değiştirmek istemiyorsanız boş bırakın" autocomplete="new-password">
                                <small class="form-hint">Yeni şifre belirleyecekseniz en az 12 karakter kullanın.</small>
                            </div>
                            <div class="form-group">
                                <label class="form-label">Yeni Şifre (Tekrar)</label>
                                <input type="password" name="confirm_password" class="form-control" autocomplete="new-password">
                            </div>
                            <div class="alert alert-warning" style="background:#fff7ed; color:#c2410c; border:1px solid #ffedd5; padding:10px; font-size:0.85rem; margin-bottom:15px;">
                                <i class="fas fa-exclamation-circle"></i> Değişiklikleri kaydetmek için mevcut şifrenizi girmelisiniz.
                            </div>
                            <div class="form-group">
                                <label class="form-label">Mevcut Şifre <span style="color:red">*</span></label>
                                <input type="password" name="current_password" class="form-control" required autocomplete="current-password">
                            </div>
                            <button type="submit" class="btn btn-secondary" style="width:100%;">
                                <i class="fas fa-user-check"></i> Hesabı Güncelle
                            </button>
                        </div>
                    </div>
                </form><div class="studio-card studio-inset studio-accent-panel"><h3 class="studio-subheading">Bilgi</h3><p class="section-subtitle">Meta başlığı ve açıklamasındaki değişiklikler Google sonuçlarına, arama motoru sayfayı yeniden taradığında yansıyabilir.</p></div></aside></div></main><script>
    (function () {
        var t = document.getElementById('site_title');
        var s = document.getElementById('site_slogan');
        var d = document.getElementById('seo_description');
        function update() {
            var title = t.value.trim();
            var slogan = s.value.trim();
            document.getElementById('serp_title').textContent = slogan ? title + ' - ' + slogan : title;
            document.getElementById('serp_desc').textContent = d.value.trim();
            document.getElementById('seo_desc_count').textContent = d.value.length + ' / 300 karakter';
        }
        [t, s, d].forEach(function (el) { el.addEventListener('input', update); });
        update();
    })();
    </script></body></html>