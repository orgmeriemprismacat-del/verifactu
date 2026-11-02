<?php
declare(strict_types=1);
require_once __DIR__ . '/../PrismaWebLayout.php';

require_once PrismaWebLayout::path('inc/PublicReadOnlyRouteUri.php');

/**
 * Read-only staged versions of historical CDD and subvencionats catalogs.
 * No legacy AJAX, GTM, payment or mutation. Disabled for all hosts except gated WEB-DEV.
 */
final class PublicCatalogReadOnlyPage
{
    private const PATHS = [
        'cdd' => '/competencia-digital',
        'subvencionats' => '/cursos-subvencionats',
    ];
    private const TITLES = [
        'cdd' => 'Competència Digital Docent',
        'subvencionats' => 'Cursos subvencionats',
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
        header("Content-Security-Policy: default-src 'none'; style-src 'self'; img-src 'self'; font-src 'self'; base-uri 'none'; form-action 'none'; frame-ancestors 'none'");
        if (!isset(self::PATHS[$kind])) {
            self::fail(404, 'PAGE_NOT_FOUND');
        }
        $method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
        if ($method !== 'GET' && $method !== 'HEAD') {
            header('Allow: GET, HEAD');
            self::fail(405, 'METHOD_NOT_ALLOWED');
        }
        $path = self::PATHS[$kind];
        $uri = PublicReadOnlyRouteUri::path((string) ($_SERVER['REQUEST_URI'] ?? '')) ?? '';
        if ($uri !== $path && $uri !== $path . '/') {
            self::fail(404, 'PAGE_NOT_FOUND');
        }
        if (getenv('SIF_ENV') !== 'development'
            || strtolower((string) ($_SERVER['HTTP_HOST'] ?? '')) !== 'web-dev.prisma.cat'
            || getenv('WEB_CATALOG_READ_ONLY_ENABLED') !== '1') {
            self::fail(503, 'WEB_CATALOG_NOT_READY');
        }
        try {
            [$courses, $faq] = self::fetchReadOnly($kind);
            $html = self::buildPage($kind, $courses, $faq);
        } catch (Throwable $error) {
            error_log('WEB_CATALOG_READ_FAILED: ' . get_class($error));
            self::fail(503, 'WEB_CATALOG_UNAVAILABLE');
        }
        if ($method !== 'HEAD') echo $html;
    }

    /** For 2026-10: the current and immediately previous academic years. */
    public static function schoolYears(int $year, int $month): array
    {
        if ($year < 2000 || $year > 2100 || $month < 1 || $month > 12) {
            throw new InvalidArgumentException('WEB_CATALOG_INVALID_DATE');
        }
        $start = $month < 6 ? $year - 1 : $year;
        return [
            $start . '/' . ($start + 1),
            ($start - 1) . '/' . $start,
        ];
    }

    /**
     * Derives filters from archived AJAX handlers:
     * i.TIPUS_CURS='S' for subsidized courses, c.CDD<>0 for CDD,
     * active course information and public active editions.
     */
    private static function fetchReadOnly(string $kind): array
    {
        require_once PrismaWebLayout::path('ConnexioBBDD_PreparedStatment.php');
        $now = new DateTimeImmutable('now', new DateTimeZone('Europe/Madrid'));
        [$currentYear, $priorYear] = self::schoolYears(
            (int) $now->format('Y'),
            (int) $now->format('n')
        );
        $db = new ConnexioBBDDSTMT();
        $db->connectarBD();
        $stmt = null;
        $faqStmt = null;
        try {
            $filter = $kind === 'cdd' ? 'c.CDD <> 0' : "i.TIPUS_CURS = 'S'";
            $query = 'SELECT i.TITOL, a.URL, c.CURS_ESCOLAR FROM curs c ' .
                'INNER JOIN informacio i ON i.CODI_CURS = c.CURS ' .
                'INNER JOIN amigable a ON a.ID = i.ID_AMIGABLE ' .
                "WHERE i.ESTAT = 1 AND c.PUBLIC = 1 AND c.ESTAT = '1' " .
                'AND c.CURS_ESCOLAR IN (?, ?) AND ' . $filter . ' ' .
                'GROUP BY i.CODI_CURS, i.TITOL, a.URL, c.CURS_ESCOLAR ' .
                'ORDER BY c.CURS_ESCOLAR DESC, i.TITOL ASC LIMIT 101';
            $stmt = $db->prepare($query);
            if (!$stmt) throw new RuntimeException('WEB_CATALOG_QUERY_NOT_PREPARED');
            $stmt->bind_param('ss', $currentYear, $priorYear);
            $stmt->execute();
            $stmt->store_result();
            if ($stmt->num_rows === 0 || $stmt->num_rows > 100) {
                throw new RuntimeException('WEB_CATALOG_DATA_MISSING_OR_EXCESSIVE');
            }
            $stmt->bind_result($title, $url, $schoolYear);
            $courses = [];
            while ($stmt->fetch()) {
                $courses[] = [(string) $title, (string) $url, (string) $schoolYear];
            }
            $stmt->close();
            $stmt = null;

            $faqType = $kind === 'cdd' ? 4 : 5;
            $faqStmt = $db->prepare(
                "SELECT PREGUNTA, RESPOSTA FROM faq WHERE TIPUS = ? " .
                "AND (APARTAT = 0 OR APARTAT IS NULL) AND CURS = 'TOTS' " .
                'ORDER BY ORDRE, ID LIMIT 51'
            );
            if (!$faqStmt) throw new RuntimeException('WEB_CATALOG_FAQ_NOT_PREPARED');
            $faqStmt->bind_param('i', $faqType);
            $faqStmt->execute();
            $faqStmt->store_result();
            if ($faqStmt->num_rows > 50) {
                throw new RuntimeException('WEB_CATALOG_FAQ_EXCESSIVE');
            }
            $faqStmt->bind_result($question, $answer);
            $faq = [];
            while ($faqStmt->fetch()) {
                $faq[] = [(string) $question, (string) $answer];
            }
            return [$courses, $faq];
        } finally {
            if ($stmt !== null) $stmt->close();
            if ($faqStmt !== null) $faqStmt->close();
            $db->desconectarBD();
        }
    }

    /** Pure catalog cards: values are escaped; URLs cannot leave first-party catalog. */
    public static function renderCourses(array $courses): string
    {
        if (!$courses || count($courses) > 100) {
            throw new RuntimeException('WEB_CATALOG_ROWS_INVALID');
        }
        $html = '<section aria-label="Cursos disponibles"><h2>Cursos</h2><ul>';
        $seen = [];
        foreach ($courses as $row) {
            if (!is_array($row) || count($row) !== 3
                || !is_string($row[0]) || !is_string($row[1]) || !is_string($row[2])) {
                throw new RuntimeException('WEB_CATALOG_ROW_INVALID');
            }
            [$title, $url, $schoolYear] = $row;
            if (trim($title) === '' || strlen($title) > 400
                || !preg_match('~^/cursos/[a-z0-9][a-z0-9/_-]{1,144}$~D', $url)
                || !preg_match('~^[0-9]{4}/[0-9]{4}$~D', $schoolYear)
                || isset($seen[$url . ':' . $schoolYear])) {
                throw new RuntimeException('WEB_CATALOG_ROW_INVALID');
            }
            $seen[$url . ':' . $schoolYear] = true;
            $html .= '<li><a href="' . self::esc($url) . '">' .
                self::esc($title) . '</a> <small>(' . self::esc($schoolYear) .
                ')</small></li>';
        }
        return $html . '</ul></section>';
    }

    public static function buildPage(string $kind, array $courses, array $faq): string
    {
        if (!isset(self::TITLES[$kind]) || count($faq) > 50) {
            throw new RuntimeException('WEB_CATALOG_KIND_OR_FAQ_INVALID');
        }
        $faqHtml = '';
        if ($faq) {
            require_once PrismaWebLayout::path('inc/PublicGenericContentPage.php');
            $faqHtml = '<section aria-label="Preguntes freqüents"><h2>Preguntes freqüents</h2>';
            foreach ($faq as $row) {
                if (!is_array($row) || count($row) !== 2
                    || !is_string($row[0]) || !is_string($row[1])
                    || trim($row[0]) === '' || trim($row[1]) === '') {
                    throw new RuntimeException('WEB_CATALOG_FAQ_ROW_INVALID');
                }
                $answer = PublicGenericContentPage::sanitize($row[1]);
                if (trim(strip_tags($answer)) === '') {
                    throw new RuntimeException('WEB_CATALOG_FAQ_ROW_INVALID');
                }
                $faqHtml .= '<details><summary>' . self::esc($row[0]) .
                    '</summary>' . $answer . '</details>';
            }
            $faqHtml .= '</section>';
        }
        $heading = self::esc(self::TITLES[$kind]);
        return '<!doctype html><html lang="ca"><head><meta charset="utf-8">' .
            '<meta name="viewport" content="width=device-width, initial-scale=1">' .
            '<meta name="robots" content="noindex,nofollow,noarchive">' .
            '<title>' . $heading . ' · PrisMa</title>' .
            '<link rel="stylesheet" href="/css1619773569/estructura.min.css">' .
            '<link rel="stylesheet" href="/css1619773569/pagina.min.css">' .
            '</head><body><header><nav aria-label="Navegació principal">' .
            '<a href="/">Inici</a> · <a href="/cursos">Cursos</a></nav></header>' .
            '<main class="container"><h1>' . $heading . '</h1>' .
            self::renderCourses($courses) . $faqHtml .
            '</main><footer><a href="/avis-legal">Avís legal</a></footer>' .
            '</body></html>';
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
