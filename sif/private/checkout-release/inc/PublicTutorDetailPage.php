<?php
declare(strict_types=1);
require_once __DIR__ . '/../PrismaWebLayout.php';
require_once PrismaWebLayout::path('inc/PublicPrismaShell.php');

require_once PrismaWebLayout::path('inc/PublicReadOnlyRouteUri.php');

/**
 * Minimal WEB-DEV candidate for /docents/:slug.
 * Public name only; private identifiers are never selected or rendered.
 * Checks current public tutor eligibility with EXISTS, not browser claims.
 */
final class PublicTutorDetailPage
{
    public static function render(): void
    {
        header('Cache-Control: private, no-store, max-age=0');
        header('Content-Type: text/html; charset=UTF-8');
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
        if (!preg_match('~^/docents/[a-z0-9][a-z0-9-]{1,99}/?$~D', $uri)) {
            self::fail(404, 'PAGE_NOT_FOUND');
        }
        if (!in_array(getenv('SIF_ENV'), ['development', 'preproduction'], true)
            || strtolower((string) ($_SERVER['HTTP_HOST'] ?? '')) !== (getenv('SIF_ENV') === 'preproduction' ? 'web-pre.prisma.cat' : 'web-dev.prisma.cat')
            || getenv('WEB_TUTOR_DETAIL_READ_ONLY_ENABLED') !== '1') {
            self::fail(503, 'WEB_TUTOR_DETAIL_NOT_READY');
        }
        try {
            $html = self::renderContent(self::fetchReadOnly(rtrim($uri, '/')));
        } catch (Throwable $error) {
            error_log('WEB_TUTOR_DETAIL_READ_FAILED: ' . get_class($error));
            self::fail(503, 'WEB_TUTOR_DETAIL_UNAVAILABLE');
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

    private static function fetchReadOnly(string $uri): array
    {
        require_once PrismaWebLayout::path('ConnexioBBDD_PreparedStatment.php');
        $db = new ConnexioBBDDSTMT('READ_ONLY');
        $db->connectarBD();
        $stmt = null;
        try {
            $stmt = $db->prepare(
                'SELECT p.NOM, p.COGNOMS FROM personal p ' .
                'INNER JOIN amigable a ON a.ID = p.ID_URL ' .
                'WHERE p.ESTAT = 1 AND a.URL = ? ' .
                'AND EXISTS (SELECT 1 FROM honoraris h WHERE h.DNI_TUTOR = p.DNI ' .
                "AND h.ESTAT = 1 AND h.PERFIL = 'tutor' " .
                "AND h.DNI_TUTOR NOT IN ('0','1','X') " .
                "AND h.DNI_TUTOR REGEXP '^[0123456789XYZ]' " .
                "AND h.CURS <> 'PROVA' AND h.CURS <> 'JOR' " .
                "AND h.CURS NOT LIKE '%0%') LIMIT 2"
            );
            if (!$stmt) throw new RuntimeException('WEB_TUTOR_QUERY_NOT_PREPARED');
            $stmt->bind_param('s', $uri);
            $stmt->execute();
            $stmt->store_result();
            if ($stmt->num_rows !== 1) throw new RuntimeException('WEB_TUTOR_MISSING_OR_AMBIGUOUS');
            $stmt->bind_result($name, $surname);
            if (!$stmt->fetch()) throw new RuntimeException('WEB_TUTOR_FETCH_FAILED');
            return [(string) $name, (string) $surname];
        } finally {
            if ($stmt !== null) $stmt->close();
            $db->desconectarBD();
        }
    }

    public static function renderContent(array $person): string
    {
        if (count($person) !== 2 || !is_string($person[0]) || !is_string($person[1])
            || trim($person[0]) === '' || trim($person[1]) === ''
            || strlen($person[0]) > 200 || strlen($person[1]) > 250) {
            throw new RuntimeException('WEB_TUTOR_INVALID_PUBLIC_NAME');
        }
        $name = self::esc(trim($person[0]) . ' ' . trim($person[1]));
        return '<!doctype html><html lang="ca"><head><meta charset="utf-8">' .
            '<meta name="viewport" content="width=device-width, initial-scale=1">' .
            '<meta name="robots" content="noindex,nofollow,noarchive">' .
            '<title>' . $name . ' · Equip docent · PrisMa</title>' .
            '<link rel="stylesheet" href="/css1619773569/estructura.min.css">' .
            '</head><body><header><nav aria-label="Navegació principal">' .
            '<a href="/">Inici</a> · <a href="/cursos">Cursos</a></nav></header>' .
            '<main class="container"><h1>' . $name . '</h1><p>Equip docent de PrisMa</p>' .
            '<p><a href="/docents">Tornar a l’equip docent</a></p></main>' .
            '<footer><a href="/avis-legal">Avís legal</a></footer></body></html>';
    }

    private static function esc(string $value): string
    {
        return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    private static function fail(int $status, string $reason): never
    {
        http_response_code($status);
        header('Content-Type: text/plain; charset=UTF-8');
        echo $reason;
        exit;
    }
}
