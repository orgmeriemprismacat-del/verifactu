<?php
declare(strict_types=1);
require_once __DIR__ . '/../PrismaWebLayout.php';
require_once PrismaWebLayout::path('inc/PublicPrismaShell.php');

require_once PrismaWebLayout::path('inc/PublicReadOnlyRouteUri.php');

/**
 * Conservative read-only candidate for /jornades and /jornades/:slug.
 * Legacy Jornada constructor was empty and Jornades always threw code 302.
 * Not a replacement for registration, media, SEO or editorial validation.
 */
final class PublicJornadesReadOnlyPage
{
    private const DETAIL = '~^/jornades/[a-z0-9][a-z0-9-]{1,119}/?$~D';

    public static function render(bool $detail): void
    {
        header('Content-Type: text/html; charset=UTF-8');
        header('Cache-Control: private, no-store, max-age=0');
        header('X-Robots-Tag: noindex, nofollow, noarchive');
        header('X-Content-Type-Options: nosniff');
        header('Referrer-Policy: no-referrer');
        header('X-Frame-Options: DENY');
        header('Content-Language: ca');

        header('Content-Security-Policy: ' . PublicPrismaShell::csp());
        $method = (string) ($_SERVER['REQUEST_METHOD'] ?? 'GET');
        if ($method !== 'GET' && $method !== 'HEAD') {
            header('Allow: GET, HEAD');
            self::fail(405, 'METHOD_NOT_ALLOWED');
        }
        $uri = PublicReadOnlyRouteUri::path((string) ($_SERVER['REQUEST_URI'] ?? '')) ?? '';
        if ($detail && !preg_match(self::DETAIL, $uri)) self::fail(404, 'PAGE_NOT_FOUND');
        if (!$detail && $uri !== '/jornades' && $uri !== '/jornades/') self::fail(404, 'PAGE_NOT_FOUND');
        if (!in_array(getenv('SIF_ENV'), ['development', 'preproduction'], true)
            || strtolower((string) ($_SERVER['HTTP_HOST'] ?? '')) !== (getenv('SIF_ENV') === 'preproduction' ? 'web-pre.prisma.cat' : 'web-dev.prisma.cat')
            || getenv('WEB_JORNADES_READ_ONLY_ENABLED') !== '1') {
            self::fail(503, 'WEB_JORNADES_NOT_READY');
        }

        try {
            $html = $detail
                ? self::renderDetail(self::readDetail(rtrim($uri, '/')))
                : self::renderList(self::readList());
        } catch (Throwable $error) {
            error_log('WEB_JORNADES_READ_FAILED: ' . get_class($error));
            self::fail(503, 'WEB_JORNADES_UNAVAILABLE');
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

    private static function readList(): array
    {
        require_once PrismaWebLayout::path('ConnexioBBDD_PreparedStatment.php');
        $db = new ConnexioBBDDSTMT('READ_ONLY');
        $db->connectarBD();
        $stmt = null;
        try {
            $stmt = $db->prepare(
                "SELECT j.TITOL, COALESCE(j.SUBTITOL, ''), j.DATAI, j.DATAF, " .
                "j.CIUTAT, a.URL FROM jornades j " .
                "INNER JOIN amigable a ON a.ID = j.ID_AMIGABLE " .
                "WHERE j.ESTAT = 1 AND j.DATAI >= CURRENT_DATE() AND j.DATAF >= j.DATAI " .
                "ORDER BY j.DATAI, j.ID LIMIT 101"
            );
            if (!$stmt) throw new RuntimeException('WEB_JORNADES_QUERY_NOT_PREPARED');
            $stmt->execute();
            $stmt->store_result();
            if ($stmt->num_rows < 1 || $stmt->num_rows > 100) {
                throw new RuntimeException('WEB_JORNADES_ROWS_MISSING_OR_EXCESSIVE');
            }
            $stmt->bind_result($title, $subtitle, $start, $end, $city, $url);
            $rows = [];
            while ($stmt->fetch()) {
                $rows[] = [(string) $title, (string) $subtitle, (string) $start,
                    (string) $end, (string) $city, (string) $url];
            }
            return $rows;
        } finally {
            if ($stmt !== null) $stmt->close();
            $db->desconectarBD();
        }
    }

    private static function readDetail(string $url): array
    {
        require_once PrismaWebLayout::path('ConnexioBBDD_PreparedStatment.php');
        $db = new ConnexioBBDDSTMT('READ_ONLY');
        $db->connectarBD();
        $stmt = null;
        try {
            $stmt = $db->prepare(
                "SELECT j.TITOL, COALESCE(j.SUBTITOL, ''), j.DATAI, j.DATAF, " .
                "j.CIUTAT, a.URL FROM jornades j " .
                "INNER JOIN amigable a ON a.ID = j.ID_AMIGABLE " .
                "WHERE j.ESTAT = 1 AND a.URL = ? AND j.DATAI >= CURRENT_DATE() " .
                "AND j.DATAF >= j.DATAI LIMIT 2"
            );
            if (!$stmt) throw new RuntimeException('WEB_JORNADA_DETAIL_NOT_PREPARED');
            $stmt->bind_param('s', $url);
            $stmt->execute();
            $stmt->store_result();
            if ($stmt->num_rows !== 1) throw new RuntimeException('WEB_JORNADA_NOT_PUBLIC_OR_AMBIGUOUS');
            $stmt->bind_result($title, $subtitle, $start, $end, $city, $urlOut);
            if (!$stmt->fetch()) throw new RuntimeException('WEB_JORNADA_DETAIL_READ_FAILED');
            return [(string) $title, (string) $subtitle, (string) $start,
                (string) $end, (string) $city, (string) $urlOut];
        } finally {
            if ($stmt !== null) $stmt->close();
            $db->desconectarBD();
        }
    }

    private static function validate(array $r): array
    {
        if (count($r) !== 6) throw new RuntimeException('WEB_JORNADA_ROW_SHAPE');
        foreach ($r as $v) if (!is_string($v)) throw new RuntimeException('WEB_JORNADA_ROW_TYPE');
        [$title,$subtitle,$start,$end,$city,$url] = $r;
        if (trim($title) === '' || strlen($title) > 300 || strlen($subtitle) > 300
            || trim($city) === '' || strlen($city) > 150
            || !preg_match('~^\d{4}-\d\d-\d\d$~D', $start)
            || !preg_match('~^\d{4}-\d\d-\d\d$~D', $end)
            || !checkdate((int) substr($start,5,2),(int) substr($start,8,2),(int) substr($start,0,4))
            || !checkdate((int) substr($end,5,2),(int) substr($end,8,2),(int) substr($end,0,4))
            || $end < $start || !preg_match(self::DETAIL, $url)
            || str_ends_with($url, '/')) {
            throw new RuntimeException('WEB_JORNADA_ROW_UNSAFE');
        }
        return $r;
    }

    public static function renderList(array $rows): string
    {
        if (count($rows) < 1 || count($rows) > 100) throw new RuntimeException('WEB_JORNADES_INVALID_LIST');
        $list = '';
        $seen = [];
        foreach ($rows as $row) {
            if (!is_array($row)) throw new RuntimeException('WEB_JORNADA_ROW_SHAPE');
            [$name,$subtitle,$start,$end,$city,$url] = self::validate($row);
            if (isset($seen[$url])) throw new RuntimeException('WEB_JORNADES_DUPLICATE_URL');
            $seen[$url] = true;
            $list .= '<li><a href="'.self::esc($url).'">'.self::esc($name).'</a>';
            if ($subtitle !== '') $list .= ' — '.self::esc($subtitle);
            $list .= ' · <time datetime="'.self::esc($start).'">'.self::esc($start).
                '</time> · '.self::esc($city).'</li>';
        }
        return self::pageStart('Jornades').'<p>Informació orientativa de jornades futures.'.
            ' La disponibilitat d’inscripció i els preus no estan confirmats en aquesta vista.</p>'.
            '<ul aria-label="Jornades">'. $list .'</ul>'.self::pageEnd();
    }

    public static function renderDetail(array $row): string
    {
        [$name,$subtitle,$start,$end,$city] = self::validate($row);
        $sub = $subtitle === '' ? '' : '<p>'.self::esc($subtitle).'</p>';
        $endDate = $start === $end ? '' :
            ' – <time datetime="'.self::esc($end).'">'.self::esc($end).'</time>';
        return self::pageStart($name).$sub.
            '<p>Data: <time datetime="'.self::esc($start).'">'.self::esc($start).
            '</time>'.$endDate.'</p>'.
            '<p>Ciutat: '.self::esc($city).'</p>'.
            '<p><a href="/jornades">Totes les jornades</a></p>'.self::pageEnd();
    }

    private static function pageStart(string $title): string
    {
        $name = self::esc($title);
        return '<!doctype html><html lang="ca"><head><meta charset="utf-8">'.
            '<meta name="viewport" content="width=device-width,initial-scale=1">'.
            '<meta name="robots" content="noindex,nofollow,noarchive">'.
            '<title>'.$name.' · PrisMa</title>'.
            '<link rel="stylesheet" href="/css1619773569/estructura.min.css">'.
            '</head><body><header><nav><a href="/">Inici</a> · '.
            '<a href="/cursos">Cursos</a></nav></header>'.
            '<main class="container"><h1>'.$name.'</h1>';
    }

    private static function pageEnd(): string
    {
        return '</main><footer><a href="/avis-legal">Avís legal</a></footer></body></html>';
    }

    private static function esc(string $v): string
    {
        return htmlspecialchars($v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    private static function fail(int $status, string $message): never
    {
        http_response_code($status);
        header('Content-Type: text/plain; charset=UTF-8');
        echo $message;
        exit;
    }
}
