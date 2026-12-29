<?php
declare(strict_types=1);
require_once (is_file(__DIR__ . '/../../app/PrismaWebLayout.php') ? __DIR__ . '/../../app/PrismaWebLayout.php' : __DIR__ . '/../PrismaWebLayout.php');


// A time-limited public preview must not survive expiry in intermediate caches.
// Codes are never a verified entitlement; the enrollment guard rechecks all.
header('Cache-Control: no-store, private');
header('Pragma: no-cache');
header('X-Content-Type-Options: nosniff');
header('Content-Type: text/plain; charset=utf-8');

$connection = null;
$stmt = null;
try {
    $course = $_GET['codi'] ?? null;
    if (!is_string($course) || !preg_match('/^[A-Za-z0-9_-]{1,25}$/D', $course)) {
        http_response_code(400);
        echo '';
        return;
    }

    // Invalid public input never loads DB configuration, PHP legacy includes
    // or a database connection. A valid request needs only the established
    // WEB channel dependencies, loaded within the failure boundary.
    include PrismaWebLayout::path('ConnexioBBDD_PreparedStatment.php');
    include PrismaWebLayout::path('inc/buscarPaginaStmt.php');
    include PrismaWebLayout::path('inc/missatgesError.php');
    require_once PrismaWebLayout::path('inc/MeetingPromotionPreview.php');

    $connection = new ConnexioBBDDSTMT('READ_ONLY');
    $connection->connectarBD();
    // trobades.DATA_INICI is a timezone-less DATETIME stored in Madrid local
    // calendar time. CURRENT_TIMESTAMP uses MySQL's *session* timezone, which
    // may be UTC even though the preview rule uses Europe/Madrid. Use one PHP
    // Madrid clock for the SQL prefilter and the final read-only validator;
    // the checkout still independently revalidates the row and price.
    $nowMadrid = new DateTimeImmutable('now', new DateTimeZone('Europe/Madrid'));
    $nowMadridSql = $nowMadrid->format('Y-m-d H:i:s');
    // Exact course match: never interpret a user-supplied '%' or '_' as LIKE wildcards.
    $sql = "SELECT CODI_DESCOMPTE, CURS_DESCOMPTE, DATA_INICI
            FROM trobades
            WHERE DATA_INICI <= ?
              AND SUBSTRING_INDEX(CURS_DESCOMPTE, '|', 1) = ?
              AND ESTAT = 1";
    $stmt = $connection->prepare($sql);
    if (!$stmt) {
        throw new RuntimeException('MEETING_PROMOTION_READ_FAILED');
    }
    if (!$stmt->bind_param('ss', $nowMadridSql, $course)
        || !$stmt->execute()
        || !$stmt->bind_result($rawCode, $rawScope, $starts)) {
        throw new RuntimeException('MEETING_PROMOTION_READ_FAILED');
    }
    $items = [];
    while (true) {
        $fetchStatus = $stmt->fetch();
        if ($fetchStatus === null) {
            break; // end of result set
        }
        if ($fetchStatus !== true) {
            // A failed fetch is not an empty result: never publish a partial
            // or misleading list of promotional entitlements.
            throw new RuntimeException('MEETING_PROMOTION_READ_FAILED');
        }
        $item = MeetingPromotionPreview::fromRow(
            $course, (string) $rawCode, (string) $rawScope, (string) $starts,
            $nowMadrid
        );
        if ($item !== null) {
            $items[] = $item;
        }
    }
    // Close both handles before publishing anything; if cleanup fails,
    // return an error rather than claiming a successful preview.
    $completedStatement = $stmt;
    $stmt = null;
    $completedStatement->close();
    $completedConnection = $connection;
    $connection = null;
    $completedConnection->desconectarBD();
    // Keep the established comma-separated contract used by mostrarInscripcions.min.js.
    // Only append the comma when an item has passed validation.
    echo implode(',', $items);
} catch (Throwable $error) {
    error_log('UC117 MEETING_PROMOTION_PREVIEW_FAILED ' . get_class($error));
    http_response_code(500);
    echo '';
} finally {
    // Never retain an open statement or WEB connection on a fetch/read error.
    // A cleanup failure must not leak SQL text, credentials or coupon data.
    if ($stmt !== null && $stmt !== false) {
        try {
            $stmt->close();
        } catch (Throwable $cleanupError) {
            error_log('UC117 MEETING_PROMOTION_STMT_CLEANUP_FAILED ' . get_class($cleanupError));
        }
    }
    if ($connection !== null) {
        try {
            $connection->desconectarBD();
        } catch (Throwable $cleanupError) {
            error_log('UC117 MEETING_PROMOTION_DB_CLEANUP_FAILED ' . get_class($cleanupError));
        }
    }
}
