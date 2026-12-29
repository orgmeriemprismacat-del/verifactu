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
        if (!in_array(getenv('SIF_ENV'), ['development', 'preproduction'], true)
            || strtolower((string) ($_SERVER['HTTP_HOST'] ?? '')) !== (getenv('SIF_ENV') === 'preproduction' ? 'web-pre.prisma.cat' : 'web-dev.prisma.cat')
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
        if (strtolower((string) ($_SERVER['HTTP_HOST'] ?? '')) === (getenv('SIF_ENV') === 'preproduction' ? 'web-pre.prisma.cat' : 'web-dev.prisma.cat')) {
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
        $db = new ConnexioBBDDSTMT('READ_ONLY');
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
            "SELECT i.ID, i.TITOL, COALESCE(i.SHORT_DESC,''), i.ID_VIDEO, i.TIPUS_CURS, a.URL," .
            " COALESCE(imgLarge.URL,''), COALESCE(imgLarge.ALT,'')," .
            " COALESCE(imgProfile.URL,''), COALESCE(imgProfile.ALT,'') " .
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
            $stmt->bind_result($infoId, $title, $desc, $videoId, $courseType, $url,
                $largeImage, $largeAlt, $profileImage, $profileAlt);
            if (!$stmt->fetch()) throw new RuntimeException('WEB_SUMMARY_NOT_FOUND', 404);
        } finally {
            $stmt->close();
        }
        $url = self::localLink((string) $url, 'course');
        if ($url === null) throw new RuntimeException('WEB_SUMMARY_LINK_UNAVAILABLE', 404);
        // The original summary uses the LARGE course cover, not the small
        // profile thumbnail. Only fall back when the large cover does not
        // exist on this WEB host (partial FTP uploads are common in DEV).
        [$image, $alt] = self::courseCover([
            [(string) $largeImage, (string) $largeAlt],
            [(string) $profileImage, (string) $profileAlt],
        ]);
        $model = self::emptyModel('course', (string) $title, (string) $desc, $url,
            $image, $alt);
        $model['code'] = $code;
        $model['subsidized'] = (string) $courseType === 'S';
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
        $model['pendingProfile'] = self::hasPendingProfile($db, (int) $infoId);
        [$model['enrollmentOpen'], $model['priceLabel']] =
            self::readNextPublicEdition($db, $code, $model['subsidized']);
        return $model;
    }

    /**
     * A DB URL alone does not prove that a WEB-DEV image was uploaded.
     * Pick the exact original large cover first; use the profile image only
     * when the large file is physically absent. Never point to WWW in DEV.
     *
     * @param array<array{0:string,1:string}> $candidates
     * @return array{0:string,1:string}
     */
    private static function courseCover(array $candidates): array
    {
        foreach ($candidates as [$url, $alt]) {
            $path = self::localImage($url);
            if ($path === '') continue;
            if (is_file(PrismaWebLayout::path(ltrim($path, '/')))) {
                return [$path, $alt];
            }
        }
        return ['', ''];
    }

    /**
     * Return the original "+ info" option even when a registered pending
     * professional profile exists without a confirmed accreditation yet.
     * This is only a visibility check, never evidence of approval.
     */
    private static function hasPendingProfile(ConnexioBBDDSTMT $db, int $infoId): bool
    {
        if ($infoId < 1) return false;
        $stmt = null;
        try {
            $stmt = $db->prepare(
                "SELECT 1 FROM informacio i INNER JOIN perfils_list pl " .
                "ON FIND_IN_SET(CAST(pl.ID AS CHAR), " .
                "REPLACE(COALESCE(i.ID_PERFILS_PENDENT,''), '|', ',')) > 0 " .
                "WHERE i.ID=? AND i.ESTAT=1 LIMIT 1"
            );
            if (!$stmt) return false;
            $stmt->bind_param('i', $infoId);
            $stmt->execute();
            $stmt->store_result();
            return $stmt->num_rows > 0;
        } catch (Throwable $error) {
            error_log('WEB_SUMMARY_PENDING_PROFILE_UNAVAILABLE: ' . get_class($error));
            return false;
        } finally {
            if (($stmt instanceof mysqli_stmt || $stmt instanceof WebReadOnlyStatement)) $stmt->close();
        }
    }

    /**
     * Read the nearest future, public edition for displaying the historical
     * registration/gift controls. The destination pages enforce the actual
     * enrollment, gift and PAY rules again. Never reserve or emit here.
     *
     * @return array{0:bool,1:string} open-public-edition, indicative price
     */
    private static function readNextPublicEdition(
        ConnexioBBDDSTMT $db, string $code, bool $subsidized
    ): array {
        $stmt = null;
        try {
            $stmt = $db->prepare(
                "SELECT c.ID_PREU, c.HORES, c.MES FROM curs c " .
                "WHERE c.CURS=? AND c.PUBLIC=1 AND c.ESTAT='1' " .
                "AND c.DATAI >= CURRENT_DATE ORDER BY c.DATAI, c.ID_CURS LIMIT 1"
            );
            if (!$stmt) return [false, ''];
            $stmt->bind_param('s', $code);
            $stmt->execute();
            $stmt->store_result();
            if ($stmt->num_rows !== 1) return [false, ''];
            $stmt->bind_result($idPrice, $hours, $edition);
            if (!$stmt->fetch()) return [false, ''];
        } catch (Throwable $error) {
            error_log('WEB_SUMMARY_EDITION_PREVIEW_UNAVAILABLE: ' . get_class($error));
            return [false, ''];
        } finally {
            if (($stmt instanceof mysqli_stmt || $stmt instanceof WebReadOnlyStatement)) $stmt->close();
        }

        if ($subsidized) return [true, 'Subvencionat'];
        if (!is_numeric($idPrice) || (int) $idPrice < 1) return [true, ''];
        return [true, self::readIndicativePrice(
            $db, (int) $idPrice, $code, (string) $hours, (string) $edition
        )];
    }

    /**
     * Same published base/Alumne-PrisMa price sources as the historical
     * course summary, but no personal entitlement is presumed. The checkout
     * remains the sole authority for discounts and the actual payable amount.
     * Absent, duplicate or inconsistent tariff rows fail closed to no price.
     */
    private static function readIndicativePrice(
        ConnexioBBDDSTMT $db, int $idPrice, string $code,
        string $hours, string $edition
    ): string {
        $stmt = null;
        try {
            $stmt = $db->prepare(
                "SELECT IMPORT FROM preu WHERE ID=? AND DATAI<=CURRENT_TIMESTAMP " .
                "AND (DATAF IS NULL OR DATAF>=CURRENT_TIMESTAMP) LIMIT 2"
            );
            if (!$stmt) return '';
            $stmt->bind_param('i', $idPrice);
            $stmt->execute();
            $stmt->store_result();
            if ($stmt->num_rows !== 1) return '';
            $stmt->bind_result($amount);
            if (!$stmt->fetch()) return '';
            $base = self::publicPriceCents($amount);
            if ($base === null || $base < 1) return '';
        } catch (Throwable $error) {
            error_log('WEB_SUMMARY_BASE_PRICE_UNAVAILABLE: ' . get_class($error));
            return '';
        } finally {
            if (($stmt instanceof mysqli_stmt || $stmt instanceof WebReadOnlyStatement)) $stmt->close();
        }

        $lowest = $base;
        $stmt = null;
        try {
            $stmt = $db->prepare(
                "SELECT PREU FROM descomptes WHERE ID_PREU=? AND TIPUS=1 " .
                "AND DATAI<=CURRENT_TIMESTAMP " .
                "AND (DATAF IS NULL OR DATAF>=CURRENT_TIMESTAMP) " .
                "AND (CURS='TOTS' OR CURS=? OR CURS=?) " .
                "AND (MES='TOTS' OR MES=?) LIMIT 2"
            );
            if ($stmt) {
                $stmt->bind_param('isss', $idPrice, $code, $hours, $edition);
                $stmt->execute();
                $stmt->store_result();
                // There must be exactly one eligible public discount row,
                // otherwise no promotional amount may be advertised.
                if ($stmt->num_rows === 1) {
                    $stmt->bind_result($discount);
                    if ($stmt->fetch()) {
                        $candidate = self::publicPriceCents($discount);
                        if ($candidate !== null && $candidate > 0 && $candidate < $base) {
                            $lowest = $candidate;
                        }
                    }
                }
            }
        } catch (Throwable $error) {
            error_log('WEB_SUMMARY_OPTIONAL_PRICE_UNAVAILABLE: ' . get_class($error));
        } finally {
            if (($stmt instanceof mysqli_stmt || $stmt instanceof WebReadOnlyStatement)) $stmt->close();
        }
        return ($lowest < $base
            ? self::formatPublicPrice($lowest) . '–' : '')
            . self::formatPublicPrice($base) . ' €';
    }

    /** Strict informational formatting, without floats or browser pricing. */
    private static function publicPriceCents(mixed $amount): ?int
    {
        if (!is_string($amount) && !is_int($amount)) return null;
        if (preg_match('/^(0|[1-9][0-9]{0,6})(?:\\.([0-9]{1,2}))?$/D',
                (string) $amount, $m) !== 1) return null;
        $cents = (int) $m[1] * 100 +
            (int) str_pad($m[2] ?? '0', 2, '0', STR_PAD_RIGHT);
        return $cents > 0 && $cents <= 100000000 ? $cents : null;
    }

    private static function formatPublicPrice(int $cents): string
    {
        $euros = (string) intdiv($cents, 100);
        return $cents % 100 === 0 ? $euros
            : $euros . ',' . str_pad((string) ($cents % 100), 2, '0', STR_PAD_LEFT);
    }

    /** Build only the original same-host, publicly routed course actions. */
    private static function courseAction(string $url, string $section): string
    {
        if (!in_array($section, ['inscripcions', 'regal', 'perfils-professionals'], true)
            || preg_match('~^/cursos/([a-z0-9][a-z0-9/_-]{1,179})$~D',
                $url, $match) !== 1) return '';
        return '/' . $section . '/' . $match[1];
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
            if (($stmt instanceof mysqli_stmt || $stmt instanceof WebReadOnlyStatement)) $stmt->close();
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
            'subsidized' => false,
            'pendingProfile' => false,
            'enrollmentOpen' => false,
            'priceLabel' => '',
            // The preview tariff is informational, not the final PAY quote.
            // Do not infer personal eligibility or book a payment here.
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
            if (($stmt instanceof mysqli_stmt || $stmt instanceof WebReadOnlyStatement)) $stmt->close();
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
            if (!$stmt->fetch()) return '';
            $image = self::localImage((string) $path);
            // Mirrors Video::__resoldreCaratula(): the referenced cover
            // must actually exist on this WEB environment, otherwise the
            // large course image remains the already selected fallback.
            return $image !== '' && is_file(PrismaWebLayout::path(ltrim($image, '/')))
                ? $image : '';
        } catch (Throwable $error) {
            // The CARATULA column may be absent until the optional migration.
            return '';
        } finally {
            if (($stmt instanceof mysqli_stmt || $stmt instanceof WebReadOnlyStatement)) $stmt->close();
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
            if (($stmt instanceof mysqli_stmt || $stmt instanceof WebReadOnlyStatement)) $stmt->close();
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
            if (($stmt instanceof mysqli_stmt || $stmt instanceof WebReadOnlyStatement)) $stmt->close();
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
            if (($stmt instanceof mysqli_stmt || $stmt instanceof WebReadOnlyStatement)) $stmt->close();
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
     * Critical styling only: restore the original crearTastet() structure,
     * including the video/cover, the 8/4 fact columns and footer CTA.
     * This lives inside the AJAX modal so partial FTP deployments do not
     * replace it with the later, visually unrelated card-style preview.
     */
    private static function criticalLayoutCss(): string
    {
        return <<<'CSS'
/* Scoped backup for the historical PrisMa modal, carried in the AJAX response.
   A partial FTP release or an old cached stylesheet must not turn the
   course/pack/CDD/profile/tastet preview into a different-looking card. */
.prisma-summary-modal .modal-dialog{max-width:750px;width:calc(100% - 2rem)}
.prisma-summary-modal .modal-content{background:var(--bg-white,#fff);max-height:calc(100vh - 2rem);max-height:calc(100dvh - 2rem);overflow:hidden}
.prisma-summary-modal .modal-body{display:flex;flex-direction:column;padding:0;overflow-y:auto;overscroll-behavior:contain;min-height:0}
.prisma-summary-modal .modal-close{top:.4rem;right:.45rem;z-index:90;width:36px;height:36px;border:0;cursor:pointer;background:var(--bg-button-close-modal,#212121);color:var(--text-button-close-modal,#f1f6ff);font-size:1.67rem;line-height:1}
.prisma-summary-modal .summary-media{position:relative;width:100%;overflow:hidden;flex:0 0 auto}
.prisma-summary-modal .summary-media.has-video{height:auto;padding:0;aspect-ratio:16/9;background:#212121}
.prisma-summary-modal .summary-media.has-video .summary-poster{position:absolute;top:0;left:0;display:block;width:100%;height:100%;object-fit:contain}
.prisma-summary-modal .summary-media:not(.has-video) .summary-poster{display:block;width:100%;height:auto;object-fit:contain}
.prisma-summary-modal .summary-media .summary-play{position:absolute;top:50%;left:50%;transform:translate(-50%,-50%);width:68px;height:48px;margin:0;padding:0;background:none;border:0;z-index:63}
.prisma-summary-modal .summary-video{position:absolute;inset:0;width:100%;height:100%;border:0}
.prisma-summary-modal .summary-content{display:flex;flex-direction:row;flex-wrap:wrap;width:100%;flex:0 0 auto}
.prisma-summary-modal .summary-primary,.prisma-summary-modal .summary-aside{min-width:0;box-sizing:border-box}
.prisma-summary-modal .summary-primary{padding-left:10px;padding-right:5px}
.prisma-summary-modal .modal-titol-curs{font-size:1.2rem;line-height:27px;margin:10px 0 0 3px;color:var(--text-dark-gray,#505050)}
.prisma-summary-modal .summary-description{margin:10px 8px 10px 3px;text-align:justify;line-height:1.55;overflow-wrap:break-word;color:var(--text-gray,#6a6a6a)}
.prisma-summary-modal .summary-description p{margin:0 0 .65rem}
.prisma-summary-modal p.modal-descripcio-curta{margin:10px 8px 10px 3px}
.prisma-summary-modal .summary-aside{border-left:1px solid var(--borders,#e1e1e1);padding:0 10px;margin:10px 0}
.prisma-summary-modal .summary-facts{margin:0;padding:0 5px;list-style:none}
.prisma-summary-modal .summary-facts li{display:flex;align-items:center;gap:.25rem;line-height:30px;padding:3px 0 5px;border-bottom:1px solid var(--border-bottom-gray-extra-light,#eee);color:var(--text-gray,#6a6a6a)}
.prisma-summary-modal .summary-facts li:last-child{border:0}
.prisma-summary-modal .summary-facts li i{margin-right:5px;color:var(--text-gray,#6a6a6a)}
.prisma-summary-modal .summary-fact-label{flex:1 1 auto;min-width:0}
.prisma-summary-modal .summary-fact-value{max-width:58%;text-align:right;overflow-wrap:anywhere;font-weight:500}
.prisma-summary-modal .summary-included-courses ul{list-style:disc;padding-left:1.25rem}
.prisma-summary-modal .modal-footer{padding:0;flex:0 0 auto}
.prisma-summary-modal .summary-course-link{display:block;width:100%;padding:8px;background:var(--bg-mes-info,#e8ecf5);color:var(--text-mes-info,#4668a7);text-align:center;text-decoration:none;font-size:1.13rem;line-height:1.5}
.prisma-summary-modal .summary-course-link:hover,.prisma-summary-modal .summary-course-link:focus{color:var(--text-mes-info-hover,#40619e)}
.prisma-summary-modal .summary-enroll, .prisma-summary-modal .summary-gift{display:block; flex:0 0 auto; width:100%; border-radius:2px; text-decoration:none; text-align:center; font-weight:500;}.prisma-summary-modal .summary-enroll{margin:5px 0; padding:12px 4px; font-size:1.33rem; line-height:1.4; background:var(--boto-inscripcio,#c1525b); color:#fff!important;}.prisma-summary-modal .summary-enroll:hover, .prisma-summary-modal .summary-enroll:focus{background:var(--boto-inscripcio-before,#ac4d54); color:#fff!important;}.prisma-summary-modal .summary-gift{margin:2px 0 5px; padding:3px 4px; font-size:1rem; line-height:1.5; border:1px solid var(--border-bottom-gray-extra-light,#eee); background:var(--bg-mes-info,#e8ecf5); color:var(--text-mes-info,#4668a7);}.prisma-summary-modal .summary-gift:hover, .prisma-summary-modal .summary-gift:focus{background:var(--bg-mes-info-hover,#d6dce5); color:var(--text-mes-info-hover,#40619e);}.prisma-summary-modal .summary-level-values{flex:0 1 56%; min-width:0; margin-left:auto; text-align:right;}.prisma-summary-modal .summary-level-values .niv-apartat{display:block; line-height:22px; white-space:normal;}.prisma-summary-modal .summary-levels{align-items:flex-start!important;}.prisma-summary-modal .summary-profile-link{display:inline-block; flex:0 0 auto; padding:0 6px; border:1px solid var(--border-bottom-gray-extra-light,#eee); border-radius:2px; background:var(--bg-mes-info,#e8ecf5); color:var(--text-mes-info,#4668a7); font-weight:500; line-height:28px; text-align:center; text-decoration:none;}.prisma-summary-modal .summary-profile-link:hover, .prisma-summary-modal .summary-profile-link:focus{background:var(--bg-mes-info-hover,#d6dce5); color:var(--text-mes-info-hover,#40619e);}.prisma-summary-modal .summary-fact-value a{color:var(--text-mes-info,#4668a7); text-decoration:none;}.prisma-summary-modal .summary-enroll:focus-visible, .prisma-summary-modal .summary-gift:focus-visible, .prisma-summary-modal .summary-profile-link:focus-visible{outline:3px solid var(--text-blue-link,#496baa); outline-offset:2px;}
@media(min-width:768px){.prisma-summary-modal .summary-primary{flex:0 0 66.666667%;max-width:66.666667%}.prisma-summary-modal .summary-aside{flex:0 0 33.333333%;max-width:33.333333%}.prisma-summary-modal .modal-body .summary-aside{border-left:1px solid var(--borders,#e1e1e1)!important}}
@media(max-width:767px){.prisma-summary-modal .modal-dialog{width:calc(100% - 1rem);max-width:none;margin:.5rem auto}.prisma-summary-modal .modal-content{max-height:calc(100vh - 1rem);max-height:calc(100dvh - 1rem)}.prisma-summary-modal .summary-primary,.prisma-summary-modal .summary-aside{flex:0 0 100%;max-width:100%}.prisma-summary-modal .summary-primary{padding:10px 12px}.prisma-summary-modal .summary-aside{border-left:0!important;border-top:1px solid var(--borders,#e1e1e1);margin:5px 0;padding:8px 12px}}
CSS;
    }

    /** Original PrisMa crearTastet() composition, with the unified safe model. */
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
            $id . '" data-summary-kind="' . $kind . '" data-summary-layout="original" ' .
            'data-summary-build="20261117-original-sidebar" ' .
            'tabindex="-1" role="dialog" aria-modal="true" aria-labelledby="summary-heading-' . $id . '">' .
            '<style data-prisma-summary-critical="1">' . self::criticalLayoutCss() . '</style>' .
            '<div class="modal-dialog modal-dialog-centered" role="document">' .
            '<div class="modal-content border-0"><div class="modal-body">' .
            '<button type="button" class="modal-close border-0 position-absolute" ' .
            'data-dismiss="modal" aria-label="Tanca el resum">&times;</button>' .
            ($kind === 'pack'
                ? '<div class="etiquetaPack position-absolute"><div class="nom">Pack</div></div>'
                : '') .
            '<div class="' . ($youtube !== ''
                ? 'video-responsive video-tastet position-relative summary-media has-video'
                : 'img-modal summary-media') . '">';

        if ($poster !== '') {
            $html .= '<img class="summary-poster w-100" src="' . self::escape($poster) .
                '" alt="' . self::escape((string) (($model['alt'] ?? '') ?: 'Imatge del curs')) .
                '" loading="eager" decoding="async">';
        }
        if ($youtube !== '') {
            // Match Video::mostrarVideoTastet(): an original YouTube-style
            // play icon, without creating a third-party iframe until clicked.
            $html .= '<button type="button" class="youtube-btn position-absolute summary-play" ' .
                'data-summary-video="' . self::escape($youtube) .
                '" aria-label="Reprodueix el vídeo del curs">' .
                '<svg class="svg-btn-ytb" viewBox="0 0 68 48" aria-hidden="true">' .
                '<path class="youtube-btn-bg" d="M66.52,7.74c-0.78-2.93-2.49-5.41-5.42-6.19' .
                'C55.79,.13,34,0,34,0S12.21,.13,6.9,1.55C3.97,2.33,2.27,4.81,1.48,7.74' .
                'C0.06,13.05,0,24,0,24s0.06,10.95,1.48,16.26c0.78,2.93,2.49,5.41,5.42,6.19' .
                'C12.21,47.87,34,48,34,48s21.79-.13,27.1-1.55c2.93-.78,4.64-3.26,5.42-6.19' .
                'C67.94,34.95,68,24,68,24s-.06-10.95-1.48-16.26z"></path>' .
                '<path class="youtube-btn-triangle" d="M 45,24 27,14 27,34"></path>' .
                '</svg></button>';
        }

        $html .= '</div><div class="d-flex flex-row summary-content">' .
            '<div class="col-md-8 summary-primary">' .
            '<div class="modal-titol-curs border-0 font-weight-bold" id="summary-heading-' .
            $id . '">';
        // The original course title uses the classic CDD label, while packs
        // use the slanted ribbon over the cover instead of a synthetic badge.
        if ((string) ($model['cdd'] ?? '') !== '') {
            $html .= '<div class="nou cdd text-white float-left" title="CDD ' .
                self::escape((string) $model['cdd']) . '">CDD</div> ';
        }
        $html .= $title . '</div>';
        // crearTastet() used a real <p class="modal-descripcio-curta">.
        // Preserve that element for simple descriptions so the ORIGINAL
        // estructura.min.css selectors apply. Rich editorial HTML uses a
        // div instead: nesting paragraphs inside <p> is invalid HTML.
        $description = trim(self::safeDescription(
            (string) ($model['descriptionHtml'] ?? '')
        ));
        if (substr_count($description, '<p>') === 1
            && substr_count($description, '</p>') === 1
            && preg_match('~^<p>(.*?)</p>$~sD', $description, $parts) === 1) {
            $html .= '<p class="modal-descripcio-curta summary-description">' .
                $parts[1] . '</p>';
        } elseif (preg_match('~<(?:p|div|ul|ol|li|h[2-5]|blockquote)\\b~i',
                $description) === 1) {
            $html .= '<div class="modal-descripcio-curta summary-description">' .
                $description . '</div>';
        } else {
            $html .= '<p class="modal-descripcio-curta summary-description">' .
                $description . '</p>';
        }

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

        $html .= '</div><div class="col-md-4 d-flex flex-column border-left my-2 summary-aside">';

        if ($kind === 'course') {
            $enrollment = self::courseAction($url, 'inscripcions');
            $gift = self::courseAction($url, 'regal');
            // These are only navigation links to current WEB pages. Both
            // pages check edition availability, prices and eligibility anew.
            // Never start a checkout or expose a payment token in the modal.
            if (($model['enrollmentOpen'] ?? false) === true && $enrollment !== '') {
                $html .= '<a class="inscripcio border-0 border-radius-2 text-white ' .
                    'position-relative text-center negreta500 summary-enroll" href="' .
                    self::escape($enrollment) . '" title="Inscriu-te al curs">' .
                    '<i class="fas fa-edit" aria-hidden="true"></i> Inscripció</a>';
            }
            if (($model['enrollmentOpen'] ?? false) === true
                && ($model['subsidized'] ?? false) !== true && $gift !== '') {
                $html .= '<a class="regala border-radius-2 position-relative text-center ' .
                    'negreta500 summary-gift" href="' . self::escape($gift) .
                    '" title="Regala aquest curs">' .
                    '<i class="fas fa-gift" aria-hidden="true"></i> Regala aquest curs</a>';
            }
        }

        $html .= '<ul class="summary-facts">';
        $hours = trim((string) ($model['hours'] ?? ''));
        if ($kind === 'course' && str_ends_with($hours, ' h')) {
            $hours = substr($hours, 0, -2) . ' hores';
        }
        if ($hours !== '') {
            $html .= '<li class="d-flex flex-row align-items-center">' .
                '<i class="far fa-clock" aria-hidden="true"></i>' .
                '<span class="text summary-fact-label">Durada</span>' .
                '<span class="negreta500 summary-fact-value">' .
                self::escape($hours) . '</span></li>';
        }

        $levels = array_values(array_filter($model['levels'] ?? [],
            static fn(mixed $level): bool => is_string($level) && trim($level) !== ''));
        if ($kind === 'course') {
            $html .= '<li class="d-flex flex-row align-items-center summary-levels">' .
                '<i class="fas fa-signal" aria-hidden="true"></i>' .
                '<span class="text summary-fact-label">' .
                (count($levels) === 1 ? 'Nivell' : 'Nivells') . '</span>';
            if ($levels) {
                $html .= '<div class="d-flex flex-column summary-level-values">';
                foreach ($levels as $index => $level) {
                    $html .= '<span class="niv-apartat negreta500' .
                        ($index === 0 ? ' niv1' : '') . '">' .
                        self::escape(trim($level)) . '</span>';
                }
                $html .= '</div>';
            } else {
                // The optional levels table may be missing on WEB-DEV.
                // Retain the historical row without inventing a school level.
                $html .= '<span class="negreta500 summary-fact-value">' .
                    '<a href="' . self::escape($url) . '">Consulta nivells</a></span>';
            }
            $html .= '</li>';

            $price = trim((string) ($model['priceLabel'] ?? ''));
            $html .= '<li class="d-flex flex-row align-items-center">' .
                '<i class="far fa-credit-card" aria-hidden="true"></i>' .
                '<span class="text summary-fact-label">Preu</span>';
            if ($price !== '') {
                $html .= '<span class="negreta500 summary-fact-value" ' .
                    'title="Preu orientatiu de la propera edició; ' .
                    'l’import definitiu es confirma a la inscripció">' .
                    self::escape($price) . '</span>';
            } else {
                $html .= '<a class="negreta500 summary-fact-value" href="' .
                    self::escape($url) . '">Consulta preus</a>';
            }
            $html .= '</li>';

            // The original did NOT show the names of profiles here. It
            // showed one "Edicions amb perfil" line and a + info link.
            if (!empty($model['profiles']) || !empty($model['pendingProfile'])) {
                $profilePage = self::courseAction($url, 'perfils-professionals');
                if ($profilePage !== '') {
                    $html .= '<li class="d-flex flex-row align-items-center">' .
                        '<i class="fas fa-tag" aria-hidden="true"></i>' .
                        '<span class="text summary-fact-label">Edicions amb perfil</span>' .
                        '<a class="mesinfo position-relative negreta500 summary-profile-link" ' .
                        'href="' . self::escape($profilePage) . '" ' .
                        'title="Totes les edicions que acrediten algun perfil del curs">' .
                        '+ info</a></li>';
                }
            }
        } else {
            // Packs continue to reuse the single read-only renderer, without
            // inheriting course-specific checkout or fiscal assumptions.
            if ($levels) {
                $html .= '<li class="d-flex flex-row align-items-center">' .
                    '<i class="fas fa-signal" aria-hidden="true"></i>' .
                    '<span class="text summary-fact-label">' .
                    (count($levels) === 1 ? 'Nivell' : 'Nivells') . '</span>' .
                    '<span class="negreta500 summary-fact-value">' .
                    self::escape(implode(' | ', $levels)) . '</span></li>';
            }
            $profiles = array_values(array_filter($model['profiles'] ?? [],
                static fn(mixed $profile): bool => is_string($profile) && trim($profile) !== ''));
            if ($profiles) {
                $html .= '<li class="d-flex flex-row align-items-center">' .
                    '<i class="fas fa-tag" aria-hidden="true"></i>' .
                    '<span class="text summary-fact-label">Perfils</span>' .
                    '<span class="negreta500 summary-fact-value">' .
                    self::escape(implode(' | ', $profiles)) . '</span></li>';
            }
        }

        return $html . '</ul></div></div><div class="clear-both"></div></div>' .
            '<div class="modal-footer border-0">' .
            '<a class="mesinformacio position-relative border-radius-2 text-center w-100 ' .
            'border-0 summary-course-link" href="' . self::escape($url) . '">' .
            'Més informació <i class="fas fa-long-arrow-alt-right" aria-hidden="true"></i>' .
            '</a></div></div></div></div>';
    }

    private static function escape(string $raw): string
    {
        return htmlspecialchars($raw, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}
