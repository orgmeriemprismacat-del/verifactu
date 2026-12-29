<?php
declare(strict_types=1);
require_once __DIR__ . '/../PrismaWebLayout.php';
require_once PrismaWebLayout::path('inc/PublicPrismaShell.php');

require_once PrismaWebLayout::path('inc/PublicReadOnlyRouteUri.php');

/**
 * Staged public author-name detail candidate only.
 * The archived individual author page is missing; legacy special-exclusion
 * rules, profile consent and SEO parity are NOT yet approved for publishing.
 */
final class PublicAuthorDetailPage
{
    public static function render(): void
    {
        header('Content-Type: text/html; charset=UTF-8');
        header('Cache-Control: private, no-store, max-age=0');
        header('X-Robots-Tag: noindex, nofollow, noarchive');
        header('Referrer-Policy: no-referrer');
        header('X-Content-Type-Options: nosniff');
        header('X-Frame-Options: DENY');
        header('Content-Language: ca');

        header('Content-Security-Policy: ' . PublicPrismaShell::csp());
        $method = (string) ($_SERVER['REQUEST_METHOD'] ?? 'GET');
        if ($method !== 'GET' && $method !== 'HEAD') {
            header('Allow: GET, HEAD');
            self::fail(405, 'METHOD_NOT_ALLOWED');
        }
        $uri = PublicReadOnlyRouteUri::path((string) ($_SERVER['REQUEST_URI'] ?? '')) ?? '';
        if (!preg_match('~^/autors/[a-z0-9][a-z0-9-]{1,119}/?$~D', $uri)) {
            self::fail(404, 'PAGE_NOT_FOUND');
        }
        if (!in_array(getenv('SIF_ENV'), ['development', 'preproduction'], true)
            || strtolower((string) ($_SERVER['HTTP_HOST'] ?? '')) !== (getenv('SIF_ENV') === 'preproduction' ? 'web-pre.prisma.cat' : 'web-dev.prisma.cat')
            || getenv('WEB_AUTHOR_DETAIL_READ_ONLY_ENABLED') !== '1') {
            self::fail(503, 'WEB_AUTHOR_DETAIL_NOT_READY');
        }
        try {
            $html = self::renderContent(self::fetchPublicName(rtrim($uri, '/')));
        } catch (Throwable $error) {
            error_log('WEB_AUTHOR_DETAIL_READ_FAILED: ' . get_class($error));
            self::fail(503, 'WEB_AUTHOR_DETAIL_UNAVAILABLE');
        }
        if ($method !== 'HEAD') {
            try {
                echo PublicPrismaShell::decorate($html);
            } catch (Throwable $error) {
                error_log('WEB_PUBLIC_SHELL_FAILED: ' . get_class($error));
                self::fail(503, 'WEB_PUBLIC_SHELL_UNAVAILABLE');
            }
        }
    }

    /** Public name only; eligibility mirrors the staged author list. */
    private static function fetchPublicName(string $uri): array
    {
        require_once PrismaWebLayout::path('ConnexioBBDD_PreparedStatment.php');
        $db = new ConnexioBBDDSTMT('READ_ONLY');
        $db->connectarBD();
        $stmt = null;
        try {
            $stmt = $db->prepare(
                'SELECT p.NOM, p.COGNOMS FROM personal p ' .
                'INNER JOIN amigable a ON a.ID = p.ID_URL ' .
                'WHERE a.URL = ? AND p.ESTAT = 1 AND EXISTS (' .
                'SELECT 1 FROM honoraris h WHERE h.DNI_TUTOR = p.DNI ' .
                "AND h.ESTAT = '1' AND h.PERFIL IN ('autor','duo') " .
                "AND h.DNI_TUTOR NOT IN ('0','1','X') " .
                "AND h.DNI_TUTOR REGEXP '^[0123456789XYZ]' " .
                "AND h.CURS <> 'PROVA' AND h.CURS <> 'JOR' " .
                "AND h.CURS NOT LIKE '%0%') LIMIT 2"
            );
            if (!$stmt) throw new RuntimeException('WEB_AUTHOR_QUERY_NOT_PREPARED');
            $stmt->bind_param('s', $uri);
            $stmt->execute();
            $stmt->store_result();
            if ($stmt->num_rows !== 1) {
                throw new RuntimeException('WEB_AUTHOR_NOT_PUBLIC_OR_AMBIGUOUS');
            }
            $stmt->bind_result($first, $last);
            if (!$stmt->fetch()) throw new RuntimeException('WEB_AUTHOR_NAME_READ_FAILED');
            return [(string) $first, (string) $last];
        } finally {
            if ($stmt !== null) $stmt->close();
            $db->desconectarBD();
        }
    }

    public static function renderContent(array $name): string
    {
        if (count($name) !== 2 || !is_string($name[0]) || !is_string($name[1])
            || trim($name[0]) === '' || trim($name[1]) === ''
            || strlen($name[0]) > 200 || strlen($name[1]) > 250) {
            throw new RuntimeException('WEB_AUTHOR_INVALID_NAME');
        }
        $heading = htmlspecialchars(trim($name[0]) . ' ' . trim($name[1]),
            ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        return '<!doctype html><html lang="ca"><head><meta charset="utf-8">' .
            '<meta name="viewport" content="width=device-width, initial-scale=1">' .
            '<meta name="robots" content="noindex,nofollow,noarchive">' .
            '<title>' . $heading . ' · Autors · PrisMa</title>' .
            '<link rel="stylesheet" href="/css1619773569/estructura.min.css">' .
            '</head><body><header><nav aria-label="Navegació principal">' .
            '<a href="/">Inici</a> · <a href="/cursos">Cursos</a></nav></header>' .
            '<main class="container"><h1>' . $heading . '</h1>' .
            '<p>Autoria de cursos de PrisMa</p>' .
            '<p><a href="/autors">Tornar al llistat d’autors</a></p></main>' .
            '<footer><a href="/avis-legal">Avís legal</a></footer></body></html>';
    }

    private static function fail(int $status, string $message): never
    {
        http_response_code($status);
        header('Content-Type: text/plain; charset=UTF-8');
        echo $message;
        exit;
    }
}
