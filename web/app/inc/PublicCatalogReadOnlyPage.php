<?php
declare(strict_types=1);
require_once __DIR__ . '/../PrismaWebLayout.php';
require_once PrismaWebLayout::path('inc/PublicPrismaShell.php');

require_once PrismaWebLayout::path('inc/PublicReadOnlyRouteUri.php');

/**
 * Read-only staged versions of historical CDD and subvencionats catalogs.
 * No legacy AJAX, GTM or payment writes. CDD's optional newsletter request
 * uses the separately reviewed POST endpoint only after a user's explicit click.
 * Disabled for all hosts except gated WEB-DEV.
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
        // Shared chrome is first-party only; no legacy trackers or checkout.
        header('Content-Security-Policy: ' . PublicPrismaShell::csp() .
            ($kind === 'cdd' ? '; frame-src https://www.youtube-nocookie.com' : ''));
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
        if (!in_array(getenv('SIF_ENV'), ['development', 'preproduction'], true)
            || strtolower((string) ($_SERVER['HTTP_HOST'] ?? '')) !== (getenv('SIF_ENV') === 'preproduction' ? 'web-pre.prisma.cat' : 'web-dev.prisma.cat')
            || getenv('WEB_CATALOG_READ_ONLY_ENABLED') !== '1') {
            self::fail(503, 'WEB_CATALOG_NOT_READY');
        }
        try {
            [$courses, $faq, $cms, $modified] = self::fetchReadOnly($kind);
            $html = self::buildPage($kind, $courses, $faq, $cms, $modified);
        } catch (Throwable $error) {
            error_log('WEB_CATALOG_READ_FAILED: ' . get_class($error));
            self::fail(503, 'WEB_CATALOG_UNAVAILABLE');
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
        $db = new ConnexioBBDDSTMT('READ_ONLY');
        $db->connectarBD();
        $stmt = null;
        $faqStmt = null;
        $cmsStmt = null;
        try {
            $filter = $kind === 'cdd' ? 'c.CDD <> 0' : "i.TIPUS_CURS = 'S'";
            $withImages = $kind === 'cdd';
            $query = 'SELECT i.TITOL, a.URL, c.CURS_ESCOLAR' .
                ($withImages ? ", COALESCE(im.URL, ''), COALESCE(im.ALT, ''), MIN(c.HORES), MAX(c.HORES), i.CODI_CURS, MIN(c.CDD)" : '') .
                ' FROM curs c INNER JOIN informacio i ON i.CODI_CURS = c.CURS ' .
                'INNER JOIN amigable a ON a.ID = i.ID_AMIGABLE ' .
                ($withImages ? 'LEFT JOIN imatges im ON im.ID = i.ID_IMG_PERFIL ' : '') .
                "WHERE i.ESTAT = 1 AND c.PUBLIC = 1 AND c.ESTAT = '1' " .
                'AND c.CURS_ESCOLAR IN (?, ?) AND ' . $filter . ' ' .
                'GROUP BY i.CODI_CURS, i.TITOL, a.URL, c.CURS_ESCOLAR ' .
                ($withImages ? ', im.URL, im.ALT ' : '') .
                'ORDER BY c.CURS_ESCOLAR DESC, i.TITOL ASC LIMIT 101';
            $stmt = $db->prepare($query);
            if (!$stmt) throw new RuntimeException('WEB_CATALOG_QUERY_NOT_PREPARED');
            $stmt->bind_param('ss', $currentYear, $priorYear);
            $stmt->execute();
            $stmt->store_result();
            if ($stmt->num_rows === 0 || $stmt->num_rows > 100) {
                throw new RuntimeException('WEB_CATALOG_DATA_MISSING_OR_EXCESSIVE');
            }
            $courses = [];
            if ($withImages) {
                $stmt->bind_result($title, $url, $schoolYear, $imageUrl, $imageAlt, $hoursMin, $hoursMax, $courseCode, $cddId);
                while ($stmt->fetch()) {
                    $courses[] = [(string) $title, (string) $url, (string) $schoolYear,
                        (string) $imageUrl, (string) $imageAlt, (string) $hoursMin,
                        (string) $hoursMax, (string) $courseCode, (string) $cddId];
                }
            } else {
                $stmt->bind_result($title, $url, $schoolYear);
                while ($stmt->fetch()) {
                    $courses[] = [(string) $title, (string) $url, (string) $schoolYear];
                }
            }
            $stmt->close();
            $stmt = null;
            if ($withImages) {
                self::enrichCddLabels($db, $courses);
                self::enrichCddCardDetails($db, $courses);
            }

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
            // The original CDD page's introductory content is stored in
            // pagina/contingut. Restore that source instead of inventing prose.
            $cms = '';
            $modified = '';
            if ($kind === 'cdd') {
                $cmsStmt = $db->prepare(
                    'SELECT co.CONTINGUT, p.MODIFICAT FROM amigable a ' .
                    'INNER JOIN pagina p ON p.ID_URL = a.ID AND p.ESTAT = 1 ' .
                    'INNER JOIN contingut co ON co.ID = p.ID_CONTINGUT ' .
                    'WHERE a.URL = ? LIMIT 2'
                );
                if (!$cmsStmt) throw new RuntimeException('WEB_CATALOG_CMS_NOT_PREPARED');
                $cmsPath = self::PATHS[$kind];
                $cmsStmt->bind_param('s', $cmsPath);
                $cmsStmt->execute();
                $cmsStmt->store_result();
                if ($cmsStmt->num_rows > 1) {
                    throw new RuntimeException('WEB_CATALOG_CMS_AMBIGUOUS');
                }
                if ($cmsStmt->num_rows === 1) {
                    $cmsStmt->bind_result($cmsRaw, $modifiedRaw);
                    if (!$cmsStmt->fetch()) {
                        throw new RuntimeException('WEB_CATALOG_CMS_READ_FAILED');
                    }
                    $cms = (string) $cmsRaw;
                    $modified = (string) $modifiedRaw;
                }
            }
            return [$courses, $faq, $cms, $modified];
        } finally {
            if ($stmt !== null) $stmt->close();
            if ($faqStmt !== null) $faqStmt->close();
            if ($cmsStmt !== null) $cmsStmt->close();
            $db->desconectarBD();
        }
    }

    /**
     * Legacy CDD level labels come from acredit_cdd. Its data may not have
     * migrated to web_dev yet: optional labels never block the public catalog.
     */
    private static function enrichCddLabels(ConnexioBBDDSTMT $db, array &$courses): void
    {
        $labels = [];
        $stmt = null;
        try {
            $stmt = $db->prepare('SELECT ID_CDD, NOM_CURT FROM acredit_cdd LIMIT 201');
            if (!$stmt) throw new RuntimeException('WEB_CDD_LABELS_QUERY_NOT_PREPARED');
            $stmt->execute();
            $stmt->store_result();
            if ($stmt->num_rows > 200) throw new RuntimeException('WEB_CDD_LABELS_EXCESSIVE');
            $stmt->bind_result($id, $name);
            while ($stmt->fetch()) {
                $name = trim((string) $name);
                if ($name !== '' && strlen($name) <= 200) {
                    $labels[(string) $id] = $name;
                }
            }
        } catch (Throwable $error) {
            error_log('WEB_CDD_LEVEL_LABELS_UNAVAILABLE: ' . get_class($error));
        } finally {
            if (($stmt instanceof mysqli_stmt || $stmt instanceof WebReadOnlyStatement)) $stmt->close();
        }
        foreach ($courses as &$row) {
            $row[] = $labels[$row[8] ?? ''] ?? '';
        }
        unset($row);
    }

    /**
     * The original CursActual::mostrarCursCDD showed educational levels and
     * professional profiles on each card, not just hours. These optional
     * descriptive tables may still be in migration on WEB-DEV: missing
     * metadata must never make the public CDD catalog unavailable.
     *
     * This read-only method reuses prepared statements and caches shared
     * identifiers. Each catalog has at most 100 course-year rows.
     */
    private static function enrichCddCardDetails(ConnexioBBDDSTMT $db, array &$courses): void
    {
        $levelsByCode = [];
        $levelNames = [];
        $filterStmt = null;
        $levelStmt = null;
        $profilesStmt = null;
        try {
            $filterStmt = $db->prepare(
                'SELECT f.ID_NIVELL FROM filtres f ' .
                'INNER JOIN informacio i ON i.ID = f.ID_INFO ' .
                'WHERE i.CODI_CURS = ? AND i.ESTAT = 1 LIMIT 1'
            );
            $levelStmt = $db->prepare('SELECT NOM FROM nivells WHERE ID = ? LIMIT 1');
            if ($filterStmt && $levelStmt) {
                $courseCode = '';
                $levelId = 0;
                $filterStmt->bind_param('s', $courseCode);
                $levelStmt->bind_param('i', $levelId);
                foreach ($courses as $row) {
                    $courseCode = (string) ($row[7] ?? '');
                    if ($courseCode === '' || array_key_exists($courseCode, $levelsByCode)) continue;
                    $levelsByCode[$courseCode] = '';
                    $rawIds = '';
                    $filterStmt->execute();
                    try {
                        $filterStmt->store_result();
                        $filterStmt->bind_result($rawIds);
                        if (!$filterStmt->fetch()) continue;
                    } finally {
                        $filterStmt->free_result();
                    }
                    $ids = array_values(array_unique(array_filter(
                        explode('|', (string) $rawIds),
                        static fn(string $id): bool =>
                            preg_match('/^[0-9]{1,8}$/D', trim($id)) === 1
                    )));
                    if (!$ids || count($ids) > 12) continue;
                    $names = [];
                    foreach ($ids as $rawId) {
                        $levelId = (int) trim($rawId);
                        if (!array_key_exists($levelId, $levelNames)) {
                            $levelNames[$levelId] = '';
                            $levelStmt->execute();
                            try {
                                $levelStmt->store_result();
                                $levelStmt->bind_result($name);
                                if ($levelStmt->fetch()) {
                                    $name = trim((string) $name);
                                    if ($name !== '' && strlen($name) <= 160) {
                                        $levelNames[$levelId] = $name;
                                    }
                                }
                            } finally {
                                $levelStmt->free_result();
                            }
                        }
                        if ($levelNames[$levelId] !== '') $names[] = $levelNames[$levelId];
                    }
                    $levelsByCode[$courseCode] = implode(' | ', array_unique($names));
                }
            }
        } catch (Throwable $error) {
            error_log('WEB_CDD_CARD_LEVELS_UNAVAILABLE: ' . get_class($error));
        } finally {
            if (($filterStmt instanceof mysqli_stmt || $filterStmt instanceof WebReadOnlyStatement)) $filterStmt->close();
            if (($levelStmt instanceof mysqli_stmt || $levelStmt instanceof WebReadOnlyStatement)) $levelStmt->close();
        }

        $profilesByYear = [];
        try {
            $profilesStmt = $db->prepare(
                'SELECT DISTINCT pl.NCURT FROM perfils p ' .
                'INNER JOIN perfils_list pl ON pl.ID = p.ID_PERFIL ' .
                'WHERE p.CODI = ? AND p.CURS_ESCOLAR = ? ORDER BY pl.NCURT LIMIT 13'
            );
            if ($profilesStmt) {
                $courseCode = '';
                $schoolYear = '';
                $profilesStmt->bind_param('ss', $courseCode, $schoolYear);
                foreach ($courses as $row) {
                    $courseCode = (string) ($row[7] ?? '');
                    $schoolYear = (string) ($row[2] ?? '');
                    $key = $courseCode . ':' . $schoolYear;
                    if ($courseCode === '' || array_key_exists($key, $profilesByYear)) continue;
                    $profilesByYear[$key] = '';
                    $profilesStmt->execute();
                    try {
                        $profilesStmt->store_result();
                        if ($profilesStmt->num_rows > 12) continue;
                        $profilesStmt->bind_result($name);
                        $names = [];
                        while ($profilesStmt->fetch()) {
                            $name = trim((string) $name);
                            if ($name !== '' && strlen($name) <= 160) $names[] = $name;
                        }
                        $profilesByYear[$key] = implode(' | ', array_unique($names));
                    } finally {
                        $profilesStmt->free_result();
                    }
                }
            }
        } catch (Throwable $error) {
            error_log('WEB_CDD_CARD_PROFILES_UNAVAILABLE: ' . get_class($error));
        } finally {
            if (($profilesStmt instanceof mysqli_stmt || $profilesStmt instanceof WebReadOnlyStatement)) $profilesStmt->close();
        }

        // Preserve the existing tuple positions: [9] is the CDD badge label.
        // [10] and [11] are optional plain text, never trusted HTML.
        foreach ($courses as &$row) {
            $code = (string) ($row[7] ?? '');
            $key = $code . ':' . (string) ($row[2] ?? '');
            $row[] = $levelsByCode[$code] ?? '';
            $row[] = $profilesByYear[$key] ?? '';
        }
        unset($row);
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

    public static function buildPage(string $kind, array $courses, array $faq, string $cms = '', string $modified = ''): string
    {
        if (!isset(self::TITLES[$kind]) || count($faq) > 50) {
            throw new RuntimeException('WEB_CATALOG_KIND_OR_FAQ_INVALID');
        }
        $faqHtml = '';
        if ($faq) {
            require_once PrismaWebLayout::path('inc/PublicGenericContentPage.php');
            if ($kind === 'cdd') {
                require_once PrismaWebLayout::path('inc/PublicCddCmsLayout.php');
                $faqHtml = '<section aria-label="Preguntes freqüents">' .
                    '<h2>Preguntes freqüents</h2>' .
                    '<div class="panel-group" id="accordion" role="tablist" aria-multiselectable="true">';
            } else {
                $faqHtml = '<section aria-label="Preguntes freqüents"><h2>Preguntes freqüents</h2>';
            }
            foreach ($faq as $index => $row) {
                if (!is_array($row) || count($row) !== 2
                    || !is_string($row[0]) || !is_string($row[1])
                    || trim($row[0]) === '' || trim($row[1]) === '') {
                    throw new RuntimeException('WEB_CATALOG_FAQ_ROW_INVALID');
                }
                $answer = $kind === 'cdd'
                    ? PublicCddCmsLayout::sanitize($row[1])
                    : PublicGenericContentPage::sanitize($row[1]);
                if (trim(strip_tags($answer)) === '') {
                    throw new RuntimeException('WEB_CATALOG_FAQ_ROW_INVALID');
                }
                if ($kind === 'cdd') {
                    // Same panel classes and Bootstrap collapse behavior as the old page.
                    $headingId = 'cdd-faq-heading-' . $index;
                    $collapseId = 'cdd-faq-collapse-' . $index;
                    $faqHtml .= '<div class="panel panel-default">' .
                        '<div class="panel-heading collapsed cdd-faq-heading" role="button" tabindex="0" id="' . $headingId .
                        '" data-toggle="collapse" data-target="#' . $collapseId .
                        '" aria-expanded="false" aria-controls="' . $collapseId . '">' .
                        '<h3 class="panel-title">' . self::esc($row[0]) . '</h3></div>' .
                        '<div class="panel-collapse collapse" id="' . $collapseId .
                        '" role="region" aria-labelledby="' . $headingId . '">' .
                        '<div class="panel-body">' . $answer . '</div></div></div>';
                } else {
                    $faqHtml .= '<details><summary>' . self::esc($row[0]) .
                        '</summary>' . $answer . '</details>';
                }
            }
            $faqHtml .= $kind === 'cdd' ? '</div></section>' : '</section>';
        }
        if ($kind === 'cdd') {
            return self::buildCddPage($courses, $faqHtml, $cms, $modified);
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


    /** Render only CDD content; the shared shell from main owns all page chrome. */
    private static function buildCddPage(array $courses, string $faqHtml, string $cmsRaw, string $modified): string
    {
        require_once PrismaWebLayout::path('inc/PublicCddCmsLayout.php');
        $heading = self::TITLES['cdd'];
        $main = PublicCddCmsLayout::render(
            $cmsRaw, $heading, self::renderCddCourses($courses), $faqHtml, $modified
        );
        return '<!doctype html><html lang="ca"><head><meta charset="utf-8">' .
            '<meta name="viewport" content="width=device-width, initial-scale=1">' .
            '<meta name="robots" content="noindex,nofollow,noarchive">' .
            '<title>' . self::esc($heading) . ' · PrisMa</title>' .
            // Match the original: load the foundational Bootstrap + PrisMa
            // variables/structure BEFORE the page and CDD styles. The shared
            // shell deduplicates this exact asset instead of appending it
            // after cdd.min.css, which reversed the original cascade.
            '<link rel="stylesheet" href="/css1619773569/estructura.min.css?ver=6.3">' .
            '<link rel="stylesheet" href="/css1619773569/pagina.min.css?ver=7.0">' .
            '<link rel="stylesheet" href="/css1619773569/cdd.min.css?ver=7.2-web-dev-9">' .
            '<link rel="stylesheet" href="/css1619773569/prisma-resum.css?ver=7">' .
            '<script defer src="/js1619773569/prisma-resum.js?ver=6"></script>' .
            '</head><body class="index">' .
            '<header><nav aria-label="Navegació principal"><a href="/">Inici</a></nav></header>' .
            '<main id="contingut_perfils" class="prisma-container" role="main">' .
            $main . '</main>' .
            '<footer class="prisma-footer"><a href="/avis-legal">Avís legal</a></footer>' .
            '</body></html>';
    }

    /** CDD cards use the original badges, year background, grid and hover preview. */
    public static function renderCddCourses(array $courses): string
    {
        if (!$courses || count($courses) > 100) {
            throw new RuntimeException('WEB_CATALOG_ROWS_INVALID');
        }
        $html = '';
        $year = null;
        $seen = [];
        foreach ($courses as $row) {
            if (!is_array($row) || !in_array(count($row), [5, 7, 8, 9, 10, 11, 12], true)) {
                throw new RuntimeException('WEB_CATALOG_ROW_INVALID');
            }
            foreach ($row as $field) {
                if (!is_string($field)) throw new RuntimeException('WEB_CATALOG_ROW_INVALID');
            }
            [$title, $url, $schoolYear, $image, $alt] = $row;
            if (trim($title) === '' || strlen($title) > 400
                || !preg_match('~^/cursos/[a-z0-9][a-z0-9/_-]{1,144}$~D', $url)
                || !preg_match('~^[0-9]{4}/[0-9]{4}$~D', $schoolYear)
                || isset($seen[$url . ':' . $schoolYear])) {
                throw new RuntimeException('WEB_CATALOG_ROW_INVALID');
            }
            $seen[$url . ':' . $schoolYear] = true;
            if ($schoolYear !== $year) {
                if ($year !== null) $html .= '</div></section>';
                $year = $schoolYear;
                $html .= '<section class="cdd-year-group" aria-label="Cursos CDD ' .
                    self::esc($year) . '"><h2>Cursos de l’any escolar ' .
                    self::esc($year) . ' que compten per acreditar la CDD</h2>' .
                    '<div class="cursos-cdd">';
            }

            $hours = '';
            if (count($row) >= 7) {
                $min = filter_var($row[5], FILTER_VALIDATE_INT);
                $max = filter_var($row[6], FILTER_VALIDATE_INT);
                if ($min !== false && $max !== false && $min > 0 && $max >= $min && $max <= 1000) {
                    $hours = $min === $max ? $min . ' h' : $min . '–' . $max . ' h';
                }
            }
            $code = count($row) >= 8 ? $row[7] : '';
            if ($code !== '' && preg_match('/^[A-Za-z0-9_-]{1,24}$/D', $code) !== 1) {
                throw new RuntimeException('WEB_CATALOG_ROW_INVALID');
            }

            $href = self::esc($url);
            $escapedTitle = self::esc($title);
            $slug = substr($url, strrpos($url, '/') + 1);
            $editionsUrl = '/competencia-digital/' . $slug;
            $html .= '<article class="curs-cdd-container d-flex flex-column flex-md-row border-radius-2 mb-4">' .
                '<div class="col-12 col-md-8 curs-cdd pt-2 pr-2 pb-1 pl-3">' .
                '<div class="mb-2 mt-1 cdd-card-header">' .
                '<div class="cdd-card-badges"><span class="nou cdd text-white float-left">CDD</span>' .
                (isset($row[9]) && trim($row[9]) !== ''
                    ? '<span class="nou cdd text-white float-left">' . self::esc($row[9]) . '</span>'
                    : '') . '</div>' .
                '<a class="color-text" href="' . $href . '" title="Informació del curs ' . $escapedTitle . '">' .
                '<h4 class="font-weight-bold my-0">' . $escapedTitle . '</h4></a></div>' .
                '<div class="event-schedule d-flex flex-wrap mb-2">';
            if ($hours !== '') {
                $html .= '<div class="element mr-3"><i class="far fa-clock mr-2" aria-hidden="true"></i>' .
                    '<span>' . self::esc($hours) . '</span></div>';
            }
            // Match the original CDD cards: duration, education level and
            // the professional profiles available for that school year.
            if (isset($row[10]) && trim($row[10]) !== '') {
                $html .= '<div class="element mr-3 cdd-card-levels">' .
                    '<i class="fas fa-signal font-size-small mr-2" aria-hidden="true"></i>' .
                    '<span>' . self::esc($row[10]) . '</span></div>';
            }
            if (isset($row[11]) && trim($row[11]) !== '') {
                $html .= '<div class="element mr-3 cdd-card-profiles">' .
                    '<i class="fas fa-tag mr-2" aria-hidden="true"></i>' .
                    '<span>' . self::esc($row[11]) . '</span></div>';
            }
            $html .= '<a class="consulta-edicions font-weight-normal" href="' .
                self::esc($editionsUrl) .
                '" title="Totes les edicions CDD de ' . $escapedTitle .
                '">Consulta les edicions</a></div></div>';

            $imagePath = $image;
            foreach (['https://www.prisma.cat', 'https://prisma.cat',
                (getenv('SIF_ENV') === 'preproduction' ? 'https://web-pre.prisma.cat' : 'https://web-dev.prisma.cat')] as $imageOrigin) {
                if (str_starts_with($imagePath, $imageOrigin . '/')) {
                    $imagePath = substr($imagePath, strlen($imageOrigin));
                    break;
                }
            }
            if (str_starts_with($imagePath, 'img/') || str_starts_with($imagePath, 'img_cursos/')) {
                $imagePath = '/' . $imagePath;
            }
            $hasImage = str_starts_with($imagePath, '/')
                && !str_contains($imagePath, '..')
                && preg_match('~^/(?:img|img_cursos)/[a-zA-Z0-9_./-]+\.(?:png|jpe?g|webp|gif)$~iD', $imagePath);
            $html .= '<div class="col-12 col-md-4 prisma-cdd-overlay cdd-card-media p-0">';
            if ($hasImage) {
                $html .= '<a class="cdd-card-photo" href="' . $href . '" aria-label="Informació del curs ' .
                    $escapedTitle . '"><img loading="lazy" class="h-100 w-100" src="' .
                    self::esc($imagePath) . '" alt="' . self::esc($alt) . '"></a>';
            } else {
                $html .= '<a class="cdd-card-image-fallback" href="' . $href .
                    '" aria-label="Informació del curs ' . $escapedTitle . '"><span>CDD</span></a>';
            }
            if ($code !== '') {
                // Progressive enhancement: the shared JS opens the same
                // generic summary; if the asset is missing or blocked, the
                // user still has a real, safe link to the course.
                $html .= '<div class="prisma-cdd-middle position-absolute">' .
                    '<a class="negreta500 border-radius-2 cdd-tastet-trigger"' .
                    ' href="' . $href . '" data-codi="' . self::esc($code) .
                    '" aria-haspopup="dialog" aria-label="Mostra tastet ' .
                    $escapedTitle . '" title="Tastet del curs ' . $escapedTitle .
                    '">Mostra’n un tastet</a></div>';
            }
            $html .= '</div></article>';
        }
        return $html . '</div></section>';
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
