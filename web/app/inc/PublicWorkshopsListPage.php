<?php
declare(strict_types=1);
require_once __DIR__ . '/../PrismaWebLayout.php';
require_once PrismaWebLayout::path('inc/PublicPrismaShell.php');

require_once PrismaWebLayout::path('inc/PublicReadOnlyRouteUri.php');

/**
 * Read-only candidate for /tallers, based on the existing InfoTaller
 * model (informacio TIPUS_CURS=T + info_taller + amigable).
 * Does not assume historical list-page parity or create registrations.
 */
final class PublicWorkshopsListPage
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
        if ($uri !== '/tallers' && $uri !== '/tallers/') {
            self::fail(404, 'PAGE_NOT_FOUND');
        }
        if (!in_array(getenv('SIF_ENV'), ['development', 'preproduction'], true)
            || strtolower((string) ($_SERVER['HTTP_HOST'] ?? '')) !== (getenv('SIF_ENV') === 'preproduction' ? 'web-pre.prisma.cat' : 'web-dev.prisma.cat')
            || getenv('WEB_WORKSHOPS_READ_ONLY_ENABLED') !== '1') {
            self::fail(503, 'WEB_WORKSHOPS_NOT_READY');
        }
        try {
            $html = self::renderContent(self::fetchReadOnly());
        } catch (Throwable $error) {
            $known = ['WEB_WORKSHOPS_QUERY_NOT_PREPARED','WEB_WORKSHOPS_QUERY_EXECUTION_FAILED',
                'WEB_WORKSHOPS_ROWS_EXCESSIVE','WEB_WORKSHOPS_FETCH_FAILED',
                'WEB_WORKSHOPS_INVALID_LIST','WEB_WORKSHOPS_INVALID_ROW','WEB_WORKSHOPS_DUPLICATE',
                'WEB_READ_ONLY_CONNECTION_UNAVAILABLE','WEB_READ_ONLY_SQL_BLOCKED'];
            $reason = in_array($error->getMessage(), $known, true) ? $error->getMessage() : 'UNCLASSIFIED';
            $errno = $error instanceof mysqli_sql_exception ? (int) $error->getCode() : 0;
            error_log('WEB_WORKSHOPS_READ_FAILED: ' . get_class($error) . ' reason=' . $reason . ' mysql_errno=' . $errno);
            self::fail(503, 'WEB_WORKSHOPS_UNAVAILABLE');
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

    /** Candidate must not display unpublished or elapsed workshops. */
    private static function fetchReadOnly(): array
    {
        require_once PrismaWebLayout::path('ConnexioBBDD_PreparedStatment.php');
        $db = new ConnexioBBDDSTMT('READ_ONLY');
        $db->connectarBD();
        $stmt = null;
        try {
            $stmt = $db->prepare(
                'SELECT DISTINCT i.TITOL, a.URL, t.DATAI, t.CIUTAT ' .
                'FROM informacio i INNER JOIN amigable a ON a.ID = i.ID_AMIGABLE ' .
                'INNER JOIN info_taller t ON t.CODI_CURS = i.CODI_CURS ' .
                "WHERE i.ESTAT = 1 AND i.TIPUS_CURS = 'T' AND t.ESTAT = 1 " .
                'AND t.DATAI >= CURRENT_DATE() ' .
                'ORDER BY t.DATAI ASC, i.TITOL ASC LIMIT 101'
            );
            if (!$stmt) throw new RuntimeException('WEB_WORKSHOPS_QUERY_NOT_PREPARED');
            return self::readPreparedRows($stmt);
        } finally {
            if ($stmt !== null) $stmt->close();
            $db->desconectarBD();
        }
    }

    /** A zero-row successful SELECT is a valid empty catalogue; a failed
     * execute, buffer or fetch must never appear to be a successful empty list. */
    private static function readPreparedRows(object $stmt): array
    {
        if (!$stmt->execute() || !$stmt->store_result()) {
            throw new RuntimeException('WEB_WORKSHOPS_QUERY_EXECUTION_FAILED');
        }
        $count = (int) $stmt->num_rows;
        if ($count < 0 || $count > 100) {
            throw new RuntimeException('WEB_WORKSHOPS_ROWS_EXCESSIVE');
        }
        if (!$stmt->bind_result($name, $url, $date, $city)) {
            throw new RuntimeException('WEB_WORKSHOPS_FETCH_FAILED');
        }
        $rows = [];
        for ($i = 0; $i < $count; $i++) {
            if ($stmt->fetch() !== true || $stmt->errno !== 0) {
                throw new RuntimeException('WEB_WORKSHOPS_FETCH_FAILED');
            }
            $rows[] = [(string) $name, (string) $url, (string) $date, (string) $city];
        }
        if ($stmt->fetch() !== null || $stmt->errno !== 0) {
            throw new RuntimeException('WEB_WORKSHOPS_FETCH_FAILED');
        }
        return $rows;
    }

    public static function renderContent(array $rows): string
    {
        if (count($rows) > 100) {
            throw new RuntimeException('WEB_WORKSHOPS_INVALID_LIST');
        }
        $list = '';
        $seen = [];
        foreach ($rows as $row) {
            if (!is_array($row) || count($row) !== 4 ||
                !is_string($row[0]) || !is_string($row[1]) ||
                !is_string($row[2]) || !is_string($row[3])) {
                throw new RuntimeException('WEB_WORKSHOPS_INVALID_ROW');
            }
            [$name, $url, $date, $city] = $row;
            if (trim($name) === '' || strlen($name) > 400 ||
                trim($city) === '' || strlen($city) > 150 ||
                !preg_match('~^/tallers/[a-z0-9][a-z0-9-]{1,119}$~D', $url) ||
                !preg_match('~^[0-9]{4}-[0-9]{2}-[0-9]{2}$~D', $date)) {
                throw new RuntimeException('WEB_WORKSHOPS_INVALID_ROW');
            }
            $key = $url . ':' . $date;
            if (isset($seen[$key])) throw new RuntimeException('WEB_WORKSHOPS_DUPLICATE');
            $seen[$key] = true;
            $list .= '<li><a href="' . self::esc($url) . '">' . self::esc($name) .
                '</a> <time datetime="' . self::esc($date) . '">' .
                self::esc($date) . '</time> — ' . self::esc($city) . '</li>';
        }
        return '<!doctype html><html lang="ca"><head><meta charset="utf-8">' .
            '<meta name="viewport" content="width=device-width, initial-scale=1">' .
            '<meta name="robots" content="noindex,nofollow,noarchive">' .
            '<title>Tallers · PrisMa</title>' .
            '<link rel="stylesheet" href="/css1619773569/estructura.min.css">' .
            '</head><body><header><nav aria-label="Navegació principal">' .
            '<a href="/">Inici</a> · <a href="/cursos">Cursos</a></nav></header>' .
            '<main class="container"><h1>Tallers</h1>' .
            '<p>Informació dels tallers publicats. La disponibilitat i les inscripcions' .
            ' es confirmen al circuit corresponent.</p>' .
            ($list === '' ? '<p>No hi ha tallers programats actualment.</p>' :
                '<ul aria-label="Tallers publicats">' . $list . '</ul>') . '</main>' .
            '<footer><a href="/avis-legal">Avís legal</a></footer></body></html>';
    }

    private static function esc(string $text): string
    {
        return htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    private static function fail(int $code, string $message): never
    {
        http_response_code($code);
        header('Content-Type: text/plain; charset=UTF-8');
        echo $message;
        exit;
    }
}
