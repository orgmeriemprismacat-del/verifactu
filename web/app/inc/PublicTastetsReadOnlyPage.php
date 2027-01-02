<?php
declare(strict_types=1);
require_once __DIR__ . '/../PrismaWebLayout.php';
require_once PrismaWebLayout::path('inc/PublicPrismaShell.php');

require_once PrismaWebLayout::path('inc/PublicReadOnlyRouteUri.php');
require_once PrismaWebLayout::path('inc/PublicTastetsOriginalLayout.php');

/**
 * Public "tastets" (reptes) read-only candidate.
 * No mailing, user sessions, checkout, video embeds, enrolment or writes.
 * Legacy SHORT_DESC/PRESENTACIO are text IDs, not directly publishable HTML.
 */
final class PublicTastetsReadOnlyPage
{
    private const BASE = '/tastets';

    /** DEC-WEB-TASTETS-PROD-LECTURA-2027-01-02-01: no signup or write authorization. */
    public static function audience(string $environment, string $host, string $previewFlag): ?string
    {
        $host = strtolower($host);
        if ($environment === 'production' && in_array($host, ['www.prisma.cat', 'prisma.cat'], true)) {
            return 'production';
        }
        if ($previewFlag === '1' && (
            ($environment === 'development' && $host === 'web-dev.prisma.cat')
            || ($environment === 'preproduction' && $host === 'web-pre.prisma.cat')
        )) {
            return 'preview';
        }
        return null;
    }

    public static function render(bool $detail): void
    {
        header('Cache-Control: private, no-store, max-age=0');
        header('Content-Type: text/html; charset=UTF-8');
        header('X-Robots-Tag: noindex, nofollow,noarchive');
        header('Referrer-Policy: no-referrer');
        header('X-Content-Type-Options: nosniff');
        header('X-Frame-Options: DENY');
        header('Content-Language: ca');

        // El resum de curs comparteix el vídeo consentit per clic amb la CDD.
        // La font del fotograma només s'autoritza a la pàgina individual.
        header('Content-Security-Policy: ' . PublicPrismaShell::csp() .
            ($detail ? '; frame-src https://www.youtube-nocookie.com' : ''));
        $method = (string) ($_SERVER['REQUEST_METHOD'] ?? 'GET');
        if ($method !== 'GET' && $method !== 'HEAD') {
            header('Allow: GET, HEAD');
            self::fail(405, 'METHOD_NOT_ALLOWED');
        }
        $uri = PublicReadOnlyRouteUri::path((string) ($_SERVER['REQUEST_URI'] ?? '')) ?? '';
        if (!$detail && $uri !== self::BASE && $uri !== self::BASE . '/') {
            self::fail(404, 'PAGE_NOT_FOUND');
        }
        if ($detail && !preg_match('~^/tastets/[a-z0-9][a-z0-9-]{1,99}/?$~D', $uri)) {
            self::fail(404, 'PAGE_NOT_FOUND');
        }
        $audience = self::audience(
            (string) getenv('SIF_ENV'),
            (string) ($_SERVER['HTTP_HOST'] ?? ''),
            (string) getenv('WEB_TASTETS_READ_ONLY_ENABLED')
        );
        if ($audience === null) {
            self::fail(503, 'WEB_TASTETS_NOT_READY');
        }
        $production = $audience === 'production';
        try {
            $html = $detail
                ? self::renderDetail(self::fetchReadOnlyDetail(rtrim($uri, '/')), $production)
                : self::renderList(self::fetchReadOnlyList(), self::fetchBanner(), $production);
        } catch (Throwable $error) {
            error_log('WEB_TASTETS_READ_FAILED: ' . get_class($error));
            self::fail(503, 'WEB_TASTETS_UNAVAILABLE');
        }
        try {
            if ($method !== 'HEAD' || $production) {
                $html = PublicPrismaShell::decorate($html);
            }
        } catch (Throwable $error) {
            error_log('WEB_PUBLIC_SHELL_FAILED: ' . get_class($error));
            self::fail(503, 'WEB_PUBLIC_SHELL_UNAVAILABLE');
        }
        // Never index preview hosts or failed reads. PROD is indexable only
        // after both the content and its public shell have rendered safely.
        if ($production) header_remove('X-Robots-Tag');
        if ($method !== 'HEAD') echo $html;
    }

    private static function fetchReadOnlyList(): array
    {
        return self::fetchRows(null);
    }

    private static function fetchReadOnlyDetail(string $path): array
    {
        $rows = self::fetchRows($path);
        if (count($rows) !== 1) {
            throw new RuntimeException('WEB_TASTET_DETAIL_MISSING_OR_AMBIGUOUS');
        }
        return $rows[0];
    }

    /**
     * Dades originals de reptes, imatges i del curs relacionat. La consulta no
     * modifica la base i preserva els IDs de textos (resolts després via textos).
     */
    private static function fetchRows(?string $path): array
    {
        require_once PrismaWebLayout::path('ConnexioBBDD_PreparedStatment.php');
        $db = new ConnexioBBDDSTMT('READ_ONLY');
        $db->connectarBD();
        $stmt = null;
        try {
            $sql = 'SELECT r.TITOL, a.URL, r.SHORT_DESC, r.PRESENTACIO, r.CURS_ORIG, ' .
                'small.URL, small.ALT, small.VERSIO, largeimg.URL, largeimg.ALT, largeimg.VERSIO, ' .
                'i.TITOL, ca.URL, ci.URL, ci.ALT, ci.VERSIO, COALESCE(i.SHORT_DESC, \'\'), ' .
                '(SELECT MAX(c.HORES) FROM curs c WHERE c.CURS = r.CURS_ORIG AND c.PUBLIC = 1) ' .
                'FROM reptes r INNER JOIN amigable a ON a.ID = r.ID_URL ' .
                'LEFT JOIN imatges small ON small.ID = r.ID_IMG_SMALL ' .
                'LEFT JOIN imatges largeimg ON largeimg.ID = r.ID_IMG_LARGE ' .
                'LEFT JOIN informacio i ON i.CODI_CURS = r.CURS_ORIG AND i.ESTAT = 1 ' .
                'LEFT JOIN amigable ca ON ca.ID = i.ID_AMIGABLE ' .
                'LEFT JOIN imatges ci ON ci.ID = i.ID_IMG_SMALL ' .
                'WHERE r.ESTAT = 1 ';
            $sql .= $path === null ? 'ORDER BY r.TITOL LIMIT 101' : 'AND a.URL = ? LIMIT 2';
            $stmt = $db->prepare($sql);
            if (!$stmt) throw new RuntimeException('WEB_TASTETS_QUERY_NOT_PREPARED');
            if ($path !== null) {
                $stmt->bind_param('s', $path);
            }
            $stmt->execute();
            $stmt->store_result();
            if ($stmt->num_rows > ($path === null ? 100 : 1)) {
                throw new RuntimeException('WEB_TASTETS_ROWS_EXCESSIVE');
            }
            $stmt->bind_result(
                $title, $url, $short, $intro, $courseCode,
                $smallUrl, $smallAlt, $smallVersion,
                $largeUrl, $largeAlt, $largeVersion,
                $courseTitle, $courseUrl, $courseImageUrl, $courseImageAlt, $courseImageVersion,
                $courseShortDescription, $courseHours
            );
            $rows = [];
            while ($stmt->fetch()) {
                $rows[] = [
                    (string) $title, (string) $url, (string) $short, (string) $intro,
                    (string) $courseCode,
                    (string) $smallUrl, (string) $smallAlt, (string) $smallVersion,
                    (string) $largeUrl, (string) $largeAlt, (string) $largeVersion,
                    (string) $courseTitle, (string) $courseUrl,
                    (string) $courseImageUrl, (string) $courseImageAlt, (string) $courseImageVersion,
                    [], // index 16: nivells calculats amb readLevels()
                    (string) $courseShortDescription, (string) $courseHours,
                ];
            }
            $stmt->close();
            $stmt = null;
            if (!$rows) throw new RuntimeException('WEB_TASTETS_ROWS_MISSING');
            // Per mantenir la pàgina original no s'han de mostrar els tokens
            // SHORT_DESC/PRESENTACIO com si fossin contingut editorial.
            foreach ($rows as &$row) {
                $row[2] = self::resolveTextIds($db, $row[2]);
                $row[3] = self::resolveTextIds($db, $row[3]);
                $row[16] = self::readLevels($db, $row[4]);
                if ($path !== null) {
                    // El bloc original del curs mostrava els tutors públics.
                    // Només es consulta a la fitxa individual, mai al llistat.
                    $row[19] = self::readCourseTutors($db, $row[4]);
                }
            }
            unset($row);
            return $rows;
        } finally {
            if ($stmt !== null) $stmt->close();
            $db->desconectarBD();
        }
    }

    /** El banner és el paràmetre original id-img-tastets, no un títol CMS inventat. */
    private static function fetchBanner(): ?array
    {
        require_once PrismaWebLayout::path('ConnexioBBDD_PreparedStatment.php');
        $db = new ConnexioBBDDSTMT('READ_ONLY');
        $db->connectarBD();
        $stmt = null;
        try {
            $stmt = $db->prepare(
                "SELECT i.URL, i.ALT, i.VERSIO FROM params p " .
                "INNER JOIN imatges i ON i.ID = p.VALOR " .
                "WHERE p.TIPUS = 'id-img-tastets' " .
                "AND p.DATAI <= CURRENT_TIMESTAMP AND (p.DATAF IS NULL OR CURRENT_TIMESTAMP <= p.DATAF) " .
                "ORDER BY p.DATAI DESC LIMIT 1"
            );
            if (!$stmt) return null;
            $stmt->execute();
            $stmt->bind_result($url, $alt, $version);
            return $stmt->fetch() ? [(string) $url, (string) $alt, (string) $version] : null;
        } catch (Throwable $error) {
            error_log('WEB_TASTETS_BANNER_READ_FAILED: ' . get_class($error));
            return null;
        } finally {
            if ($stmt !== null) $stmt->close();
            $db->desconectarBD();
        }
    }

    private static function resolveTextIds(ConnexioBBDDSTMT $db, string $refs): array
    {
        if ($refs === '' || strlen($refs) > 2000) return [];
        static $cache = [];
        $values = [];
        foreach (array_slice(explode('|', $refs), 0, 12) as $reference) {
            $reference = trim($reference);
            if ($reference === '' || strlen($reference) > 160) continue;
            if (array_key_exists($reference, $cache)) {
                if ($cache[$reference] !== '') $values[] = $cache[$reference];
                continue;
            }
            $stmt = null;
            try {
                $stmt = $db->prepare(
                    'SELECT DESCRIPCIO FROM textos WHERE NOM = ? ' .
                    'AND DATAI <= CURRENT_TIME AND (DATAF IS NULL OR CURRENT_TIME <= DATAF) ' .
                    'ORDER BY DATAI LIMIT 1'
                );
                if (!$stmt) continue;
                $stmt->bind_param('s', $reference);
                $stmt->execute();
                $stmt->bind_result($description);
                $cache[$reference] = '';
                if ($stmt->fetch() && trim((string) $description) !== '') {
                    $cache[$reference] = mb_substr((string) $description, 0, 4500, 'UTF-8');
                    $values[] = $cache[$reference];
                }
            } catch (Throwable $error) {
                // Degradació només dels textos durant la migració; no filtrar IDs en cru.
                error_log('WEB_TASTETS_TEXT_READ_FAILED: ' . get_class($error));
                return $values;
            } finally {
                if ($stmt !== null) $stmt->close();
            }
        }
        return $values;
    }

    /** El camp filtrat ID_NIVELL porta IDs separats per | en el model original. */
    private static function readLevels(ConnexioBBDDSTMT $db, string $courseCode): array
    {
        if ($courseCode === '' || strlen($courseCode) > 80) return [];
        static $cache = [];
        if (array_key_exists($courseCode, $cache)) return $cache[$courseCode];
        $stmt = null;
        try {
            $stmt = $db->prepare(
                'SELECT f.ID_NIVELL FROM informacio i INNER JOIN filtres f ON f.ID_INFO = i.ID ' .
                'WHERE i.CODI_CURS = ? AND i.ESTAT = 1 ' .
                'AND f.DATAI <= CURRENT_TIME AND (f.DATAF IS NULL OR CURRENT_TIME <= f.DATAF) ' .
                'ORDER BY f.DATAI DESC LIMIT 1'
            );
            if (!$stmt) return [];
            $stmt->bind_param('s', $courseCode);
            $stmt->execute();
            $stmt->bind_result($ids);
            $found = $stmt->fetch();
            $stmt->close();
            $stmt = null;
            if (!$found) return [];
            $values = [];
            foreach (array_slice(explode('|', (string) $ids), 0, 6) as $id) {
                if (!preg_match('~^[0-9]{1,9}$~D', trim($id))) continue;
                $level = $db->prepare('SELECT NOM_INFO FROM nivells WHERE ID = ? LIMIT 1');
                if (!$level) continue;
                try {
                    $id = (int) trim($id);
                    $level->bind_param('i', $id);
                    $level->execute();
                    $level->bind_result($label);
                    if ($level->fetch() && trim((string) $label) !== '') {
                        $values[] = (string) $label;
                    }
                } finally {
                    $level->close();
                }
            }
            return $cache[$courseCode] = $values;
        } catch (Throwable $error) {
            // La font de nivells és opcional durant la migració de filtres:
            // no impedir la renderització de la fitxa i les imatges.
            error_log('WEB_TASTETS_LEVEL_READ_FAILED: ' . get_class($error));
            return [];
        } finally {
            if ($stmt !== null) $stmt->close();
        }
    }

    /**
     * Reprodueix el selector de tutors d'original/web/Curs.php sense fer
     * consultes per cada targeta i sense dependències PHP addicionals.
     */
    private static function readCourseTutors(ConnexioBBDDSTMT $db, string $code): array
    {
        if ($code === '' || strlen($code) > 80) return [];
        $stmt = null;
        try {
            $stmt = $db->prepare(
                "SELECT p.NOM, p.COGNOMS, COALESCE(a.URL, '') " .
                'FROM honoraris h INNER JOIN personal p ON p.DNI = h.DNI_TUTOR ' .
                'LEFT JOIN amigable a ON a.ID = p.ID_URL ' .
                "WHERE h.CURS = ? AND h.ESTAT = 1 AND h.PERFIL = 'tutor' " .
                'AND h.DNI_TUTOR REGEXP ? ORDER BY h.ORDRE_TUTOR LIMIT 9'
            );
            if (!$stmt) return [];
            $allowed = '^[0123456789XYZ]';
            $stmt->bind_param('ss', $code, $allowed);
            $stmt->execute();
            $stmt->store_result();
            if ($stmt->num_rows > 8) return [];
            $stmt->bind_result($first, $surname, $url);
            $result = [];
            $seen = [];
            while ($stmt->fetch()) {
                $name = trim((string) $first . ' ' . (string) $surname);
                if ($name === '' || strlen($name) > 240 || isset($seen[$name])) continue;
                $seen[$name] = true;
                $localUrl = trim((string) $url);
                if (preg_match('~^/[a-z0-9][a-z0-9/_-]{0,180}$~iD', $localUrl) !== 1
                    || str_contains($localUrl, '..')) {
                    $localUrl = '';
                }
                $result[] = [$name, $localUrl];
            }
            return $result;
        } catch (Throwable $error) {
            error_log('WEB_TASTETS_TUTORS_READ_FAILED: ' . get_class($error));
            return [];
        } finally {
            if ($stmt !== null) $stmt->close();
        }
    }

    private static function validatedRow(array $row): array
    {
        if (!in_array(count($row), [2, 17, 19, 20], true)
            || !is_string($row[0]) || !is_string($row[1])
            || trim($row[0]) === '' || strlen($row[0]) > 400
            || preg_match('~^/tastets/[a-z0-9][a-z0-9-]{1,99}$~D', $row[1]) !== 1) {
            throw new RuntimeException('WEB_TASTETS_INVALID_ROW');
        }
        $out = [
            'title' => $row[0], 'url' => $row[1],
            'short' => [], 'intro' => [], 'levels' => [],
            'small_image' => null, 'large_image' => null,
            'course_title' => '', 'course_url' => '',
            'course_image' => null, 'course_description' => '', 'course_hours' => '',
            'course_code' => '', 'course_tutors' => [],
        ];
        if (count($row) >= 17) {
            foreach ([2 => 'short', 3 => 'intro', 16 => 'levels'] as $index => $key) {
                if (!is_array($row[$index]) || count($row[$index]) > 12) {
                    throw new RuntimeException('WEB_TASTETS_INVALID_TEXT');
                }
                foreach ($row[$index] as $text) {
                    if (!is_string($text) || strlen($text) > 18000) {
                        throw new RuntimeException('WEB_TASTETS_INVALID_TEXT');
                    }
                }
                $out[$key] = $row[$index];
            }
            $out['small_image'] = [(string) $row[5], (string) $row[6], (string) $row[7]];
            $out['large_image'] = [(string) $row[8], (string) $row[9], (string) $row[10]];
            $out['course_title'] = (string) $row[11];
            $out['course_url'] = (string) $row[12];
            $out['course_image'] = [(string) $row[13], (string) $row[14], (string) $row[15]];
            $out['course_code'] = (string) $row[4];
            if (count($row) >= 19) {
                if (!is_string($row[17]) || !is_string($row[18]) || strlen($row[17]) > 100000) {
                    throw new RuntimeException('WEB_TASTETS_INVALID_COURSE_DATA');
                }
                $out['course_description'] = $row[17];
                $out['course_hours'] = $row[18];
            }
            if (count($row) === 20) {
                if (!is_array($row[19]) || count($row[19]) > 8) {
                    throw new RuntimeException('WEB_TASTETS_INVALID_TUTORS');
                }
                foreach ($row[19] as $tutor) {
                    if (!is_array($tutor) || count($tutor) !== 2 ||
                        !is_string($tutor[0]) || !is_string($tutor[1]) ||
                        strlen($tutor[0]) > 240 || strlen($tutor[1]) > 220) {
                        throw new RuntimeException('WEB_TASTETS_INVALID_TUTOR');
                    }
                    $out['course_tutors'][] = ['name' => $tutor[0], 'url' => $tutor[1]];
                }
            }
        }
        return $out;
    }

    public static function renderList(array $rows, ?array $banner = null, bool $production = false): string
    {
        if (!$rows || count($rows) > 100) throw new RuntimeException('WEB_TASTETS_INVALID_LIST');
        $seen = [];
        $normalized = [];
        foreach ($rows as $row) {
            if (!is_array($row)) throw new RuntimeException('WEB_TASTETS_INVALID_ROW');
            $item = self::validatedRow($row);
            if (isset($seen[$item['url']])) throw new RuntimeException('WEB_TASTETS_DUPLICATE_URL');
            $seen[$item['url']] = true;
            $normalized[] = $item;
        }
        return PublicTastetsOriginalLayout::listing($normalized, $banner, $production);
    }

    public static function renderDetail(array $row, bool $production = false): string
    {
        return PublicTastetsOriginalLayout::detail(self::validatedRow($row), $production);
    }

    private static function fail(int $status, string $reason): never
    {
        http_response_code($status);
        header('Content-Type: text/plain; charset=UTF-8');
        echo $reason;
        exit;
    }
}
