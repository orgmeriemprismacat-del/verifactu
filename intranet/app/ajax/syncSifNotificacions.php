<?php
declare(strict_types=1);

/**
 * Sincronització MANUAL només per ADMIN DEV configurat.
 * No utilitzar-lo com a cron ni habilitar a producció.
 * OFF per defecte fins que E2E PHP/MySQL/CSRF/rols estigui verificat.
 */
$root = dirname(__DIR__, 2);
try {
    require_once $root . '/app/IntranetRuntimeEnvironment.php';
    IntranetRuntimeEnvironment::load();
} catch (Throwable $error) {
    http_response_code(503);
    exit('SIF notification synchronization unavailable');
}
if (!filter_var(getenv('INTRA_NOTIFICACIONS_SYNC_WEB_ENABLED') ?: '0', FILTER_VALIDATE_BOOLEAN)) {
    http_response_code(404);
    exit;
}

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: private, no-store, max-age=0');
header('Pragma: no-cache');
header('X-Content-Type-Options: nosniff');

if (strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? '')) !== 'POST') {
    http_response_code(405);
    header('Allow: POST');
    echo json_encode(['ok' => false, 'error' => 'Method not allowed']);
    exit;
}
chdir($root);
ob_start();
// The legacy bootstrap defines $root and other locals: isolate its scope.
$configOk = (static function (string $bootstrap): bool {
    $configOk = false;
    require_once $bootstrap;
    return $configOk === true;
})($root . '/app/inc/comprovarSessio.php');
ob_end_clean();
if (!isset($configOk) || !$configOk || !isset($_SESSION['usuari'])) {
    http_response_code(401);
    echo json_encode(['ok' => false, 'error' => 'Unauthorized']);
    exit;
}
require_once $root . '/app/LegacyInvoiceMutationAuthorization.php';
require_once $root . '/app/NotificationAudienceResolver.php';
require_once $root . '/app/SifIncidentSyncApplication.php';
require_once $root . '/app/SifAuthenticatedActor.php';
require_once $root . '/app/LegacyInvoiceReadAuthorization.php';

$user = null;
$connection = null;
try {
    LegacyInvoiceMutationAuthorization::assertSameOrigin();
    $expectedCsrf = (string) ($_SESSION['intra_notificacions_csrf'] ?? '');
    $receivedCsrf = trim((string) ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? ''));
    if ($expectedCsrf === '' || $receivedCsrf === ''
        || !hash_equals($expectedCsrf, $receivedCsrf)) {
        throw new RuntimeException('Invalid CSRF', 403);
    }
    // The AJAX session must expire on the same idle boundary as the INTRA shell.
    $lastSeen = $_SESSION['dev_seen_at'] ?? null;
    if (!is_int($lastSeen) || $lastSeen > time() || time() - $lastSeen > 1800) {
        throw new RuntimeException('DEV session expired', 401);
    }
    $user = SifAuthenticatedActor::fromSerializedSession($_SESSION['usuari']);
    if (!is_object($user) || !method_exists($user, 'getUsuari') || !method_exists($user, 'getRols')) {
        throw new RuntimeException('Invalid session user', 401);
    }
    $identifier = $user->getUsuari();
    $username = is_object($identifier) && method_exists($identifier, 'get')
        ? trim((string) $identifier->get()) : '';
    if ($username === '' || !is_array($user->getRols()) || $user->getRols() === []) {
        throw new RuntimeException('Invalid session identity', 401);
    }

    $connection = new ConnexioIntranet();
    $connection->connectarBD();
    $db = $connection->connexio;
    if (!$db instanceof mysqli || !$db->set_charset('utf8mb4')) {
        throw new RuntimeException('Intranet DB not configured');
    }
    $query = $db->prepare('SELECT ID FROM usuaris WHERE USUARI = ? LIMIT 2');
    $query->bind_param('s', $username);
    $query->execute();
    $query->bind_result($userId);
    $matched = [];
    while ($query->fetch()) {
        $matched[] = (int) $userId;
    }
    $query->close();
    if (count($matched) !== 1) {
        throw new RuntimeException('No unambiguous authenticated user', 403);
    }
    NotificationAudienceResolver::assertCanReadApartat($db, $matched[0]);
    // The same section policy controls viewing and privileged sync actions.
    // No normalized RBAC or extra INTRA_NOTIFICACIONS_SYNC_ROLS gate.
    LegacyInvoiceReadAuthorization::assertCanView($user, '/notificacions/');
    NotificationAudienceResolver::assertCanManageApartat($db, $user);

    // No input payload accepted: prevents caller-controlled target, cursor, recipients.
    $summary = SifIncidentSyncApplication::run($db);
    echo json_encode([
        'ok' => true,
        'pages' => $summary['pages'],
        'projected' => $summary['projected'],
        'recipient_count' => $summary['recipient_count'],
    ], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
} catch (Throwable $e) {
    $status = (int) $e->getCode();
    if ($status < 400 || $status > 499) {
        $status = 503;
    }
    http_response_code($status);
    echo json_encode(['ok' => false, 'error' => 'SIF notification synchronization unavailable']);
} finally {
    if (is_object($user)) {
        $_SESSION['usuari'] = serialize($user);
    }
    if ($connection instanceof ConnexioIntranet
        && $connection->connexio instanceof mysqli) {
        $connection->desconectarBD();
    }
}
