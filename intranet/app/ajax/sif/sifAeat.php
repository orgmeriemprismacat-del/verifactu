<?php
// Consolidation candidate: activation and environment qualification pending.
http_response_code(503);
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
echo json_encode(['ok' => false, 'error_code' => 'UC009_PANEL_PENDING_CUTOVER']);
return;


$root = dirname((dirname(__DIR__, 3) . '/ajax/sif'), 2);
chdir($root);

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: private, no-store, max-age=0');
header('Pragma: no-cache');
header('X-Content-Type-Options: nosniff');

if (strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? '')) !== 'POST') {
    http_response_code(405);
    echo json_encode(['ok' => false, 'error' => 'Method not allowed']);
    return;
}

$aeatContext = null;

try {
    require_once $root . '/SifAeatAccess.php';
    require_once $root . '/SifInternalAeatClient.php';
    // inc/comprovarSessio.php is loaded only by the shared validated context.
    $aeatContext = SifAeatAccess::open();
    $usuariObject = $aeatContext['user'];
    [$actorId, $roles] = SifAuthenticatedActor::fromUser($usuariObject);

    $rawBody = file_get_contents('php://input');
    $payload = json_decode($rawBody === false ? '' : $rawBody, true);
    if (!is_array($payload)) {
        http_response_code(400);
        echo json_encode(['ok' => false, 'error' => 'Invalid JSON']);
        return;
    }

    $action = strtolower(trim((string) ($payload['action'] ?? '')));
    $allowedActions = ['summary', 'list', 'detail', 'preflight', 'reconcile', 'reconcile_evidence'];
    if (!in_array($action, $allowedActions, true)) {
        http_response_code(400);
        echo json_encode(['ok' => false, 'error' => 'Unknown AEAT action']);
        return;
    }
    if (in_array($action, ['reconcile', 'reconcile_evidence'], true)) {
        $csrf = (string) ($payload['csrf_token'] ?? '');
        $stored = (string) ($_SESSION['sif_aeat_csrf'] ?? '');
        if ($stored === '' || $csrf === '' || !hash_equals($stored, $csrf)) {
            http_response_code(403);
            echo json_encode(['ok' => false, 'error' => 'Invalid CSRF token']);
            return;
        }
        unset($payload['csrf_token']);
    }

    $response = (new SifInternalAeatClient())->request($actorId, $roles, $payload);
    $status = (int) ($response['_http_status'] ?? 200);
    unset($response['_http_status']);

    if ($status === 401 || $status >= 500 || $status === 0) {
        http_response_code(502);
        echo json_encode(['ok' => false, 'error' => 'SIF AEAT service unavailable']);
        return;
    }

    http_response_code($status >= 100 && $status <= 599 ? $status : 502);
    echo json_encode($response, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
} catch (Throwable $exception) {
    $status = in_array($exception->getCode(), [401, 403, 503], true) ? $exception->getCode() : 500;
    http_response_code($status);
    echo json_encode(['ok' => false, 'error' => 'SIF AEAT operation failed']);
} finally {
    if ($aeatContext !== null) {
        SifAeatAccess::persist($aeatContext);
    }
}
