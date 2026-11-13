<?php
declare(strict_types=1);

/**
 * Endpoint preparat per a la intranet administratiu: només avisos assignats.
 * Feature flag OFF per defecte fins a permisos + desplegament DEV validats.
 * Requereix overlay runtime de la intranet (inc/comprovarSessio.php, ConnexioIntranet.php).
 */
$root = dirname(__DIR__, 2);
try {
    require_once $root . '/app/IntranetRuntimeEnvironment.php';
    IntranetRuntimeEnvironment::load();
} catch (Throwable $error) {
    http_response_code(503);
    exit('INTRA_NOTIFICATIONS_RUNTIME_UNAVAILABLE');
}
if (!filter_var(getenv('INTRA_NOTIFICACIONS_ENABLED') ?: '0', FILTER_VALIDATE_BOOLEAN)) {
    http_response_code(404);
    exit;
}
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: private, no-store, max-age=0');
header('Pragma: no-cache');
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: DENY');

$method = strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? ''));
if (!in_array($method, ['GET', 'POST'], true)) {
    header('Allow: GET, POST');
    http_response_code(405);
    echo json_encode(['ok' => false, 'error' => 'Method not allowed']);
    exit;
}

if (!chdir($root)) {
    http_response_code(500);
    echo json_encode(['ok' => false, 'error' => 'Intranet unavailable']);
    exit;
}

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

require_once $root . '/app/NotificacionsService.php';
require_once $root . '/app/NotificationAudienceResolver.php';
require_once $root . '/app/LegacyInvoiceMutationAuthorization.php';
require_once $root . '/app/LegacyInvoiceReadAuthorization.php';
require_once $root . '/app/SifAuthenticatedActor.php';

$user = null;
$connection = null;
try {
    // The AJAX session must expire on the same idle boundary as the INTRA shell.
    $lastSeen = $_SESSION['dev_seen_at'] ?? null;
    if (!is_int($lastSeen) || $lastSeen > time() || time() - $lastSeen > 1800) {
        throw new RuntimeException('DEV session expired', 401);
    }
    $user = SifAuthenticatedActor::fromSerializedSession($_SESSION['usuari']);
    if (!is_object($user) || !method_exists($user, 'getUsuari') || !method_exists($user, 'getRols')) {
        throw new RuntimeException('Invalid identity', 401);
    }
    $roles = $user->getRols();
    $actor = $user->getUsuari();
    $username = is_object($actor) && method_exists($actor, 'get')
        ? trim((string) $actor->get()) : '';
    if ($username === '' || !is_array($roles) || $roles === []) {
        throw new RuntimeException('Invalid identity', 401);
    }

    // Apartats remains the source of truth for access to this page.
    LegacyInvoiceReadAuthorization::assertCanView($user, '/notificacions/');

    $connection = new ConnexioIntranet();
    $connection->connectarBD();
    if (!$connection->connexio instanceof mysqli || !$connection->connexio->set_charset('utf8mb4')) {
        throw new RuntimeException('Intranet database unavailable', 500);
    }
    $db = $connection->connexio;
    $stmt = $db->prepare('SELECT ID FROM usuaris WHERE USUARI = ? LIMIT 2');
    $stmt->bind_param('s', $username);
    $stmt->execute();
    $stmt->bind_result($userId);
    $matched = [];
    while ($stmt->fetch()) {
        $matched[] = (int) $userId;
    }
    $stmt->close();
    if (count($matched) !== 1) {
        throw new RuntimeException('Ambiguous or missing user identity', 403);
    }
    $userId = $matched[0];
    NotificationAudienceResolver::assertCanReadApartat($db, $userId);
    // Current numeric roles are reloaded by comprovarSessio. Access comes
    // solely from apartats.ROLS_VISUALITZAR; notifications_usuaris binds
    // each item to the authenticated user. No second origin-role gate.
    $origins = ['SIF', 'WEB', 'INTRANET'];

    if ($method === 'GET') {
        $token = (string) ($_SESSION['intra_notificacions_csrf'] ?? '');
        if (!preg_match('/^[a-f0-9]{64}$/D', $token)) {
            $token = bin2hex(random_bytes(32));
            $_SESSION['intra_notificacions_csrf'] = $token;
        }
        $limit = max(1, min(50, (int) ($_GET['limit'] ?? 30)));
        $offset = filter_var($_GET['offset'] ?? 0, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0, 'max_range' => 100000]]);
        if ($offset === false) throw new RuntimeException('Invalid notification offset', 422);
        $notifications = NotificacionsService::listForUser($db, $userId, $limit, $origins, $offset);
        echo json_encode([
            'ok' => true,
            'csrf_token' => $token,
            'notifications' => $notifications,
            'next_offset' => count($notifications) === $limit && $offset + $limit <= 100000 ? $offset + $limit : null,
            'unread_total' => NotificacionsService::unreadCountForUser($db, $userId, $origins),
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
        exit;
    }

    LegacyInvoiceMutationAuthorization::assertSameOrigin();
    $type = strtolower(trim((string) ($_SERVER['CONTENT_TYPE'] ?? '')));
    if (!str_starts_with($type, 'application/json')) {
        throw new RuntimeException('JSON required', 415);
    }
    $payload = json_decode((string) file_get_contents('php://input'), true);
    if (!is_array($payload)) {
        throw new RuntimeException('Invalid JSON', 400);
    }
    $expected = (string) ($_SESSION['intra_notificacions_csrf'] ?? '');
    $received = (string) ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? '');
    if ($expected === '' || $received === '' || !hash_equals($expected, $received)) {
        throw new RuntimeException('Invalid CSRF', 403);
    }
    $notificationId = filter_var($payload['notification_id'] ?? null, FILTER_VALIDATE_INT, [
        'options' => ['min_range' => 1],
    ]);
    $action = trim((string) ($payload['action'] ?? ''));
    if ($notificationId === false || !in_array($action, ['read', 'seen', 'dismiss', 'acknowledge'], true)) {
        throw new RuntimeException('Invalid notification action', 422);
    }
    if (!NotificacionsService::markForUser($db, (int) $notificationId, $userId, $action, $origins)) {
        throw new RuntimeException('Notification not found', 404);
    }
    echo json_encode(['ok' => true, 'notification_id' => (int) $notificationId], JSON_THROW_ON_ERROR);
} catch (Throwable $exception) {
    $status = (int) $exception->getCode();
    if ($status < 400 || $status > 499) {
        $status = 500;
    }
    http_response_code($status);
    echo json_encode([
        'ok' => false,
        'error' => $status === 500 ? 'Notification service unavailable' : 'Notification request rejected',
    ]);
} finally {
    if (is_object($user)) {
        $_SESSION['usuari'] = serialize($user);
    }
    if (is_object($connection)
        && isset($connection->connexio) && $connection->connexio instanceof mysqli) {
        $connection->desconectarBD();
    }
}
