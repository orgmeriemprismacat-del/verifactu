<?php
declare(strict_types=1);
require_once __DIR__ . '/../PrismaWebLayout.php';
require_once PrismaWebLayout::path('inc/PublicPrismaShell.php');

require_once PrismaWebLayout::path('inc/PublicReadOnlyRouteUri.php');

/**
 * Public "tastets" (reptes) read-only candidate.
 * No mailing, user sessions, checkout, video embeds, enrolment or writes.
 * Legacy SHORT_DESC/PRESENTACIO are text IDs, not directly publishable HTML.
 */
final class PublicTastetsReadOnlyPage
{
    private const BASE = '/tastets';

    public static function render(bool $detail): void
    {
        header('Cache-Control: private, no-store, max-age=0');
        header('Content-Type: text/html; charset=UTF-8');
        header('X-Robots-Tag: noindex, nofollow,noarchive');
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
        if (!$detail && $uri !== self::BASE && $uri !== self::BASE . '/') {
            self::fail(404, 'PAGE_NOT_FOUND');
        }
        if ($detail && !preg_match('~^/tastets/[a-z0-9][a-z0-9-]{1,99}/?$~D', $uri)) {
            self::fail(404, 'PAGE_NOT_FOUND');
        }
        if (getenv('SIF_ENV') !== 'development'
            || strtolower((string) ($_SERVER['HTTP_HOST'] ?? '')) !== 'web-dev.prisma.cat'
            || getenv('WEB_TASTETS_READ_ONLY_ENABLED') !== '1') {
            self::fail(503, 'WEB_TASTETS_NOT_READY');
        }
        try {
            $html = $detail
                ? self::renderDetail(self::fetchReadOnlyDetail(rtrim($uri, '/')))
                : self::renderList(self::fetchReadOnlyList());
        } catch (Throwable $error) {
            error_log('WEB_TASTETS_READ_FAILED: ' . get_class($error));
            self::fail(503, 'WEB_TASTETS_UNAVAILABLE');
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

    private static function fetchReadOnlyList(): array
    {
        require_once PrismaWebLayout::path('ConnexioBBDD_PreparedStatment.php');
        $db = new ConnexioBBDDSTMT();
        $db->connectarBD();
        $stmt = null;
        try {
            $stmt = $db->prepare(
                'SELECT r.TITOL, a.URL FROM reptes r INNER JOIN amigable a ON a.ID = r.ID_URL ' .
                'WHERE r.ESTAT = 1 ORDER BY r.TITOL LIMIT 101'
            );
            if (!$stmt) throw new RuntimeException('WEB_TASTETS_QUERY_NOT_PREPARED');
            $stmt->execute();
            $stmt->store_result();
            if ($stmt->num_rows < 1 || $stmt->num_rows > 100) {
                throw new RuntimeException('WEB_TASTETS_ROWS_MISSING_OR_EXCESSIVE');
            }
            $stmt->bind_result($title, $url);
            $rows = [];
            while ($stmt->fetch()) $rows[] = [(string) $title, (string) $url];
            return $rows;
        } finally {
            if ($stmt !== null) $stmt->close();
            $db->desconectarBD();
        }
    }

    private static function fetchReadOnlyDetail(string $url): array
    {
        require_once PrismaWebLayout::path('ConnexioBBDD_PreparedStatment.php');
        $db = new ConnexioBBDDSTMT();
        $db->connectarBD();
        $stmt = null;
        try {
            $stmt = $db->prepare(
                'SELECT r.TITOL, a.URL FROM reptes r INNER JOIN amigable a ON a.ID = r.ID_URL ' .
                'WHERE r.ESTAT = 1 AND a.URL = ? LIMIT 2'
            );
            if (!$stmt) throw new RuntimeException('WEB_TASTET_DETAIL_QUERY_NOT_PREPARED');
            $stmt->bind_param('s', $url);
            $stmt->execute();
            $stmt->store_result();
            if ($stmt->num_rows !== 1) throw new RuntimeException('WEB_TASTET_DETAIL_MISSING_OR_AMBIGUOUS');
            $stmt->bind_result($title, $outUrl);
            if (!$stmt->fetch()) throw new RuntimeException('WEB_TASTET_DETAIL_READ_FAILED');
            return [(string) $title, (string) $outUrl];
        } finally {
            if ($stmt !== null) $stmt->close();
            $db->desconectarBD();
        }
    }

    private static function validatedRow(array $row): array
    {
        if (count($row) !== 2 || !is_string($row[0]) || !is_string($row[1])
            || trim($row[0]) === '' || strlen($row[0]) > 400
            || !preg_match('~^/tastets/[a-z0-9][a-z0-9-]{1,99}$~D', $row[1])) {
            throw new RuntimeException('WEB_TASTETS_INVALID_ROW');
        }
        return $row;
    }

    public static function renderList(array $rows): string
    {
        if (!$rows || count($rows) > 100) throw new RuntimeException('WEB_TASTETS_INVALID_LIST');
        $items = '';
        $seen = [];
        foreach ($rows as $row) {
            if (!is_array($row)) throw new RuntimeException('WEB_TASTETS_INVALID_ROW');
            [$title, $url] = self::validatedRow($row);
            if (isset($seen[$url])) throw new RuntimeException('WEB_TASTETS_DUPLICATE_URL');
            $seen[$url] = true;
            $items .= '<li><a href="' . self::esc($url) . '">' . self::esc($title) . '</a></li>';
        }
        return self::header('Tastets') . '<ul aria-label="Tastets públics">' .
            $items . '</ul>' . self::footer();
    }

    public static function renderDetail(array $row): string
    {
        [$title] = self::validatedRow($row);
        return self::header($title) .
            '<p><a href="/tastets">Veure tots els tastets</a></p>' . self::footer();
    }

    private static function header(string $title): string
    {
        $title = self::esc($title);
        return '<!doctype html><html lang="ca"><head><meta charset="utf-8">' .
            '<meta name="viewport" content="width=device-width, initial-scale=1">' .
            '<meta name="robots" content="noindex,nofollow,noarchive">' .
            '<title>' . $title . ' · PrisMa</title>' .
            '<link rel="stylesheet" href="/css1619773569/estructura.min.css">' .
            '</head><body><header><nav aria-label="Navegació principal">' .
            '<a href="/">Inici</a> · <a href="/cursos">Cursos</a></nav></header>' .
            '<main class="container"><h1>' . $title . '</h1>';
    }

    private static function footer(): string
    {
        return '</main><footer><a href="/avis-legal">Avís legal</a></footer></body></html>';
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
