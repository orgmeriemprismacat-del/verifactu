<?php
declare(strict_types=1);
require_once __DIR__ . '/../PrismaWebLayout.php';
require_once PrismaWebLayout::path('inc/PublicPrismaShell.php');

require_once PrismaWebLayout::path('inc/PublicReadOnlyRouteUri.php');

/**
 * WEB-DEV staged read-only pages for archived public /trobades-en-linia.
 * Do not promote the legacy mailing forms, videos, discounts, payments,
 * presenter DNI or user-specific links.
 */
final class PublicMeetingsReadOnlyPage
{
    private const INDEX = '/trobades-en-linia';

    public static function render(bool $detail): void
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
        if (!in_array($method, ['GET', 'HEAD'], true)) {
            header('Allow: GET, HEAD');
            self::fail(405, 'METHOD_NOT_ALLOWED');
        }
        $uri = PublicReadOnlyRouteUri::path((string) ($_SERVER['REQUEST_URI'] ?? '')) ?? '';
        if (!$detail && $uri !== self::INDEX && $uri !== self::INDEX . '/') {
            self::fail(404, 'PAGE_NOT_FOUND');
        }
        if ($detail && !preg_match('~^/trobades-en-linia/[a-z0-9][a-z0-9-]{1,119}/?$~D', $uri)) {
            self::fail(404, 'PAGE_NOT_FOUND');
        }
        if (!in_array(getenv('SIF_ENV'), ['development', 'preproduction'], true)
            || strtolower((string) ($_SERVER['HTTP_HOST'] ?? '')) !== (getenv('SIF_ENV') === 'preproduction' ? 'web-pre.prisma.cat' : 'web-dev.prisma.cat')
            || getenv('WEB_MEETINGS_READ_ONLY_ENABLED') !== '1') {
            self::fail(503, 'WEB_MEETINGS_NOT_READY');
        }

        try {
            $html = $detail
                ? self::renderDetail(self::fetchReadOnlyDetail(rtrim($uri, '/')))
                : self::renderList(self::fetchReadOnlyList());
        } catch (Throwable $error) {
            error_log('WEB_MEETINGS_READ_FAILED: ' . get_class($error));
            self::fail(503, 'WEB_MEETINGS_UNAVAILABLE');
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

    private static function openDB(): object
    {
        require_once PrismaWebLayout::path('ConnexioBBDD_PreparedStatment.php');
        $db = new ConnexioBBDDSTMT('READ_ONLY');
        $db->connectarBD();
        return $db;
    }

    /** Public event records only; no PII or private links. */
    private static function fetchReadOnlyList(): array
    {
        $db = self::openDB();
        $stmt = null;
        try {
            $stmt = $db->prepare('SELECT t.TITOL, t.DATA_INICI, a.URL ' .
                'FROM trobades t INNER JOIN amigable a ON a.ID = t.ID_URL ' .
                'WHERE t.ESTAT = 1 ORDER BY t.DATA_INICI DESC LIMIT 101');
            if (!$stmt) throw new RuntimeException('WEB_MEETINGS_QUERY_NOT_PREPARED');
            $stmt->execute();
            $stmt->store_result();
            if ($stmt->num_rows < 1 || $stmt->num_rows > 100) {
                throw new RuntimeException('WEB_MEETINGS_ROWS_MISSING_OR_EXCESSIVE');
            }
            $stmt->bind_result($title, $date, $url);
            $rows = [];
            while ($stmt->fetch()) {
                $rows[] = [(string) $title, (string) $date, (string) $url];
            }
            return $rows;
        } finally {
            if ($stmt !== null) $stmt->close();
            $db->desconectarBD();
        }
    }

    private static function fetchReadOnlyDetail(string $url): array
    {
        $db = self::openDB();
        $stmt = null;
        try {
            $stmt = $db->prepare('SELECT t.TITOL, t.DATA_INICI, a.URL ' .
                'FROM trobades t INNER JOIN amigable a ON a.ID = t.ID_URL ' .
                'WHERE t.ESTAT = 1 AND a.URL = ? LIMIT 2');
            if (!$stmt) throw new RuntimeException('WEB_MEETING_DETAIL_NOT_PREPARED');
            $stmt->bind_param('s', $url);
            $stmt->execute();
            $stmt->store_result();
            if ($stmt->num_rows !== 1) {
                throw new RuntimeException('WEB_MEETING_DETAIL_MISSING_OR_AMBIGUOUS');
            }
            $stmt->bind_result($title, $date, $urlOut);
            if (!$stmt->fetch()) throw new RuntimeException('WEB_MEETING_DETAIL_READ_FAILED');
            return [(string) $title, (string) $date, (string) $urlOut];
        } finally {
            if ($stmt !== null) $stmt->close();
            $db->desconectarBD();
        }
    }

    public static function renderList(array $rows): string
    {
        if (count($rows) < 1 || count($rows) > 100) {
            throw new RuntimeException('WEB_MEETINGS_INVALID_LIST');
        }
        $items = '';
        $seen = [];
        foreach ($rows as $row) {
            [$title, $date, $url] = self::validateRow($row);
            if (isset($seen[$url])) throw new RuntimeException('WEB_MEETINGS_DUPLICATE_URL');
            $seen[$url] = true;
            $items .= '<li><a href="' . self::esc($url) . '">' .
                self::esc($title) . '</a> <time datetime="' .
                self::esc(substr($date, 0, 10)) . '">' .
                self::esc(substr($date, 0, 10)) . '</time></li>';
        }
        return self::startHtml('Trobades en línia') .
            '<ul aria-label="Trobades publicades">' . $items . '</ul>' . self::endHtml();
    }

    public static function renderDetail(array $row): string
    {
        [$title, $date] = self::validateRow($row);
        return self::startHtml($title) .
            '<p><time datetime="' . self::esc(substr($date, 0, 10)) . '">' .
            self::esc(substr($date, 0, 10)) . '</time></p>' .
            '<p><a href="/trobades-en-linia">Totes les trobades</a></p>' . self::endHtml();
    }

    private static function validateRow(array $row): array
    {
        if (count($row) !== 3 || !is_string($row[0])
            || !is_string($row[1]) || !is_string($row[2])) {
            throw new RuntimeException('WEB_MEETINGS_INVALID_ROW');
        }
        [$title, $date, $url] = $row;
        if (trim($title) === '' || strlen($title) > 250
            || !preg_match('~^[0-9]{4}-[0-9]{2}-[0-9]{2} [0-9]{2}:[0-9]{2}:[0-9]{2}$~D', $date)
            || !preg_match('~^/trobades-en-linia/[a-z0-9][a-z0-9-]{1,119}$~D', $url)) {
            throw new RuntimeException('WEB_MEETINGS_INVALID_ROW');
        }
        return $row;
    }

    private static function startHtml(string $title): string
    {
        $safeTitle = self::esc($title);
        return '<!doctype html><html lang="ca"><head><meta charset="utf-8">' .
            '<meta name="viewport" content="width=device-width, initial-scale=1">' .
            '<meta name="robots" content="noindex,nofollow,noarchive">' .
            '<title>' . $safeTitle . ' · PrisMa</title>' .
            '<link rel="stylesheet" href="/css1619773569/estructura.min.css">' .
            '</head><body><header><nav aria-label="Navegació principal">' .
            '<a href="/">Inici</a> · <a href="/cursos">Cursos</a></nav></header>' .
            '<main class="container"><h1>' . $safeTitle . '</h1>';
    }

    private static function endHtml(): string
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
