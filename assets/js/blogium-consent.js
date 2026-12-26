/* Blogium first-party consent manager v1.1 (KVKK simetrik buton + tema uyumlu).
 * GA4 ve AdSense aktif olduğu için zorunlu olmayan çerezler açık rıza olmadan yüklenmez.
 * Çerezsiz ve kişisel veri içermeyen toplu sayfa görüntüleme sayımı sunucu tarafında
 * includes/aggregate_traffic.php ile rızadan bağımsız çalışır.
 * NOT: AİS/İngiltere/İsviçre reklam gösterimi için Google sertifikalı IAB TCF CMP gerekir.
 */
(function () {
    'use strict';

    var COOKIE = 'blogium_consent_v1';
    var MAX_AGE_MS = 180 * 24 * 60 * 60 * 1000;
    var GA_ID = 'G-LTMEQQ1J5Y';
    var ADS_CLIENT = 'ca-pub-9606147377305479';
    var preferences = null;
    var googleLoaded = false;
    var adsLoadPromise = null;
    var dialog = null;
    var banner = null;
    var previousFocus = null;
    var closingDialog = false;
    var dismissalDelay = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches ? 0 : 240;

    function getStored() {
        var match = document.cookie.match(/(?:^|;\s*)blogium_consent_v1=([^;]+)/);
        if (!match) return null;
        var fields;
        try { fields = decodeURIComponent(match[1]).split(':'); }
        catch (e) { return null; }
        if (fields.length !== 4 || fields[0] !== '1' || !/^[01]$/.test(fields[1]) ||
            !/^[01]$/.test(fields[2]) || !/^\d{13}$/.test(fields[3])) return null;
        var updated = Number(fields[3]);
        if (!Number.isFinite(updated) || Date.now() - updated > MAX_AGE_MS || updated > Date.now() + 60000) return null;
        return { analytics: fields[1] === '1', ads: fields[2] === '1' };
    }

    function consentValues(p) {
        return {
            analytics_storage: p && p.analytics ? 'granted' : 'denied',
            ad_storage: p && p.ads ? 'granted' : 'denied',
            ad_user_data: p && p.ads ? 'granted' : 'denied',
            ad_personalization: p && p.ads ? 'granted' : 'denied',
            functionality_storage: 'granted',
            security_storage: 'granted',
            personalization_storage: 'denied'
        };
    }

    window.dataLayer = window.dataLayer || [];
    window.gtag = window.gtag || function () { window.dataLayer.push(arguments); };
    window.gtag('consent', 'default', consentValues(null));
    preferences = getStored();
    if (preferences) window.gtag('consent', 'update', consentValues(preferences));

    function injectScript(url, onReady) {
        var script = document.createElement('script');
        script.async = true;
        script.src = url;
        if (onReady) script.onload = onReady;
        script.onerror = function () {
            console.warn('[Blogium] İzin verilen harici hizmet yüklenemedi.');
        };
        document.head.appendChild(script);
    }

    function enableAnalytics() {
        if (googleLoaded || !preferences || !preferences.analytics) return;
        googleLoaded = true;
        window.gtag('js', new Date());
        window.gtag('config', GA_ID, { send_page_view: true });
        injectScript('https://www.googletagmanager.com/gtag/js?id=' + encodeURIComponent(GA_ID));
    }

    function initializeAdSlots() {
        if (!preferences || !preferences.ads) return;
        document.querySelectorAll('ins.adsbygoogle[data-blogium-ad]').forEach(function (slot) {
            if (slot.dataset.blogiumAdLoaded || slot.getAttribute('data-adsbygoogle-status') === 'done') return;
            if (slot.getBoundingClientRect().width < 1) return;
            try {
                (window.adsbygoogle = window.adsbygoogle || []).push({});
                slot.dataset.blogiumAdLoaded = '1';
                var placeholder = slot.closest('.ad-placeholder');
                if (placeholder) {
                    var label = placeholder.querySelector('span');
                    if (label) label.hidden = true;
                }
            } catch (error) {
                console.warn('[Blogium] Reklam alanı başlatılamadı.', error);
            }
        });
    }

    function enableAds() {
        if (!preferences || !preferences.ads) return;
        if (!adsLoadPromise) {
            adsLoadPromise = new Promise(function (resolve) {
                var script = document.createElement('script');
                script.async = true;
                script.crossOrigin = 'anonymous';
                script.src = 'https://pagead2.googlesyndication.com/pagead/js/adsbygoogle.js?client=' + encodeURIComponent(ADS_CLIENT);
                script.onload = function () { resolve(true); };
                script.onerror = function () {
                    console.warn('[Blogium] AdSense yüklenemedi; reklam birimleri başlatılmadı.');
                    script.remove();
                    resolve(false);
                };
                document.head.appendChild(script);
            });
        }
        adsLoadPromise.then(function (success) {
            if (success) window.requestAnimationFrame(initializeAdSlots);
            else adsLoadPromise = null;
        });
    }

    function trackFirstConsentedVisit() {
        if (!preferences || !preferences.analytics || !window.fetch) return;
        window.fetch('/visitor_track.php', {
            method: 'POST',
            credentials: 'same-origin',
            headers: { 'Content-Type': 'application/x-www-form-urlencoded;charset=UTF-8' },
            body: 'page=' + encodeURIComponent(location.pathname + location.search),
            keepalive: true
        }).catch(function () {});
    }

    function activateAllowed() {
        if (!preferences) return;
        window.gtag('consent', 'update', consentValues(preferences));
        if (preferences.analytics) enableAnalytics();
        if (preferences.ads) enableAds();
    }

    function closeDialog() {
        if (!dialog || closingDialog) return;
        closingDialog = true;
        var current = dialog;
        current.classList.add('is-closing');
        document.body.classList.remove('blogium-consent-modal-open');
        window.setTimeout(function () {
            current.remove();
            if (dialog === current) dialog = null;
            closingDialog = false;
            if (previousFocus && typeof previousFocus.focus === 'function' && previousFocus.isConnected) previousFocus.focus();
            previousFocus = null;
        }, dismissalDelay);
    }

    function hideBanner() {
        if (!banner) return;
        var current = banner;
        banner = null;
        current.classList.add('is-closing');
        window.setTimeout(function () { current.remove(); }, dismissalDelay);
    }

    function save(next) {
        var prior = preferences;
        var record = { version: 1, analytics: !!next.analytics, ads: !!next.ads, updated: Date.now() };
        var cookieValue = ['1', record.analytics ? '1' : '0', record.ads ? '1' : '0', record.updated].join(':');
        document.cookie = COOKIE + '=' + encodeURIComponent(cookieValue) + '; Path=/; Max-Age=15552000; SameSite=Lax' +
            (location.protocol === 'https:' ? '; Secure' : '');
        preferences = { analytics: record.analytics, ads: record.ads };
        closeDialog();
        hideBanner();
        if (prior && ((prior.analytics && !preferences.analytics) || (prior.ads && !preferences.ads))) {
            window.setTimeout(function () { window.location.reload(); }, dismissalDelay);
            return;
        }
        activateAllowed();
        if (preferences.analytics && !(prior && prior.analytics)) trackFirstConsentedVisit();
        document.dispatchEvent(new CustomEvent('blogium:consent-changed', { detail: preferences }));
    }

    function makeButton(text, className, callback) {
        var button = document.createElement('button');
        button.type = 'button';
        button.className = className;
        button.textContent = text;
        button.addEventListener('click', callback);
        return button;
    }

    function showBanner() {
        if (preferences || banner || !document.body) return;
        banner = document.createElement('section');
        banner.className = 'blogium-consent-banner';
        banner.setAttribute('aria-label', 'Çerez tercihleri');
        var info = document.createElement('div');
        info.className = 'blogium-consent-copy';
        info.innerHTML = '<strong>Çerez tercihleriniz</strong>' +
            '<p>Oturum, güvenlik ve çerezsiz toplu görüntüleme sayımı dışında isteğe bağlı Google Analytics ve Google AdSense çerezleri açık rızanız olmadan çalıştırılmaz. ' +
            '<a href="/cerez-politikasi">Çerez Politikası</a> · <a href="/kvkk-aydinlatma">KVKK Aydınlatma</a></p>';
        var actions = document.createElement('div');
        actions.className = 'blogium-consent-actions';
        actions.appendChild(makeButton('Tümünü reddet', 'blogium-consent-btn-equal', function () { save({ analytics: false, ads: false }); }));
        actions.appendChild(makeButton('Tercihleri yönet', 'blogium-consent-btn-equal', openSettings));
        actions.appendChild(makeButton('Tümünü kabul et', 'blogium-consent-btn-equal', function () { save({ analytics: true, ads: true }); }));
        banner.appendChild(info);
        banner.appendChild(actions);
        document.body.appendChild(banner);
    }

    function openSettings() {
        if (dialog || !document.body) return;
        previousFocus = document.activeElement;
        dialog = document.createElement('div');
        dialog.className = 'blogium-consent-backdrop';
        dialog.innerHTML =
            '<div class="blogium-consent-dialog" role="dialog" aria-modal="true" aria-labelledby="blogium-consent-title" tabindex="-1">' +
            '<div class="blogium-consent-dialog-head"><div><h2 id="blogium-consent-title">Çerez tercihleri</h2><p>Tercihlerinizi istediğiniz zaman değiştirebilirsiniz.</p></div><button type="button" class="blogium-consent-close" aria-label="Tercih penceresini kapat">×</button></div>' +
            '<div class="blogium-consent-option"><div><strong>Zorunlu</strong><small>Oturum açma, güvenlik ve tema tercihleri. Devre dışı bırakılamaz.</small></div><span class="blogium-consent-required">Her zaman aktif</span></div>' +
            '<label class="blogium-consent-option" for="blogium-analytics-choice"><span><strong>Analitik</strong><small>Google Analytics ile ayrıntılı kullanım istatistikleri.</small></span><input type="checkbox" id="blogium-analytics-choice"></label>' +
            '<label class="blogium-consent-option" for="blogium-ads-choice"><span><strong>Reklam</strong><small>Google AdSense reklamları ve ilgili depolama.</small></span><input type="checkbox" id="blogium-ads-choice"></label>' +
            '<p class="blogium-consent-footnote">Ayrıntılar: <a href="/gizlilik-politikasi">Gizlilik Politikası</a>, <a href="/cerez-politikasi">Çerez Politikası</a> ve <a href="/kvkk-aydinlatma">KVKK Aydınlatma</a>.</p>' +
            '<div class="blogium-consent-dialog-actions"></div></div>';
        document.body.appendChild(dialog);
        document.body.classList.add('blogium-consent-modal-open');
        dialog.querySelector('#blogium-analytics-choice').checked = !!(preferences && preferences.analytics);
        dialog.querySelector('#blogium-ads-choice').checked = !!(preferences && preferences.ads);
        dialog.querySelector('.blogium-consent-close').addEventListener('click', closeDialog);
        dialog.addEventListener('click', function (event) { if (event.target === dialog) closeDialog(); });
        dialog.addEventListener('keydown', function (event) {
            if (event.key === 'Escape') { event.preventDefault(); closeDialog(); }
            if (event.key === 'Tab') {
                var focusables = Array.from(dialog.querySelectorAll('button, a, input')).filter(function (el) { return !el.disabled; });
                if (!focusables.length) return;
                var first = focusables[0], last = focusables[focusables.length - 1];
                if (event.shiftKey && document.activeElement === first) { event.preventDefault(); last.focus(); }
                else if (!event.shiftKey && document.activeElement === last) { event.preventDefault(); first.focus(); }
            }
        });
        var buttons = dialog.querySelector('.blogium-consent-dialog-actions');
        buttons.appendChild(makeButton('Tümünü reddet', 'blogium-consent-btn-equal', function () { save({ analytics: false, ads: false }); }));
        buttons.appendChild(makeButton('Seçimlerimi kaydet', 'blogium-consent-btn-equal', function () {
            save({ analytics: dialog.querySelector('#blogium-analytics-choice').checked, ads: dialog.querySelector('#blogium-ads-choice').checked });
        }));
        dialog.querySelector('.blogium-consent-close').focus();
    }

    function onReady() {
        activateAllowed();
        if (!preferences) showBanner();
        document.addEventListener('click', function (event) {
            var opener = event.target.closest('[data-blogium-consent-open]');
            if (!opener) return;
            event.preventDefault();
            openSettings();
        });
    }

    window.blogiumConsent = {
        getPreferences: function () { return preferences ? { analytics: preferences.analytics, ads: preferences.ads } : null; },
        openSettings: openSettings
    };
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', onReady);
    else onReady();
})();
