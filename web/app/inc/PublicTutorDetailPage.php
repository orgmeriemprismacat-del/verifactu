<?php
declare(strict_types=1);
require_once __DIR__ . '/../PrismaWebLayout.php';
require_once PrismaWebLayout::path('inc/PublicPrismaShell.php');

require_once PrismaWebLayout::path('inc/PublicReadOnlyRouteUri.php');
require_once PrismaWebLayout::path('inc/PublicPeoplePresentation.php');
require_once PrismaWebLayout::path('inc/PublicGenericContentPage.php');
require_once PrismaWebLayout::path('inc/PublicTutorCourses.php');

/** Original shared public teacher/author curriculum. No private identity fields. */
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
        $audience = PublicReadOnlyRouteUri::configuredAudience('WEB_TUTOR_DETAIL_READ_ONLY_ENABLED');
        if ($audience === null) {
            self::fail(503, 'WEB_TUTOR_DETAIL_NOT_READY');
        }
        try {
            $person = self::fetchReadOnly(rtrim($uri, '/'));
            try {
                $courses = PublicTutorCourses::fetchReadOnly(rtrim($uri, '/'));
            } catch (Throwable $error) {
                error_log('WEB_TUTOR_COURSES_READ_FAILED: ' . get_class($error));
                $courses = null;
            }
            $html = self::renderContent($person, $courses);
        } catch (Throwable $error) {
            error_log('WEB_TUTOR_DETAIL_READ_FAILED: ' . get_class($error));
            self::fail(503, 'WEB_TUTOR_DETAIL_UNAVAILABLE');
        }
        try {
            PublicPrismaShell::send($html, $audience, $uri, $method, false);
        } catch (Throwable $error) {
            error_log('WEB_PUBLIC_SHELL_FAILED: ' . get_class($error));
            self::fail(503, 'WEB_PUBLIC_SHELL_UNAVAILABLE');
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
                'SELECT p.NOM, p.COGNOMS, p.TITULACIO, p.CURRICULUM, i.URL, i.VERSIO FROM personal p ' .
                'INNER JOIN amigable a ON a.ID = p.ID_URL ' .
                'LEFT JOIN imatges i ON i.ID = p.ID_IMG_LARGE ' .
                "WHERE p.ESTAT = 1 AND a.URL IN (?, CONCAT(?, '/')) " .
                'AND EXISTS (SELECT 1 FROM honoraris h WHERE h.DNI_TUTOR = p.DNI ' .
                "AND h.ESTAT = 1 AND (h.PERFIL = 'tutor' OR " .
                "(h.PERFIL IN ('autor','duo') AND h.DNI_TUTOR NOT IN ('45171998K','79350129Z'))) " .
                "AND h.DNI_TUTOR NOT IN ('0','1','X') " .
                "AND h.DNI_TUTOR REGEXP '^[0123456789XYZ]' " .
                "AND h.CURS <> 'PROVA' AND h.CURS <> 'JOR' " .
                "AND h.CURS NOT LIKE '%0%') LIMIT 2"
            );
            if (!$stmt) throw new RuntimeException('WEB_TUTOR_QUERY_NOT_PREPARED');
            $stmt->bind_param('ss', $uri, $uri);
            $stmt->execute();
            $stmt->store_result();
            if ($stmt->num_rows !== 1) throw new RuntimeException('WEB_TUTOR_MISSING_OR_AMBIGUOUS');
            $stmt->bind_result($name, $surname, $degree, $cv, $image, $version);
            if (!$stmt->fetch()) throw new RuntimeException('WEB_TUTOR_FETCH_FAILED');
            return [(string) $name, (string) $surname, (string) $degree, (string) $cv, (string) $image, (string) $version];
        } finally {
            if ($stmt !== null) $stmt->close();
            $db->desconectarBD();
        }
    }

    public static function renderContent(array $person, ?array $courses = []): string
    {
        if (!in_array(count($person), [2, 6], true) || !is_string($person[0]) || !is_string($person[1])
            || trim($person[0]) === '' || trim($person[1]) === ''
            || strlen($person[0]) > 200 || strlen($person[1]) > 250) {
            throw new RuntimeException('WEB_TUTOR_INVALID_PUBLIC_NAME');
        }
        $name = self::esc(trim($person[0]) . ' ' . trim($person[1]));
        $image = PublicPeoplePresentation::imagePath((string) ($person[4] ?? ''), (string) ($person[5] ?? ''));
        $portrait = $image === null ? '' : '<img class="w-100 mb-3 mt-4" src="' . self::esc($image) . '" alt="' . $name . '">';
        $degree = trim((string) ($person[2] ?? ''));
        $degreeHtml = $degree === '' ? '' : '<h2 class="prisma-titulacio pb-3 text-center font-weight-normal mt-2">' . self::esc($degree) . '</h2>';
        $cv = (string) ($person[3] ?? '');
        $cvHtml = $cv === '' ? '' : PublicGenericContentPage::sanitize($cv);
        return '<!doctype html><html lang="ca"><head><meta charset="utf-8">' .
            '<meta name="viewport" content="width=device-width, initial-scale=1">' .
            '<meta name="robots" content="noindex,nofollow,noarchive">' .
            '<title>' . $name . ' · Equip docent · PrisMa</title>' .
            '<link rel="stylesheet" href="/css1619773569/estructura.min.css">' .
            '<link rel="stylesheet" href="/css1619773569/tutor.min.css">' .
            '</head><body><header><nav aria-label="Navegació principal">' .
            '<a href="/">Inici</a> · <a href="/cursos">Cursos</a></nav></header>' .
            '<main class="container single-tutor separacio-peu"><div class="d-flex flex-column align-items-center">' . $portrait .
            '<h1 class="negreta500 mb-0 mt-1 text-center">' . $name . '</h1>' . $degreeHtml . '</div>' . $cvHtml .
            '<p><a class="mostrar-tots" href="/docents"><i class="fas fa-long-arrow-alt-left" aria-hidden="true"></i> Mostra l’equip docent</a></p></main>' .
            PublicTutorCourses::render($courses) .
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
