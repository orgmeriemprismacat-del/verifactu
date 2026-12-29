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
        if (!in_array(getenv('SIF_ENV'), ['development', 'preproduction'], true)
            || strtolower((string) ($_SERVER['HTTP_HOST'] ?? '')) !== (getenv('SIF_ENV') === 'preproduction' ? 'web-pre.prisma.cat' : 'web-dev.prisma.cat')
            || getenv('WEB_ACCREDITATION_DETAIL_ENABLED') !== '1') {
            self::fail(503, 'WEB_ACCREDITATION_DETAIL_NOT_READY');
        }
        try {
            if ($kind === 'profile') {
                // The original profile page is NOT an abbreviated CDD/course list.
                // It groups official activities by professional profile and school year.
                [$courseTitle, $courseUrl, $activities] =
                    self::fetchOriginalProfile('/cursos/' . $parts[1]);
                $html = self::renderOriginalProfileContent($courseTitle, $courseUrl, $activities);
            } else {
                $html = self::renderContent($kind, self::fetchReadOnly($kind, '/cursos/' . $parts[1]));
            }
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
        $db = new ConnexioBBDDSTMT('READ_ONLY');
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


    /**
     * Rebuild the original /perfils-professionals/:slug read-model.
     * Source: original/web/ajax/mostrar_pagina_un_perfil.php.
     * Both queries are read-only; historical published editions (T/I included)
     * are not lost simply because the course is no longer open for enrollment.
     * Each statement is closed before preparing another (no closed-stmt reuse).
     *
     * @return array{string,string,array<int,array<int,mixed>>}
     */
    private static function fetchOriginalProfile(string $courseUrl): array
    {
        require_once PrismaWebLayout::path('ConnexioBBDD_PreparedStatment.php');
        $db = new ConnexioBBDDSTMT('READ_ONLY');
        $db->connectarBD();
        $stmt = null;
        try {
            $stmt = $db->prepare(
                'SELECT DISTINCT i.CODI_CURS, i.TITOL FROM informacio i ' .
                'INNER JOIN amigable a ON a.ID = i.ID_AMIGABLE ' .
                "WHERE a.URL = ? AND i.ESTAT = 1 AND i.TIPUS_CURS = 'N' LIMIT 2"
            );
            if (!$stmt) throw new RuntimeException('WEB_PROFILE_INFO_QUERY_NOT_PREPARED');
            $stmt->bind_param('s', $courseUrl);
            $stmt->execute();
            $stmt->store_result();
            if ($stmt->num_rows !== 1) throw new RuntimeException('WEB_PROFILE_INFO_AMBIGUOUS_OR_MISSING');
            $stmt->bind_result($courseCode, $title);
            if (!$stmt->fetch()) throw new RuntimeException('WEB_PROFILE_INFO_NOT_FETCHED');
            $courseCode = (string) $courseCode;
            $title = (string) $title;
            $stmt->close();
            $stmt = null;

            // Historical records use aula.GTAF_AULA, while the approved new
            // profiles catalogue matches curs.GTAF. Both must equal the exact
            // accredited p.CODI_GTAF: never infer new accreditation from year.
            // Distinct & renderer-side deduplication prevent repeated joined rows.
            $stmt = $db->prepare(
                'SELECT DISTINCT p.ID_PERFIL, pl.NOM, pl.NDEPT, pl.NCURT, ' .
                'p.CURS_ESCOLAR, c.NOM_CURS, c.HORES, c.MES, c.ANY, p.CODI_GTAF ' .
                'FROM perfils p ' .
                'INNER JOIN perfils_list pl ON pl.ID = p.ID_PERFIL ' .
                'INNER JOIN curs c ON c.CURS = p.CODI AND c.HORES = p.HORES ' .
                'AND c.CURS_ESCOLAR = p.CURS_ESCOLAR ' .
                'LEFT JOIN aula a ON a.ID_AULA = c.ID_AULA ' .
                "WHERE p.CODI = ? AND c.PUBLIC = 1 AND c.ESTAT NOT IN ('0','P') " .
                'AND (c.GTAF = p.CODI_GTAF OR a.GTAF_AULA = p.CODI_GTAF) ' .
                'ORDER BY p.ID_PERFIL ASC, p.CURS_ESCOLAR DESC, c.ANY DESC, c.MES DESC LIMIT 501'
            );
            if (!$stmt) throw new RuntimeException('WEB_PROFILE_EDITIONS_QUERY_NOT_PREPARED');
            $stmt->bind_param('s', $courseCode);
            $stmt->execute();
            $stmt->store_result();
            if ($stmt->num_rows > 500) throw new RuntimeException('WEB_PROFILE_TOO_MANY_EDITIONS');
            $stmt->bind_result($profileId, $profileName, $department, $shortName,
                $schoolYear, $editionTitle, $hours, $month, $year, $activityCode);
            $activities = [];
            while ($stmt->fetch()) {
                $activities[] = [(int) $profileId, (string) $profileName,
                    (string) $department, (string) $shortName, (string) $schoolYear,
                    (string) $editionTitle, (int) $hours, (string) $month,
                    (int) $year, (string) $activityCode];
            }
            $stmt->close();
            $stmt = null;

            // Legacy adds subsidised GTAF activities for profile 7, including
            // courses without an ordinary profile entry.
            $stmt = $db->prepare(
                'SELECT DISTINCT pl.ID, pl.NOM, pl.NDEPT, pl.NCURT, ' .
                'c.CURS_ESCOLAR, c.NOM_CURS, c.HORES, g.MES, g.ANY, g.GTAF ' .
                'FROM gtafs_subv g ' .
                'INNER JOIN curs c ON c.CURS = g.CURS AND c.ANY = g.ANY AND c.MES = g.MES ' .
                'INNER JOIN perfils_list pl ON pl.ID = 7 ' .
                "WHERE g.CURS = ? AND c.PUBLIC = 1 AND c.ESTAT NOT IN ('0','P') " .
                "AND EXISTS (SELECT 1 FROM informacio si WHERE si.CODI_CURS = g.CURS AND si.TIPUS_CURS = 'S') " .
                'ORDER BY c.CURS_ESCOLAR DESC, g.ANY DESC, g.MES DESC LIMIT 501'
            );
            if (!$stmt) throw new RuntimeException('WEB_PROFILE_SUBSIDY_QUERY_NOT_PREPARED');
            $stmt->bind_param('s', $courseCode);
            $stmt->execute();
            $stmt->store_result();
            if ($stmt->num_rows > 500) throw new RuntimeException('WEB_PROFILE_TOO_MANY_SUBSIDIES');
            $stmt->bind_result($profileId, $profileName, $department, $shortName,
                $schoolYear, $editionTitle, $hours, $month, $year, $activityCode);
            while ($stmt->fetch()) {
                $activities[] = [(int) $profileId, (string) $profileName,
                    (string) $department, (string) $shortName, (string) $schoolYear,
                    (string) $editionTitle, (int) $hours, (string) $month,
                    (int) $year, (string) $activityCode];
            }
            $stmt->close();
            $stmt = null;
            return [$title, $courseUrl, $activities];
        } finally {
            if (($stmt instanceof mysqli_stmt || $stmt instanceof WebReadOnlyStatement)) $stmt->close();
            $db->desconectarBD();
        }
    }

    /**
     * Exact visual structure of the original profile detail: headings, profile
     * labels, accordion for every school year, GTAF table and back navigation.
     * Data comes from the validated read model only, never from raw CMS HTML.
     * Public for isolated no-DB tests.
     */
    public static function renderOriginalProfileContent(
        string $title,
        string $courseUrl,
        array $rows,
        ?int $calendarYear = null
    ): string {
        if (trim($title) === '' || strlen($title) > 400
            || !preg_match('~^/cursos/[a-z0-9][a-z0-9-]{1,99}$~D', $courseUrl)
            || count($rows) > 1000) {
            throw new RuntimeException('WEB_PROFILE_INVALID_INFO');
        }
        $groups = [];
        $seen = [];
        foreach ($rows as $row) {
            if (!is_array($row) || count($row) !== 10
                || !is_int($row[0]) || !is_string($row[1])
                || !is_string($row[2]) || !is_string($row[3]) || !is_string($row[4])
                || !is_string($row[5]) || !is_int($row[6]) || !is_string($row[7])
                || !is_int($row[8]) || !is_string($row[9])) {
                throw new RuntimeException('WEB_PROFILE_INVALID_EDITION');
            }
            [$id, $name, $department, $short, $schoolYear,
                $edition, $hours, $month, $year, $gtaf] = $row;
            if ($id < 1 || trim($name) === '' || strlen($name) > 200
                || strlen($department) > 200 || strlen($short) > 40
                || !preg_match('~^[0-9]{4}/[0-9]{4}$~D', $schoolYear)
                || trim($edition) === '' || strlen($edition) > 400
                || $hours < 0 || $hours > 5000
                || !preg_match('~^(?:0?[1-9]|1[0-2])$~D', $month)
                || $year < 2000 || $year > 2100 || strlen($gtaf) > 40) {
                throw new RuntimeException('WEB_PROFILE_INVALID_EDITION');
            }
            $key = $id . ':' . $schoolYear . ':' .
                ($gtaf !== '' ? $gtaf : $year . '-' . $month . '-' . $edition);
            if (isset($seen[$key])) continue;
            $seen[$key] = true;
            if (!isset($groups[$id])) {
                $groups[$id] = ['name' => $name, 'department' => $department,
                    'short' => $short, 'years' => []];
            } elseif ($groups[$id]['name'] !== $name || $groups[$id]['department'] !== $department) {
                throw new RuntimeException('WEB_PROFILE_INCONSISTENT_NAME');
            }
            $groups[$id]['years'][$schoolYear][] = [$edition, $hours, $month, $year, $gtaf];
        }
        ksort($groups, SORT_NUMERIC);
        $yearNow = $calendarYear ?? (int) (new DateTimeImmutable('now',
            new DateTimeZone('Europe/Madrid')))->format('Y');
        $body = '';
        foreach ($groups as $id => $profile) {
            $short = (string) $profile['short'];
            $className = preg_match('~^[a-z][a-z0-9_]{0,39}$~D', $short) ? $short : '';
            $body .= '<h2 class="' . self::esc($className) . ' pt-1">Perfil: ' .
                self::esc($profile['name']) . '</h2>';
            if ($profile['department'] !== '') {
                $body .= '<h3>' . self::esc($profile['department']) . '</h3>';
            }
            $body .= '<div class="panel-group" id="accordion' . $id . '">';
            $years = $profile['years'];
            krsort($years, SORT_STRING);
            $index = 0;
            foreach ($years as $schoolYear => $entries) {
                usort($entries, static fn(array $a, array $b): int =>
                    ($b[3] <=> $a[3]) ?: ((int) $b[2] <=> (int) $a[2]));
                $index++;
                $domId = 'perfil-' . $id . '-' . $index;
                $open = in_array((string) $yearNow, explode('/', $schoolYear), true);
                $expanded = $open ? 'true' : 'false';
                $body .= '<div class="panel panel-default">' .
                    // Bootstrap toggles "collapsed" on its trigger: the ORIGINAL
                    // CSS expects it on .panel-heading, not a nested .panel-title.
                    '<button type="button" class="panel-heading ' .
                    ($open ? '' : 'collapsed') . '" data-toggle="collapse" ' .
                    'data-target="#collapse-' . $domId . '" aria-expanded="' . $expanded .
                    '" aria-controls="collapse-' . $domId . '" id="heading-' . $domId . '">' .
                    '<span class="panel-title">Curs de l&#39;activitat: ' .
                    self::esc($schoolYear) . '</span></button>' .
                    '<div id="collapse-' . $domId . '" class="panel-collapse collapse ' .
                    ($open ? 'show' : '') . '" role="region" aria-labelledby="heading-' .
                    $domId . '"><div class="panel-body p-0">' .
                    '<div class="table-responsive" tabindex="0" ' .
                    'aria-label="Taula d&#39;activitats acreditades del curs ' .
                    self::esc($schoolYear) . '">' .
                    '<table class="table table-striped table-hover w-100"><thead><tr>' .
                    '<th scope="col">Títol activitat</th><th scope="col">Hores</th>' .
                    '<th scope="col">Mes</th><th scope="col">Any</th>' .
                    '<th scope="col">Codi activitat</th></tr></thead><tbody>';
                foreach ($entries as [$edition, $hours, $month, $year, $gtaf]) {
                    $body .= '<tr><td>' . self::esc($edition) . '</td><td>' . $hours .
                        '</td><td>' . self::esc($month) . '</td><td>' . $year .
                        '</td><td>' . self::esc($gtaf !== '' ? $gtaf : '—') . '</td></tr>';
                }
                $body .= '</tbody></table></div></div></div></div>';
            }
            $body .= '</div>';
        }
        if ($body === '') {
            $body = '<p>No hi ha edicions acreditades publicades d’aquest curs disponibles en aquest entorn.</p>';
        }
        $safeTitle = self::esc($title);
        $safeCourseUrl = self::esc($courseUrl);
        return '<!doctype html><html lang="ca"><head><meta charset="utf-8">' .
            '<meta name="viewport" content="width=device-width, initial-scale=1">' .
            '<meta name="robots" content="noindex,nofollow,noarchive">' .
            '<title>' . $safeTitle . ' · Perfils professionals · PrisMa</title>' .
            '<link rel="stylesheet" href="/css1619773569/estructura.min.css">' .
            '<link rel="stylesheet" href="/css1619773569/pagina.min.css">' .
            '<link rel="stylesheet" href="/css1619773569/perfil.min.css?ver=2.3">' .
            '</head><body class="index"><header></header>' .
            '<main id="pagina" class="prisma-container prisma-perfil-detall">' .
            '<div class="container separacio-peu">' .
            '<h1 class="prisma-main-title">' . $safeTitle . '</h1>' .
            '<p>A continuació trobareu les edicions del curs <strong><a href="' .
            $safeCourseUrl . '" title="Informació del curs ' . $safeTitle . '">' .
            $safeTitle . '</a></strong> que compten o han comptat per acreditar els diferents perfils. ' .
            'Recordeu que cada edició del curs té un codi diferent.</p>' .
            '<p>Podeu comprovar que aquest curs compta per acreditar el perfil cercant-lo ' .
            'per codi i curs escolar a la pàgina <a class="font-weight-bold" ' .
            'href="https://aplicacions.ensenyament.gencat.cat/pls/apex/f?p=2017002:35" ' .
            'target="_blank" rel="noopener noreferrer">Consulta d’activitats formatives i ' .
            'd’innovació acollides als perfils professionals</a> del Departament d’Educació.</p>' .
            $body .
            '<div class="mostrar-perfils-professionals mt-4">' .
            '<a class="mostrar-tots" href="/perfils-professionals/" ' .
            'title="Visualitzar tots els cursos que acrediten algun perfil professional">' .
            '<i class="fas fa-long-arrow-alt-left" aria-hidden="true"></i> ' .
            'Mostra tots els cursos de PrisMa que acrediten algun perfil professional' .
            '</a></div></div></main><footer></footer></body></html>';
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
