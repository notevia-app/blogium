<?php
/** Sign-in/register redirects must be safe internal non-auth URLs only. */
function blogium_auth_safe_redirect($value): string {
    if (!is_string($value) || $value === '' || strlen($value) > 1024) return '/';
    if ($value[0] !== '/' || str_starts_with($value, '//') || str_contains($value, '\\') || preg_match('/[\x00-\x1F\x7F]/', $value)) {
        return '/';
    }

    $parts = parse_url($value);
    if ($parts === false || isset($parts['scheme']) || isset($parts['host']) || isset($parts['user']) || isset($parts['pass'])) {
        return '/';
    }

    $rawPath = $parts['path'] ?? '';
    if (!is_string($rawPath) || $rawPath === '') return '/';

    // Çift encode edilmiş kaçışları da yakala (ör. /%73ignin).
    $decodedPath = $rawPath;
    for ($i = 0; $i < 2; $i++) {
        $next = rawurldecode($decodedPath);
        if ($next === $decodedPath) break;
        $decodedPath = $next;
    }
    if (str_contains($decodedPath, '\\') || str_contains($decodedPath, '..') || preg_match('/[\x00-\x1F\x7F]/', $decodedPath)) {
        return '/';
    }

    $normalizedPath = '/' . ltrim($decodedPath, '/');
    // Auth, sistem ve yönetim yollarına (uzantılı veya uzantısız) dönüşü tamamen kes.
    if (preg_match('~^/(?:signin|signup|verify_email|verify_email_change|logout|forgot_password|reset_password|sifre-sifirla|adminpanel|api|cache|errors|includes|visitor_track|auto_post|save_token)(?:\.php)?(?:/|$)~i', $normalizedPath)) {
        return '/';
    }

    // Döngü oluşturan parametreleri büyük/küçük harf duyarsız temizle.
    $cleanQuery = '';
    if (isset($parts['query']) && $parts['query'] !== '') {
        $params = [];
        parse_str($parts['query'], $params);
        $params = array_filter(
            $params,
            static fn($k): bool => !in_array(strtolower((string)$k), ['redirect', 'scroll', '__blogium_return_scroll'], true),
            ARRAY_FILTER_USE_KEY
        );
        if (!empty($params)) {
            $cleanQuery = '?' . http_build_query($params, '', '&', PHP_QUERY_RFC3986);
        }
    }

    $fragment = (isset($parts['fragment']) && $parts['fragment'] !== '') ? '#' . $parts['fragment'] : '';
    $result = $rawPath . $cleanQuery . $fragment;

    return strlen($result) > 1024 ? '/' : $result;
}

function blogium_auth_scroll($value): int {
    if (!is_scalar($value) || !preg_match('/^\d{1,8}$/D', (string)$value)) return 0;
    return min(10000000, (int)$value);
}

function blogium_auth_query(string $redirect, int $scroll): string {
    return http_build_query(
        ['redirect' => blogium_auth_safe_redirect($redirect), 'scroll' => blogium_auth_scroll($scroll)],
        '',
        '&',
        PHP_QUERY_RFC3986
    );
}

/** Uzantısız ve gereksiz parametrelerden arındırılmış /signin veya /signup bağlantısı üretir. */
function blogium_auth_url(string $authEndpoint, $redirect = '/', $scroll = 0): string {
    $path = preg_match('~^/?signup(?:\.php)?/?$~i', $authEndpoint) ? '/signup' : '/signin';
    $safe = blogium_auth_safe_redirect($redirect);
    $safeScroll = blogium_auth_scroll($scroll);
    if ($safe === '/' && $safeScroll === 0) {
        return $path;
    }
    $params = [];
    if ($safe !== '/') {
        $params['redirect'] = $safe;
    }
    if ($safeScroll > 0) {
        $params['scroll'] = $safeScroll;
    }
    return $path . '?' . http_build_query($params, '', '&', PHP_QUERY_RFC3986);
}

function blogium_auth_destination(string $redirect, int $scroll): string {
    $url = blogium_auth_safe_redirect($redirect);
    $scroll = blogium_auth_scroll($scroll);
    if ($scroll === 0) return $url;
    $hashPos = strpos($url, '#');
    $fragment = $hashPos === false ? '' : substr($url, $hashPos);
    $base = $hashPos === false ? $url : substr($url, 0, $hashPos);
    $separator = str_contains($base, '?') ? (str_ends_with($base, '?') || str_ends_with($base, '&') ? '' : '&') : '?';
    return $base . $separator . '__blogium_return_scroll=' . $scroll . $fragment;
}
