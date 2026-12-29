<?php
declare(strict_types=1);
require_once __DIR__ . '/../PrismaWebLayout.php';
require_once PrismaWebLayout::path('inc/PublicPrismaShell.php');

require_once PrismaWebLayout::path('inc/PublicReadOnlyRouteUri.php');

/**
 * Safe, read-only DEV candidate for historical pagina.php / pagina_nofollow.php.
 * Disabled unless explicitly enabled in WEB-DEV. No external scripts or fiscal writes.
 */
final class PublicGenericContentPage
{
    private const NORMAL_ROUTES = [
        '/activitats-formacio-interes-serveis-socials',
        '/metodologia',
        '/nomenaments-juliol',
        '/preguntes-frequents',
        '/qui-som',
        '/reconeixements-certificacio',
        '/app/reglets-cuisenaire',
    ];
    private const NOFOLLOW_ROUTES = [
        '/avis-legal',
        '/politica-privacitat',
        '/cookies',
    ];

    public static function render(bool $noFollow): void
    {
        header('Cache-Control: private, no-store, max-age=0');
        header('X-Robots-Tag: noindex, nofollow, noarchive');
        header('Referrer-Policy: no-referrer');
        header('X-Content-Type-Options: nosniff');
        header('X-Frame-Options: DENY');
        header('Content-Language: ca');
        header('Content-Security-Policy: ' . PublicPrismaShell::csp());

        if (!in_array($_SERVER['REQUEST_METHOD'] ?? 'GET', ['GET', 'HEAD'], true)) {
            header('Allow: GET, HEAD');
            self::fail(405, 'METHOD_NOT_ALLOWED');
        }

        $path = PublicReadOnlyRouteUri::path((string) ($_SERVER['REQUEST_URI'] ?? ''));
        if (!is_string($path) || $path === '' || str_contains($path, '%')
            || strlen($path) > 250 || !preg_match('~^/[a-z0-9/-]+$~D', $path)) {
            self::fail(404, 'PAGE_NOT_FOUND');
        }
        $path = rtrim($path, '/') ?: '/';
        if ($path === '/404') self::fail(404, 'PAGE_NOT_FOUND');
        if (!in_array($path, $noFollow ? self::NOFOLLOW_ROUTES : self::NORMAL_ROUTES, true)) {
            self::fail(404, 'PAGE_NOT_FOUND');
        }

        // Never enable these unfinished pages on WWW/PRE/PROD even if a flag is mis-set.
        if (!in_array(getenv('SIF_ENV'), ['development', 'preproduction'], true)
            || strtolower((string) ($_SERVER['HTTP_HOST'] ?? '')) !== (getenv('SIF_ENV') === 'preproduction' ? 'web-pre.prisma.cat' : 'web-dev.prisma.cat')
            || getenv('WEB_GENERIC_PAGES_ENABLED') !== '1') {
            self::fail(503, 'WEB_GENERIC_PAGE_NOT_READY');
        }

        // The standalone embedded app has no reviewed source or sandbox.
        if ($path === '/app/reglets-cuisenaire') {
            self::fail(503, 'WEB_PAGE_DYNAMIC_DEPENDENCIES_NOT_READY');
        }

        try {
            $record = self::fetchReadOnly($path);
            if ($record === null) self::fail(404, 'PAGE_NOT_FOUND');
            $content = self::sanitize((string) $record['html'], $path === '/preguntes-frequents');
            if (in_array($path, ['/preguntes-frequents',
                '/activitats-formacio-interes-serveis-socials'], true)) {
                require_once PrismaWebLayout::path('inc/PublicGenericContentSections.php');
                $section = PublicGenericContentSections::read($path);
                // The legacy FAQ AJAX filled this exact CMS slot. Appending it
                // after the CMS body changed the original page layout.
                $content = $path === '/preguntes-frequents'
                    ? self::fillCmsSlot($content, 'accord-llistat-preguntes', $section)
                    : $content . $section;
            }
            // Legacy Page::getContent uses pagina.TITOL only with a banner.
            // Ordinary CMS pages keep their full HTML without a new heading.
            $title = self::documentTitle($record['link_title'], $record['link_name']);
            $banner = '';
            // A migrated image may still carry the historical WWW asset URL.
            // Normalize only allowlisted first-party images to this WEB host.
            $image = self::normalizeImageUrl((string) $record['image']);
            if ($image !== null) {
                $banner = '<img class="w-100" src="' . self::esc($image) .
                    '" alt="' . self::esc((string) $record['alt']) . '">';
            }
            $pageBody = self::contentMarkup($content, $banner, $record['title']);
        } catch (Throwable $error) {
            error_log('WEB_GENERIC_PAGE_READ_FAILED: ' . get_class($error));
            self::fail(503, 'WEB_GENERIC_PAGE_UNAVAILABLE');
        }
        header('Content-Type: text/html; charset=UTF-8');
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'HEAD') return;
        $extraCss = $noFollow ? '/css1619773569/paginaNoFollow.min.css'
            : '/css1619773569/perfil.min.css';
        $html = '<!doctype html><html lang="ca"><head><meta charset="utf-8">' .
            '<meta name="viewport" content="width=device-width, initial-scale=1">' .
            '<meta name="robots" content="noindex,nofollow,noarchive">' .
            '<title>' . $title . '</title>' .
            '<link rel="stylesheet" href="/css1619773569/estructura.min.css">' .
            '<link rel="stylesheet" href="/css1619773569/pagina.min.css">' .
            '<link rel="stylesheet" href="' . $extraCss . '">' .
            '</head><body class="index">' .
            '<header><nav aria-label="Navegació principal">' .
            '<a href="/">Inici</a> · <a href="/cursos">Cursos</a> · ' .
            '<a href="/qui-som">Qui som</a> · ' .
            '<a href="/preguntes-frequents">Preguntes freqüents</a></nav></header>' .
            '<main id="pagina" class="prisma-container">' .
            $pageBody . '</main>' .
            '<footer><p>PrisMa · <a href="/avis-legal">Avís legal</a> · ' .
            '<a href="/politica-privacitat">Privacitat</a> · ' .
            '<a href="/cookies">Cookies</a></p></footer></body></html>';
        try {
            echo PublicPrismaShell::decorate($html);
        } catch (Throwable $error) {
            error_log('WEB_PUBLIC_SHELL_FAILED: ' . get_class($error));
            self::fail(503, 'WEB_PUBLIC_SHELL_UNAVAILABLE');
        }
    }

    /**
     * Replace the original empty AJAX placeholder without changing the order
     * of its surrounding CMS content. Both inputs have been sanitized, and
     * these fragments are never evaluated as scripts.
     */
    private static function fillCmsSlot(string $content, string $slotId, string $section): string
    {
        if (strlen($content) + strlen($section) > 1800000) {
            throw new RuntimeException('WEB_CMS_SECTION_TOO_LARGE');
        }
        $document = new DOMDocument('1.0', 'UTF-8');
        $source = new DOMDocument('1.0', 'UTF-8');
        $previous = libxml_use_internal_errors(true);
        try {
            $flags = LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING;
            $validDocument = $document->loadHTML(
                '<?xml encoding="UTF-8"?><div id="cms-slot-root">' . $content . '</div>',
                $flags
            );
            $validSource = $source->loadHTML(
                '<?xml encoding="UTF-8"?><div id="cms-source-root">' . $section . '</div>',
                $flags
            );
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
        }
        if (!$validDocument || !$validSource) {
            throw new RuntimeException('WEB_CMS_SLOT_INVALID');
        }
        $root = $document->getElementById('cms-slot-root');
        $insertion = $source->getElementById('cms-source-root');
        if (!$root instanceof DOMElement || !$insertion instanceof DOMElement) {
            throw new RuntimeException('WEB_CMS_SLOT_INVALID');
        }
        $slot = $document->getElementById($slotId);
        if (!$slot instanceof DOMElement) {
            // Continue to serve the questions if migrated CMS data lacks the
            // original placeholder, but report the missing layout component.
            error_log('WEB_CMS_SLOT_MISSING: ' . $slotId);
            return $content . $section;
        }
        while ($slot->firstChild) $slot->removeChild($slot->firstChild);
        foreach ($insertion->childNodes as $child) {
            $slot->appendChild($document->importNode($child, true));
        }
        $output = '';
        foreach ($root->childNodes as $child) $output .= $document->saveHTML($child);
        return $output;
    }

    /**
     * Uses the configured WEB environment adapter, never a legacy parameters file.
     * Exactly one active CMS row is required.
     */
    private static function fetchReadOnly(string $path): ?array
    {
        require_once PrismaWebLayout::path('ConnexioBBDD_PreparedStatment.php');
        $db = new ConnexioBBDDSTMT('READ_ONLY');
        $db->connectarBD();
        try {
            $stmt = $db->prepare(
                'SELECT p.TITOL, c.CONTINGUT, COALESCE(i.URL, \'\'), COALESCE(i.ALT, \'\'), ' .
                'a.TITLE, a.NAME ' .
                'FROM amigable a INNER JOIN pagina p ON p.ID_URL = a.ID AND p.ESTAT = 1 ' .
                'INNER JOIN contingut c ON c.ID = p.ID_CONTINGUT ' .
                'LEFT JOIN imatges i ON i.ID = p.ID_IMG WHERE a.URL = ? LIMIT 2'
            );
            $stmt->bind_param('s', $path);
            $stmt->execute();
            $stmt->store_result();
            $count = $stmt->num_rows;
            if ($count > 1) throw new RuntimeException('WEB_CMS_PAGE_AMBIGUOUS');
            if ($count === 0) return null;
            $stmt->bind_result($title, $html, $image, $alt, $linkTitle, $linkName);
            if (!$stmt->fetch()) throw new RuntimeException('WEB_CMS_PAGE_READ_FAILED');
            return ['title' => $title, 'html' => $html, 'image' => $image,
                'alt' => $alt, 'link_title' => $linkTitle, 'link_name' => $linkName];
        } finally {
            if (isset($stmt)) $db->closeStmt();
            $db->desconectarBD();
        }
    }

    /**
     * Conservative HTML allowlist: drop active elements and event handlers.
     * No inline styles, forms, iframe, external image requests or executable URLs.
     */
    public static function sanitize(string $html, bool $preserveFaqLinks = false): string
    {
        if (strlen($html) > 250000) throw new RuntimeException('WEB_CMS_CONTENT_TOO_LARGE');
        $dom = new DOMDocument('1.0', 'UTF-8');
        $prior = libxml_use_internal_errors(true);
        try {
            if (!$dom->loadHTML('<?xml encoding="UTF-8"?><div id="cms-content-root">' .
                $html . '</div>', LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING)) {
                throw new RuntimeException('WEB_CMS_CONTENT_INVALID');
            }
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($prior);
        }
        $root = $dom->getElementById('cms-content-root');
        if (!$root) throw new RuntimeException('WEB_CMS_CONTENT_INVALID');
        self::cleanNode($root, $preserveFaqLinks);
        $out = '';
        foreach ($root->childNodes as $child) $out .= $dom->saveHTML($child);
        return $out;
    }

    /**
     * Conservative legacy CMS HTML scrubber. Old pages may use picture/source,
     * full WWW image URLs and lazysizes data-src/data-srcset attributes.
     * Render safe images with native src/srcset on the current WEB host, without
     * running the legacy scripts or trusting third-party image URLs.
     */
    private static function cleanNode(DOMNode $node, bool $preserveFaqLinks = false): void
    {
        $allowed = ['p', 'div', 'span', 'section', 'details', 'summary', 'h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'ul', 'ol', 'li',
            'a', 'button', 'strong', 'em', 'b', 'i', 'br', 'hr', 'blockquote', 'small', 'sup', 'sub',
            'img', 'picture', 'source', 'figure', 'figcaption', 'table', 'thead', 'tbody', 'tr', 'td', 'th'];
        $children = [];
        foreach ($node->childNodes as $child) $children[] = $child;
        foreach ($children as $child) {
            if ($child instanceof DOMComment) {
                $node->removeChild($child);
                continue;
            }
            if (!$child instanceof DOMElement) continue;
            $tag = strtolower($child->tagName);
            // Buttons in CMS are only rendered when they target an actual
            // first-party accordion panel; never restore general CMS actions.
            if (!in_array($tag, $allowed, true)
                || ($tag === 'button' && self::cmsCollapseTargetId($child) === null)) {
                $node->removeChild($child);
                continue;
            }

            $source = null;
            $srcset = null;
            if ($tag === 'img') {
                $source = self::normalizeImageUrl($child->getAttribute('data-src'));
                if ($source === null) $source = self::normalizeImageUrl($child->getAttribute('data-lazy-src'));
                if ($source === null) $source = self::normalizeImageUrl($child->getAttribute('src'));
            }
            if ($tag === 'img' || $tag === 'source') {
                $srcset = self::normalizeImageSrcset($child->getAttribute('data-srcset'));
                if ($srcset === null) $srcset = self::normalizeImageSrcset($child->getAttribute('srcset'));
            }
            // An image with only responsive sources still needs a safe fallback.
            if ($tag === 'img' && $source === null && $srcset !== null) {
                $first = explode(',', $srcset, 2)[0];
                $source = explode(' ', trim($first), 2)[0];
            }

            // Bootstrap 4 collapse is loaded by PublicPrismaShell, but the
            // legacy accordion's data attributes must survive sanitization.
            // Resolve only real panels inside this isolated CMS document.
            $collapseId = self::cmsCollapseTargetId($child);
            $isCollapsePanel = preg_match('~(?:^|\\s)collapse(?:\\s|$)~',
                $child->getAttribute('class')) === 1;
            $attrs = [];
            foreach ($child->attributes as $attribute) $attrs[] = $attribute->name;
            foreach ($attrs as $attribute) {
                $value = (string) $child->getAttribute($attribute);
                $keep = ($attribute === 'class' || $attribute === 'id')
                    && (bool) preg_match('/^[a-zA-Z0-9_ -]{1,180}$/D', $value);
                if ($attribute === 'href' && $tag === 'a') {
                    $href = $preserveFaqLinks ? self::normalizeFaqHref($value) : null;
                    $keep = $href !== null
                        || ((bool) preg_match('~^/(?!/)[a-zA-Z0-9_./%?=&#+-]*$~D', $value)
                            && !str_contains($value, '..') && !str_contains($value, '%'));
                    if ($href !== null) $child->setAttribute('href', $href);
                }
                if ($attribute === 'target' && $tag === 'a') {
                    $keep = $preserveFaqLinks && $value === '_blank';
                }
                // Do not admit arbitrary Bootstrap widgets or selectors.
                // Only a trigger bound to a CMS .collapse panel may retain
                // the exact fragment, toggle and its accessible state.
                if ($attribute === 'href' && $tag === 'a' && $collapseId !== null
                    && $value === '#' . $collapseId) $keep = true;
                if ($attribute === 'data-toggle') {
                    $keep = $collapseId !== null && $value === 'collapse';
                }
                if ($attribute === 'data-target') {
                    $keep = $collapseId !== null && $value === '#' . $collapseId;
                }
                if ($attribute === 'data-parent') {
                    $keep = ($isCollapsePanel || $collapseId !== null)
                        && self::cmsAccordionParentExists($child, $value);
                }
                if ($attribute === 'aria-expanded') {
                    $keep = $collapseId !== null && in_array($value, ['true', 'false'], true);
                }
                if ($attribute === 'aria-controls') {
                    $keep = $collapseId !== null && $value === $collapseId;
                }
                if ($attribute === 'aria-labelledby' && $isCollapsePanel
                    && preg_match('/^[A-Za-z][A-Za-z0-9_-]{0,119}$/D', $value) === 1) {
                    $keep = $child->ownerDocument?->getElementById($value) instanceof DOMElement;
                }
                if ($attribute === 'role') {
                    $keep = ($collapseId !== null && in_array($value, ['button', 'tab'], true))
                        || ($isCollapsePanel && in_array($value, ['region', 'tabpanel'], true));
                }
                if ($attribute === 'tabindex') $keep = $collapseId !== null && $value === '0';
                if ($attribute === 'type' && $tag === 'button') $keep = $value === 'button';
                if ($attribute === 'alt' && $tag === 'img') $keep = true;
                if (($attribute === 'width' || $attribute === 'height') && $tag === 'img') {
                    $keep = ctype_digit($value) && (int) $value > 0 && (int) $value <= 5000;
                }
                if ($attribute === 'type' && $tag === 'source') {
                    $keep = in_array($value, ['image/webp', 'image/jpeg', 'image/png', 'image/avif'], true);
                }
                if ($attribute === 'media' && $tag === 'source') {
                    $keep = preg_match('/^\((?:min|max)-width:\s*[0-9]{2,4}px\)$/D', $value) === 1;
                }
                if (!$keep) $child->removeAttribute($attribute);
            }
            if ($tag === 'img') {
                if ($source !== null) {
                    $child->setAttribute('src', $source);
                    $child->setAttribute('loading', 'lazy');
                    $child->setAttribute('decoding', 'async');
                }
                if ($srcset !== null) $child->setAttribute('srcset', $srcset);
            } elseif ($tag === 'source' && $srcset !== null) {
                $child->setAttribute('srcset', $srcset);
            }
            if ($tag === 'a') {
                if (!$child->hasAttribute('href')) {
                    $child->removeAttribute('target');
                    $child->setAttribute('aria-disabled', 'true');
                } elseif ($child->getAttribute('target') === '_blank') {
                    $child->setAttribute('rel', 'noopener noreferrer');
                }
            }
            self::cleanNode($child, $preserveFaqLinks);
        }
    }

    /**
     * Only FAQ content may retain the public hyperlinks from the original CMS.
     * Convert first-party absolute URLs to WEB-local routes, and never admit
     * executable schemes, credentials or protocol-relative URLs.
     */
    private static function normalizeFaqHref(string $href): ?string
    {
        if ($href === '' || strlen($href) > 2048
            || preg_match('/[[:cntrl:][:space:]]/', $href) === 1
            || str_contains($href, chr(92))) {
            return null;
        }
        if (preg_match('~^/(?!/)[a-zA-Z0-9_./?=&#+-]*$~D', $href) === 1
            && !str_contains($href, '..') && !str_contains($href, '%')) {
            return $href;
        }
        if (preg_match('~^mailto:[A-Za-z0-9._%+-]+@[A-Za-z0-9.-]+\\.[A-Za-z]{2,}$~D', $href) === 1) {
            return $href;
        }
        if (preg_match('~^https?://~i', $href) !== 1 || filter_var($href, FILTER_VALIDATE_URL) === false) {
            return null;
        }
        $parts = parse_url($href);
        if (!is_array($parts) || isset($parts['user']) || isset($parts['pass'])
            || !isset($parts['host'], $parts['scheme'])
            || filter_var($parts['host'], FILTER_VALIDATE_DOMAIN, FILTER_FLAG_HOSTNAME) === false
            || !in_array(strtolower($parts['scheme']), ['http', 'https'], true)) {
            return null;
        }
        $host = strtolower($parts['host']);
        if (in_array($host, ['www.prisma.cat', 'prisma.cat',
            (getenv('SIF_ENV') === 'preproduction' ? 'web-pre.prisma.cat' : 'web-dev.prisma.cat'), 'web-pre.prisma.cat'], true)) {
            if (isset($parts['port']) && !in_array($parts['port'], [80, 443], true)) return null;
            $path = $parts['path'] ?? '/';
            if (!str_starts_with($path, '/') || str_starts_with($path, '//')
                || str_contains($path, '..') || str_contains($path, '%')) return null;
            return $path .
                (isset($parts['query']) ? '?' . $parts['query'] : '') .
                (isset($parts['fragment']) ? '#' . $parts['fragment'] : '');
        }
        return $href;
    }

    /**
     * Limit a historical Bootstrap 4 collapse trigger to a real, safe CMS panel.
     * Never let CMS HTML target the shared navbar, modals or other page chrome.
     */
    private static function cmsCollapseTargetId(DOMElement $trigger): ?string
    {
        if (!in_array(strtolower($trigger->tagName),
            ['a', 'button', 'div', 'span', 'h2', 'h3', 'h4', 'p'], true)
            || $trigger->getAttribute('data-toggle') !== 'collapse') {
            return null;
        }
        $selector = $trigger->getAttribute('data-target');
        if ($selector === '') $selector = $trigger->getAttribute('href');
        if (preg_match('~^#([A-Za-z][A-Za-z0-9_-]{0,119})$~D', $selector, $match) !== 1) {
            return null;
        }
        $panel = $trigger->ownerDocument?->getElementById($match[1]);
        if (!$panel instanceof DOMElement
            || !in_array(strtolower($panel->tagName), ['div', 'section', 'ul'], true)
            || preg_match('/^[A-Za-z0-9_ -]{1,180}$/D',
                $panel->getAttribute('class')) !== 1
            || preg_match('~(?:^|\\s)collapse(?:\\s|$)~',
                $panel->getAttribute('class')) !== 1) {
            return null;
        }
        return $match[1];
    }

    /** A Bootstrap accordion group must be an ancestor within the CMS HTML. */
    private static function cmsAccordionParentExists(DOMElement $element, string $selector): bool
    {
        if (preg_match('~^#([A-Za-z][A-Za-z0-9_-]{0,119})$~D', $selector, $match) !== 1) {
            return false;
        }
        for ($ancestor = $element->parentNode; $ancestor instanceof DOMElement;
            $ancestor = $ancestor->parentNode) {
            if ($ancestor->getAttribute('id') === $match[1]) return true;
        }
        return false;
    }

    /** Exact WEB asset paths only; historical WWW hosts are mapped locally. */
    private static function normalizeImageUrl(string $url): ?string
    {
        $url = trim($url);
        if ($url === '' || strlen($url) > 255) return null;
        if (preg_match('~^https?://(?:(?:www|web-dev|web-pre)\.)?prisma\.cat(?=/)~i', $url) === 1) {
            $url = preg_replace('~^https?://(?:(?:www|web-dev|web-pre)\.)?prisma\.cat~i', '', $url, 1);
        }
        if (str_starts_with($url, 'img/')) $url = '/' . $url;
        if (str_starts_with($url, 'img_cursos/')) $url = '/' . $url;
        if (str_contains($url, '..')
            || preg_match('~^/(?:img|img_cursos)/(?:[A-Za-z0-9_-]+/)*[A-Za-z0-9_.-]+\.(?:png|jpe?g|webp|gif|avif)$~iD', $url) !== 1) {
            return null;
        }
        return $url;
    }

    /** A srcset is accepted only when every candidate resolves to a safe local image. */
    private static function normalizeImageSrcset(string $value): ?string
    {
        $value = trim($value);
        if ($value === '' || strlen($value) > 3000) return null;
        $parts = explode(',', $value);
        if (!$parts || count($parts) > 12) return null;
        $safe = [];
        foreach ($parts as $part) {
            if (preg_match('~^(\S+)(?:\s+([1-9][0-9]{0,4}w|[1-4](?:\.[0-9])?x))?$~D', trim($part), $match) !== 1) {
                return null;
            }
            $url = self::normalizeImageUrl($match[1]);
            if ($url === null) return null;
            $safe[] = $url . (isset($match[2]) ? ' ' . $match[2] : '');
        }
        return implode(', ', $safe);
    }

    /**
     * The original Page::getContent only builds the title/banner wrapper when
     * the page has an image; otherwise the CMS HTML is its entire body.
     */
    private static function contentMarkup(string $content, string $banner, ?string $pageTitle): string
    {
        if ($banner === '') return $content;
        $heading = trim((string) $pageTitle);
        $titleMarkup = $heading === '' ? ''
            : '<div class="titol my-4"><h1>' . self::esc($heading) . '</h1></div>';
        return '<div class="container"><div class="row"><div class="col-12">' .
            $titleMarkup . '<div class="info-banner mb-4">' . $banner . '</div>' .
            '<div class="separacio-peu border border-radius-2 bg-white px-4 py-2">' .
            '<div id="cntPage" class="cntPage">' . $content .
            '</div></div></div></div></div>';
    }

    /** Temporary noindex metadata fallback; production SEO uses head/meta. */
    private static function documentTitle(?string $linkTitle, ?string $linkName): string
    {
        $title = trim((string) $linkTitle);
        if ($title === '') $title = trim((string) $linkName);
        if ($title === '') return 'PrisMa';
        return self::esc($title) . ' · PrisMa';
    }

    private static function esc(string $value): string
    {
        return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    private static function fail(int $code, string $message): never
    {
        http_response_code($code);
        header('Content-Type: text/plain; charset=UTF-8');
        echo $message;
        exit;
    }
}
