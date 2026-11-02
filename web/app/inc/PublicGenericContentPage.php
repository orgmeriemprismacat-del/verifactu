<?php
declare(strict_types=1);
require_once __DIR__ . '/../PrismaWebLayout.php';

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
        header("Content-Security-Policy: default-src 'none'; script-src 'self'; style-src 'self'; img-src 'self' data:; connect-src 'self'; font-src 'self'; base-uri 'none'; form-action 'none'; frame-ancestors 'none'");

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
        if (getenv('SIF_ENV') !== 'development'
            || strtolower((string) ($_SERVER['HTTP_HOST'] ?? '')) !== 'web-dev.prisma.cat'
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
            $content = self::sanitize((string) $record['html']);
            if (in_array($path, ['/preguntes-frequents',
                '/activitats-formacio-interes-serveis-socials'], true)) {
                require_once PrismaWebLayout::path('inc/PublicGenericContentSections.php');
                $content .= PublicGenericContentSections::read($path);
            }
            if (trim((string) $record['title']) === '') {
                throw new RuntimeException('WEB_CMS_TITLE_EMPTY');
            }
            $title = self::esc((string) $record['title']);
            $banner = '';
            $image = (string) $record['image'];
            if ($image !== '' && preg_match('~^/img/[A-Za-z0-9_./-]+\\.(?:jpg|jpeg|png|webp)$~iD', $image)
                && !str_contains($image, '..')) {
                $banner = '<img class="w-100" src="' . self::esc($image) .
                    '" alt="' . self::esc((string) $record['alt']) . '">';
            }
        } catch (Throwable $error) {
            error_log('WEB_GENERIC_PAGE_READ_FAILED: ' . get_class($error));
            self::fail(503, 'WEB_GENERIC_PAGE_UNAVAILABLE');
        }
        header('Content-Type: text/html; charset=UTF-8');
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'HEAD') return;
        $extraCss = $noFollow ? '/css1619773569/paginaNoFollow.min.css'
            : '/css1619773569/perfil.min.css';
        echo '<!doctype html><html lang="ca"><head><meta charset="utf-8">' .
            '<meta name="viewport" content="width=device-width, initial-scale=1">' .
            '<meta name="robots" content="noindex,nofollow,noarchive">' .
            '<title>' . $title . ' · PrisMa</title>' .
            '<link rel="stylesheet" href="/css1619773569/estructura.min.css">' .
            '<link rel="stylesheet" href="/css1619773569/pagina.min.css">' .
            '<link rel="stylesheet" href="' . $extraCss . '">' .
            '</head><body class="index">' .
            '<header><nav aria-label="Navegació principal">' .
            '<a href="/">Inici</a> · <a href="/cursos">Cursos</a> · ' .
            '<a href="/qui-som">Qui som</a> · ' .
            '<a href="/preguntes-frequents">Preguntes freqüents</a></nav></header>' .
            '<main id="pagina" class="prisma-container">' .
            '<section class="container"><h1>' . $title . '</h1>' . $banner .
            '<div id="cntPage">' . $content . '</div></section></main>' .
            '<footer><p>PrisMa · <a href="/avis-legal">Avís legal</a> · ' .
            '<a href="/politica-privacitat">Privacitat</a> · ' .
            '<a href="/cookies">Cookies</a></p></footer></body></html>';
    }

    /**
     * Uses the configured WEB environment adapter, never a legacy parameters file.
     * Exactly one active CMS row is required.
     */
    private static function fetchReadOnly(string $path): ?array
    {
        require_once PrismaWebLayout::path('ConnexioBBDD_PreparedStatment.php');
        $db = new ConnexioBBDDSTMT();
        $db->connectarBD();
        try {
            $stmt = $db->prepare(
                'SELECT p.TITOL, c.CONTINGUT, COALESCE(i.URL, \'\'), COALESCE(i.ALT, \'\') ' .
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
            $stmt->bind_result($title, $html, $image, $alt);
            if (!$stmt->fetch()) throw new RuntimeException('WEB_CMS_PAGE_READ_FAILED');
            return compact('title', 'html', 'image', 'alt');
        } finally {
            if (isset($stmt)) $db->closeStmt();
            $db->desconectarBD();
        }
    }

    /**
     * Conservative HTML allowlist: drop active elements and event handlers.
     * No inline styles, forms, iframe, external image requests or executable URLs.
     */
    public static function sanitize(string $html): string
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
        self::cleanNode($root);
        $out = '';
        foreach ($root->childNodes as $child) $out .= $dom->saveHTML($child);
        return $out;
    }

    private static function cleanNode(DOMNode $node): void
    {
        $allowed = ['p', 'div', 'span', 'section', 'details', 'summary', 'h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'ul', 'ol', 'li',
            'a', 'strong', 'em', 'b', 'i', 'br', 'hr', 'blockquote', 'small', 'sup', 'sub',
            'img', 'table', 'thead', 'tbody', 'tr', 'td', 'th'];
        $children = [];
        foreach ($node->childNodes as $child) $children[] = $child;
        foreach ($children as $child) {
            if ($child instanceof DOMComment) {
                $node->removeChild($child);
                continue;
            }
            if (!$child instanceof DOMElement) continue;
            $tag = strtolower($child->tagName);
            if (!in_array($tag, $allowed, true)) {
                $node->removeChild($child);
                continue;
            }
            $attrs = [];
            foreach ($child->attributes as $attribute) $attrs[] = $attribute->name;
            foreach ($attrs as $attribute) {
                $value = (string) $child->getAttribute($attribute);
                $keep = ($attribute === 'class' || $attribute === 'id')
                    && (bool) preg_match('/^[a-zA-Z0-9_ -]{1,180}$/D', $value);
                if ($attribute === 'href' && $tag === 'a') {
                    $keep = (bool) preg_match('~^/(?!/)[a-zA-Z0-9_./%?=&#+-]*$~D', $value)
                        && !str_contains($value, '..') && !str_contains($value, '%');
                }
                if ($attribute === 'src' && $tag === 'img') {
                    $keep = (bool) preg_match('~^/img/[a-zA-Z0-9_./-]+\\.(?:png|jpg|jpeg|webp)$~iD', $value)
                        && !str_contains($value, '..');
                }
                if ($attribute === 'alt' && $tag === 'img') $keep = true;
                if (!$keep) $child->removeAttribute($attribute);
            }
            if ($tag === 'a' && !$child->hasAttribute('href')) {
                $child->setAttribute('aria-disabled', 'true');
            }
            self::cleanNode($child);
        }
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
