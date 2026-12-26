<?php
/**
 * Blogium ortak sayfa numarası gezinmesi.
 * Sayfa LIMIT/OFFSET ve filtre mantığına dokunmaz; yalnızca gezinme HTML'i üretir.
 */
if (!function_exists('blogium_pagination_assets')) {
    function blogium_pagination_assets(): string {
        return '<link rel="stylesheet" href="/assets/css/blogium-pagination.css?v=1">'
             . '<script src="/assets/js/blogium-pagination-v3.js" defer></script>';
    }
}

if (!function_exists('blogium_pagination_html')) {
    function blogium_pagination_html(int $page, int $totalPages, array $queryParams = []): string {
        if ($totalPages <= 1) return '';

        $page = max(1, min($page, $totalPages));
        $groupSize = 3;
        $groupIndex = intdiv($page - 1, $groupSize);
        $groupCount = intdiv($totalPages + $groupSize - 1, $groupSize);
        $first = $groupIndex * $groupSize + 1;
        $last = min($totalPages, $first + $groupSize - 1);

        // Ana sayfa filtresi URL yolunda bulunur; tekrarlayan ?filtre=
        // parametresi tarayıcıda çakışan filtreler üretmemelidir.
        unset($queryParams['page']);
        $filterSlug = $queryParams['filtre'] ?? null;
        $filterBase = null;
        if (is_string($filterSlug) && preg_match('/^[a-z0-9-]{1,100}$/D', $filterSlug)) {
            unset($queryParams['filtre']);
            $filterBase = '/filtre/' . rawurlencode($filterSlug);
            $urlTemplate = $filterBase . '?page=__PAGE__';
            if ($queryParams) {
                $urlTemplate .= '&' . http_build_query($queryParams, '', '&', PHP_QUERY_RFC3986);
            }
        } else {
            $urlTemplate = '?' . http_build_query(
                array_merge(['page' => '__PAGE__'], $queryParams), '', '&', PHP_QUERY_RFC3986
            );
        }
        $escape = static function (string $value): string {
            return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        };
        $href = static function (int $target) use ($urlTemplate, $escape, $filterBase): string {
            // İlk sayfa için gereksiz ?page=1 parametresi üretme.
            if ($target === 1 && $filterBase !== null) return $escape($filterBase);
            return $escape(str_replace('__PAGE__', (string)$target, $urlTemplate));
        };

        ob_start();
        ?>
        <nav class="blogium-pagination"
             aria-label="Sayfa numaraları"
             data-bp-total="<?= $totalPages ?>"
             data-bp-current="<?= $page ?>"
             data-bp-group="<?= $groupIndex ?>"
             data-bp-url-template="<?= $escape($urlTemplate) ?>">
            <a class="bp-arrow bp-prev <?= $groupIndex === 0 ? 'is-disabled' : '' ?>"
               <?= $groupIndex === 0 ? 'aria-disabled="true" tabindex="-1"' : 'href="' . $href(($groupIndex - 1) * $groupSize + 1) . '"' ?>
               aria-label="Önceki üç sayfa numarasını göster" title="Önceki sayfalar"
               data-bp-direction="-1"><span aria-hidden="true">&#8249;</span></a>
            <span class="bp-ellipsis bp-ellipsis--before <?= $groupIndex === 0 ? 'is-hidden' : '' ?>" aria-hidden="true">…</span>
            <div class="bp-window">
                <div class="bp-track">
                    <div class="bp-group">
                        <?php for ($i = $first; $i <= $last; $i++): ?>
                            <a class="bp-number <?= $page === $i ? 'is-active' : '' ?>"
                               href="<?= $href($i) ?>"
                               <?= $page === $i ? 'aria-current="page"' : '' ?>
                               aria-label="<?= $i ?>. sayfa"><?= $i ?></a>
                        <?php endfor; ?>
                    </div>
                </div>
            </div>
            <span class="bp-ellipsis bp-ellipsis--after <?= $groupIndex === $groupCount - 1 ? 'is-hidden' : '' ?>" aria-hidden="true">…</span>
            <a class="bp-arrow bp-next <?= $groupIndex === $groupCount - 1 ? 'is-disabled' : '' ?>"
               <?= $groupIndex === $groupCount - 1 ? 'aria-disabled="true" tabindex="-1"' : 'href="' . $href(($groupIndex + 1) * $groupSize + 1) . '"' ?>
               aria-label="Sonraki üç sayfa numarasını göster" title="Sonraki sayfalar"
               data-bp-direction="1"><span aria-hidden="true">&#8250;</span></a>
            <span class="bp-announcement" aria-live="polite" aria-atomic="true"></span>
        </nav>
        <?php
        return (string)ob_get_clean();
    }
}
