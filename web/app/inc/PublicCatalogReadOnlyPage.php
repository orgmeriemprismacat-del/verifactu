<?php
declare(strict_types=1);
require_once __DIR__ . '/../PrismaWebLayout.php';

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
        // Keep other staged catalogs unchanged. CDD needs local JS/CSS and same-origin
        // read-only shell partials; no legacy production JS, GTM or checkout.
        $csp = $kind === 'cdd'
            ? "default-src 'none'; script-src 'self'; connect-src 'self'; style-src 'self' 'unsafe-inline' https://fonts.googleapis.com; img-src 'self' data: https://identitatcorporativa.gencat.cat; font-src 'self' https://fonts.gstatic.com https://cdnjs.cloudflare.com https://use.fontawesome.com; base-uri 'none'; form-action 'none'; frame-ancestors 'none'"
            : "default-src 'none'; style-src 'self'; img-src 'self'; font-src 'self'; base-uri 'none'; form-action 'none'; frame-ancestors 'none'";
        header('Content-Security-Policy: ' . $csp);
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
        if (getenv('SIF_ENV') !== 'development'
            || strtolower((string) ($_SERVER['HTTP_HOST'] ?? '')) !== 'web-dev.prisma.cat'
            || getenv('WEB_CATALOG_READ_ONLY_ENABLED') !== '1') {
            self::fail(503, 'WEB_CATALOG_NOT_READY');
        }
        try {
            [$courses, $faq, $cms] = self::fetchReadOnly($kind);
            $html = self::buildPage($kind, $courses, $faq, $cms);
        } catch (Throwable $error) {
            error_log('WEB_CATALOG_READ_FAILED: ' . get_class($error));
            self::fail(503, 'WEB_CATALOG_UNAVAILABLE');
        }
        if ($method !== 'HEAD') echo $html;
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
        $db = new ConnexioBBDDSTMT();
        $db->connectarBD();
        $stmt = null;
        $faqStmt = null;
        $cmsStmt = null;
        try {
            $filter = $kind === 'cdd' ? 'c.CDD <> 0' : "i.TIPUS_CURS = 'S'";
            $withImages = $kind === 'cdd';
            $query = 'SELECT i.TITOL, a.URL, c.CURS_ESCOLAR' .
                ($withImages ? ", COALESCE(im.URL, ''), COALESCE(im.ALT, ''), MIN(c.HORES), MAX(c.HORES)" : '') .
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
                $stmt->bind_result($title, $url, $schoolYear, $imageUrl, $imageAlt, $hoursMin, $hoursMax);
                while ($stmt->fetch()) {
                    $courses[] = [(string) $title, (string) $url, (string) $schoolYear,
                        (string) $imageUrl, (string) $imageAlt, (string) $hoursMin, (string) $hoursMax];
                }
            } else {
                $stmt->bind_result($title, $url, $schoolYear);
                while ($stmt->fetch()) {
                    $courses[] = [(string) $title, (string) $url, (string) $schoolYear];
                }
            }
            $stmt->close();
            $stmt = null;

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
            if ($kind === 'cdd') {
                $cmsStmt = $db->prepare(
                    'SELECT co.CONTINGUT FROM amigable a ' .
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
                    $cmsStmt->bind_result($cmsRaw);
                    if (!$cmsStmt->fetch()) {
                        throw new RuntimeException('WEB_CATALOG_CMS_READ_FAILED');
                    }
                    $cms = (string) $cmsRaw;
                }
            }
            return [$courses, $faq, $cms];
        } finally {
            if ($stmt !== null) $stmt->close();
            if ($faqStmt !== null) $faqStmt->close();
            if ($cmsStmt !== null) $cmsStmt->close();
            $db->desconectarBD();
        }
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

    public static function buildPage(string $kind, array $courses, array $faq, string $cms = ''): string
    {
        if (!isset(self::TITLES[$kind]) || count($faq) > 50) {
            throw new RuntimeException('WEB_CATALOG_KIND_OR_FAQ_INVALID');
        }
        $faqHtml = '';
        if ($faq) {
            require_once PrismaWebLayout::path('inc/PublicGenericContentPage.php');
            if ($kind === 'cdd') require_once PrismaWebLayout::path('inc/PublicCddCmsLayout.php');
            $faqHtml = '<section aria-label="Preguntes freqüents"><h2>Preguntes freqüents</h2>';
            foreach ($faq as $row) {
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
                $faqHtml .= '<details><summary>' . self::esc($row[0]) .
                    '</summary>' . $answer . '</details>';
            }
            $faqHtml .= '</section>';
        }
        if ($kind === 'cdd') {
            return self::buildCddPage($courses, $faqHtml, $cms);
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


    /** Reuse the original CMS layout and the site's shared header/footer shell. */
    private static function buildCddPage(array $courses, string $faqHtml, string $cmsRaw): string
    {
        require_once PrismaWebLayout::path('inc/PublicCddCmsLayout.php');
        $heading = self::TITLES['cdd'];
        $main = PublicCddCmsLayout::render($cmsRaw, $heading, self::renderCddCourses($courses), $faqHtml);

        return '<!doctype html><html lang="ca"><head><meta charset="utf-8">' .
            '<meta name="viewport" content="width=device-width, initial-scale=1">' .
            '<meta name="robots" content="noindex,nofollow,noarchive">' .
            '<title>' . self::esc($heading) . ' · PrisMa</title>' .
            '<link rel="stylesheet" href="/css1619773569/estructura.min.css?ver=6.4">' .
            '<link rel="stylesheet" href="/css1619773569/header.min.css?ver=5.2">' .
            '<link rel="stylesheet" media="screen and (min-width:769px)" href="/css1619773569/header_wind.min.css?ver=5.0">' .
            '<link rel="stylesheet" media="screen and (max-width:768px)" href="/css1619773569/header_mbl.min.css?ver=5.2">' .
            '<link rel="stylesheet" href="/css1619773569/footer.min.css?ver=6.1">' .
            '<link rel="stylesheet" href="/css1619773569/font-awesome-prisma.min.css?ver=1.2">' .
            '<link rel="stylesheet" href="/css1619773569/pagina.min.css?ver=7.0">' .
            '<link rel="stylesheet" href="/css1619773569/cdd.min.css?ver=7.2-web-dev-2">' .
            '<link rel="stylesheet" href="https://fonts.googleapis.com/css?family=Roboto:100,300,400,500,700|Nunito+Sans:400,700&display=swap">' .
            '<script defer src="/js1619773569/jquery-3.5.1.min.js"></script>' .
            '<script defer src="/js1619773569/bootstrap-4.5.0.min.js"></script>' .
            '<script defer src="/js1619773569/public-prisma-cdd-shell.js?ver=2"></script>' .
            '</head><body class="index">' .
            // Styled, usable fallback if the read-only shared partials fail.
            '<header><div class="prisma-header"><nav class="navbar prisma-nav w-100 background-prisma" aria-label="Navegació principal">' .
            '<div class="container d-flex align-items-center">' .
            '<a class="navbar-brand prisma-brand" href="/"><img src="/img/logo-prisma-light.png" alt="PrisMa" width="139" height="46"></a>' .
            '<a class="color-white ml-auto mr-3" href="/cursos">Cursos</a>' .
            '<a class="color-white" href="/contacte">Contacte</a></div></nav></div></header>' .
            '<main id="contingut_perfils" class="prisma-container" role="main">' .
            $main . '</main>' .
            '<footer class="prisma-footer"><div class="prisma-footer-content color-footer">' .
            '<div class="container"><div class="recon text-center w-100">' .
            'Cursos reconeguts com a formació permanent del professorat pel Departament d’Educació</div>' .
            '<div class="cnt-footer d-flex flex-column flex-lg-row align-items-start px-3 w-100">' .
            '<div class="col-12 col-lg-6"><div class="row">' .
            '<div class="col-12 col-sm-6"><p class="seccio titol font-weight-bold">Cursos en línia</p>' .
            '<ul><li><a href="/cursos">Tots els cursos</a></li><li><a href="/packs">Packs</a></li>' .
            '<li><a href="/tastets">Tastets</a></li></ul></div>' .
            '<div class="col-12 col-sm-6"><p class="seccio titol font-weight-bold">Nosaltres</p>' .
            '<ul><li><a href="/qui-som">Qui som</a></li><li><a href="/docents">Docents</a></li>' .
            '<li><a href="/metodologia">Metodologia</a></li></ul></div></div></div>' .
            '<div class="col-12 col-lg-6"><p class="seccio titol font-weight-bold">Butlletí electrònic</p>' .
            '<div class="form-footer d-flex align-items-start w-100">' .
            '<label class="position-absolute" for="adreca-electronica">Adreça electrònica...</label>' .
            '<input id="adreca-electronica" type="email" class="form-control" autocomplete="email">' .
            '<button type="button" id="news" class="news border-0 align-self-end" aria-label="Sol·licita la subscripció">' .
            '<i class="fa fa-envelope" aria-hidden="true"></i></button>' .
            '<input type="text" id="butlletiSpam" class="d-none" tabindex="-1" autocomplete="off" aria-hidden="true">' .
            '</div><p class="seccio titol associacio font-weight-bold">Associació PrisMa</p>' .
            '<p>972 21 75 65 · <a href="/contacte">Contacte</a></p>' .
            '</div></div><div class="footer-info text-center px-3 pb-3">' .
            '<a href="/avis-legal">Avís legal</a> · ' .
            '<a href="/politica-privacitat">Privacitat</a> · ' .
            '<a href="/cookies">Cookies</a></div></div></div></footer>' .
            '</body></html>';
    }

    /** Original CDD grid: retain columns even when a course image is missing. */
    public static function renderCddCourses(array $courses): string
    {
        if (!$courses || count($courses) > 100) {
            throw new RuntimeException('WEB_CATALOG_ROWS_INVALID');
        }
        $html = '';
        $year = null;
        $seen = [];
        foreach ($courses as $row) {
            if (!is_array($row) || !in_array(count($row), [5, 7], true)) {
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
                if ($year !== null) $html .= '</div>';
                $year = $schoolYear;
                $html .= '<h2>Cursos de l’any escolar ' . self::esc($year) .
                    ' que compten per acreditar la CDD</h2><div class="cursos-cdd">';
            }

            $hours = '';
            if (count($row) === 7) {
                $min = filter_var($row[5], FILTER_VALIDATE_INT);
                $max = filter_var($row[6], FILTER_VALIDATE_INT);
                if ($min !== false && $max !== false && $min > 0 && $max >= $min && $max <= 1000) {
                    $hours = $min === $max ? $min . ' h' : $min . '–' . $max . ' h';
                }
            }

            $href = self::esc($url);
            $escapedTitle = self::esc($title);
            $html .= '<article class="curs-cdd-container d-flex flex-column flex-md-row border-radius-2 mb-4">' .
                '<div class="col-12 col-md-8 curs-cdd pt-2 pr-2 pb-1 pl-3">' .
                '<div class="cdd-card-badges mb-2 mt-1"><span class="nou cdd text-white">CDD</span></div>' .
                '<a class="color-text" href="' . $href . '" title="Informació del curs">' .
                '<h4 class="font-weight-bold my-1">' . $escapedTitle . '</h4></a>' .
                '<div class="event-schedule d-flex flex-wrap my-2">';
            if ($hours !== '') {
                $html .= '<span class="element mr-3"><i class="far fa-clock mr-2" aria-hidden="true"></i>' .
                    self::esc($hours) . '</span>';
            }
            $html .= '<span class="element">' . self::esc($schoolYear) . '</span></div>' .
                '<a class="consulta-edicions font-weight-normal" href="' . $href .
                '">Informació del curs</a></div>';

            $imagePath = $image;
            foreach (['https://www.prisma.cat', 'https://prisma.cat',
                'https://web-dev.prisma.cat'] as $imageOrigin) {
                if (str_starts_with($imagePath, $imageOrigin . '/')) {
                    $imagePath = substr($imagePath, strlen($imageOrigin));
                    break;
                }
            }
            if (str_starts_with($imagePath, 'img/') || str_starts_with($imagePath, 'img_cursos/')) {
                $imagePath = '/' . $imagePath;
            }
            $html .= '<div class="col-12 col-md-4 prisma-cdd-overlay cdd-card-media p-0">';
            if (str_starts_with($imagePath, '/')
                && !str_contains($imagePath, '..')
                && preg_match('~^/(?:img|img_cursos)/[a-zA-Z0-9_./-]+\.(?:png|jpe?g|webp|gif)$~iD', $imagePath)) {
                $html .= '<a href="' . $href . '" aria-label="Veure el curs ' . $escapedTitle .
                    '"><img loading="lazy" class="h-100 w-100" src="' . self::esc($imagePath) .
                    '" alt="' . self::esc($alt) . '"></a>';
            } else {
                $html .= '<a class="cdd-card-image-fallback" href="' . $href .
                    '" aria-label="Veure el curs ' . $escapedTitle . '"><span>CDD</span></a>';
            }
            $html .= '</div></article>';
        }
        return $html . '</div>';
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
