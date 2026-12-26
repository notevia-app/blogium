/* Preserve the page, filters and vertical position across sign-in / sign-up / email verification. */
(function () {
    'use strict';
    const authPath = /^\/(?:signin|signup)(?:\.php)?\/?$/i;
    const signupPath = /^\/signup(?:\.php)?\/?$/i;
    const excludedPath = /^\/(?:signin|signup|verify_email|verify_email_change|logout|forgot_password|reset_password)(?:\.php)?\/?$|^\/(?:sifre-sifirla|adminpanel)(?:\/|$)/i;
    const returnParam = '__blogium_return_scroll';

    function currentPage() {
        if (excludedPath.test(location.pathname)) return '/';
        const params = new URLSearchParams(location.search);
        Array.from(params.keys()).forEach(function (key) {
            const lk = key.toLowerCase();
            if (lk === 'redirect' || lk === 'scroll' || lk === returnParam) {
                params.delete(key);
            }
        });
        const query = params.toString();
        return location.pathname + (query ? '?' + query : '') + location.hash;
    }

    function authUrl(which) {
        const cleanPath = which === 'signup' ? '/signup' : '/signin';
        const url = new URL(cleanPath, location.origin);
        const target = currentPage();
        if (target !== '/') {
            url.searchParams.set('redirect', target);
            const scrollVal = Math.min(10000000, Math.max(0, Math.round(window.scrollY || 0)));
            if (scrollVal > 0) url.searchParams.set('scroll', String(scrollVal));
        }
        return url.pathname + url.search;
    }

    window.BlogiumAuth = {
        loginUrl: function () { return authUrl('signin'); },
        goToLogin: function () { location.assign(authUrl('signin')); }
    };

    document.addEventListener('click', function (event) {
        if (event.defaultPrevented || event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) return;
        const anchor = event.target.closest('a[href]');
        if (!anchor || anchor.hasAttribute('download') || (anchor.target && anchor.target !== '_self')) return;
        let url;
        try { url = new URL(anchor.href, location.href); } catch (_) { return; }
        if (url.origin !== location.origin || !authPath.test(url.pathname)) return;
        // Auth veya sistem sayfalarındayken mevcut yönlendirmeyi koru, döngü kurma.
        if (excludedPath.test(location.pathname)) return;
        anchor.href = authUrl(signupPath.test(url.pathname) ? 'signup' : 'signin');
        anchor.setAttribute('rel', 'nofollow');
    }, true);

    const locationParams = new URLSearchParams(location.search);
    const encodedScroll = locationParams.get(returnParam);
    if (encodedScroll !== null) {
        locationParams.delete(returnParam);
        const cleanQuery = locationParams.toString();
        try { history.replaceState(history.state, '', location.pathname + (cleanQuery ? '?' + cleanQuery : '') + location.hash); } catch (_) {}
        const target = Number(encodedScroll);
        if (Number.isSafeInteger(target) && target > 0 && target <= 10000000) {
            let movedByUser = false;
            let restoring = false;
            window.addEventListener('wheel', function () { if (!restoring) movedByUser = true; }, { passive: true, once: true });
            window.addEventListener('touchmove', function () { if (!restoring) movedByUser = true; }, { passive: true, once: true });
            function restore() {
                if (movedByUser) return;
                restoring = true;
                window.scrollTo({ top: target, left: 0, behavior: 'instant' });
                restoring = false;
            }
            if (document.readyState === 'complete') restore();
            else window.addEventListener('load', restore, { once: true });
            [120, 350, 750, 1300].forEach(function (ms) { setTimeout(restore, ms); });
        }
    }
})();
