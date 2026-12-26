<?php
/** A visible-content preview, independent from the SEO/meta description. */
function blogiumExcerpt(?string $html, int $maxChars = 380): string {
    if (!$html) return '';
    $text = preg_replace('~<(script|style|h[1-6])\b[^>]*>.*?</\1>~is', ' ', $html);
    $text = preg_replace('~</?(?:p|div|br|li)\b[^>]*>~i', ' ', $text);
    $text = html_entity_decode(strip_tags($text), ENT_QUOTES | ENT_HTML5, 'UTF-8');
    $text = trim(preg_replace('/\s+/u', ' ', $text) ?? '');
    if ($text === '') return '';
    $sentences = preg_split('/(?<=[.!?…])\s+/u', $text, 4) ?: [$text];
    $preview = trim(implode(' ', array_slice($sentences, 0, 3)));
    if (function_exists('mb_substr')) return mb_substr($preview, 0, $maxChars, 'UTF-8');
    if (function_exists('iconv_substr')) return iconv_substr($preview, 0, $maxChars, 'UTF-8');
    return substr($preview, 0, $maxChars);
}
