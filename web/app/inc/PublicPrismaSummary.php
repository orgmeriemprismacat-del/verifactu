<?php
declare(strict_types=1);

require_once __DIR__ . '/../PrismaWebLayout.php';

/**
 * Single, read-only summary model + renderer for WEB-DEV courses, CDD and packs.
 * Legacy production remains on Curs::crearTastet / Pack::crearTastet.
 * No price/discount/registration assertions without the transactional authority.
 */
final class PublicPrismaSummary
{
    public static function assertAllowed(string $scope = 'catalog'): void
    {
        if (!in_array($scope, ['catalog', 'cdd', 'profile', 'tastet'], true)) {
            throw new RuntimeException('WEB_SUMMARY_INVALID_SCOPE', 400);
        }
        // Profile previews are gated by the same DEV-only flag as their
        // listing; they do not require activating the separate catalog.
        $flag = $scope === 'profile'
            ? 'WEB_PROFILES_READ_ONLY_ENABLED'
            : ($scope === 'tastet' ? 'WEB_TASTETS_READ_ONLY_ENABLED'
                : 'WEB_CATALOG_READ_ONLY_ENABLED');
        if (getenv('SIF_ENV') !== 'development'
            || strtolower((string) ($_SERVER['HTTP_HOST'] ?? '')) !== 'web-dev.prisma.cat'
            || getenv($flag) !== '1') {
            throw new RuntimeException('WEB_SUMMARY_NOT_READY', 503);
        }
    }

    public static function request(): array
    {
        if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'GET') {
            throw new RuntimeException('METHOD_NOT_ALLOWED', 405);
        }
        $code = $_GET['codi'] ?? null;
        $type = $_GET['tipus'] ?? '0';
        $scope = $_GET['scope'] ?? 'catalog';
        if (!is_string($code) || !is_string($type) || !is_string($scope)
            || !in_array($type, ['0', '1'], true)
            || !in_array($scope, ['catalog', 'cdd', 'profile', 'tastet'], true)
            || preg_match('/^[a-zA-Z0-9_-]{1,32}$/D', $code) !== 1
            || ($type === '1' && preg_match('/^[1-9][0-9]{0,9}$/D', $code) !== 1)
            || (in_array($scope, ['cdd', 'profile', 'tastet'], true) && $type !== '0')) {
            throw new RuntimeException('WEB_SUMMARY_INVALID_REQUEST', 400);
        }
        // Legacy jQuery callers use cache:false, which adds a numeric "_" query
        // parameter. It is not domain input: accept only that cache-buster while
        // retaining the strict allowlist and all DEV/visibility gates.
        $allowed = ['codi', 'tipus', 'scope', 'dispositiu', '_'];
        foreach (array_keys($_GET) as $parameter) {
            if (!in_array($parameter, $allowed, true)) {
                throw new RuntimeException('WEB_SUMMARY_INVALID_REQUEST', 400);
            }
        }
        if (array_key_exists('_', $_GET)
            && (!is_string($_GET['_'])
                || preg_match('/^[0-9]{1,20}$/D', $_GET['_']) !== 1)) {
            throw new RuntimeException('WEB_SUMMARY_INVALID_REQUEST', 400);
        }
        self::assertAllowed($scope);
        return [$type === '1' ? 'pack' : 'course', $code, $scope];
    }

    public static function respondHtml(): never
    {
        self::headers('text/html');
        try {
            [$kind, $code, $scope] = self::request();
            $model = self::load($kind, $code, $scope);
            echo self::renderHtml($model, $code);
        } catch (Throwable $error) {
            self::fail($error);
        }
        exit;
    }

    /** Compatibility for cached CDD JS: same model, never a second CDD query. */
    public static function respondLegacyJson(): never
    {
        self::headers('application/json');
        try {
            self::assertAllowed();
            if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'GET') {
                throw new RuntimeException('METHOD_NOT_ALLOWED', 405);
            }
            $code = $_GET['codi'] ?? null;
            if (!is_string($code) || preg_match('/^[a-zA-Z0-9_-]{1,32}$/D', $code) !== 1
                || count($_GET) !== 1) {
                throw new RuntimeException('WEB_SUMMARY_INVALID_REQUEST', 400);
            }
            $model = self::load('course', $code, 'cdd');
            echo json_encode([
                'title' => $model['title'],
                'description' => trim(strip_tags($model['descriptionHtml'])),
                'videoId' => $model['videoId'],
            ], JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR);
        } catch (Throwable $error) {
            self::fail($error, true);
        }
        exit;
    }

    private static function headers(string $contentType): void
    {
        header('Content-Type: ' . $contentType . '; charset=UTF-8');
        header('Cache-Control: private, no-store, max-age=0');
        header('X-Content-Type-Options: nosniff');
        header('X-Robots-Tag: noindex, nofollow, noarchive');
        header('Referrer-Policy: no-referrer');
    }

    private static function fail(Throwable $e, bool $json = false): never
    {
        $status = in_array($e->getCode(), [400, 404, 405, 503], true)
            ? $e->getCode() : 503;
        // Make WEB-DEV failures diagnosable without disclosing SQL messages,
        // stack traces, host paths or any personal information to the browser.
        $reason = preg_match('/^WEB_SUMMARY_[A-Z0-9_]{2,90}$/D', $e->getMessage()) === 1
            ? $e->getMessage() : 'WEB_SUMMARY_UNAVAILABLE';
        error_log('WEB_SUMMARY_READ_FAILED: ' . $reason . ' ' . get_class($e) . ' ' . $status);
        http_response_code($status);
        if (strtolower((string) ($_SERVER['HTTP_HOST'] ?? '')) === 'web-dev.prisma.cat') {
            header('X-Prisma-Summary-Diagnostic: ' . $reason);
        }
        if ($status === 405) header('Allow: GET');
        $message = $status === 503 ? 'WEB_SUMMARY_UNAVAILABLE' : $e->getMessage();
        if ($json) {
            echo json_encode(['error' => $message], JSON_THROW_ON_ERROR);
        } else {
            echo '<p role="alert">' . self::escape($message) . '</p>';
        }
        exit;
    }

    public static function load(string $kind, string $code, string $scope = 'catalog'): array
    {
        if (!in_array($kind, ['course', 'pack'], true)
            || !in_array($scope, ['catalog', 'cdd', 'profile', 'tastet'], true)
            || ($kind === 'pack' && $scope !== 'catalog')) {
            throw new InvalidArgumentException('WEB_SUMMARY_KIND_INVALID');
        }
        require_once PrismaWebLayout::path('ConnexioBBDD_PreparedStatment.php');
        $db = new ConnexioBBDDSTMT();
        $db->connectarBD();
        try {
            return $kind === 'course'
                ? self::readCourse($db, $code, $scope)
                : self::readPack($db, $code);
        } finally {
            $db->desconectarBD();
        }
    }

    private static function years(): array
    {
        $now = new DateTimeImmutable('now', new DateTimeZone('Europe/Madrid'));
        $y = (int) $now->format('Y');
        if ((int) $now->format('n') < 6) $y--;
        return [$y . '/' . ($y + 1), ($y - 1) . '/' . $y];
    }

    /**
     * The original professional-profiles listing is not limited to a currently
     * open edition. Validate the exact approved or explicitly pending source
     * before looking up a read-only course summary.
     */
    private static function assertProfileEligibility(
        ConnexioBBDDSTMT $db, string $code, string $current, string $previous
    ): void {
        $stmt = $db->prepare(
            'SELECT 1 FROM perfils p ' .
            'JOIN perfils_list pl ON pl.ID=p.ID_PERFIL ' .
            'WHERE p.CODI=? AND ' .
            'p.CURS_ESCOLAR IN (?,?) LIMIT 1'
        );
        if (!$stmt) throw new RuntimeException('WEB_SUMMARY_PROFILE_PREPARE_FAILED');
        try {
            $stmt->bind_param('sss', $code, $current, $previous);
            $stmt->execute();
            $stmt->store_result();
            if ($stmt->num_rows > 0) return;
        } finally {
            $stmt->close();
        }

        // A pending profile must correspond to a real published current-year
        // edition and a registered pending profile ID; never synthesize approval.
        $stmt = $db->prepare(
            'SELECT 1 FROM informacio i ' .
            'JOIN curs c ON c.CURS=i.CODI_CURS ' .
            'JOIN perfils_list pl ON FIND_IN_SET(CAST(pl.ID AS CHAR), ' .
            "REPLACE(COALESCE(i.ID_PERFILS_PENDENT,''), '|', ',')) > 0 " .
            "WHERE i.CODI_CURS=? AND i.ESTAT=1 AND i.TIPUS_CURS='N' " .
            " AND c.CURS_ESCOLAR=? AND c.PUBLIC=1 AND c.ESTAT NOT IN ('0','P') " .
            'AND NOT EXISTS (SELECT 1 FROM perfils p ' .
            'WHERE p.CODI=c.CURS AND p.HORES=c.HORES ' .
            'AND p.CURS_ESCOLAR=c.CURS_ESCOLAR AND p.CODI_GTAF=c.GTAF ' .
            'AND p.ID_PERFIL=pl.ID) LIMIT 1'
        );
        if (!$stmt) throw new RuntimeException('WEB_SUMMARY_PROFILE_PENDING_PREPARE_FAILED');
        try {
            $stmt->bind_param('ss', $code, $current);
            $stmt->execute();
            $stmt->store_result();
            if ($stmt->num_rows > 0) return;
        } finally {
            $stmt->close();
        }
        throw new RuntimeException('WEB_SUMMARY_NOT_FOUND', 404);
    }

    /** Only publicly listed courses, never a record selected by code alone. */
    private static function readCourse(ConnexioBBDDSTMT $db, string $code, string $scope): array
    {
        [$current, $previous] = self::years();
        if ($scope === 'profile') {
            self::assertProfileEligibility($db, $code, $current, $previous);
        }
        if ($scope === 'tastet') {
            // Tastet actiu que identifica explícitament aquest curs públic.
            $filter = "EXISTS (SELECT 1 FROM reptes r " .
                "WHERE r.CURS_ORIG=i.CODI_CURS AND r.ESTAT=1) " .
                "AND EXISTS (SELECT 1 FROM curs c " .
                "WHERE c.CURS=i.CODI_CURS AND c.PUBLIC=1 AND c.ESTAT!='0')";
        } elseif ($scope === 'profile') {
            $filter = "i.TIPUS_CURS='N'";
        } else {
            $filter = "EXISTS (SELECT 1 FROM curs c WHERE c.CURS=i.CODI_CURS AND c.PUBLIC=1 " .
                "AND c.ESTAT='1'" .
                ($scope === 'cdd' ? " AND c.CDD<>0 AND c.CURS_ESCOLAR IN (?,?)" : "") . ")";
        }
        $stmt = $db->prepare(
            "SELECT i.ID, i.TITOL, COALESCE(i.SHORT_DESC,''), i.ID_VIDEO, a.URL," .
            " COALESCE(NULLIF(imgLarge.URL,''), imgProfile.URL, '')," .
            " COALESCE(NULLIF(imgLarge.ALT,''), imgProfile.ALT, '') " .
            "FROM informacio i INNER JOIN amigable a ON a.ID=i.ID_AMIGABLE " .
            "LEFT JOIN imatges imgLarge ON imgLarge.ID=i.ID_IMG_LARGE " .
            "LEFT JOIN imatges imgProfile ON imgProfile.ID=i.ID_IMG_PERFIL " .
            // Some migrated historical courses can have more than one
            // active information row for the same code. The public catalog
            // already groups these by course; the preview must select one
            // deterministically rather than returning a misleading 404.
            "WHERE i.CODI_CURS=? AND i.ESTAT=1 AND " . $filter .
            " ORDER BY i.ID DESC LIMIT 1"
        );
        if (!$stmt) throw new RuntimeException('WEB_SUMMARY_QUERY_UNAVAILABLE');
        try {
            if ($scope === 'cdd') $stmt->bind_param('sss', $code, $current, $previous);
            else $stmt->bind_param('s', $code);
            $stmt->execute();
            $stmt->store_result();
            if ($stmt->num_rows !== 1) throw new RuntimeException('WEB_SUMMARY_NOT_FOUND', 404);
            $stmt->bind_result($infoId, $title, $desc, $videoId, $url, $image, $alt);
            if (!$stmt->fetch()) throw new RuntimeException('WEB_SUMMARY_NOT_FOUND', 404);
        } finally {
            $stmt->close();
        }
        $url = self::localLink((string) $url, 'course');
        if ($url === null) throw new RuntimeException('WEB_SUMMARY_LINK_UNAVAILABLE', 404);
        $model = self::emptyModel('course', (string) $title, (string) $desc, $url,
            (string) $image, (string) $alt);
        $model['code'] = $code;
        $model['videoId'] = self::readVideo($db, $videoId);
        if ($model['videoId'] !== '') {
            // The original Video::mostrarVideoTastet uses videos.CARATULA,
            // which can differ from the large course image.
            $poster = self::readVideoPoster($db, $videoId);
            if ($poster !== '') $model['image'] = $poster;
        }
        $metrics = "SELECT MIN(c.HORES), MAX(c.HORES), MIN(c.CDD), MAX(c.CDD) FROM curs c " .
            "WHERE c.CURS=? AND c.PUBLIC=1 " .
            ($scope === 'profile'
                ? "AND c.ESTAT NOT IN ('0','P') AND c.CURS_ESCOLAR IN (?,?)"
                : ($scope === 'tastet' ? "AND c.ESTAT!='0'"
                    : "AND c.ESTAT='1'" .
                        ($scope === 'cdd' ? " AND c.CDD<>0 AND c.CURS_ESCOLAR IN (?,?)" : "")));
        $stmt = $db->prepare($metrics);
        if (!$stmt) throw new RuntimeException('WEB_SUMMARY_METRICS_UNAVAILABLE');
        $cddLookupId = null;
        try {
            if ($scope === 'cdd' || $scope === 'profile') $stmt->bind_param('sss', $code, $current, $previous);
            else $stmt->bind_param('s', $code);
            $stmt->execute();
            $stmt->store_result();
            $stmt->bind_result($hoursMin, $hoursMax, $cddMin, $cddMax);
            if ($stmt->fetch()) {
                $model['hours'] = self::duration($hoursMin, $hoursMax);
                if ($cddMin !== null && (string) $cddMin === (string) $cddMax
                    && (int) $cddMin > 0) {
                    $cddLookupId = (string) $cddMin;
                }
            }
        } finally {
            // Never run an optional query against an unconsumed mysqli result.
            $stmt->close();
        }
        if ($cddLookupId !== null) {
            $model['cdd'] = self::optionalName($db,
                'SELECT NOM_CURT FROM acredit_cdd WHERE ID_CDD=? LIMIT 2',
                $cddLookupId);
        }
        $model['levels'] = self::readLevels($db, (int) $infoId);
        $model['profiles'] = self::readProfiles($db, $code, $current, $previous);
        return $model;
    }

    /** Packs use the same summary shape, but must have public constituent courses. */
    private static function readPack(ConnexioBBDDSTMT $db, string $code): array
    {
        $stmt = $db->prepare(
            "SELECT p.TITOL, COALESCE(p.SHORT_DESC,''), a.URL, " .
            "COALESCE(im.URL,''), COALESCE(im.ALT,'') " .
            "FROM info_pack p INNER JOIN amigable a ON a.ID=p.ID_URL " .
            "LEFT JOIN imatges im ON im.ID=p.ID_IMG_LARGE " .
            "WHERE p.ID_PACK=? AND p.ESTAT=1 AND EXISTS (" .
            "SELECT 1 FROM packs k INNER JOIN curs c ON c.ID_CURS=k.ID_CURS " .
            "WHERE k.ID_PACK=p.ID_PACK AND k.PUBLIC=1 AND c.PUBLIC=1 " .
            "AND c.ESTAT!='0') LIMIT 2"
        );
        if (!$stmt) throw new RuntimeException('WEB_SUMMARY_PACK_QUERY_UNAVAILABLE');
        try {
            $stmt->bind_param('s', $code);
            $stmt->execute();
            $stmt->store_result();
            if ($stmt->num_rows !== 1) throw new RuntimeException('WEB_SUMMARY_NOT_FOUND', 404);
            $stmt->bind_result($title, $desc, $url, $image, $alt);
            if (!$stmt->fetch()) throw new RuntimeException('WEB_SUMMARY_NOT_FOUND', 404);
        } finally {
            $stmt->close();
        }
        $url = self::localLink((string) $url, 'pack');
        if ($url === null) throw new RuntimeException('WEB_SUMMARY_LINK_UNAVAILABLE', 404);
        $model = self::emptyModel('pack', (string) $title, (string) $desc, $url,
            (string) $image, (string) $alt);
        $model['code'] = $code;
        // The original pack has separate hours for each included course.
        $stmt = $db->prepare(
            "SELECT DISTINCT c.HORES FROM packs k INNER JOIN curs c " .
            "ON c.ID_CURS=k.ID_CURS WHERE k.ID_PACK=? AND k.PUBLIC=1 AND " .
            "c.PUBLIC=1 AND c.ESTAT!='0' ORDER BY c.HORES LIMIT 12"
        );
        if ($stmt) {
            try {
                $stmt->bind_param('s', $code);
                $stmt->execute();
                $stmt->bind_result($hours);
                $parts = [];
                while ($stmt->fetch()) {
                    if (is_numeric($hours) && (float) $hours > 0 && (float) $hours <= 1000) {
                        $parts[] = (string) (float) $hours . ' h';
                    }
                }
                $model['hours'] = implode(' · ', $parts);
            } finally {
                $stmt->close();
            }
        }
        // Keep pack contents visible without assuming any price or checkout state.
        $stmt = null;
        try {
            $stmt = $db->prepare(
                "SELECT DISTINCT i.TITOL, c.HORES FROM packs k " .
                "INNER JOIN curs c ON c.ID_CURS=k.ID_CURS " .
                "INNER JOIN informacio i ON i.CODI_CURS=c.CURS AND i.ESTAT=1 " .
                "WHERE k.ID_PACK=? AND k.PUBLIC=1 AND c.PUBLIC=1 " .
                "AND c.ESTAT!='0' ORDER BY i.TITOL LIMIT 31"
            );
            if ($stmt) {
                $stmt->bind_param('s', $code);
                $stmt->execute();
                $stmt->store_result();
                if ($stmt->num_rows <= 30) {
                    $stmt->bind_result($name, $hours);
                    while ($stmt->fetch()) {
                        $name = trim((string) $name);
                        if ($name !== '' && strlen($name) <= 400) {
                            $model['items'][] = [$name, self::duration($hours, $hours)];
                        }
                    }
                }
            }
        } catch (Throwable $error) {
            error_log('WEB_SUMMARY_PACK_ITEMS_UNAVAILABLE: ' . get_class($error));
        } finally {
            if ($stmt instanceof mysqli_stmt) $stmt->close();
        }
        return $model;
    }

    private static function emptyModel(
        string $kind, string $title, string $rawDescription,
        string $url, string $image, string $alt
    ): array {
        return [
            'kind' => $kind,
            'code' => '',
            'title' => $title,
            'descriptionHtml' => self::safeDescription($rawDescription),
            'url' => $url,
            'image' => self::localImage($image),
            'alt' => $alt,
            'videoId' => '',
            'hours' => '',
            'levels' => [],
            'profiles' => [],
            'items' => [],
            'cdd' => '',
            // Price and enrollment require price/date/discount and PAY authority.
            // Never synthesize them from a single legacy price column.
        ];
    }

    private static function readVideo(ConnexioBBDDSTMT $db, mixed $id): string
    {
        if (!is_numeric($id) || (int) $id < 1) return '';
        $stmt = null;
        try {
            $stmt = $db->prepare('SELECT CODI FROM videos WHERE ID=? LIMIT 2');
            if (!$stmt) return '';
            $id = (int) $id;
            $stmt->bind_param('i', $id);
            $stmt->execute();
            $stmt->store_result();
            if ($stmt->num_rows !== 1) return '';
            $stmt->bind_result($code);
            if (!$stmt->fetch()) return '';
            return preg_match('/^[a-zA-Z0-9_-]{11}$/D', (string) $code) === 1
                ? (string) $code : '';
        } catch (Throwable $error) {
            error_log('WEB_SUMMARY_VIDEO_UNAVAILABLE: ' . get_class($error));
            return '';
        } finally {
            if ($stmt instanceof mysqli_stmt) $stmt->close();
        }
    }

    private static function readVideoPoster(ConnexioBBDDSTMT $db, mixed $id): string
    {
        if (!is_numeric($id) || (int) $id < 1) return '';
        $stmt = null;
        try {
            $stmt = $db->prepare(
                "SELECT COALESCE(im.URL,'') FROM videos v " .
                "LEFT JOIN imatges im ON im.ID=v.CARATULA WHERE v.ID=? LIMIT 2"
            );
            if (!$stmt) return '';
            $id = (int) $id;
            $stmt->bind_param('i', $id);
            $stmt->execute();
            $stmt->store_result();
            if ($stmt->num_rows !== 1) return '';
            $stmt->bind_result($path);
            return $stmt->fetch() ? self::localImage((string) $path) : '';
        } catch (Throwable $error) {
            // The CARATULA column may be absent until the optional migration.
            return '';
        } finally {
            if ($stmt instanceof mysqli_stmt) $stmt->close();
        }
    }

    /** Missing optional reference tables must not break a visible public course. */
    private static function optionalName(ConnexioBBDDSTMT $db, string $sql, string $id): string
    {
        $stmt = null;
        try {
            $stmt = $db->prepare($sql);
            if (!$stmt) return '';
            $stmt->bind_param('s', $id);
            $stmt->execute();
            $stmt->store_result();
            if ($stmt->num_rows !== 1) return '';
            $stmt->bind_result($value);
            if (!$stmt->fetch()) return '';
            return strlen((string) $value) <= 180 ? trim((string) $value) : '';
        } catch (Throwable $error) {
            error_log('WEB_SUMMARY_OPTIONAL_NAME_UNAVAILABLE: ' . get_class($error));
            return '';
        } finally {
            if ($stmt instanceof mysqli_stmt) $stmt->close();
        }
    }

    private static function readLevels(ConnexioBBDDSTMT $db, int $infoId): array
    {
        $stmt = null;
        try {
            $stmt = $db->prepare('SELECT ID_NIVELL FROM filtres WHERE ID_INFO=? LIMIT 2');
            if (!$stmt) return [];
            $stmt->bind_param('i', $infoId);
            $stmt->execute();
            $stmt->store_result();
            if ($stmt->num_rows !== 1) return [];
            $stmt->bind_result($ids);
            if (!$stmt->fetch()) return [];
        } catch (Throwable $error) {
            return [];
        } finally {
            if ($stmt instanceof mysqli_stmt) $stmt->close();
        }
        $ids = array_values(array_unique(array_filter(explode('|', (string) $ids),
            static fn(string $id): bool => preg_match('/^[0-9]{1,8}$/D', $id) === 1)));
        if (!$ids || count($ids) > 12) return [];
        $levels = [];
        foreach ($ids as $id) {
            $name = self::optionalName($db,
                'SELECT NOM FROM nivells WHERE ID=? LIMIT 2', $id);
            if ($name !== '') $levels[] = $name;
        }
        return $levels;
    }

    private static function readProfiles(
        ConnexioBBDDSTMT $db, string $code, string $current, string $previous
    ): array {
        $stmt = null;
        $profiles = [];
        try {
            $stmt = $db->prepare(
                "SELECT DISTINCT pl.NCURT FROM perfils p " .
                "INNER JOIN perfils_list pl ON pl.ID=p.ID_PERFIL " .
                "WHERE p.CODI=? AND p.CURS_ESCOLAR IN (?,?) LIMIT 13"
            );
            if (!$stmt) return [];
            $stmt->bind_param('sss', $code, $current, $previous);
            $stmt->execute();
            $stmt->store_result();
            if ($stmt->num_rows > 12) return [];
            $stmt->bind_result($name);
            while ($stmt->fetch()) {
                if (trim((string) $name) !== '' && strlen((string) $name) <= 180) {
                    $profiles[] = trim((string) $name);
                }
            }
        } catch (Throwable $error) {
            return [];
        } finally {
            if ($stmt instanceof mysqli_stmt) $stmt->close();
        }
        return $profiles;
    }

    private static function duration(mixed $min, mixed $max): string
    {
        if (!is_numeric($min) || !is_numeric($max)) return '';
        $min = (float) $min;
        $max = (float) $max;
        if ($min <= 0 || $max < $min || $max > 1000) return '';
        return ($min === $max ? (string) $min : $min . '–' . $max) . ' h';
    }

    public static function localImage(string $value): string
    {
        $value = trim($value);
        $value = preg_replace('~^https?://(?:(?:www|web-dev|web-pre)\.)?prisma\.cat(?=/)~i',
            '', $value, 1);
        if (str_starts_with($value, 'img/') || str_starts_with($value, 'img_cursos/')) {
            $value = '/' . $value;
        }
        return strlen($value) <= 350 && !str_contains($value, '..')
            && preg_match('~^/(?:img|img_cursos)/[a-zA-Z0-9_./-]+\.(?:jpe?g|png|webp|gif|avif)$~iD',
                $value) === 1 ? $value : '';
    }

    private static function localLink(string $value, string $kind): ?string
    {
        $value = trim($value);
        $value = preg_replace('~^https?://(?:(?:www|web-dev|web-pre)\.)?prisma\.cat(?=/)~i',
            '', $value, 1);
        $prefix = $kind === 'pack' ? '/packs/' : '/cursos/';
        return str_starts_with($value, $prefix)
            && !str_contains($value, '..')
            && preg_match('~^/[a-z0-9][a-z0-9/_-]{2,180}$~D', $value) === 1
            ? $value : null;
    }

    /** Keep paragraphs, lists, headings and links instead of stripping every tag. */
    public static function safeDescription(string $raw): string
    {
        if (strlen($raw) > 100000) throw new RuntimeException('WEB_SUMMARY_DESCRIPTION_TOO_LARGE');
        if (!class_exists(DOMDocument::class)) {
            // No executable content should leak even as text in this fallback.
            $raw = (string) preg_replace(
                '~<(script|style|iframe|form|object|template)\b[^>]*>.*?</\1\s*>~is',
                '', $raw
            );
            return '<p>' . nl2br(self::escape(strip_tags($raw))) . '</p>';
        }
        $dom = new DOMDocument('1.0', 'UTF-8');
        $prior = libxml_use_internal_errors(true);
        try {
            $dom->loadHTML('<?xml encoding="UTF-8"?><div id="summary-fragment-root">' .
                $raw . '</div>', LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($prior);
        }
        $root = $dom->getElementById('summary-fragment-root');
        if (!$root) return '';
        self::cleanDescriptionNode($root);
        $out = '';
        foreach ($root->childNodes as $node) $out .= $dom->saveHTML($node);
        return $out;
    }

    private static function cleanDescriptionNode(DOMNode $parent): void
    {
        $allow = ['p', 'div', 'span', 'strong', 'em', 'b', 'i', 'small',
            'br', 'ul', 'ol', 'li', 'h2', 'h3', 'h4', 'h5', 'a', 'blockquote'];
        foreach (iterator_to_array($parent->childNodes) as $child) {
            if (!$child instanceof DOMElement) {
                if ($child instanceof DOMComment) $parent->removeChild($child);
                continue;
            }
            $tag = strtolower($child->tagName);
            if (!in_array($tag, $allow, true)) {
                $parent->removeChild($child);
                continue;
            }
            $href = $tag === 'a' ? (string) $child->getAttribute('href') : '';
            if ($tag === 'a' && $href !== '') {
                $href = (string) preg_replace(
                    '~^https?://(?:(?:www|web-dev|web-pre)\.)?prisma\.cat(?=/)~i',
                    '', $href, 1
                );
            }
            foreach (iterator_to_array($child->attributes) as $attr) {
                $child->removeAttribute($attr->name);
            }
            if ($tag === 'a') {
                $href = trim($href);
                if (preg_match('~^/(?!/)[a-zA-Z0-9/_#?&=.,+-]*$~D', $href) === 1
                    && !str_contains($href, '..')) {
                    $child->setAttribute('href', $href);
                }
            }
            self::cleanDescriptionNode($child);
        }
    }

    /**
     * Fallback del disseny genèric si l'FTP encara no serveix prisma-resum.css.
     * Es manté aquí (un únic renderitzador) per no crear un modal propi de tastets.
     * És dins del modal perquè l'AJAX només importa .prisma-summary-modal.
     */
    private static function criticalLayoutCss(): string
    {
        return <<<'CSS'
/* Critical fallback shared by course, pack, CDD and tastet summaries.
   The HTTP stylesheet provides the complete design, but on FTP releases
   a missing/stale asset must not leave an unbounded image or clipped content. */
.prisma-summary-modal .modal-dialog{max-width:820px;width:calc(100% - 1.5rem);margin:1rem auto}
.prisma-summary-modal .modal-content{max-height:calc(100vh - 2rem);max-height:calc(100dvh - 2rem);overflow:hidden;background:var(--bg-white,#fff)}
.prisma-summary-modal .modal-body{padding:0;overflow-y:auto;overscroll-behavior:contain}
.prisma-summary-modal .summary-media{position:relative;display:flex;justify-content:center;align-items:center;overflow:hidden;background:var(--bg-body-destacat-color,#eee);min-height:150px}
.prisma-summary-modal .summary-poster{display:block;width:auto!important;max-width:100%;height:auto;max-height:300px;max-height:min(35dvh,300px);object-fit:contain}
.prisma-summary-modal .modal-close{top:.65rem;right:.75rem;z-index:20;width:36px;height:36px;border:0;border-radius:50%;background:var(--bg-white,#fff);color:var(--bg-button-close-modal,#333);cursor:pointer}
.prisma-summary-modal .summary-primary{padding:1.35rem 1.2rem;min-width:0}
.prisma-summary-modal .modal-titol-curs{display:block;font-size:1.27rem;line-height:1.55;margin:0 0 .8rem}
.prisma-summary-modal .summary-label{display:inline-flex;align-items:center;background:var(--bg-body-destacat-color,#eee);margin:0 .45rem .3rem 0;padding:.15rem .5rem;border-radius:2px;font-size:.8rem;line-height:1.4}
.prisma-summary-modal .summary-label-cdd{background:var(--bg-cdd,#7e528c);color:#fff}
.prisma-summary-modal .summary-description{line-height:1.56;overflow-wrap:break-word}
.prisma-summary-modal .summary-aside{display:flex;flex-direction:column;gap:.7rem;min-width:0;padding:1.4rem 1.1rem;background:var(--bg-body-white,#fff)}
.prisma-summary-modal .summary-course-link{display:block;text-align:center;padding:.65rem;border-radius:3px;background:var(--text-blue-link,#456eaf);color:#fff;text-decoration:none}
.prisma-summary-modal .summary-facts{margin:0;padding:0;list-style:none}
.prisma-summary-modal .summary-facts li{display:grid;grid-template-columns:1.4rem 4.5rem minmax(0,1fr);align-items:start;gap:.35rem;padding:.55rem 0;border-bottom:1px solid var(--borders,#ddd);line-height:1.45}
.prisma-summary-modal .summary-facts li:last-child{border:0}
.prisma-summary-modal .summary-fact-value{overflow-wrap:anywhere}
@media(max-width:767px){.prisma-summary-modal .modal-dialog{max-width:calc(100vw - 1rem);margin:.5rem auto}.prisma-summary-modal .modal-content{max-height:calc(100vh - 1rem);max-height:calc(100dvh - 1rem)}.prisma-summary-modal .summary-poster{max-height:min(29dvh,230px)}.prisma-summary-modal .summary-primary,.prisma-summary-modal .summary-aside{padding:1rem}.prisma-summary-modal .summary-aside{border-left:0!important;border-top:1px solid var(--borders,#ddd)}}
CSS;
    }

    /** Pure, deterministic model -> one canonical modal markup for all contexts. */
    public static function renderHtml(array $model, string $requestCode): string
    {
        if (!in_array($model['kind'] ?? null, ['course', 'pack'], true)
            || preg_match('/^[a-zA-Z0-9_-]{1,32}$/D', $requestCode) !== 1) {
            throw new RuntimeException('WEB_SUMMARY_MODEL_INVALID');
        }
        $kind = (string) $model['kind'];
        $title = self::escape((string) ($model['title'] ?? ''));
        $url = self::localLink((string) ($model['url'] ?? ''), $kind);
        if ($url === null || trim($title) === '') {
            throw new RuntimeException('WEB_SUMMARY_MODEL_INVALID');
        }
        $id = self::escape($requestCode);
        $poster = self::localImage((string) ($model['image'] ?? ''));
        $youtube = preg_match('/^[a-zA-Z0-9_-]{11}$/D',
            (string) ($model['videoId'] ?? '')) === 1
            ? (string) $model['videoId'] : '';
        $html = '<div class="veure-tastet prisma-summary-modal modal fade" id="veure_tastet_' .
            $id . '" data-summary-kind="' . $kind . '" tabindex="-1" role="dialog" ' .
            'aria-modal="true" aria-labelledby="summary-heading-' . $id . '">' .
            '<style data-prisma-summary-critical="1">' . self::criticalLayoutCss() . '</style>' .
            '<div class="modal-dialog modal-dialog-centered" role="document">' .
            '<div class="modal-content border-0"><div class="modal-body">' .
            '<button type="button" class="modal-close border-0 position-absolute" ' .
            'data-dismiss="modal" aria-label="Tanca el resum">&times;</button>' .
            '<div class="summary-media">';
        if ($poster !== '') {
            $html .= '<img class="summary-poster w-100" src="' . self::escape($poster) .
                '" alt="' . self::escape((string) (($model['alt'] ?? '') ?: 'Imatge del curs')) . '">';
        }
        if ($youtube !== '') {
            $html .= '<button type="button" class="summary-play" data-summary-video="' .
                self::escape($youtube) . '" aria-label="Reprodueix el vídeo del curs">' .
                '<i class="fas fa-play" aria-hidden="true"></i>' .
                '<span>Reprodueix el vídeo</span></button>';
        }
        $html .= '</div><div class="d-flex flex-column flex-md-row">' .
            '<div class="col-12 col-md-8 summary-primary">' .
            '<div class="modal-titol-curs border-0 font-weight-bold" id="summary-heading-' .
            $id . '">';
        $html .= '<span class="summary-label">' . ($kind === 'pack' ? 'PACK' : 'CURS') . '</span> ';
        if ((string) ($model['cdd'] ?? '') !== '') {
            $html .= '<span class="summary-label summary-label-cdd">CDD ' .
                self::escape((string) $model['cdd']) . '</span> ';
        }
        $html .= $title . '</div><div class="modal-descripcio-curta summary-description">' .
            self::safeDescription((string) ($model['descriptionHtml'] ?? '')) . '</div>';
        if ($kind === 'pack' && !empty($model['items'])) {
            $html .= '<section class="summary-included-courses"><h3>Cursos inclosos</h3><ul>';
            foreach ($model['items'] as $item) {
                if (!is_array($item) || count($item) !== 2) continue;
                $html .= '<li><span>' . self::escape((string) $item[0]) .
                    '</span>' . ((string) $item[1] !== ''
                        ? ' <small>(' . self::escape((string) $item[1]) . ')</small>'
                        : '') . '</li>';
            }
            $html .= '</ul></section>';
        }
        $html .= '</div><div class="col-12 col-md-4 summary-aside border-left">' .
            '<a class="summary-course-link" href="' . self::escape($url) . '">' .
            ($kind === 'pack' ? 'Informació del pack' : 'Informació del curs') . '</a>';
        $details = [
            ['far fa-clock', 'Durada', (string) ($model['hours'] ?? '')],
            ['fas fa-signal', 'Nivells', implode(' | ', $model['levels'] ?? [])],
            ['fas fa-tag', 'Perfils', implode(' | ', $model['profiles'] ?? [])],
        ];
        $html .= '<ul class="summary-facts">';
        foreach ($details as [$icon, $label, $value]) {
            if ($value === '') continue;
            $html .= '<li><i class="' . $icon . '" aria-hidden="true"></i>' .
                '<span class="summary-fact-label">' . $label . '</span>' .
                '<span class="summary-fact-value">' . self::escape($value) . '</span></li>';
        }
        return $html . '</ul></div></div></div></div></div></div>';
    }

    private static function escape(string $raw): string
    {
        return htmlspecialchars($raw, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}
