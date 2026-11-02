<?php
declare(strict_types=1);
require_once (is_file(__DIR__ . '/../../app/PrismaWebLayout.php')
    ? __DIR__ . '/../../app/PrismaWebLayout.php'
    : __DIR__ . '/../PrismaWebLayout.php');
require_once PrismaWebLayout::path('inc/PublicCatalogReadOnlyPage.php');

/**
 * One read-only preview for an active, publicly listed CDD course.
 * The legacy mostrar_tastet.php includes checkout actions; never reuse it here.
 */
header('Content-Type: application/json; charset=UTF-8');
header('Cache-Control: private, no-store, max-age=0');
header('X-Content-Type-Options: nosniff');
header('X-Robots-Tag: noindex, nofollow, noarchive');
header('Referrer-Policy: no-referrer');

function cddPreviewFail(int $status, string $message): never
{
    http_response_code($status);
    echo json_encode(['error' => $message], JSON_THROW_ON_ERROR);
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
    $stmt = $db->prepare(
        'SELECT i.TITOL, COALESCE(i.SHORT_DESC, \'\'), i.ID_VIDEO ' .
        'FROM informacio i WHERE i.CODI_CURS = ? AND i.ESTAT = 1 ' .
        'AND EXISTS (SELECT 1 FROM curs c WHERE c.CURS = i.CODI_CURS ' .
        'AND c.CDD <> 0 AND c.PUBLIC = 1 AND c.ESTAT = \'1\' ' .
        'AND c.CURS_ESCOLAR IN (?, ?)) LIMIT 2'
    );
    if (!$stmt) throw new RuntimeException('CDD_PREVIEW_QUERY_NOT_PREPARED');
    $stmt->bind_param('sss', $code, $current, $previous);
    $stmt->execute();
    $stmt->store_result();
    if ($stmt->num_rows !== 1) {
        cddPreviewFail(404, 'CDD_TASTET_NOT_FOUND');
    }
    $stmt->bind_result($title, $shortDescription, $videoId);
    if (!$stmt->fetch()) throw new RuntimeException('CDD_PREVIEW_NOT_READABLE');
    $stmt->close();
    $stmt = null;

    $videoCode = '';
    if ($videoId !== null && (int) $videoId > 0) {
        try {
            $videoStmt = $db->prepare('SELECT CODI FROM videos WHERE ID = ? LIMIT 2');
            if (!$videoStmt) throw new RuntimeException('CDD_VIDEO_QUERY_UNAVAILABLE');
            $videoIdentifier = (int) $videoId;
            $videoStmt->bind_param('i', $videoIdentifier);
            $videoStmt->execute();
            $videoStmt->store_result();
            if ($videoStmt->num_rows === 1) {
                $videoStmt->bind_result($rawVideoCode);
                if ($videoStmt->fetch()
                    && preg_match('/^[A-Za-z0-9_-]{11}$/D', (string) $rawVideoCode)) {
                    $videoCode = (string) $rawVideoCode;
                }
            }
        } catch (Throwable $videoError) {
            // Migrating legacy "videos" is independent of the CDD catalog.
            // A missing video must not break the preview of an otherwise valid course.
            error_log('CDD_PREVIEW_VIDEO_UNAVAILABLE: ' . get_class($videoError));
        } finally {
            if ($videoStmt instanceof mysqli_stmt) $videoStmt->close();
            $videoStmt = null;
        }
    }

    $description = html_entity_decode(strip_tags((string) $shortDescription),
        ENT_QUOTES | ENT_HTML5, 'UTF-8');
    $description = (string) preg_replace('/\s+/u', ' ', trim($description));
    $description = function_exists('mb_substr')
        ? mb_substr($description, 0, 2400, 'UTF-8')
        : substr($description, 0, 2400);
    echo json_encode([
        'title' => (string) $title,
        'description' => $description,
        'videoId' => $videoCode,
    ], JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR);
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
