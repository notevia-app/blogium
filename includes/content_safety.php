<?php
/**
 * Sanitize rich article/page HTML on output without changing stored content or TinyMCE.
 * Allow conservative formatting and media embeds only from trusted services.
 */
function blogium_safe_rich_html(?string $html): string {
    $html = (string)$html;
    if ($html === '') return '';
    if (!class_exists('DOMDocument')) {
        // Fail closed when PHP's DOM extension is missing; never echo untrusted HTML.
        error_log('Blogium: ext-dom unavailable; rich HTML rendered as plain text. Install php-xml.');
        return nl2br(htmlspecialchars(strip_tags(preg_replace('~<(?:br|/p|/div|/li|/h[1-6])\b[^>]*>~i', "\n", $html)), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'));
    }
    if (strlen($html) > 2500000) {
        return '<p>Bu içerik görüntülenemiyor.</p>';
    }
    $doc = new DOMDocument('1.0', 'UTF-8');
    $previous = libxml_use_internal_errors(true);
    $wrapper = '<div id="blogium-rich-root">' . $html . '</div>';
    $loaded = $doc->loadHTML('<?xml encoding="UTF-8"?>' . $wrapper, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
    libxml_clear_errors();
    libxml_use_internal_errors($previous);
    if (!$loaded) return htmlspecialchars(strip_tags($html), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    $root = $doc->getElementById('blogium-rich-root');
    if (!$root) return htmlspecialchars(strip_tags($html), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');

    $allowed = array_fill_keys(explode(' ', 'p br div span strong b em i u s del ins blockquote pre code h1 h2 h3 h4 h5 h6 ul ol li a img figure figcaption table thead tbody tfoot tr td th hr sup sub video audio source iframe'), true);
    $remove = array_fill_keys(explode(' ', 'script style object embed form input button textarea select meta base link svg math noscript template frame frameset canvas'), true);
    $clean = function (DOMNode $node) use (&$clean, $allowed, $remove): void {
        if ($node instanceof DOMComment) { $node->parentNode?->removeChild($node); return; }
        if (!$node instanceof DOMElement) {
            if (!($node instanceof DOMText)) $node->parentNode?->removeChild($node);
            return;
        }
        $tag = strtolower($node->tagName);
        if (isset($remove[$tag])) { $node->parentNode?->removeChild($node); return; }
        if (!isset($allowed[$tag])) {
            foreach (iterator_to_array($node->childNodes) as $child) $clean($child);
            $parent = $node->parentNode;
            if ($parent) { while ($node->firstChild) $parent->insertBefore($node->firstChild, $node); $parent->removeChild($node); }
            return;
        }
        // One attribute whitelist for each type; all event handlers and srcdoc are discarded.
        $attrs = [];
        foreach (iterator_to_array($node->attributes) as $attr) $attrs[strtolower($attr->name)] = $attr->value;
        foreach ($attrs as $name => $_) $node->removeAttribute($name);
        if (isset($attrs['class']) && preg_match('/^[a-zA-Z0-9_\-\s]{1,160}$/D', $attrs['class'])) $node->setAttribute('class', $attrs['class']);
        if (isset($attrs['title'])) $node->setAttribute('title', mb_substr($attrs['title'], 0, 250));
        if (isset($attrs['style'])) {
            $css = [];
            foreach (explode(';', $attrs['style']) as $decl) {
                $pair = explode(':', $decl, 2);
                if (count($pair) !== 2) continue;
                $key = strtolower(trim($pair[0])); $val = trim($pair[1]);
                if (strlen($val) > 65 || preg_match('~[<>\\\\]|url|var\(|expression|@|[{}]~i', $val)) continue;
                if ($key === 'text-align' && in_array($val, ['left','right','center','justify','start','end'], true)) $css[] = $key . ':' . $val;
                if (in_array($key, ['color','background-color'], true) && preg_match('/^(?:#[0-9a-fA-F]{3,8}|rgb\(\s*\d{1,3}\s*,\s*\d{1,3}\s*,\s*\d{1,3}\s*\)|[a-zA-Z]{2,20})$/D', $val)) $css[] = $key . ':' . $val;
                if ($key === 'font-size' && preg_match('/^\d+(?:\.\d+)?(?:px|em|rem|%)$/D', $val)) $css[] = $key . ':' . $val;
            }
            if ($css) $node->setAttribute('style', implode(';', $css));
        }
        foreach (['width','height','colspan','rowspan'] as $dim) {
            if (isset($attrs[$dim]) && preg_match('/^\d{1,4}$/D', $attrs[$dim])) $node->setAttribute($dim, $attrs[$dim]);
        }
        if ($tag === 'a') {
            $href = trim($attrs['href'] ?? '');
            if (blogium_safe_content_url($href, false)) {
                $node->setAttribute('href', $href);
                $node->setAttribute('rel', 'noopener noreferrer nofollow');
                if (!empty($attrs['target']) && $attrs['target'] === '_blank') $node->setAttribute('target', '_blank');
            }
        } elseif ($tag === 'img') {
            $src = trim($attrs['src'] ?? '');
            if (blogium_safe_content_url($src, true)) $node->setAttribute('src', $src);
            else { $node->parentNode?->removeChild($node); return; }
            $node->setAttribute('alt', mb_substr((string)($attrs['alt'] ?? ''), 0, 260));
            $node->setAttribute('loading', 'lazy');
            $node->setAttribute('decoding', 'async');
        } elseif ($tag === 'source') {
            $src = trim($attrs['src'] ?? '');
            if (blogium_safe_content_url($src, true)) $node->setAttribute('src', $src);
            else { $node->parentNode?->removeChild($node); return; }
            if (isset($attrs['type']) && preg_match('~^(image|video|audio)/[a-z0-9.+-]+$~i', $attrs['type'])) $node->setAttribute('type', $attrs['type']);
        } elseif ($tag === 'iframe') {
            $src = trim($attrs['src'] ?? '');
            $host = strtolower((string)parse_url($src, PHP_URL_HOST));
            $allowedHosts = ['www.youtube.com', 'www.youtube-nocookie.com', 'player.vimeo.com'];
            if (!preg_match('~^https://~i', $src) || !in_array($host, $allowedHosts, true)) {
                $node->parentNode?->removeChild($node); return;
            }
            $node->setAttribute('src', $src);
            $node->setAttribute('loading', 'lazy');
            $node->setAttribute('referrerpolicy', 'strict-origin-when-cross-origin');
            $node->setAttribute('allowfullscreen', '');
            $node->setAttribute('sandbox', 'allow-scripts allow-same-origin allow-presentation');
        } elseif ($tag === 'video' || $tag === 'audio') {
            if (isset($attrs['src']) && blogium_safe_content_url(trim($attrs['src']), true)) $node->setAttribute('src', trim($attrs['src']));
            $node->setAttribute('controls', '');
            $node->setAttribute('preload', 'none');
        }
        foreach (iterator_to_array($node->childNodes) as $child) $clean($child);
    };
    foreach (iterator_to_array($root->childNodes) as $child) $clean($child);
    $output = '';
    foreach ($root->childNodes as $child) $output .= $doc->saveHTML($child);
    return $output;
}
function blogium_safe_content_url(string $url, bool $image): bool {
    if ($url === '' || preg_match('/[\x00-\x20\x7f\\\\<>]/', $url)) return false;
    if (str_starts_with($url, '/') && !str_starts_with($url, '//')) return true;
    if (str_starts_with($url, '#') && !$image) return true;
    $parts = parse_url($url);
    if (!is_array($parts)) return false;
    $scheme = strtolower($parts['scheme'] ?? '');
    if ($scheme === 'https' || $scheme === 'http') return isset($parts['host']);
    if (!$image && $scheme === 'mailto') return true;
    return false;
}
