<?php
declare(strict_types=1);
require_once (is_file(__DIR__ . '/../../app/PrismaWebLayout.php')
    ? __DIR__ . '/../../app/PrismaWebLayout.php'
    : __DIR__ . '/../PrismaWebLayout.php');
require_once PrismaWebLayout::path('inc/PublicCatalogReadOnlyPage.php');
require_once PrismaWebLayout::path('inc/PrismaTastetModal.php');

/**
 * CDD uses the same tastet HTML renderer as courses/packs, but NOT their
 * legacy checkout-capable data source. No registration actions are emitted.
 */
header('Content-Type: text/html; charset=UTF-8');
header('Cache-Control: private, no-store, max-age=0');
header('X-Content-Type-Options: nosniff');
header('X-Robots-Tag: noindex, nofollow, noarchive');
header('Referrer-Policy: no-referrer');

function cddPreviewFail(int $status, string $reason): never
{
    http_response_code($status);
    header('Content-Type: text/plain; charset=UTF-8');
    echo $reason;
    exit;
}
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'GET') {
    header('Allow: GET');
    cddPreviewFail(405, 'METHOD_NOT_ALLOWED');
}
$path = parse_url((string) ($_SERVER['REQUEST_URI'] ?? ''), PHP_URL_PATH);
if ($path !== '/ajax/mostrar_tastet_cdd.php'
    || getenv('SIF_ENV') !== 'development'
    || strtolower((string) ($_SERVER['HTTP_HOST'] ?? '')) !== 'web-dev.prisma.cat'
    || getenv('WEB_CATALOG_READ_ONLY_ENABLED') !== '1') {
    cddPreviewFail(404, 'CDD_TASTET_NOT_READY');
}
$code = $_GET['codi'] ?? null;
if (count($_GET) !== 1 || !is_string($code)
    || preg_match('/^[A-Za-z0-9_-]{1,24}$/D', $code) !== 1) {
    cddPreviewFail(400, 'INVALID_COURSE_CODE');
}

$db = null;
$stmt = null;
$videoStmt = null;
try {
    require_once PrismaWebLayout::path('ConnexioBBDD_PreparedStatment.php');
    $now = new DateTimeImmutable('now', new DateTimeZone('Europe/Madrid'));
    [$current, $previous] = PublicCatalogReadOnlyPage::schoolYears(
        (int) $now->format('Y'), (int) $now->format('n')
    );
    $db = new ConnexioBBDDSTMT();
    $db->connectarBD();

    // Derive the same public eligibility and academic years as the catalog;
    // an arbitrary ID must never expose a draft/private course.
    $stmt = $db->prepare(
        'SELECT i.ID, i.TITOL, COALESCE(i.SHORT_DESC, \'\'), i.ID_VIDEO, ' .
        'COALESCE(im.URL, \'\'), COALESCE(im.ALT, \'\'), COALESCE(im.VERSIO, \'\'), ' .
        'a.URL, c.MIN_HORES, c.MAX_HORES ' .
        'FROM informacio i INNER JOIN amigable a ON a.ID = i.ID_AMIGABLE ' .
        'LEFT JOIN imatges im ON im.ID = i.ID_IMG_LARGE ' .
        'INNER JOIN (SELECT CURS, MIN(HORES) AS MIN_HORES, MAX(HORES) AS MAX_HORES ' .
        'FROM curs WHERE CDD <> 0 AND PUBLIC = 1 AND ESTAT = \'1\' ' .
        'AND CURS_ESCOLAR IN (?, ?) GROUP BY CURS) c ON c.CURS = i.CODI_CURS ' .
        'WHERE i.CODI_CURS = ? AND i.ESTAT = 1 LIMIT 2'
    );
    if (!$stmt) throw new RuntimeException('CDD_PREVIEW_QUERY_NOT_PREPARED');
    $stmt->bind_param('sss', $current, $previous, $code);
    $stmt->execute();
    $stmt->store_result();
    if ($stmt->num_rows !== 1) cddPreviewFail(404, 'CDD_TASTET_NOT_FOUND');
    $stmt->bind_result($infoId, $title, $shortDescription, $videoId,
        $imageUrl, $imageAlt, $imageVersion, $courseUrl, $minHours, $maxHours);
    if (!$stmt->fetch()) throw new RuntimeException('CDD_PREVIEW_NOT_READABLE');
    $stmt->close();
    $stmt = null;

    if (preg_match('~^/cursos/[a-z0-9][a-z0-9/_-]{1,144}$~D', (string) $courseUrl) !== 1) {
        throw new RuntimeException('CDD_PREVIEW_INVALID_URL');
    }
    $videoCode = '';
    $posterUrl = (string) $imageUrl;
    $posterAlt = (string) $imageAlt;
    if ($posterUrl !== '' && $imageVersion !== null && trim((string) $imageVersion) !== '') {
        $posterUrl .= '?ver=' . rawurlencode((string) $imageVersion);
    }
    if ($videoId !== null && (int) $videoId > 0) {
        try {
            $videoStmt = $db->prepare(
                'SELECT v.CODI, COALESCE(im.URL, \'\'), COALESCE(im.ALT, \'\'), ' .
                'COALESCE(im.VERSIO, \'\') FROM videos v ' .
                'LEFT JOIN imatges im ON im.ID = v.CARATULA WHERE v.ID = ? LIMIT 2'
            );
            if (!$videoStmt) throw new RuntimeException('CDD_VIDEO_QUERY_UNAVAILABLE');
            $id = (int) $videoId;
            $videoStmt->bind_param('i', $id);
            $videoStmt->execute();
            $videoStmt->store_result();
            if ($videoStmt->num_rows === 1) {
                $videoStmt->bind_result($rawVideoCode, $videoPoster, $videoAlt, $videoVersion);
                if ($videoStmt->fetch() && preg_match('/^[A-Za-z0-9_-]{11}$/D', (string) $rawVideoCode)) {
                    $videoCode = (string) $rawVideoCode;
                    if ((string) $videoPoster !== '') {
                        $posterUrl = (string) $videoPoster;
                        $posterAlt = (string) $videoAlt;
                        if (trim((string) $videoVersion) !== '')
                            $posterUrl .= '?ver=' . rawurlencode((string) $videoVersion);
                    }
                }
            }
        } catch (Throwable $videoError) {
            // A missing video table must not hide an otherwise public CDD course.
            error_log('CDD_PREVIEW_VIDEO_UNAVAILABLE: ' . get_class($videoError));
        } finally {
            if ($videoStmt instanceof mysqli_stmt) $videoStmt->close();
            $videoStmt = null;
        }
    }

    $metadata = [];
    if ((int) $minHours > 0 && (int) $maxHours >= (int) $minHours) {
        $hours = (int) $minHours === (int) $maxHours
            ? (string) $minHours . ' hores'
            : (string) $minHours . '–' . (string) $maxHours . ' hores';
        $metadata[] = ['label' => 'Durada', 'value' => $hours];
    }
    // The optional migrated filters/nivells must not block the public preview.
    try {
        $levelsStmt = $db->prepare('SELECT ID_NIVELL FROM filtres WHERE ID_INFO = ? LIMIT 2');
        if ($levelsStmt) {
            $id = (int) $infoId;
            $levelsStmt->bind_param('i', $id);
            $levelsStmt->execute();
            $levelsStmt->store_result();
            $levelsStmt->bind_result($rawLevels);
            $ids = [];
            while ($levelsStmt->fetch()) {
                foreach (explode('|', (string) $rawLevels) as $levelId) {
                    if (ctype_digit($levelId) && (int) $levelId > 0 && count($ids) < 12)
                        $ids[(int) $levelId] = (int) $levelId;
                }
            }
            $levelsStmt->close();
            $names = [];
            $nameStmt = $db->prepare('SELECT NOM FROM nivells WHERE ID = ? LIMIT 1');
            if ($nameStmt) {
                foreach ($ids as $levelId) {
                    $nameStmt->bind_param('i', $levelId);
                    $nameStmt->execute();
                    $nameStmt->bind_result($levelName);
                    if ($nameStmt->fetch() && trim((string) $levelName) !== '')
                        $names[] = (string) $levelName;
                    $nameStmt->free_result();
                }
                $nameStmt->close();
            }
            if ($names) $metadata[] = ['label' => count($names) > 1 ? 'Nivells' : 'Nivell',
                'value' => implode(' · ', array_unique($names))];
        }
    } catch (Throwable $levelError) {
        error_log('CDD_PREVIEW_LEVELS_UNAVAILABLE: ' . get_class($levelError));
    }

    echo PrismaTastetModal::render([
        'context' => 'cdd', 'code' => $code, 'title' => (string) $title,
        'description' => (string) $shortDescription,
        'poster' => $posterUrl, 'posterAlt' => $posterAlt,
        'videoId' => $videoCode, 'moreUrl' => (string) $courseUrl,
        'metadata' => $metadata, 'actions' => [],
        'badgesHtml' => '<span class="nou cdd text-white">CDD</span> ',
    ]);
} catch (Throwable $error) {
    error_log('CDD_PREVIEW_READ_FAILED: ' . get_class($error));
    cddPreviewFail(503, 'CDD_TASTET_UNAVAILABLE');
} finally {
    if ($stmt instanceof mysqli_stmt) $stmt->close();
    if ($videoStmt instanceof mysqli_stmt) $videoStmt->close();
    if ($db instanceof ConnexioBBDDSTMT) {
        try { $db->desconectarBD(); } catch (Throwable $ignored) {}
    }
}
