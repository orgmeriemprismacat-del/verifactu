<?php
declare(strict_types=1);
require_once __DIR__ . '/../PrismaWebLayout.php';
require_once PrismaWebLayout::path('inc/PublicPrismaShell.php');

require_once PrismaWebLayout::path('inc/PublicReadOnlyRouteUri.php');
require_once PrismaWebLayout::path('inc/PublicPeoplePresentation.php');

/** Original public cards, read-only and restricted to the archived public eligibility. */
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
        $audience = PublicReadOnlyRouteUri::configuredAudience('WEB_PEOPLE_LIST_ENABLED');
        if ($audience === null) {
            self::fail(503, 'WEB_PEOPLE_LIST_NOT_READY');
        }
        try {
            $people = self::fetchReadOnly($kind);
            $html = self::renderList($kind, $people);
        } catch (Throwable $error) {
            error_log('WEB_PEOPLE_LIST_READ_FAILED: ' . get_class($error));
            self::fail(503, 'WEB_PEOPLE_LIST_UNAVAILABLE');
        }
        try {
            PublicPrismaShell::send($html, $audience, $uri, $method);
        } catch (Throwable $error) {
            error_log('WEB_PUBLIC_SHELL_FAILED: ' . get_class($error));
            self::fail(503, 'WEB_PUBLIC_SHELL_UNAVAILABLE');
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
                : "h.PERFIL IN ('autor', 'duo') AND h.DNI_TUTOR NOT IN ('45171998K','79350129Z')";
            // Use EXISTS to avoid multiplication when one person has many courses.
            $sql = 'SELECT p.NOM, p.COGNOMS, a.URL, i.URL, i.VERSIO FROM personal p ' .
                'INNER JOIN amigable a ON a.ID = p.ID_URL ' .
                'LEFT JOIN imatges i ON i.ID = p.ID_IMG_SMALL ' .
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
            $stmt->bind_result($name, $surname, $url, $image, $version);
            $people = [];
            while ($stmt->fetch()) {
                $people[] = [(string) $name, (string) $surname, (string) $url, (string) $image, (string) $version];
            }
            return $people;
        } finally {
            if ($stmt !== null) $stmt->close();
            $db->desconectarBD();
        }
    }

    /** Pure HTML renderer; only known local profile and image paths. */
    public static function renderList(string $kind, array $people): string
    {
        if (!isset(self::LABELS[$kind]) || count($people) < 1 || count($people) > 200) {
            throw new RuntimeException('WEB_PEOPLE_LIST_INVALID');
        }
        $items = '';
        foreach ($people as $row) {
            if (!is_array($row) || !in_array(count($row), [2, 5], true)
                || !is_string($row[0]) || !is_string($row[1])
                || trim($row[0]) === '' || trim($row[1]) === ''
                || strlen($row[0]) > 200 || strlen($row[1]) > 250) {
                throw new RuntimeException('WEB_PEOPLE_LIST_INVALID_ROW');
            }
            $name = self::esc(trim($row[0]) . ' ' . trim($row[1]));
            $url = PublicPeoplePresentation::profilePath((string) ($row[2] ?? ''));
            $image = PublicPeoplePresentation::imagePath((string) ($row[3] ?? ''), (string) ($row[4] ?? ''));
            $title = 'Breu currículum ' . $name;
            $link = $url === null ? '' : '<a class="color-text" href="' . self::esc($url) . '" title="' . $title . '">';
            $end = $url === null ? '' : '</a>';
            $photo = $image === null ? '' : '<div class="prisma-docent-overlay">' . $link .
                '<img class="prisma-docent-image-small w-100" src="' . self::esc($image) .
                '" alt="' . $name . '" loading="lazy">' . $end . '</div>';
            $small = strlen(trim($row[0]) . ' ' . trim($row[1])) > 30 ? ' min-espaiat' : '';
            $items .= '<div class="col-12 col-sm-4 col-md-3 col-lg-2"><div class="prisma-single-docent">' .
                $photo . '<div class="docent-name' . $small . '">' . $link . '<h2>' . $name .
                '</h2>' . $end . '</div></div></div>';
        }
        $title = self::esc(self::LABELS[$kind]);
        $other = $kind === 'docents' ? '/autors' : '/docents';
        $otherLabel = $kind === 'docents' ? 'Mostra els autors' : "Mostra l'equip docent";
        return '<!doctype html><html lang="ca"><head><meta charset="utf-8">' .
            '<meta name="viewport" content="width=device-width, initial-scale=1">' .
            '<meta name="robots" content="noindex,nofollow,noarchive">' .
            '<title>' . $title . ' · PrisMa</title>' .
            '<link rel="stylesheet" href="/css1619773569/estructura.min.css">' .
            '<link rel="stylesheet" href="/css1619773569/docents.min.css">' .
            '</head><body><header><nav aria-label="Navegació principal">' .
            '<a href="/">Inici</a> · <a href="/cursos">Cursos</a></nav></header>' .
            '<main class="prisma-course-1x container" id="llistat-' . $kind . '"><h1>' . $title . '</h1>' .
            '<div class="row d-flex flex-row flex-wrap">' . $items . '</div>' .
            '<p class="clearfix mb-4 text-left"><a class="mostrar-tots" href="' . $other . '">' . self::esc($otherLabel) . '<i class="fas fa-long-arrow-alt-right ml-2" aria-hidden="true"></i></a></p>' .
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
