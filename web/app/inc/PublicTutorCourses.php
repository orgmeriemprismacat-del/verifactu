<?php
declare(strict_types=1);
require_once __DIR__ . '/../PrismaWebLayout.php';

/** Public tutor course cards, from the original active honoraris/rel_cuho relation. */
final class PublicTutorCourses
{
    public const RELATION_SQL = "SELECT h.CURS, i.TITOL, i.SHORT_DESC, ca.URL, im.URL, im.VERSIO, h.course_order
        FROM personal p INNER JOIN amigable a ON a.ID=p.ID_URL
        INNER JOIN (SELECT DNI_TUTOR, CURS, MIN(ORDRE_CURS) AS course_order FROM honoraris
            INNER JOIN rel_cuho ON honoraris.ID=rel_cuho.ID_HONO
            WHERE PERFIL='tutor' AND ESTAT=1 AND ACTIU=1 GROUP BY DNI_TUTOR, CURS) h ON h.DNI_TUTOR=p.DNI
        INNER JOIN informacio i ON i.CODI_CURS=h.CURS
        INNER JOIN amigable ca ON ca.ID=i.ID_AMIGABLE
        LEFT JOIN imatges im ON im.ID=i.ID_IMG_SMALL
        WHERE p.ESTAT=1 AND a.URL IN (?, CONCAT(?, '/'))
        AND i.ESTAT=1
        AND h.CURS <> 'PROVA' AND h.CURS <> 'JOR' AND h.CURS NOT LIKE '%0%'
        AND EXISTS (SELECT 1 FROM curs c WHERE c.CURS=h.CURS AND c.PUBLIC=1 AND c.ESTAT <> '0')
        ORDER BY h.course_order, h.CURS";

    public static function fetchReadOnly(string $uri): array
    {
        require_once PrismaWebLayout::path('ConnexioBBDD_PreparedStatment.php');
        $db = new ConnexioBBDDSTMT('READ_ONLY');
        $db->connectarBD();
        $stmt = null;
        $rows = [];
        try {
            $stmt = $db->prepare(self::RELATION_SQL);
            if (!$stmt || !$stmt->bind_param('ss', $uri, $uri) || !$stmt->execute() || !$stmt->store_result()) {
                throw new RuntimeException('WEB_TUTOR_COURSES_READ_FAILED');
            }
            $stmt->bind_result($code, $title, $description, $path, $image, $version, $order);
            while ($stmt->fetch()) {
                $rows[(string) $code] ??= [(string) $title, (string) $description, (string) $path, (string) $image, (string) $version];
            }
        } finally {
            if ($stmt) $stmt->close();
            $db->desconectarBD();
        }
        if (!$rows) return [];

        require_once PrismaWebLayout::path('Curs.php');
        $courses = [];
        foreach ($rows as $code => [$title, $description, $path, $image, $version]) {
            try {
                // Preserve the original current/next-edition availability logic.
                $course = new Curs((string) $code, 'ordinador');
                if ($course->obtenirEstat() != 1) continue;
                $hours = (string) $course->obtenirHores()->obtenirNumero();
                $levels = [];
                for ($i = 0; ($level = $course->obtenirNivell($i)) !== null; $i++) {
                    $levels[] = (string) $level->obtenirText();
                }
                $courses[] = [
                    'title' => $title, 'description' => $description, 'path' => $path,
                    'image' => self::imagePath($image, $version), 'hours' => $hours, 'levels' => $levels,
                ];
            } catch (Throwable $error) {
                error_log('WEB_TUTOR_COURSE_READ_FAILED: ' . get_class($error));
            }
        }
        return $courses;
    }

    private static function imagePath(string $url, string $version): string
    {
        $url = trim($url);
        $url = preg_replace('~^https?://(?:(?:www|web-dev|web-pre)\.)?prisma\.cat(?=/)~i', '', $url) ?? '';
        if (str_starts_with($url, 'img/') || str_starts_with($url, 'img_cursos/')) $url = '/' . $url;
        if (str_contains($url, '..') || !preg_match('~^/(?:img|img_cursos)/[a-zA-Z0-9_./-]+\.(?:png|jpe?g|webp|gif|avif)$~iD', $url)) return '';
        return $url . (preg_match('~^[0-9]+(?:\.[0-9]+)*$~D', $version) ? '?ver=' . $version : '');
    }

    public static function render(?array $courses): string
    {
        if ($courses === null) return '<div class="container"><p>Els cursos que tutoritza no estan disponibles en aquest moment.</p></div>';
        $cards = '';
        foreach ($courses as $course) {
            $path = (string) ($course['path'] ?? '');
            $title = trim((string) ($course['title'] ?? ''));
            if ($title === '' || !preg_match('~^/cursos/[a-z0-9][a-z0-9-]{0,149}/?$~D', $path)) continue;
            $href = self::esc($path);
            $title = self::esc($title);
            $image = (string) ($course['image'] ?? '');
            $photo = '';
            if (!str_contains($image, '..') && preg_match('~^/(?:img|img_cursos)/[a-zA-Z0-9_./-]+\.(?:png|jpe?g|webp|gif|avif)(?:\?ver=[0-9]+(?:\.[0-9]+)*)?$~iD', $image)) {
                $photo = '<div class="col-12 col-sm-5 col-lg-4 p-0 prisma-tutor-overlay"><a href="' . $href . '"><img loading="lazy" class="w-100" src="' . self::esc($image) . '" alt="' . $title . '"></a></div>';
            }
            $description = self::esc(trim(html_entity_decode(strip_tags((string) ($course['description'] ?? '')), ENT_QUOTES | ENT_HTML5, 'UTF-8')));
            $hours = self::esc((string) ($course['hours'] ?? ''));
            $levels = implode(' | ', array_map([self::class, 'esc'], (array) ($course['levels'] ?? [])));
            $cards .= '<article class="row curs-tutoritat-tutor-container border-radius-2 d-flex flex-column flex-sm-row m-0 mb-2">'
                . '<div class="' . ($photo === '' ? 'col-12' : 'col-12 col-sm-7 col-lg-8') . ' curs-tutoritat-tutor d-flex flex-column">'
                . '<a class="color-text" href="' . $href . '"><h3 class="media-heading">' . $title . '</h3></a>'
                . '<div class="event-schedule d-flex flex-row align-items-center"><i class="far fa-clock" aria-hidden="true"></i><span>' . $hours . ' h</span>'
                . ($levels !== '' ? '<i class="fas fa-signal" aria-hidden="true"></i><span>' . $levels . '</span>' : '') . '</div>'
                . '<p class="descripcio-curta mt-2">' . $description . '</p></div>' . $photo . '</article>';
        }
        if ($cards === '') return '';
        return '<section class="cursos-tutoritzats mt-4"><div class="container"><h2 class="h1">Cursos que tutoritza</h2>'
            . $cards . '<div class="separacio-peu pt-3"><p class="mb-0"><a class="mostrar-tots" href="/cursos"><i class="fas fa-long-arrow-alt-left" aria-hidden="true"></i> Mostra tots els cursos</a></p></div></div></section>';
    }

    private static function esc(string $value): string
    {
        return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}
