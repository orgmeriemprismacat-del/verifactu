<?php
declare(strict_types=1);
require_once __DIR__ . '/../PrismaWebLayout.php';
require_once PrismaWebLayout::path('inc/PublicPrismaShell.php');

require_once PrismaWebLayout::path('inc/PublicReadOnlyRouteUri.php');

/**
 * Defensive code-only staging for the two historical public people lists.
 * Lists public-facing names ONLY. Does not reveal internal IDs, DNI, contact
 * details, fee records, private profile URLs, or images.
 */
final class PublicPeopleListPage
{
    private const ROUTES = [
        'docents' => '/docents',
        'autors' => '/autors',
    ];
    private const LABELS = [
        'docents' => 'Equip docent',
        'autors' => 'Autors',
    ];

    public static function render(string $kind): void
    {
        header('Content-Type: text/html; charset=UTF-8');
        header('Cache-Control: private, no-store, max-age=0');
        header('X-Robots-Tag: noindex, nofollow, noarchive');
        header('Referrer-Policy: no-referrer');
        header('X-Content-Type-Options: nosniff');
        header('X-Frame-Options: DENY');
        header('Content-Language: ca');

        header('Content-Security-Policy: ' . PublicPrismaShell::csp());
        if (!isset(self::ROUTES[$kind])) {
            self::fail(404, 'PAGE_NOT_FOUND');
        }
        $method = (string) ($_SERVER['REQUEST_METHOD'] ?? 'GET');
        if ($method !== 'GET' && $method !== 'HEAD') {
            header('Allow: GET, HEAD');
            self::fail(405, 'METHOD_NOT_ALLOWED');
        }
        $uri = PublicReadOnlyRouteUri::path((string) ($_SERVER['REQUEST_URI'] ?? '')) ?? '';
        if ($uri !== self::ROUTES[$kind] && $uri !== self::ROUTES[$kind] . '/') {
            self::fail(404, 'PAGE_NOT_FOUND');
        }
        if (!in_array(getenv('SIF_ENV'), ['development', 'preproduction'], true)
            || strtolower((string) ($_SERVER['HTTP_HOST'] ?? '')) !== (getenv('SIF_ENV') === 'preproduction' ? 'web-pre.prisma.cat' : 'web-dev.prisma.cat')
            || getenv('WEB_PEOPLE_LIST_ENABLED') !== '1') {
            self::fail(503, 'WEB_PEOPLE_LIST_NOT_READY');
        }
        try {
            $people = self::fetchReadOnly($kind);
            $html = self::renderList($kind, $people);
        } catch (Throwable $error) {
            error_log('WEB_PEOPLE_LIST_READ_FAILED: ' . get_class($error));
            self::fail(503, 'WEB_PEOPLE_LIST_UNAVAILABLE');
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
     * Eligibility modeled on archived mostrar_tots_docents/autors.php:
     * public-active personal + approved role and non-test course.
     * No personal identifiers leave this read-only method.
     */
    private static function fetchReadOnly(string $kind): array
    {
        require_once PrismaWebLayout::path('ConnexioBBDD_PreparedStatment.php');
        $db = new ConnexioBBDDSTMT('READ_ONLY');
        $db->connectarBD();
        $stmt = null;
        try {
            $role = $kind === 'docents'
                ? "h.PERFIL = 'tutor'"
                : "h.PERFIL IN ('autor', 'duo')";
            // Use EXISTS to avoid multiplication when one person has many courses.
            $sql = 'SELECT p.NOM, p.COGNOMS FROM personal p ' .
                'INNER JOIN amigable a ON a.ID = p.ID_URL ' .
                'WHERE p.ESTAT = 1 AND EXISTS (' .
                'SELECT 1 FROM honoraris h WHERE h.DNI_TUTOR = p.DNI ' .
                "AND h.ESTAT = '1' AND h.DNI_TUTOR NOT IN ('0','1','X') " .
                "AND h.DNI_TUTOR REGEXP '^[0123456789XYZ]' " .
                "AND h.CURS <> 'PROVA' AND h.CURS <> 'JOR' " .
                "AND h.CURS NOT LIKE '%0%' AND " . $role . ') ' .
                'ORDER BY p.COGNOMS ASC, p.NOM ASC LIMIT 201';
            $stmt = $db->prepare($sql);
            if (!$stmt) throw new RuntimeException('WEB_PEOPLE_LIST_QUERY_NOT_PREPARED');
            $stmt->execute();
            $stmt->store_result();
            if ($stmt->num_rows === 0 || $stmt->num_rows > 200) {
                throw new RuntimeException('WEB_PEOPLE_LIST_MISSING_OR_EXCESSIVE');
            }
            $stmt->bind_result($name, $surname);
            $people = [];
            while ($stmt->fetch()) {
                $people[] = [(string) $name, (string) $surname];
            }
            return $people;
        } finally {
            if ($stmt !== null) $stmt->close();
            $db->desconectarBD();
        }
    }

    /** Pure HTML renderer; no profile links until those two routes are restored. */
    public static function renderList(string $kind, array $people): string
    {
        if (!isset(self::LABELS[$kind]) || count($people) < 1 || count($people) > 200) {
            throw new RuntimeException('WEB_PEOPLE_LIST_INVALID');
        }
        $items = '';
        foreach ($people as $row) {
            if (!is_array($row) || count($row) !== 2
                || !is_string($row[0]) || !is_string($row[1])
                || trim($row[0]) === '' || trim($row[1]) === ''
                || strlen($row[0]) > 200 || strlen($row[1]) > 250) {
                throw new RuntimeException('WEB_PEOPLE_LIST_INVALID_ROW');
            }
            $items .= '<li>' . self::esc(trim($row[0]) . ' ' . trim($row[1])) . '</li>';
        }
        $title = self::esc(self::LABELS[$kind]);
        $other = $kind === 'docents' ? '/autors' : '/docents';
        $otherLabel = $kind === 'docents' ? 'Autors' : 'Equip docent';
        return '<!doctype html><html lang="ca"><head><meta charset="utf-8">' .
            '<meta name="viewport" content="width=device-width, initial-scale=1">' .
            '<meta name="robots" content="noindex,nofollow,noarchive">' .
            '<title>' . $title . ' · PrisMa</title>' .
            '<link rel="stylesheet" href="/css1619773569/estructura.min.css">' .
            '</head><body><header><nav aria-label="Navegació principal">' .
            '<a href="/">Inici</a> · <a href="/cursos">Cursos</a></nav></header>' .
            '<main class="container"><h1>' . $title . '</h1>' .
            '<ul aria-label="' . $title . '">' . $items . '</ul>' .
            '<p><a href="' . $other . '">' . self::esc($otherLabel) . '</a></p>' .
            '</main><footer><a href="/avis-legal">Avís legal</a></footer></body></html>';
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
