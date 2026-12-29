<?php
declare(strict_types=1);
require_once __DIR__ . '/../PrismaWebLayout.php';
require_once PrismaWebLayout::path('inc/PublicPrismaShell.php');

require_once PrismaWebLayout::path('inc/PublicReadOnlyRouteUri.php');

/**
 * WEB-DEV candidate: public future summer editions only. No checkout or AJAX.
 * Historical summer-exclusive classification and enrolment cut-offs require
 * WEB-DEV fixtures and functional parity review before production.
 */
final class PublicSummerCatalogPage
{
    private const PATHS = [
        'summer' => '/cursos-estiu',
        'exclusive' => '/cursos-exclusius-estiu',
    ];
    private const TITLES = [
        'summer' => 'Cursos d’estiu',
        'exclusive' => 'Cursos exclusius d’estiu',
    ];

    public static function render(string $kind): void
    {
        header('Cache-Control: private, no-store, max-age=0');
        header('Content-Type: text/html; charset=UTF-8');
        header('X-Robots-Tag: noindex, nofollow, noarchive');
        header('X-Content-Type-Options: nosniff');
        header('X-Frame-Options: DENY');
        header('Referrer-Policy: no-referrer');
        header('Content-Language: ca');

        header('Content-Security-Policy: ' . PublicPrismaShell::csp());
        if (!isset(self::PATHS[$kind])) {
            self::fail(404, 'PAGE_NOT_FOUND');
        }
        $method = (string) ($_SERVER['REQUEST_METHOD'] ?? 'GET');
        if (!in_array($method, ['GET', 'HEAD'], true)) {
            header('Allow: GET, HEAD');
            self::fail(405, 'METHOD_NOT_ALLOWED');
        }
        $uri = PublicReadOnlyRouteUri::path((string) ($_SERVER['REQUEST_URI'] ?? '')) ?? '';
        if ($uri !== self::PATHS[$kind] && $uri !== self::PATHS[$kind] . '/') {
            self::fail(404, 'PAGE_NOT_FOUND');
        }
        if (!in_array(getenv('SIF_ENV'), ['development', 'preproduction'], true)
            || strtolower((string) ($_SERVER['HTTP_HOST'] ?? '')) !== (getenv('SIF_ENV') === 'preproduction' ? 'web-pre.prisma.cat' : 'web-dev.prisma.cat')
            || getenv('WEB_SUMMER_CATALOG_READ_ONLY_ENABLED') !== '1') {
            self::fail(503, 'WEB_SUMMER_CATALOG_NOT_READY');
        }
        try {
            $html = self::renderContent($kind, self::fetchReadOnly($kind));
        } catch (Throwable $error) {
            error_log('WEB_SUMMER_CATALOG_READ_FAILED: ' . get_class($error));
            self::fail(503, 'WEB_SUMMER_CATALOG_UNAVAILABLE');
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

    /**
     * Deliberately conservative subset of archived summer listing logic:
     * - only active, public, future June/July/August editions;
     * - no credit for legacy "inscripcionsObertesEstiu" or course classification;
     * - no text/search filters, pricing or enrolment claims.
     * Candidate only: never use as sole evidence of functional parity.
     */
    private static function fetchReadOnly(string $kind): array
    {
        require_once PrismaWebLayout::path('ConnexioBBDD_PreparedStatment.php');
        $db = new ConnexioBBDDSTMT('READ_ONLY');
        $db->connectarBD();
        $stmt = null;
        try {
            $exclusive = $kind === 'exclusive'
                ? " AND c.MES IN ('07', '08') AND NOT EXISTS (SELECT 1 FROM curs older " .
                    "WHERE older.CURS = c.CURS AND older.ANY = c.ANY " .
                    "AND older.PUBLIC = 1 AND older.ESTAT = '1' AND older.MES NOT IN ('07', '08'))"
                : '';
            $query = 'SELECT DISTINCT i.TITOL, a.URL, c.ANY, c.MES FROM curs c ' .
                'INNER JOIN informacio i ON i.CODI_CURS = c.CURS ' .
                'INNER JOIN amigable a ON a.ID = i.ID_AMIGABLE ' .
                "WHERE c.PUBLIC = 1 AND c.ESTAT = '1' AND i.ESTAT = 1 " .
                "AND i.TIPUS_CURS NOT IN ('T','C') AND c.CURS <> 'PROVA' " .
                "AND c.CURS NOT LIKE '%0%' AND c.MES IN ('06','07','08') " .
                'AND c.DATAI >= CURRENT_DATE() ' .
                'AND c.ANY BETWEEN YEAR(CURRENT_DATE()) AND YEAR(CURRENT_DATE()) + 1 ' .
                $exclusive . ' ORDER BY c.ANY ASC, c.MES ASC, i.TITOL ASC LIMIT 151';
            $stmt = $db->prepare($query);
            if (!$stmt) throw new RuntimeException('WEB_SUMMER_QUERY_NOT_PREPARED');
            $stmt->execute();
            $stmt->store_result();
            if ($stmt->num_rows < 1 || $stmt->num_rows > 150) {
                throw new RuntimeException('WEB_SUMMER_ROWS_MISSING_OR_EXCESSIVE');
            }
            $stmt->bind_result($title, $url, $year, $month);
            $rows = [];
            while ($stmt->fetch()) {
                $rows[] = [(string) $title, (string) $url, (int) $year, (string) $month];
            }
            return $rows;
        } finally {
            if ($stmt !== null) $stmt->close();
            $db->desconectarBD();
        }
    }

    public static function renderContent(string $kind, array $rows): string
    {
        if (!isset(self::TITLES[$kind]) || count($rows) < 1 || count($rows) > 150) {
            throw new RuntimeException('WEB_SUMMER_INVALID_LIST');
        }
        $title = self::esc(self::TITLES[$kind]);
        $html = '<!doctype html><html lang="ca"><head><meta charset="utf-8">' .
            '<meta name="viewport" content="width=device-width, initial-scale=1">' .
            '<meta name="robots" content="noindex,nofollow,noarchive">' .
            '<title>' . $title . ' · PrisMa</title>' .
            '<link rel="stylesheet" href="/css1619773569/estructura.min.css">' .
            '<link rel="stylesheet" href="/css1619773569/cursos.min.css">' .
            '</head><body><header><nav aria-label="Navegació principal">' .
            '<a href="/">Inici</a> · <a href="/cursos">Cursos</a></nav></header>' .
            '<main class="container"><h1>' . $title . '</h1>' .
            '<ul aria-label="Edicions d’estiu">';
        $seen = [];
        foreach ($rows as $row) {
            if (!is_array($row) || count($row) !== 4
                || !is_string($row[0]) || !is_string($row[1])
                || !is_int($row[2]) || !is_string($row[3])) {
                throw new RuntimeException('WEB_SUMMER_INVALID_ROW');
            }
            [$course, $url, $year, $month] = $row;
            if (trim($course) === '' || strlen($course) > 400
                || !preg_match('~^/cursos/[a-z0-9][a-z0-9/_-]{1,144}$~D', $url)
                || $year < 2000 || $year > 2100
                || !in_array($month, $kind === 'exclusive' ? ['07', '08'] : ['06', '07', '08'], true)) {
                throw new RuntimeException('WEB_SUMMER_INVALID_ROW');
            }
            $key = $url . ':' . $year . ':' . $month;
            if (isset($seen[$key])) throw new RuntimeException('WEB_SUMMER_DUPLICATE');
            $seen[$key] = true;
            $html .= '<li><a href="' . self::esc($url) . '">' . self::esc($course) .
                '</a> <small>' . self::esc($month . '/' . $year) . '</small></li>';
        }
        return $html . '</ul></main><footer><a href="/avis-legal">Avís legal</a></footer></body></html>';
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
