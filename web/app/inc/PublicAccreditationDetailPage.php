<?php
declare(strict_types=1);
require_once __DIR__ . '/../PrismaWebLayout.php';
require_once PrismaWebLayout::path('inc/PublicPrismaShell.php');

require_once PrismaWebLayout::path('inc/PublicReadOnlyRouteUri.php');

/**
 * Conservative staged candidate for /competencia-digital/:slug and
 * /perfils-professionals/:slug. Legacy maps both to /cursos/:slug.
 * Strictly WEB-DEV, read-only, without checkout, AJAX, cookies or tracking.
 */
final class PublicAccreditationDetailPage
{
    private const PATHS = [
        'cdd' => '/competencia-digital/',
        'profile' => '/perfils-professionals/',
    ];

    public static function render(string $kind): void
    {
        header('Cache-Control: private, no-store, max-age=0');
        header('Content-Type: text/html; charset=UTF-8');
        header('X-Robots-Tag: noindex, nofollow, noarchive');
        header('Referrer-Policy: no-referrer');
        header('X-Content-Type-Options: nosniff');
        header('X-Frame-Options: DENY');
        header('Content-Language: ca');

        header('Content-Security-Policy: ' . PublicPrismaShell::csp());
        if (!isset(self::PATHS[$kind])) self::fail(404, 'PAGE_NOT_FOUND');
        $method = (string) ($_SERVER['REQUEST_METHOD'] ?? 'GET');
        if ($method !== 'GET' && $method !== 'HEAD') {
            header('Allow: GET, HEAD');
            self::fail(405, 'METHOD_NOT_ALLOWED');
        }
        $uri = PublicReadOnlyRouteUri::path((string) ($_SERVER['REQUEST_URI'] ?? '')) ?? '';
        $base = self::PATHS[$kind];
        if (!preg_match('~^' . preg_quote($base, '~') . '([a-z0-9][a-z0-9-]{1,99})/?$~D', $uri, $parts)) {
            self::fail(404, 'PAGE_NOT_FOUND');
        }
        if (getenv('SIF_ENV') !== 'development'
            || strtolower((string) ($_SERVER['HTTP_HOST'] ?? '')) !== 'web-dev.prisma.cat'
            || getenv('WEB_ACCREDITATION_DETAIL_ENABLED') !== '1') {
            self::fail(503, 'WEB_ACCREDITATION_DETAIL_NOT_READY');
        }
        try {
            $html = self::renderContent($kind, self::fetchReadOnly($kind, '/cursos/' . $parts[1]));
        } catch (Throwable $error) {
            error_log('WEB_ACCREDITATION_DETAIL_READ_FAILED: ' . get_class($error));
            self::fail(503, 'WEB_ACCREDITATION_DETAIL_UNAVAILABLE');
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

    private static function fetchReadOnly(string $kind, string $courseUrl): array
    {
        require_once PrismaWebLayout::path('ConnexioBBDD_PreparedStatment.php');
        $db = new ConnexioBBDDSTMT();
        $db->connectarBD();
        $stmt = null;
        try {
            $common = ' FROM informacio i INNER JOIN amigable a ON a.ID = i.ID_AMIGABLE ' .
                'INNER JOIN curs c ON c.CURS = i.CODI_CURS ' .
                "WHERE a.URL = ? AND i.ESTAT = 1 AND c.PUBLIC = 1 AND c.ESTAT = '1' ";
            if ($kind === 'cdd') {
                $sql = 'SELECT DISTINCT i.TITOL, a.URL, c.CURS_ESCOLAR, c.NOM_CURS, c.ANY, c.MES, ' .
                    "'' AS PROFILE_NAME " . $common . ' AND c.CDD <> 0 ';
            } else {
                $sql = 'SELECT DISTINCT i.TITOL, a.URL, c.CURS_ESCOLAR, c.NOM_CURS, c.ANY, c.MES, ' .
                    'pl.NOM AS PROFILE_NAME ' .
                    'FROM informacio i INNER JOIN amigable a ON a.ID = i.ID_AMIGABLE ' .
                    'INNER JOIN curs c ON c.CURS = i.CODI_CURS ' .
                    'INNER JOIN perfils p ON p.codi = c.CURS AND p.curs_escolar = c.CURS_ESCOLAR AND p.hores = c.HORES ' .
                    'INNER JOIN perfils_list pl ON pl.ID = p.ID_PERFIL ' .
                    "WHERE a.URL = ? AND i.ESTAT = 1 AND c.PUBLIC = 1 AND c.ESTAT = '1' ";
            }
            $sql .= 'ORDER BY c.CURS_ESCOLAR DESC, c.ANY DESC, c.MES DESC LIMIT 101';
            $stmt = $db->prepare($sql);
            if (!$stmt) throw new RuntimeException('WEB_ACCREDITATION_QUERY_NOT_PREPARED');
            $stmt->bind_param('s', $courseUrl);
            $stmt->execute();
            $stmt->store_result();
            if ($stmt->num_rows < 1 || $stmt->num_rows > 100) {
                throw new RuntimeException('WEB_ACCREDITATION_ROWS_MISSING_OR_EXCESSIVE');
            }
            $stmt->bind_result($title, $url, $schoolYear, $course, $year, $month, $profileName);
            $rows = [];
            while ($stmt->fetch()) {
                $rows[] = [
                    (string) $title, (string) $url, (string) $schoolYear,
                    (string) $course, (int) $year, (string) $month, (string) $profileName
                ];
            }
            return $rows;
        } finally {
            if ($stmt !== null) $stmt->close();
            $db->desconectarBD();
        }
    }

    /** Pure HTML, escaping all text and restricting course URLs. */
    public static function renderContent(string $kind, array $rows): string
    {
        if (!isset(self::PATHS[$kind]) || count($rows) < 1 || count($rows) > 100) {
            throw new RuntimeException('WEB_ACCREDITATION_INVALID_LIST');
        }
        $title = null;
        $url = null;
        $seen = [];
        $items = '';
        foreach ($rows as $row) {
            if (!is_array($row) || count($row) !== 7
                || !is_string($row[0]) || !is_string($row[1]) || !is_string($row[2])
                || !is_string($row[3]) || !is_int($row[4]) || !is_string($row[5])
                || !is_string($row[6])) {
                throw new RuntimeException('WEB_ACCREDITATION_INVALID_ROW');
            }
            [$heading, $courseUrl, $schoolYear, $edition, $year, $month, $profile] = $row;
            if (trim($heading) === '' || strlen($heading) > 400
                || trim($edition) === '' || strlen($edition) > 400
                || !preg_match('~^/cursos/[a-z0-9][a-z0-9-]{1,99}$~D', $courseUrl)
                || !preg_match('~^[0-9]{4}/[0-9]{4}$~D', $schoolYear)
                || $year < 2000 || $year > 2100
                || !preg_match('~^(0[1-9]|1[0-2])$~D', $month)
                || ($kind === 'profile' && (trim($profile) === '' || strlen($profile) > 200))) {
                throw new RuntimeException('WEB_ACCREDITATION_INVALID_ROW');
            }
            if ($title === null) {
                $title = $heading;
                $url = $courseUrl;
            } elseif ($title !== $heading || $url !== $courseUrl) {
                throw new RuntimeException('WEB_ACCREDITATION_AMBIGUOUS_COURSE');
            }
            $key = $schoolYear . ':' . $year . ':' . $month . ':' . $edition . ':' . $profile;
            if (isset($seen[$key])) throw new RuntimeException('WEB_ACCREDITATION_DUPLICATE');
            $seen[$key] = true;
            $items .= '<li><strong>' . self::esc($edition) . '</strong> — ' .
                self::esc($month . '/' . $year) . ' · ' . self::esc($schoolYear);
            if ($kind === 'profile') $items .= ' · ' . self::esc($profile);
            $items .= '</li>';
        }
        $heading = self::esc((string) $title);
        $label = $kind === 'cdd' ? 'Edicions acreditades de competència digital' : 'Edicions que acrediten perfils professionals';
        $back = $kind === 'cdd' ? '/competencia-digital' : '/perfils-professionals';
        return '<!doctype html><html lang="ca"><head><meta charset="utf-8">' .
            '<meta name="viewport" content="width=device-width, initial-scale=1">' .
            '<meta name="robots" content="noindex,nofollow,noarchive">' .
            '<title>' . $heading . ' · PrisMa</title>' .
            '<link rel="stylesheet" href="/css1619773569/estructura.min.css">' .
            '<link rel="stylesheet" href="/css1619773569/pagina.min.css">' .
            '</head><body><header><nav aria-label="Navegació principal"><a href="/">Inici</a> · ' .
            '<a href="/cursos">Cursos</a></nav></header>' .
            '<main class="container"><h1>' . $heading . '</h1>' .
            '<p><a href="' . self::esc((string) $url) . '">Informació del curs</a></p>' .
            '<section><h2>' . self::esc($label) . '</h2><ul>' . $items . '</ul></section>' .
            '<p><a href="' . $back . '">Tornar al catàleg</a></p></main>' .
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
