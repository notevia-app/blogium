<?php
// Blogium footer: linkler bilerek gruplanmıştır; sayfa kayıtları footer'da tekrar listelenmez.
$footer_desc = isset($site_settings['site_desc']) && trim((string)$site_settings['site_desc']) !== ''
    ? (string)$site_settings['site_desc']
    : 'Bilimden teknolojiye, uzaydan sanata; merak ettiğiniz konuları keşfedin.';
$brand_wordmark = trim((string)($site_settings['site_title'] ?? 'Blogium')) !== ''
    ? preg_replace('/\.+$/u', '', (string)($site_settings['site_title'] ?? 'Blogium'))
    : 'Blogium';
?>
<style>
.site-footer{background:linear-gradient(155deg,#19263c 0%,#111a2b 75%);color:#aab8ce;padding:64px 20px 25px;margin-top:76px;border-top:1px solid rgba(148,163,184,.15);font-family:Inter,system-ui,-apple-system,sans-serif}
.footer-container{max-width:1200px;margin:0 auto}
.footer-grid{display:grid;grid-template-columns:minmax(290px,1.7fr) minmax(120px,.75fr) minmax(160px,1fr) minmax(185px,1.1fr);gap:48px;align-items:start;padding-bottom:52px}
.footer-brand-title {
    display: inline-flex;
    align-items: center;
    gap: 0;
    color: #fff !important;
    text-decoration: none;
    font-family: Inter, system-ui, -apple-system, sans-serif;
    font-size: 24px;
    font-weight: 850;
    letter-spacing: -.06em;
    line-height: 1;
    transition: opacity .25s ease;
}

.footer-brand-title:hover {
    opacity: .9;
}

.footer-brand-word {
    color: #fff !important;
}

.footer-brand-dot {
    color: #6a91ff !important;
}

html[data-theme="dark"] .footer-brand-title {
    color: #fff !important;
}
html[data-theme="dark"] .footer-brand-title{color:#fff}
.footer-desc{font-size:14px;line-height:1.85;color:#acbbce;max-width:390px;margin:18px 0 0;display:-webkit-box;-webkit-line-clamp:4;-webkit-box-orient:vertical;overflow:hidden}
.footer-tagline{color:#d6e0f2;font-size:12px;font-weight:600;letter-spacing:.08em;text-transform:uppercase;margin:23px 0 0}
.footer-widget-title{color:#f4f7fd;font-size:12px;font-weight:750;margin:4px 0 19px;letter-spacing:.11em;text-transform:uppercase}
.footer-nav{list-style:none;margin:0;padding:0;display:flex;flex-direction:column;align-items:flex-start;gap:13px}
.footer-nav li{margin:0;padding:0;list-style:none}
.footer-nav a,.footer-nav button{display:inline-block;background:none;border:0;padding:0;color:#aab8ce;text-align:left;text-decoration:none;font:500 13.5px/1.55 Inter,system-ui,-apple-system,sans-serif;cursor:pointer;transition:color .2s ease,transform .2s ease}
.footer-nav a:hover,.footer-nav button:hover{color:#fff;transform:translateX(3px)}
.footer-nav a:focus-visible,.footer-nav button:focus-visible,.footer-brand-title:focus-visible,.footer-notification:focus-visible{outline:2px solid #a5b4fc;outline-offset:5px;border-radius:3px}
.footer-notification{display:inline-flex;align-items:center;gap:9px;margin-top:24px;padding:10px 14px;border:1px solid rgba(148,163,184,.32);background:rgba(255,255,255,.045);color:#e2e8f0;border-radius:11px;font:600 12px/1.3 Inter,system-ui,sans-serif;cursor:pointer;transition:background .2s,border-color .2s,transform .2s}
.footer-notification:hover{background:rgba(255,255,255,.1);border-color:rgba(165,180,252,.55);transform:translateY(-2px)}
.footer-notification[hidden]{display:none!important}
.footer-bottom{display:flex;justify-content:space-between;align-items:center;gap:16px;border-top:1px solid rgba(148,163,184,.18);padding-top:24px;color:#8799b4;font-size:12px}
.footer-bottom-note{font-size:12px;color:#8799b4}
@media(max-width:1040px){.footer-grid{grid-template-columns:1.6fr 1fr 1fr;gap:38px}.footer-brand{grid-column:1 / -1}.footer-desc{max-width:570px}}
@media(max-width:650px){.site-footer{padding:47px 20px 22px;margin-top:55px}.footer-grid{grid-template-columns:repeat(2,minmax(0,1fr));column-gap:25px;row-gap:34px;padding-bottom:38px}.footer-brand{grid-column:1/-1}.footer-desc{max-width:100%;-webkit-line-clamp:5}.footer-widget-title{font-size:11px;margin-bottom:16px}.footer-nav{gap:12px}.footer-nav a,.footer-nav button{font-size:13px}.footer-bottom{align-items:flex-start;flex-direction:column;gap:7px}}
@media(max-width:365px){.footer-grid{grid-template-columns:1fr}.footer-brand{grid-column:auto}}
@media(prefers-reduced-motion:reduce){.site-footer *{transition:none!important}}
</style>
<footer class="site-footer">
  <div class="footer-container">
    <div class="footer-grid">
      <section class="footer-brand" aria-label="Blogium">
        <a class="footer-brand-title" href="/" aria-label="<?= htmlspecialchars($brand_wordmark) ?> ana sayfa"><span class="footer-brand-word"><?= htmlspecialchars($brand_wordmark) ?></span><span class="footer-brand-dot">.</span></a>
        <p class="footer-desc"><?= htmlspecialchars($footer_desc, ENT_QUOTES, 'UTF-8') ?></p>
        <button type="button" id="enable-notifications" class="footer-notification" hidden><i class="far fa-bell" aria-hidden="true"></i><span>Bildirimleri aç</span></button>
      </section>
      <nav class="footer-widget" aria-label="Keşfet">
        <h2 class="footer-widget-title">Keşfet</h2>
        <ul class="footer-nav">
          <li><a href="/">Ana sayfa</a></li>
          <li><a href="/hakkimizda">Hakkımızda</a></li>
        </ul>
      </nav>
      <nav class="footer-widget" aria-label="Destek">
        <h2 class="footer-widget-title">Destek</h2>
        <ul class="footer-nav">
          <li><a href="/iletisim">İletişim</a></li>
          <li><a href="/hesap-silme">Hesap ve veri silme</a></li>
          <li><button type="button" data-blogium-consent-open>Çerez tercihlerini yönet</button></li>
        </ul>
      </nav>
      <nav class="footer-widget" aria-label="Yasal bilgiler">
        <h2 class="footer-widget-title">Yasal bilgiler</h2>
        <ul class="footer-nav">
          <li><a href="/gizlilik-politikasi">Gizlilik politikası</a></li>
          <li><a href="/cerez-politikasi">Çerez politikası</a></li>
          <li><a href="/kvkk-aydinlatma">KVKK aydınlatma metni</a></li>
          <li><a href="/kullanici-sozlesmesi">Kullanıcı sözleşmesi</a></li>
          <li><a href="/kullanim-kosullari">Kullanım koşulları</a></li>
        </ul>
      </nav>
    </div>
    <div class="footer-bottom"><span>© <?= date('Y') ?> Blogium. Tüm hakları saklıdır.</span></div>
  </div>
</footer>

<!-- Messaging SDK loads on demand, not during the critical rendering path. -->

<script>
// --- FIREBASE AYARLARI ---
// Firebase Console -> Proje Ayarları -> Genel -> Web Uygulaması -> Config
const firebaseConfig = {
  apiKey: "AIzaSyDIhB3_I0-3lRJs-R58_Xk_-6pgNlwuKoc",
  authDomain: "blogiumapp-cd5d9.firebaseapp.com",
  projectId: "blogiumapp-cd5d9",
  storageBucket: "blogiumapp-cd5d9.firebasestorage.app",
  messagingSenderId: "82323424969",
  appId: "1:82323424969:web:79c6487689015e0a3a6f18"
};

// Firebase Başlat
let messaging = null;
let messagingInitPromise = null;
function loadFirebaseMessaging() {
    if (messagingInitPromise) return messagingInitPromise;
    const loadScript = src => new Promise((resolve, reject) => {
        const script = document.createElement('script');
        script.src = src;
        script.async = true;
        script.onload = resolve;
        script.onerror = reject;
        document.head.appendChild(script);
    });
    messagingInitPromise = loadScript('https://www.gstatic.com/firebasejs/9.6.1/firebase-app-compat.js')
        .then(() => loadScript('https://www.gstatic.com/firebasejs/9.6.1/firebase-messaging-compat.js'))
        .then(() => {
            if (!firebase.apps.length) firebase.initializeApp(firebaseConfig);
            return firebase.messaging.isSupported() ? firebase.messaging() : null;
        }).then(instance => {
            messaging = instance;
            if (messaging) messaging.onMessage(payload => console.log('Ön plan bildirimi:', payload));
            return instance;
        }).catch(error => {
            messagingInitPromise = null;
            console.error('Firebase yüklenemedi:', error);
            return null;
        });
    return messagingInitPromise;
}

// Bildirim İzni İste ve Token Al
function requestNotificationPermission() {
    if (!('Notification' in window) || !('serviceWorker' in navigator)) return;
    Notification.requestPermission().then(async (permission) => {
        if (permission === 'granted') {
            console.log('Bildirim izni verildi.');
            
            // Token Al (VAPID Key Gerekli)
            // Firebase Console -> Cloud Messaging -> Web Push certificates -> Key Pair
            const instance = await loadFirebaseMessaging();
            if (!instance) return;
            instance.getToken({ vapidKey: 'BHZpYiW_OY3VP6CKbTS8Glxl8Ib9q2I_rrmrBUc-bHWelc0TCQgD10Odl18muUwnydj60dS5ILjKdhd8GmO-Jkg' }).then((currentToken) => {
                if (currentToken) {
                    console.log('Token alındı:', currentToken);
                    saveTokenToDatabase(currentToken);
                } else {
                    console.log('Token oluşturulamadı.');
                }
            }).catch((err) => {
                console.log('Token alma hatası:', err);
            });
        } else {
            console.log('Bildirim izni reddedildi.');
        }
    });
}

// Token'ı PHP'ye gönderip kaydet
function saveTokenToDatabase(token) {
    fetch('/save_token.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ token: token })
    })
    .then(response => response.json())
    .then(data => console.log('Sunucu yanıtı:', data))
    .catch(err => console.error('Token kaydedilemedi:', err));
}

// İzin yalnızca kullanıcı butona tıkladığında istenir.
document.addEventListener('DOMContentLoaded', function() {
    const enableButton = document.getElementById('enable-notifications');
    if (enableButton && 'Notification' in window && 'serviceWorker' in navigator && Notification.permission === 'default') {
        enableButton.hidden = false;
        enableButton.addEventListener('click', requestNotificationPermission);
    }
    // Refresh a previously granted token after the page becomes idle, without delaying LCP.
    if ('Notification' in window && 'serviceWorker' in navigator && Notification.permission === 'granted') {
        const refresh = () => loadFirebaseMessaging().then(instance => {
            if (instance) instance.getToken({ vapidKey: 'BHZpYiW_OY3VP6CKbTS8Glxl8Ib9q2I_rrmrBUc-bHWelc0TCQgD10Odl18muUwnydj60dS5ILjKdhd8GmO-Jkg' })
                .then(token => { if (token) saveTokenToDatabase(token); }).catch(console.error);
        });
        if ('requestIdleCallback' in window) requestIdleCallback(refresh, { timeout: 8000 });
        else setTimeout(refresh, 3500);
    }
});

// Foreground listener is attached once messaging finishes loading.
</script>
<!-- Fixed, color-scheme-aware navigation feedback; no external dependency. -->
<div id="blogiumLoadingBar" class="blogium-loading-bar" role="progressbar" aria-label="Sayfa yükleniyor" hidden></div>
<script>
(function () {
    const bar = document.getElementById('blogiumLoadingBar');
    if (!bar) return;
    let pending = [];
    function clearPending() { pending.forEach(clearTimeout); pending = []; }
    function position(amount) {
        bar.style.transform = 'scaleX(' + amount + ')';
    }
    const progress = {
        start() {
            clearPending();
            bar.hidden = false;
            position(.08);
            // Force initial style before animating width.
            void bar.offsetWidth;
            bar.classList.add('is-loading');
            requestAnimationFrame(() => position(.55));
            pending.push(setTimeout(() => position(.77), 360));
            pending.push(setTimeout(() => position(.9), 1250));
        },
        done() {
            clearPending();
            if (bar.hidden) return;
            position(1);
            pending.push(setTimeout(() => {
                bar.classList.remove('is-loading');
                pending.push(setTimeout(() => { bar.hidden = true; position(0); }, 200));
            }, 170));
        }
    };
    window.blogiumProgress = progress;
    document.addEventListener('click', function (event) {
        if (event.defaultPrevented || event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) return;
        const link = event.target.closest('a[href]');
        if (!link || link.hasAttribute('download') || (link.target && link.target !== '_self')) return;
        const href = link.getAttribute('href');
        if (!href || href[0] === '#' || /^\s*(?:javascript:|mailto:|tel:)/i.test(href)) return;
        let url;
        try { url = new URL(link.href, location.href); } catch (e) { return; }
        if (url.origin !== location.origin) return;
        if (url.pathname === location.pathname && url.search === location.search && url.hash) return;
        progress.start();
    });
    document.addEventListener('submit', function (event) {
        if (!event.defaultPrevented) progress.start();
    });
    window.addEventListener('pageshow', function (event) {
        // Back-forward cache restores the previous document with its JS state intact.
        if (event.persisted) progress.done();
    });
})();
</script>
</body>
</html>
